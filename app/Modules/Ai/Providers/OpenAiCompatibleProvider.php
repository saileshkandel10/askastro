<?php

namespace App\Modules\Ai\Providers;

use App\Modules\Ai\Contracts\AIProviderInterface;
use App\Modules\Ai\Exceptions\AiNotConfiguredException;
use App\Modules\Ai\Exceptions\AiProviderException;
use App\Modules\Ai\Services\AiSettings;
use App\Modules\Ai\Support\AiCompletion;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * OpenAI-compatible chat completions adapter (OpenAI, OpenRouter, and any
 * provider exposing POST {base_url}/chat/completions). Base URL, model and
 * the encrypted API key come from admin settings and stay server-side.
 * Failures throw AiProviderException with a stable code — an answer is
 * never fabricated when the provider is missing or failing.
 */
class OpenAiCompatibleProvider implements AIProviderInterface
{
    public function __construct(private readonly AiSettings $settings) {}

    public function key(): string
    {
        return $this->settings->provider();
    }

    public function isConfigured(): bool
    {
        return $this->settings->isConfigured();
    }

    public function model(): ?string
    {
        return $this->settings->model() !== '' ? $this->settings->model() : null;
    }

    public function complete(array $messages, array $options = []): AiCompletion
    {
        $this->assertConfigured();

        try {
            $response = Http::withToken($this->settings->apiKey())
                ->acceptJson()
                ->timeout(60)
                ->connectTimeout(10)
                ->post($this->endpoint(), $this->payload($messages, $options, false));
        } catch (ConnectionException) {
            throw new AiProviderException('provider_timeout', 'The AI provider did not respond in time.');
        }

        if (! $response->successful()) {
            throw $this->mapError($response->status());
        }

        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new AiProviderException('provider_empty_response', 'The AI provider returned an empty response.');
        }

        return $this->completion($content, $messages, $response->json('usage'), $response->json('model'));
    }

    public function stream(array $messages, array $options, callable $onDelta): AiCompletion
    {
        $this->assertConfigured();

        try {
            $response = Http::withToken($this->settings->apiKey())
                ->acceptJson()
                ->timeout(120)
                ->connectTimeout(10)
                ->withOptions(['stream' => true])
                ->send('POST', $this->endpoint(), [
                    'json' => $this->payload($messages, $options, true),
                ]);
        } catch (ConnectionException) {
            throw new AiProviderException('provider_timeout', 'The AI provider did not respond in time.');
        }

        if (! $response->successful()) {
            throw $this->mapError($response->status());
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $content = '';
        $usage = null;
        $model = null;

        while (! $body->eof()) {
            $chunk = $body->read(8192);
            if ($chunk === '') {
                continue;
            }
            $buffer .= $chunk;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                [$delta, $lineUsage, $lineModel] = $this->parseStreamLine($line);
                if ($delta !== '') {
                    $content .= $delta;
                    $onDelta($delta);
                }
                $usage = $lineUsage ?? $usage;
                $model = $lineModel ?? $model;
            }
        }
        // Final line without a trailing newline.
        [$delta, $lineUsage, $lineModel] = $this->parseStreamLine(trim($buffer));
        if ($delta !== '') {
            $content .= $delta;
            $onDelta($delta);
        }
        $usage = $lineUsage ?? $usage;
        $model = $lineModel ?? $model;

        if (trim($content) === '') {
            throw new AiProviderException('provider_empty_response', 'The AI provider returned an empty response.');
        }

        return $this->completion($content, $messages, $usage, $model);
    }

    /**
     * Parse one SSE line from a chat-completions stream.
     *
     * @return array{string, ?array, ?string} [delta, usage, model]
     */
    private function parseStreamLine(string $line): array
    {
        if ($line === '' || ! str_starts_with($line, 'data:')) {
            return ['', null, null];
        }
        $data = trim(substr($line, 5));
        if ($data === '[DONE]') {
            return ['', null, null];
        }
        $json = json_decode($data, true);
        if (! is_array($json)) {
            return ['', null, null];
        }
        if (isset($json['error'])) {
            $message = is_array($json['error']) ? (string) ($json['error']['message'] ?? '') : '';

            throw new AiProviderException('provider_error', $message !== '' ? $message : 'The AI provider returned an error.');
        }

        $delta = $json['choices'][0]['delta']['content'] ?? '';
        $usage = isset($json['usage']) && is_array($json['usage']) ? $json['usage'] : null;
        $model = isset($json['model']) && is_string($json['model']) ? $json['model'] : null;

        return [is_string($delta) ? $delta : '', $usage, $model];
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new AiNotConfiguredException('unconfigured');
        }
    }

    private function endpoint(): string
    {
        $base = $this->settings->baseUrl();

        return str_ends_with($base, '/chat/completions') ? $base : $base.'/chat/completions';
    }

    /** @param list<array{role: string, content: string}> $messages */
    private function payload(array $messages, array $options, bool $stream): array
    {
        $payload = [
            'model' => $this->settings->model(),
            'messages' => array_values($messages),
            'temperature' => $options['temperature'] ?? $this->settings->temperature(),
            'max_tokens' => $options['max_tokens'] ?? $this->settings->maxTokens(),
            'stream' => $stream,
        ];
        if ($stream) {
            // Ask for token usage in the final stream chunk (OpenAI /
            // OpenRouter). If a provider omits it we estimate and label.
            $payload['stream_options'] = ['include_usage' => true];
        }

        return $payload;
    }

    /** @param list<array{role: string, content: string}> $messages */
    private function completion(string $content, array $messages, mixed $usage, mixed $model): AiCompletion
    {
        $prompt = is_array($usage) && isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null;
        $completionTokens = is_array($usage) && isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null;
        $total = is_array($usage) && isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null;
        $estimated = false;

        if ($total === null) {
            // Rough ~4 chars/token estimate, always labelled as estimated.
            $prompt ??= (int) ceil(array_sum(array_map(
                fn (array $m) => mb_strlen($m['content']),
                $messages,
            )) / 4);
            $completionTokens ??= (int) ceil(mb_strlen($content) / 4);
            $total = $prompt + $completionTokens;
            $estimated = true;
        }

        return new AiCompletion(
            content: $content,
            promptTokens: $prompt,
            completionTokens: $completionTokens,
            totalTokens: $total,
            tokensEstimated: $estimated,
            provider: $this->key(),
            model: is_string($model) && $model !== '' ? $model : $this->model(),
        );
    }

    private function mapError(int $status): AiProviderException
    {
        return match (true) {
            $status === 401 || $status === 403 => new AiProviderException(
                'provider_auth_error', 'The AI provider rejected the configured credentials.'),
            $status === 429 => new AiProviderException(
                'provider_rate_limited', 'The AI provider is rate limiting requests. Please try again shortly.'),
            $status === 400 || $status === 404 || $status === 422 => new AiProviderException(
                'provider_invalid_request', 'The AI provider rejected the request (check the configured model and base URL).'),
            default => new AiProviderException(
                'provider_unavailable', 'The AI provider is currently unavailable.'),
        };
    }
}
