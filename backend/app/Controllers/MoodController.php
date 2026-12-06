<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\EventDispatcher;
use Emberlyn\Services\MoodCatalog;
use Emberlyn\Services\RelationshipScoreService;
use Emberlyn\Services\StreakService;
use Emberlyn\Services\Validator;

/**
 * Phase 4 — Mood tracking. Moods are personal but visible to the partner
 * (private notes are hidden from them).
 */
final class MoodController
{
    /**
     * POST /mood/checkin  { mood_type, intensity, note?, is_private? }
     */
    public function checkin(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'mood_type' => 'required|string|max:20',
            'intensity' => 'integer',
            'note' => 'string|max:1000',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $moodType = (string) $data['mood_type'];
        if (!MoodCatalog::isValid($moodType)) {
            Response::error('Invalid mood type.', 'INVALID_MOOD', 422);
        }
        $intensity = max(1, min((int) ($data['intensity'] ?? 3), 5));
        $note = isset($data['note']) && trim((string) $data['note']) !== '' ? trim((string) $data['note']) : null;
        $isPrivate = !empty($data['is_private']);

        $mood = Mood::upsert((int) $request->user['id'], $moodType, $intensity, $note, $isPrivate, date('Y-m-d'));

        // Daily streaks + pulse react immediately to the check-in.
        StreakService::refresh((int) $pair['id']);
        $today = RelationshipScoreService::today((int) $pair['id']);

        EventDispatcher::dispatch('mood_updated', (int) $request->user['id'], (int) $pair['id'], [
            'mood' => $moodType,
            'actor_id' => (int) $request->user['id'],
        ]);
        AnalyticsService::track('mood_logged', 'feature', (int) $request->user['id'], (int) $pair['id'], ['mood' => $moodType]);

        Response::success([
            'mood' => Mood::hydrate($mood),
            'score' => $today['score'],
            'streaks' => $today['streaks'],
        ], 'Mood saved.', 201);
    }

    /**
     * GET /mood/today
     */
    public function today(Request $request): void
    {
        [, $partnerId] = $this->requirePair($request->user);
        $date = date('Y-m-d');
        $myMood = Mood::findForUserOn((int) $request->user['id'], $date);
        $partnerMood = Mood::findForUserOn($partnerId, $date);

        Response::success([
            'mood' => $myMood !== null ? Mood::hydrate($myMood) : null,
            'partner_mood' => $partnerMood !== null ? Mood::hydrate($partnerMood, true) : null,
            'catalog' => MoodCatalog::all(),
        ]);
    }

    /**
     * GET /mood/history?days=&include_partner=
     */
    public function history(Request $request): void
    {
        [, $partnerId] = $this->requirePair($request->user);
        $days = max(7, min((int) $request->input('days', 30), 90));
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $to = date('Y-m-d');
        $includePartner = (bool) $request->input('include_partner', true);

        $myMoods = Mood::historyForUsers([(int) $request->user['id']], $from, $to);
        $partnerMoods = $includePartner
            ? Mood::historyForUsers([$partnerId], $from, $to)
            : [];

        Response::success([
            'moods' => $myMoods,
            'partner_moods' => $partnerMoods,
            'catalog' => MoodCatalog::all(),
            'from' => $from,
            'to' => $to,
        ]);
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
            Response::error('You must be paired to use wellness features.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
