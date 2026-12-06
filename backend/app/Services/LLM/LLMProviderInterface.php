<?php

declare(strict_types=1);

namespace Emberlyn\Services\LLM;

/**
 * Provider-agnostic contract for the Emberlyn Intelligence Engine.
 *
 * The app talks only to this interface (via LLMProviderService). Swapping
 * providers — DeepSeek today; OpenAI, Anthropic, Gemini, Mistral or a local
 * server later — only requires a new implementation, no controller changes.
 */
interface LLMProviderInterface
{
    /** Stable provider identifier, e.g. "deepseek". */
    public function name(): string;

    /**
     * Send a chat completion request.
     *
     * @param array<int, array{role: string, content: string}> $messages
     * @param array{model?: string, max_tokens?: int, temperature?: float} $options
     * @return array{content: string, model: string, prompt_tokens: int, completion_tokens: int, total_tokens: int, latency_ms: int}
     * @throws \RuntimeException when the provider is unreachable or returns an error
     */
    public function chat(array $messages, array $options = []): array;

    /**
     * Model ids this provider exposes (used for the routing catalog).
     *
     * @return array<int, string>
     */
    public function models(): array;
}
