<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\JWT;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Pair;
use Emberlyn\Models\Session as SessionModel;
use Emberlyn\Models\Space;
use Emberlyn\Models\User;
use Emberlyn\Services\AnalyticsService;
use Emberlyn\Services\RateLimiter;
use Emberlyn\Services\ReferralService;
use Emberlyn\Services\Validator;

final class AuthController
{
    /**
     * POST /auth/register — create a normal account (used alongside spaces).
     */
    public function register(Request $request): void
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $email = strtolower(trim((string) $data['email']));
        if (User::findByEmail($email) !== null) {
            Response::error('An account with this email already exists.', 'EMAIL_TAKEN', 409);
        }

        $user = User::create([
            'name' => trim((string) $data['name']),
            'email' => $email,
            'password' => (string) $data['password'],
        ]);

        AnalyticsService::track('register', 'auth', (int) $user['id']);
        $issued = $this->issueToken($user, $request);

        Response::success([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => (int) config('jwt.ttl'),
            'user' => User::publicFields($user),
            'pair' => null,
            'partner' => null,
        ], 'Account created.', 201);
    }

    /**
     * POST /auth/create-space  (authenticated)  { space_name }
     *
     * A logged-in partner creates a new couple space and becomes its first
     * member. Returns the join code + the user's full space list.
     */
    public function createSpace(Request $request): void
    {
        $data = $request->all();
        $errors = Validator::validate($data, ['space_name' => 'required|string|min:2|max:120']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $currentUser = $request->user;
        $space = Space::create((int) $currentUser['id'], trim((string) $data['space_name']));

        AnalyticsService::track('space_created', 'auth', (int) $currentUser['id']);

        Response::success([
            'space' => $space,
            'space_code' => $space['code'],
            'spaces' => Space::forUser((int) $currentUser['id']),
        ], 'Your space is ready. Share your code to bring your partner in.', 201);
    }

    /**
     * POST /auth/join-space  (authenticated)  { invite_code }
     *
     * A logged-in partner joins a space with the code. The space accepts up
     * to 2 members; when the second joins, the couple pair is created.
     */
    public function joinSpace(Request $request): void
    {
        $data = $request->all();
        $errors = Validator::validate($data, ['invite_code' => 'required|string|min:6|max:20']);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $code = strtoupper(trim((string) $data['invite_code']));
        $space = Space::findByCode($code);
        if ($space === null) {
            Response::error('No space found with that code.', 'INVITE_CODE_INVALID', 404);
        }

        $currentUser = $request->user;
        if (Space::isMember((int) $space['id'], (int) $currentUser['id'])) {
            Response::error('You are already in that space.', 'ALREADY_MEMBER', 409);
        }
        if (Space::memberCount((int) $space['id']) >= 2) {
            Response::error('That space is already full.', 'SPACE_FULL', 409);
        }

        Space::addMember((int) $space['id'], (int) $currentUser['id']);

        // When the second member joins, create the couple pair and link it.
        $members = $this->spaceMembers((int) $space['id']);
        if (count($members) === 2) {
            Space::linkPair(
                (int) $space['id'],
                (int) $members[0],
                (int) $members[1]
            );
            $space = Space::findById((int) $space['id']);
            AnalyticsService::track('space_joined', 'growth', (int) $currentUser['id'], (int) $space['pair_id']);
            ReferralService::checkAndReward((int) $currentUser['id']);
        }

        Response::success([
            'space' => $space,
            'spaces' => Space::forUser((int) $currentUser['id']),
        ], 'Welcome — you two are connected.', 201);
    }

    /**
     * POST /auth/login
     */
    public function login(Request $request): void
    {
        $data = $request->all();
        $errors = Validator::validate($data, [
            'email' => 'required|email',
            'password' => 'required|string',
        ]);
        if ($errors !== []) {
            Response::error('Validation failed.', 'VALIDATION_ERROR', 422, $errors);
        }

        $email = strtolower(trim((string) $data['email']));
        $user = User::findByEmail($email);
        if ($user === null || !password_verify((string) $data['password'], $user['password_hash'])) {
            Response::error('Invalid email or password.', 'INVALID_CREDENTIALS', 401);
        }
        if ($user['status'] !== User::STATUS_ACTIVE) {
            Response::error('Account is not active.', 'ACCOUNT_INACTIVE', 403);
        }

        $issued = $this->issueToken($user, $request);

        AnalyticsService::track('login', 'auth', (int) $user['id']);

        Response::success([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => (int) config('jwt.ttl'),
            'user' => User::publicFields($user),
            'spaces' => Space::forUser((int) $user['id']),
        ]);
    }

    /**
     * POST /auth/logout
     */
    public function logout(Request $request): void
    {
        SessionModel::revokeByJti($request->session['jti']);
        Response::success(null, 'Logged out successfully.');
    }

    /**
     * GET /auth/me
     */
    public function me(Request $request): void
    {
        $user = $request->user;

        Response::success([
            'user' => User::publicFields($user),
            'spaces' => Space::forUser((int) $user['id']),
        ]);
    }

    /**
     * Member user ids of a space (for pairing when the second joins).
     *
     * @return array<int, int>
     */
    private function spaceMembers(int $spaceId): array
    {
        $stmt = \Emberlyn\Config\Database::connection()->prepare(
            'SELECT user_id FROM space_members WHERE space_id = :space_id ORDER BY id ASC'
        );
        $stmt->execute(['space_id' => $spaceId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Issue a JWT + persist a revocable session row for a user.
     */
    private function issueToken(array $user, Request $request): array
    {
        $token = JWT::encode(
            ['sub' => (int) $user['id']],
            (string) config('jwt.secret'),
            (int) config('jwt.ttl')
        );
        $payload = JWT::decode($token, (string) config('jwt.secret'));

        SessionModel::create([
            'user_id' => (int) $user['id'],
            'jti' => $payload['jti'],
            'token' => $token,
            'device_info' => $request->header('User-Agent'),
            'ip_address' => $request->ip(),
            'expires_at' => $payload['exp'],
        ]);

        return ['token' => $token];
    }

    /**
     * Resolve the partner of a user from their active pair (or null).
     */
    private function partnerFor(array $user, ?array $pair): ?array
    {
        if ($pair === null) {
            return null;
        }
        $partnerId = (int) $pair['user_a_id'] === (int) $user['id']
            ? (int) $pair['user_b_id']
            : (int) $pair['user_a_id'];
        $partnerUser = User::findById($partnerId);
        return $partnerUser === null ? null : User::publicFields($partnerUser);
    }
}
