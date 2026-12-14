<?php

namespace App\Modules\Ai\Contracts;

use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Support\AiCompletion;

/**
 * AI text provider. Implementations must return a real provider response
 * or throw — fabricated answers are forbidden anywhere in app code.
 * Tests bind a fake implementation through the container.
 */
interface AIProviderInterface
{
    /** Stable provider key recorded on messages/usage logs, e.g. openai_compatible. */
    public function key(): string;

    /** True when credentials + model are present (never exposes the key). */
    public function isConfigured(): bool;

    public function model(): ?string;

    /**
     * Non-streaming completion.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{temperature?: float, max_tokens?: int}  $options
     *
     * @throws AiNotConfiguredException|AiProviderException
     */
    public function complete(array $messages, array $options = []): AiCompletion;

    /**
     * Streaming completion; $onDelta receives each text chunk as it
     * arrives and the assembled completion is returned at the end.
     *
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array{temperature?: float, max_tokens?: int}  $options
     * @param  callable(string): void  $onDelta
     *
     * @throws AiNotConfiguredException|AiProviderException
     */
    public function stream(array $messages, array $options, callable $onDelta): AiCompletion;
}
