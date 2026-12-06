<?php

declare(strict_types=1);

namespace Emberlyn\Services\LLM;

/**
 * DeepSeek provider — OpenAI-compatible /chat/completions API.
 *
 * Supports deepseek-chat (general) and deepseek-reasoner (reasoning).
 * Reasoning responses may come back with reasoning_content populated;
 * we prefer content and fall back to reasoning_content if it is empty.
 */
final class DeepSeekProvider implements LLMProviderInterface
{
    public function name(): string
    {
        return 'deepseek';
    }

    public function models(): array
    {
        return ['deepseek-chat', 'deepseek-reasoner'];
    }

    /**
     * @inheritDoc
     */
    public function chat(array $messages, array $options = []): array
    {
        $apiKey = (string) config('ai.api_key', '');
        if ($apiKey === '') {
            throw new \RuntimeException('The AI assistant is not configured yet. Add a DeepSeek API key to continue.');
        }

        $model = (string) ($options['model'] ?? (string) config('ai.models.fast', 'deepseek-chat'));
        $payload = [
            'model' => $model,
            'messages' => array_values($messages),
            'temperature' => (float) ($options['temperature'] ?? (float) config('ai.temperature', 0.7)),
            'max_tokens' => (int) ($options['max_tokens'] ?? (int) config('ai.max_tokens', 1024)),
            'stream' => false,
        ];

        $baseUrl = rtrim((string) config('ai.base_url', 'https://api.deepseek.com'), '/');
        $url = $baseUrl . '/chat/completions';

        $start = hrtime(true);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_TIMEOUT => (int) config('ai.timeout', 45),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $latencyMs = (int) round((hrtime(true) - $start) / 1_000_000);

        if ($errno !== 0) {
            throw new \RuntimeException('AI service is unreachable. Please try again shortly.');
        }
        if ($status >= 400 || $body === false || $body === '') {
            throw new \RuntimeException($this->extractError($body, $status, $error));
        }

        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            throw new \RuntimeException('AI service returned an invalid response.');
        }

        $choice = $decoded['choices'][0] ?? null;
        if (!is_array($choice)) {
            throw new \RuntimeException('AI service returned no completion.');
        }

        $content = (string) ($choice['message']['content'] ?? '');
        if (trim($content) === '') {
            $content = (string) ($choice['message']['reasoning_content'] ?? '');
        }
        if (trim($content) === '') {
            $content = $choice['text'] ?? '';
        }

        $usage = is_array($decoded['usage'] ?? null) ? $decoded['usage'] : [];
        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        return [
            'content' => trim($content),
            'model' => (string) ($decoded['model'] ?? $model),
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'latency_ms' => $latencyMs,
        ];
    }

    private function extractError(string|false $body, int $status, string $curlError): string
    {
        if ($body !== false && $body !== '') {
            $decoded = json_decode($body, true);
            if (is_array($decoded)) {
                $message = $decoded['error']['message'] ?? ($decoded['message'] ?? null);
                if (is_string($message) && $message !== '') {
                    return $message;
                }
            }
        }
        return 'AI service error (HTTP ' . $status . '). ' . $curlError;
    }
}
