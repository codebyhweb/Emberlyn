<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Checkin;
use Emberlyn\Models\Mood;
use Emberlyn\Models\Pair;
use Emberlyn\Services\RelationshipScoreService;
use Emberlyn\Services\Validator;

/**
 * Phase 4 — Daily emotional check-ins (optional answers + connection score).
 */
final class CheckinController
{
    /**
     * POST /checkins/create  { connection_score?, gratitude_note?, support_request?, is_private? }
     */
    public function create(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $data = $request->all();
        $errors = Validator::validate($data, [
            'connection_score' => 'integer',
            'gratitude_note' => 'string|max:1000',
            'support_request' => 'string|max:1000',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $date = date('Y-m-d');
        $mood = Mood::findForUserOn((int) $request->user['id'], $date);

        $connection = null;
        if (isset($data['connection_score']) && $data['connection_score'] !== '' && $data['connection_score'] !== null) {
            $connection = max(1, min((int) $data['connection_score'], 10));
        }
        $gratitude = isset($data['gratitude_note']) && trim((string) $data['gratitude_note']) !== ''
            ? trim((string) $data['gratitude_note'])
            : null;
        $support = isset($data['support_request']) && trim((string) $data['support_request']) !== ''
            ? trim((string) $data['support_request'])
            : null;
        $isPrivate = !empty($data['is_private']);

        $checkin = Checkin::upsert(
            (int) $request->user['id'],
            $mood !== null ? (int) $mood['id'] : null,
            $connection,
            $gratitude,
            $support,
            $isPrivate,
            $date
        );

        // Connection score feeds the daily pulse.
        RelationshipScoreService::today((int) $pair['id']);

        Response::success(['checkin' => Checkin::hydrate($checkin)], 'Check-in saved.', 201);
    }

    /**
     * GET /checkins/history?days=
     */
    public function history(Request $request): void
    {
        $this->requirePair($request->user);
        $days = max(7, min((int) $request->input('days', 30), 90));
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $to = date('Y-m-d');

        $checkins = Checkin::historyForUsers([(int) $request->user['id']], $from, $to);
        Response::success(['checkins' => $checkins, 'from' => $from, 'to' => $to]);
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
