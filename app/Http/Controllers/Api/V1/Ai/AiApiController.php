<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Api\V1\ApiController;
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
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API v1 parity for AI Astro (Flutter-ready): conversations CRUD, send
 * (JSON + SSE streaming), usage, plans, subscribe, feedback. Same
 * services, envelope and monetization as the web chat.
 */
class AiApiController extends ApiController
{
    use RespondsWithAiErrors;

    public function __construct(
        private readonly AiChatService $chat,
        private readonly AiSubscriptionService $subscriptions,
    ) {}

    public function conversations(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);

        return $this->success(
            AiConversation::query()->where('user_id', $user->id)->latest('updated_at')->limit(100)->get()
                ->map(fn (AiConversation $c) => $c->toPublicArray())->all()
        );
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

        return $this->success($conversation->toPublicArray(true), null, 201);
    }

    public function showConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $conversation = $this->chat->ownConversation($user, $uuid);
        $conversation->load('messages');

        return $this->success($conversation->toPublicArray(true));
    }

    public function destroyConversation(Request $request, string $uuid): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $this->chat->ownConversation($user, $uuid)->delete();

        return $this->success(['deleted' => true]);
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

        return $this->success($this->chat->feedback($user, $message, $data['feedback'])->toPublicArray());
    }

    public function usage(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);

        return $this->success($this->chat->usageState($user));
    }

    public function plans(Request $request): JsonResponse
    {
        $this->authorizedUser($request);

        return $this->success($this->subscriptions->activePlans());
    }

    public function subscription(Request $request): JsonResponse
    {
        $user = $this->authorizedUser($request);
        $subscription = $this->subscriptions->activeSubscription($user);

        return $this->success($subscription ? array_merge(
            $subscription->toPublicArray(),
            ['allowance' => $this->subscriptions->remainingAllowance($subscription)],
        ) : null);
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

        return $this->success([
            'subscription' => $subscription->toPublicArray(),
            'usage' => $this->chat->usageState($user),
        ], null, 201);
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
