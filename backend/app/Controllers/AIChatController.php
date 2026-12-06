<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AIConversation;
use Emberlyn\Models\AIMessage;
use Emberlyn\Models\Pair;
use Emberlyn\Models\User;
use Emberlyn\Services\AISafetyService;
use Emberlyn\Services\AIUsageService;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\ContextService;
use Emberlyn\Services\FeatureGate;
use Emberlyn\Services\GamificationService;
use Emberlyn\Services\LLM\LLMProviderService;
use Emberlyn\Services\ModelRouterService;
use Emberlyn\Services\PromptBuilderService;
use Emberlyn\Services\Validator;

/**
 * Phase 7 — AI chat platform.
 *  POST /ai/chat
 *  GET  /ai/conversations
 *  GET  /ai/conversation/{id}
 *  DELETE /ai/conversation/{id}
 */
final class AIChatController
{
    /**
     * POST /ai/chat
     *
     * Body: { message, assistant?, conversation_id? }
     */
    public function chat(Request $request): void
    {
        [$pair, $partnerId] = $this->requirePair($request->user);
        $pairId = (int) $pair['id'];

        FeatureGate::requirePremium($pairId, 'ai');

        $errors = Validator::validate(
            $request->all(),
            ['message' => 'required|string|max:4000']
        );
        if ($errors !== []) {
            Response::error('Please provide a valid message.', 'VALIDATION_ERROR', 422, $errors);
        }

        $rawMessage = (string) $request->input('message', '');
        $message = AISafetyService::sanitize($rawMessage, 4000);
        if ($message === '') {
            Response::error('Message cannot be empty.', 'VALIDATION_ERROR', 422);
        }
        if (AISafetyService::isSuspicious($message)) {
            Response::error('That message looks like it is trying to override the assistant. Please rephrase.', 'AI_UNSAFE', 400);
        }

        $assistant = (string) $request->input('assistant', 'general');
        $assistants = (array) config('ai.assistants', []);
        if (!array_key_exists($assistant, $assistants)) {
            $assistant = 'general';
        }

        if (!(bool) config('ai.enabled', false)) {
            Response::error('The AI assistant is not enabled right now.', 'AI_DISABLED', 503);
        }
        AIUsageService::enforceRateLimit($pairId);

        // Resolve or create the conversation thread.
        $conversationId = (int) $request->input('conversation_id', 0);
        if ($conversationId > 0 && AIConversation::belongsToPair($conversationId, $pairId)) {
            $conversation = AIConversation::findById($conversationId);
        } else {
            $conversation = AIConversation::create($pairId, PromptBuilderService::titleFrom($message), $assistant);
            $conversationId = (int) $conversation['id'];
        }

        $userA = $request->user;
        $userB = User::findById($partnerId) ?? [];
        $context = ContextService::gather($pairId, $userA, $userB);

        // Route the model: assistant-driven, escalate long/analytical asks.
        $model = ModelRouterService::forMessage($message, $assistant);
        if ($assistant === 'general' && ModelRouterService::shouldEscalate($message)) {
            $model = ModelRouterService::forTask('quick_chat');
            // Keep general chat cheap; only escalate to reasoning for coach-like asks.
            if (preg_match('/\b(advice|why|explain|conflict|argue|therap|how should|help me)\b/i', $message)) {
                $model = ModelRouterService::forTask('coach');
            }
        }

        $history = AIMessage::recentForConversation($conversationId, (int) config('ai.max_history_messages', 12));
        $messages = PromptBuilderService::build($assistant, $message, $context, $history);

        // Persist the user turn before calling out.
        AIMessage::create([
            'conversation_id' => $conversationId,
            'role' => AIMessage::ROLE_USER,
            'content' => $message,
            'token_count' => AIUsageService::estimateTokens($message),
        ]);

        try {
            $provider = LLMProviderService::provider();
            $result = $provider->chat($messages, [
                'model' => $model,
                'max_tokens' => (int) config('ai.max_tokens', 1024),
                'temperature' => (float) config('ai.temperature', 0.7),
            ]);
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 'AI_UNAVAILABLE', 502);
        }

        $reply = AISafetyService::redact($result['content']);
        if ($reply === '') {
            Response::error('The AI returned an empty response. Please try again.', 'AI_EMPTY', 502);
        }

        AIMessage::create([
            'conversation_id' => $conversationId,
            'role' => AIMessage::ROLE_ASSISTANT,
            'content' => $reply,
            'token_count' => $result['total_tokens'],
            'model_used' => $result['model'],
            'latency_ms' => $result['latency_ms'],
        ]);

        AIConversation::updateModel($conversationId, $result['model']);
        AIConversation::touch($conversationId);
        AIUsageService::record($pairId, $result['model'], 'chat', $result['total_tokens'], $result['latency_ms']);
        GamificationService::aiInteraction($pairId);
        AnalyticsService::track('ai_used', 'feature', (int) $request->user['id'], $pairId, ['model' => $result['model']]);

        Response::success([
            'reply' => $reply,
            'model_used' => $result['model'],
            'conversation_id' => $conversationId,
            'conversation' => AIConversation::hydrate(AIConversation::findById($conversationId)),
        ]);
    }

    /**
     * GET /ai/conversations
     */
    public function conversations(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $limit = (int) $request->input('limit', 50);
        Response::success(['conversations' => AIConversation::listForPair((int) $pair['id'], $limit)]);
    }

    /**
     * GET /ai/conversation/{id}
     */
    public function conversation(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $conversation = AIConversation::findById($id);
        if ($conversation === null || (int) $conversation['pair_id'] !== (int) $pair['id']) {
            Response::error('Conversation not found.', 'NOT_FOUND', 404);
        }
        $limit = (int) $request->input('limit', 100);
        $offset = (int) $request->input('offset', 0);
        Response::success([
            'conversation' => AIConversation::hydrate($conversation),
            'messages' => AIMessage::listForConversation($id, $limit, $offset),
        ]);
    }

    /**
     * DELETE /ai/conversation/{id}
     */
    public function deleteConversation(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        if (!AIConversation::belongsToPair($id, (int) $pair['id'])) {
            Response::error('Conversation not found.', 'NOT_FOUND', 404);
        }
        AIConversation::delete($id);
        Response::success(null, 'Conversation deleted.');
    }

    /**
     * @return array{0: array<string, mixed>, 1: int}
     */
    private function requirePair(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        $pair = Pair::activeForUser((int) $user['id']);
        if ($pair === null) {
            Response::error('You must be paired to use the AI assistant.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
