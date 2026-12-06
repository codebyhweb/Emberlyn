<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Config\Database;
use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\AdminLog;
use Emberlyn\Models\Pair;
use Emberlyn\Models\User;
use Emberlyn\Services\AnalyticsService;

/**
 * Phase 10 — Admin dashboard (web panel API). All actions require role=admin.
 */
final class AdminController
{
    /**
     * GET /admin/dashboard — DAU/WAU/MAU/revenue/retention + growth series.
     */
    public function dashboard(Request $request): void
    {
        $this->requireAdmin($request->user);
        $date = date('Y-m-d');
        $headline = AnalyticsService::headline($date);
        $series = AnalyticsService::series(['dau', 'registrations', 'revenue', 'active_couples'], 30);
        AdminLog::record((int) $request->user['id'], 'admin.dashboard.view');
        Response::success([
            'date' => $date,
            'headline' => $headline,
            'series' => $series,
        ]);
    }

    /**
     * GET /admin/users?search=&limit=
     */
    public function users(Request $request): void
    {
        $this->requireAdmin($request->user);
        $search = (string) $request->input('search', '');
        $limit = max(1, min((int) $request->input('limit', 50), 200));
        $where = ['1=1'];
        $bind = [];
        if ($search !== '') {
            $where[] = '(name LIKE :q OR email LIKE :q2)';
            $bind['q'] = '%' . $search . '%';
            $bind['q2'] = '%' . $search . '%';
        }
        $stmt = Database::connection()->prepare(
            'SELECT id, name, email, status, role, created_at FROM users WHERE ' . implode(' AND ', $where) . ' ORDER BY id DESC LIMIT :limit'
        );
        foreach ($bind as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue('limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        Response::success(['users' => $stmt->fetchAll()]);
    }

    /**
     * POST /admin/users/{id}/suspend — { status: active|banned }
     */
    public function suspendUser(Request $request): void
    {
        $admin = $this->requireAdmin($request->user);
        $id = (int) ($request->params['id'] ?? 0);
        $user = User::findById($id);
        if ($user === null) {
            Response::error('User not found.', 'NOT_FOUND', 404);
        }
        $status = (string) $request->input('status', 'banned');
        User::setStatus($id, $status);
        AdminLog::record((int) $admin['id'], 'admin.user.' . $status, ['user_id' => $id]);
        Response::success(null, 'User ' . $status . '.');
    }

    /**
     * GET /admin/usage — AI + vault + finance monitoring totals.
     */
    public function usage(Request $request): void
    {
        $this->requireAdmin($request->user);
        $db = Database::connection();
        $since = date('Y-m-d H:i:s', strtotime('-7 days'));
        $count = static function (string $sql, array $bind) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute($bind);
            return (int) $stmt->fetchColumn();
        };
        Response::success([
            'period_days' => 7,
            'ai_requests' => $count('SELECT COUNT(*) FROM ai_usage WHERE created_at >= :s', ['s' => $since]),
            'ai_tokens' => $count('SELECT COALESCE(SUM(tokens_used),0) FROM ai_usage WHERE created_at >= :s', ['s' => $since]),
            'vault_items' => $count('SELECT COUNT(*) FROM vault_items WHERE created_at >= :s', ['s' => $since]),
            'vault_downloads' => $count('SELECT COUNT(*) FROM vault_access_logs WHERE action = "download" AND created_at >= :s', ['s' => $since]),
            'payments' => $count('SELECT COUNT(*) FROM payments WHERE status = "completed" AND created_at >= :s', ['s' => $since]),
            'active_subscriptions' => $count('SELECT COUNT(*) FROM subscriptions WHERE status = "active" AND expires_at >= CURDATE()', []),
        ]);
    }

    /**
     * GET /admin/logs
     */
    public function logs(Request $request): void
    {
        $this->requireAdmin($request->user);
        Response::success(['logs' => AdminLog::list((int) $request->input('limit', 100))]);
    }

    private function requireAdmin(?array $user): array
    {
        if ($user === null) {
            Response::error('Authentication required.', 'AUTH_REQUIRED', 401);
        }
        if (!User::isAdmin((int) $user['id'])) {
            Response::error('Admin access required.', 'ADMIN_REQUIRED', 403);
        }
        return $user;
    }
}
