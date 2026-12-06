<?php

declare(strict_types=1);

namespace Emberlyn\Services\LLM;

/**
 * Factory that resolves the configured LLM provider.
 *
 * Only DeepSeek ships today. Registering a new provider is a one-line change:
 *   'openai'   => new OpenAiProvider(),
 *   'anthropic'=> new AnthropicProvider(),
 *   'gemini'   => new GeminiProvider(),
 *   'local'    => new LocalProvider(),
 * Controllers and the model router never know which provider is active.
 */
final class LLMProviderService
{
    public static function provider(): LLMProviderInterface
    {
        return match ((string) config('ai.provider', 'deepseek')) {
            default => new DeepSeekProvider(),
        };
    }
}
