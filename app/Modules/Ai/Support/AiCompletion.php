<?php

namespace App\Modules\Ai\Support;

/** One completed provider response (streamed responses are assembled). */
final class AiCompletion
{
    public function __construct(
        public readonly string $content,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?int $totalTokens = null,
        public readonly bool $tokensEstimated = false,
        public readonly ?string $provider = null,
        public readonly ?string $model = null,
    ) {}
}
