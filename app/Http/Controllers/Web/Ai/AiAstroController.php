<?php

namespace App\Http\Controllers\Web\Ai;

use App\Http\Controllers\Controller;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Models\AiConversation;
use App\Modules\Ai\Models\AiMessage;
use App\Modules\Ai\Models\AiSubscriptionPlan;
use App\Modules\Ai\Services\AiChatService;
use App\Modules\Ai\Services\AiSubscriptionService;
use App\Modules\Ai\Support\AiTopics;
use App\Modules\Ai\Support\RespondsWithAiErrors;
use App\Modules\Finance\Exceptions\InsufficientFundsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AI Astro web surface: premium landing + chat at /ai-astro (guest-visible
 * landing; chat endpoints require auth + ai.use, enforced here and by the
 * route middleware the coordinator registers). JSON/SSE endpoints are
 * session-authenticated with CSRF (X-XSRF-TOKEN header from Vue).
 * No pricing/allowance logic is trusted from the frontend.
 */
class AiAstroController extends Controller
{
    use RespondsWithAiErrors;

    public function __construct(
        private readonly AiChatService $chat,
        private readonly AiSubscriptionService $subscriptions,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canUse = $user !== null && $user->hasPermission('ai.use');

        return Inertia::render('Ai/Index', [
            'available' => $this->chat->isAvailable(),
            'canUse' => $canUse,
            'isGuest' => $user === null,
            'topics' => AiTopics::TOPICS,
            'languages' => AiTopics::LANGUAGES,
            'profiles' => $canUse
                ? $user->birthProfiles()->orderByDesc('is_primary')->latest()->get()
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_primary' => (bool) $p->is_primary])->all()
                : [],
            'conversations' => $canUse
                ? AiConversation::query()->where('user_id', $user->id)->latest('updated_at')->limit(50)->get()
                    ->map(fn (AiConversation $c) => $c->toPublicArray())->all()
                : [],
            'plans' => $this->subscriptions->activePlans(),
            'usage' => $canUse ? $this->chat->usageState($user) : null,
            'walletUrl' => '/wallet',
            'birthProfilesUrl' => '/birth-profiles',
        ]);
    }

    public function storeConversation(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $data = $request->validate([
            'topic' => ['nullable', Rule::in(AiTopics::TOPICS)],
            'language' => ['nullable', Rule::in(AiTopics::LANGUAGES)],
            'birth_profile_id' => ['nullable', 'integer'],
            'second_birth_profile_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $conversation = $this->chat->createConversation($user, $data);
        } catch (\InvalidArgumentException $e) {
            return $this->aiException($e);
        }

        return $this->aiSuccess($conversation->toPublicArray(true), 201);
    }

    public function showConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $conversation = $this->chat->ownConversation($user, $uuid);
        $conversation->load('messages');

        return $this->aiSuccess($conversation->toPublicArray(true));
    }

    public function destroyConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $this->chat->ownConversation($user, $uuid)->delete();

        return $this->aiSuccess(['deleted' => true]);
    }

    public function send(Request $request, string $uuid): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $data = $this->validatedMessage($request);
        $conversation = $this->chat->ownConversation($user, $uuid);

        return $this->aiSend(fn () => $this->chat->send(
            $user, $conversation, $data['content'], $data['client_uuid'] ?? null,
        ));
    }

    public function stream(Request $request, string $uuid): JsonResponse|StreamedResponse
    {
        $user = $this->authorizedUser($request);
        $data = $this->validatedMessage($request);
        $conversation = $this->chat->ownConversation($user, $uuid);

        // Honest 503 envelope (usage-logged) before streaming starts.
        try {
            $this->chat->assertAvailable($user, $conversation);
        } catch (AiNotConfiguredException $e) {
            return $this->aiException($e);
        }

        return $this->aiStream(fn (callable $onDelta) => $this->chat->send(
            $user, $conversation, $data['content'], $data['client_uuid'] ?? null, $onDelta,
        ));
    }

    public function feedback(Request $request, AiMessage $message): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $data = $request->validate(['feedback' => ['required', Rule::in(['up', 'down'])]]);

        return $this->aiSuccess($this->chat->feedback($user, $message, $data['feedback'])->toPublicArray());
    }

    public function usage(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);

        return $this->aiSuccess([
            'usage' => $this->chat->usageState($user),
            'plans' => $this->subscriptions->activePlans(),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'client_uuid' => ['required', 'uuid'],
        ]);
        $plan = AiSubscriptionPlan::query()->findOrFail($data['plan_id']);

        try {
            $subscription = $this->subscriptions->purchase($user, $plan, $data['client_uuid']);
        } catch (AiNotConfiguredException|InsufficientFundsException|\InvalidArgumentException $e) {
            return $this->aiException($e);
        }

        return $this->aiSuccess([
            'subscription' => $subscription->toPublicArray(),
            'usage' => $this->chat->usageState($user),
        ], 201);
    }

    private function authorizedUser(Request $request): \App\Models\User
    {
        $user = $request->user();
        abort_if($user === null, 401);
        abort_unless($user->hasPermission('ai.use'), 403);

        return $user;
    }

    /** @return array{content: string, client_uuid?: ?string} */
    private function validatedMessage(Request $request): array
    {
        return $request->validate([
            'content' => ['required', 'string', 'max:20000'],
            'client_uuid' => ['nullable', 'uuid'],
        ]);
    }
}
