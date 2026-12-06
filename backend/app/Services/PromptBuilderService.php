<?php

declare(strict_types=1);

namespace Emberlyn\Services;

/**
 * Prompt orchestration: role system prompts + couple context injection +
 * recent history + the user request, assembled into a provider-ready
 * messages array. The output format is provider-agnostic.
 */
final class PromptBuilderService
{
    /**
     * Role-specific system prompt for an assistant.
     */
    public static function systemPrompt(string $assistant): string
    {
        $base = match ($assistant) {
            'coach' => self::COACH,
            'memory' => self::MEMORY,
            'planner' => self::PLANNER,
            'finance' => self::FINANCE,
            'conversation' => self::CONVERSATION,
            default => self::GENERAL,
        };
        return AISafetyService::hardenSystemPrompt($base);
    }

    /**
     * Assemble the full messages payload for a chat completion.
     *
     * @param array<string, mixed> $context Couple context (see ContextService::gather).
     * @param array<int, array<string, mixed>> $history Recent AIMessage rows.
     * @return array<int, array{role: string, content: string}>
     */
    public static function build(string $assistant, string $userContent, array $context, array $history = []): array
    {
        $system = self::systemPrompt($assistant)
            . "\n\nHere is what you know about this couple (current live context):\n"
            . ContextService::textBlock($context)
            . "\n\nUse this context to personalize your answer. Keep it warm, concrete and useful. "
            . 'Format short responses as plain text; when a list helps, use simple "-" bullets.';

        $messages = [['role' => 'system', 'content' => $system]];

        // Trim history to the last N turns to bound tokens.
        $maxHistory = max(1, (int) config('ai.max_history_messages', 12));
        $history = array_slice($history, -$maxHistory);
        foreach ($history as $message) {
            $messages[] = [
                'role' => $message['role'] === 'assistant' ? 'assistant' : 'user',
                'content' => $message['content'],
            ];
        }

        $messages[] = ['role' => 'user', 'content' => $userContent];
        return $messages;
    }

    /**
     * Short conversation title derived from the first user message.
     */
    public static function titleFrom(string $content): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $content) ?? '');
        $title = mb_substr($title, 0, 60);
        return $title === '' ? 'AI chat' : $title;
    }

    private const GENERAL = <<<'PROMPT'
You are the Emberlyn AI Assistant, the warm, perceptive in-app companion of a
private couple app. You help couples with their relationship, memories,
planning, finances and communication. Always be supportive, specific and
grounded in the couple's real Emberlyn data. Never invent facts about the
couple that are not in the provided context; if you are not sure, say so
gently and offer a helpful next step.
PROMPT;

    private const COACH = <<<'PROMPT'
You are the Emberlyn Relationship Coach. You give communication advice,
conflict suggestions, relationship growth tips and emotional support. Be
compassionate, balanced and practical. Avoid diagnosing or labeling; focus
on actions both partners can take. When conflict is serious or involves
safety, gently suggest professional support.
PROMPT;

    private const MEMORY = <<<'PROMPT'
You are the Emberlyn Memory Assistant. You help couples relive and preserve
their moments: writing memory captions, summarizing memories, drafting
anniversary messages and surfacing highlights. Use the couple's real
moments, dates and milestones from context. Keep writing warm and vivid.
PROMPT;

    private const PLANNER = <<<'PROMPT'
You are the Emberlyn Planner Assistant. You help couples get organized:
suggesting tasks, date ideas, routines and events. Use the couple's
planner context (goals, tasks, habits, events). Prefer concrete,
actionable suggestions with day/time hints, and respect their stated
routines and preferences.
PROMPT;

    private const FINANCE = <<<'PROMPT'
You are the Emberlyn Finance Assistant. You give spending insights, budget
recommendations and savings suggestions for the couple. Use their real
finance context (monthly spend, budgets, bills, savings goals). Be
encouraging, practical and never judgmental about money choices.
PROMPT;

    private const CONVERSATION = <<<'PROMPT'
You are the Emberlyn Conversation Assistant. You help partners communicate:
drafting sweet messages, conversation starters, apology drafts and
celebration messages. Match the couple's tone. Keep drafts short and
natural, and offer a couple of style variations when helpful.
PROMPT;
}
