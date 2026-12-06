<?php

declare(strict_types=1);

namespace Emberlyn\Services;

use Emberlyn\Core\Response;
use Emberlyn\Models\CoupleStat;
use Emberlyn\Models\Referral;
use Emberlyn\Models\Subscription;
use Emberlyn\Models\User;

/**
 * Phase 10 — Referral growth loop.
 *
 * Each user gets a unique code. Referrals are tracked per referred user
 * (one attribution only) with fraud guards: no self-referral, no duplicate
 * attribution, and a cap on pending rewards per referrer. Rewards are
 * granted as premium days once the referred user activates a pair.
 */
final class ReferralService
{
    /**
     * Ensure the user has a referral code (create on demand).
     */
    public static function ensureCode(int $userId): string
    {
        $existing = User::referralCode($userId);
        if ($existing !== null) {
            return $existing;
        }
        $length = (int) config('monetization.referral.code_length', 8);
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = '';
            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            if (User::findByReferralCode($code) === null) {
                User::setReferralCode($userId, $code);
                return $code;
            }
        }
        abort(500, 'Could not generate a referral code.', 'REFERRAL_ERROR');
    }

    /**
     * Attribute a referral when a new user applies a code during signup.
     */
    public static function apply(int $referrerUserId, int $referredUserId): array
    {
        // Fraud guards.
        if ($referrerUserId === $referredUserId) {
            Response::error('You cannot refer yourself.', 'REFERRAL_INVALID', 422);
        }
        if (Referral::findByReferredUser($referredUserId) !== null) {
            Response::error('This account already has a referral.', 'REFERRAL_DUPLICATE', 422);
        }
        $pending = Referral::countPendingForReferrer($referrerUserId);
        if ($pending >= (int) config('monetization.referral.max_pending_per_referrer', 50)) {
            Response::error('Referral reward limit reached.', 'REFERRAL_LIMIT', 422);
        }
        if (User::findById($referrerUserId) === null) {
            Response::error('Referral code not found.', 'REFERRAL_INVALID', 422);
        }

        $rewardDays = (int) config('monetization.referral.reward_days', 30);
        $referral = Referral::create($referrerUserId, $referredUserId, 'premium_days', $rewardDays);
        // XP + premium rewards are granted in checkAndReward() once the
        // referred user activates their pair.
        return $referral;
    }

    /**
     * Reward pending referrals once the referred user has an active pair.
     * Called after pairing is accepted.
     */
    public static function checkAndReward(int $referredUserId): void
    {
        $referral = Referral::findByReferredUser($referredUserId);
        if ($referral === null || $referral['status'] !== Referral::STATUS_PENDING) {
            return;
        }
        // Referred user must be paired (activation proof).
        $pair = \Emberlyn\Models\Pair::activeForUser($referredUserId);
        if ($pair === null) {
            return;
        }
        $referrerId = (int) $referral['referrer_user_id'];
        $referrerPair = \Emberlyn\Models\Pair::activeForUser($referrerId);
        if ($referrerPair === null) {
            Referral::markRejected((int) $referral['id']);
            return;
        }

        // Grant premium days to the referrer's couple.
        $days = (int) $referral['reward_days'];
        $subscription = Subscription::activeForCouple((int) $referrerPair['id']);
        if ($subscription !== null) {
            $newExpiry = date('Y-m-d', strtotime((string) $subscription['expires_at'] . ' +' . $days . ' days'));
            Subscription::extendExpiry((int) $subscription['id'], $newExpiry);
        } else {
            // Grant a short premium trial subscription.
            $plan = \Emberlyn\Models\SubscriptionPlan::findByCode('premium');
            if ($plan !== null) {
                $started = date('Y-m-d');
                $expires = date('Y-m-d', strtotime('+' . $days . ' days'));
                Subscription::create((int) $referrerPair['id'], (int) $plan['id'], Subscription::STATUS_ACTIVE, $started, $expires);
            }
        }

        // Couple XP bonus for the referral.
        CoupleStat::addXp((int) $referrerPair['id'], (int) config('monetization.xp.referral', 100));
        Referral::markRewarded((int) $referral['id']);
    }
}
