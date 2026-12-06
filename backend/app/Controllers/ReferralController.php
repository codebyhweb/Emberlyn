<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Referral;
use Emberlyn\Services\ReferralService;

/**
 * Phase 10 — Referral growth loop.
 */
final class ReferralController
{
    /**
     * GET /referral/code — the user's shareable code.
     */
    public function code(Request $request): void
    {
        $this->requirePair($request->user);
        $code = ReferralService::ensureCode((int) $request->user['id']);
        Response::success([
            'code' => $code,
            'reward_days' => (int) config('monetization.referral.reward_days', 30),
        ]);
    }

    /**
     * POST /referral/apply — { code } (called after pairing on signup flow).
     */
    public function apply(Request $request): void
    {
        [$pair, ] = $this->requirePair($request->user);
        $code = trim((string) $request->input('code', ''));
        if ($code === '') {
            Response::error('Referral code is required.', 'VALIDATION_ERROR', 422);
        }
        $referrer = \Emberlyn\Models\User::findByReferralCode($code);
        if ($referrer === null) {
            Response::error('Referral code not found.', 'REFERRAL_INVALID', 404);
        }
        $referral = ReferralService::apply((int) $referrer['id'], (int) $request->user['id']);
        // The referred user is already paired here — reward immediately.
        ReferralService::checkAndReward((int) $request->user['id']);
        Response::success(['referral' => $referral], 'Referral applied.');
    }

    /**
     * GET /referral/status — pending/rewarded referrals + referral count.
     */
    public function status(Request $request): void
    {
        $this->requirePair($request->user);
        $userId = (int) $request->user['id'];
        Response::success([
            'code' => ReferralService::ensureCode($userId),
            'referrals' => Referral::listForReferrer($userId),
            'rewarded' => count(array_filter(Referral::listForReferrer($userId), static fn (array $r) => $r['status'] === 'rewarded')),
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
            Response::error('You must be paired.', 'NOT_PAIRED', 403);
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        return [$pair, $partnerId];
    }
}
