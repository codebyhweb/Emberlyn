<?php

declare(strict_types=1);

use Emberlyn\Controllers\AIChatController;
use Emberlyn\Controllers\AIController;
use Emberlyn\Controllers\AIOpsController;
use Emberlyn\Controllers\AdminController;
use Emberlyn\Controllers\AdminAuthController;
use Emberlyn\Controllers\AdminPermissionController;
use Emberlyn\Controllers\AdminRoleController;
use Emberlyn\Controllers\AdminSecurityController;
use Emberlyn\Controllers\AdminSessionController;
use Emberlyn\Controllers\AdminNotesController;
use Emberlyn\Controllers\AnalyticsController;
use Emberlyn\Controllers\DashboardController;
use Emberlyn\Controllers\AIInsightsController;
use Emberlyn\Controllers\AIMemoryController;
use Emberlyn\Controllers\AIRoutingController;
use Emberlyn\Controllers\AuthController;
use Emberlyn\Controllers\BillingController;
use Emberlyn\Controllers\BucketListController;
use Emberlyn\Controllers\BillController;
use Emberlyn\Controllers\BudgetController;
use Emberlyn\Controllers\CalendarController;
use Emberlyn\Controllers\CaseController;
use Emberlyn\Controllers\ChatController;
use Emberlyn\Controllers\CheckinController;
use Emberlyn\Controllers\CollectionsController;
use Emberlyn\Controllers\EngagementController;
use Emberlyn\Controllers\EventController;
use Emberlyn\Controllers\FeatureFlagController;
use Emberlyn\Controllers\CoupleManagementController;
use Emberlyn\Controllers\GrowthController;
use Emberlyn\Controllers\ExpenseController;
use Emberlyn\Controllers\FinanceAnalyticsController;
use Emberlyn\Controllers\FinanceReportController;
use Emberlyn\Controllers\GoalController;
use Emberlyn\Controllers\HabitController;
use Emberlyn\Controllers\IncidentController;
use Emberlyn\Controllers\InsightsController;
use Emberlyn\Controllers\InvoiceController;
use Emberlyn\Controllers\ModerationController;
use Emberlyn\Controllers\MonitoringController;
use Emberlyn\Controllers\MoodController;
use Emberlyn\Controllers\MomentsController;
use Emberlyn\Controllers\EntitlementController;
use Emberlyn\Controllers\NotificationController;
use Emberlyn\Controllers\PaymentController;
use Emberlyn\Controllers\PlannerController;
use Emberlyn\Controllers\QueueController;
use Emberlyn\Controllers\ReferralController;
use Emberlyn\Controllers\RelationshipScoreController;
use Emberlyn\Controllers\ReportController;
use Emberlyn\Controllers\RefundController;
use Emberlyn\Controllers\ReportingController;
use Emberlyn\Controllers\SavingsController;
use Emberlyn\Controllers\SpaceController;
use Emberlyn\Controllers\SchedulerController;
use Emberlyn\Controllers\SubscriptionController;
use Emberlyn\Controllers\SupportTicketController;
use Emberlyn\Controllers\SystemMetricsController;
use Emberlyn\Controllers\RevenueController;
use Emberlyn\Controllers\RetentionController;
use Emberlyn\Controllers\TaskController;
use Emberlyn\Controllers\VaultController;
use Emberlyn\Controllers\VaultDownloadController;
use Emberlyn\Controllers\LogsController;
use Emberlyn\Controllers\VaultFolderController;
use Emberlyn\Controllers\VaultSecurityController;
use Emberlyn\Controllers\UserManagementController;
use Emberlyn\Controllers\VaultUploadController;
use Emberlyn\Core\Request;
use Emberlyn\Core\Router;
use Emberlyn\Middleware\AdminAuthMiddleware;
use Emberlyn\Middleware\AuthMiddleware;
use Emberlyn\Services\RateLimiter;

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/helpers.php';

loadEnv(BASE_PATH . '/.env');
date_default_timezone_set((string) config('app.timezone', 'UTC'));

header('Access-Control-Allow-Origin: ' . (string) config('app.cors_origin', '*'));
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Max-Age: 86400');

// Preflight requests for CORS.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$request = new Request();

// Coarse global rate limit per IP before routing.
RateLimiter::check(
    'global',
    $request->ip(),
    (int) config('security.rate_limit.window_seconds'),
    (int) config('security.rate_limit.max_requests')
);

$router = new Router();

$router->post('/auth/register', [AuthController::class, 'register'], [RateLimiter::class]);
$router->post('/auth/login', [AuthController::class, 'login'], [RateLimiter::class]);
$router->post('/auth/logout', [AuthController::class, 'logout'], [AuthMiddleware::class]);
$router->get('/auth/me', [AuthController::class, 'me'], [AuthMiddleware::class]);
$router->post('/auth/create-space', [AuthController::class, 'createSpace'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/auth/join-space', [AuthController::class, 'joinSpace'], [AuthMiddleware::class, RateLimiter::class]);

// Space settings (creator configures the space).
$router->get('/space/settings', [SpaceController::class, 'settings'], [AuthMiddleware::class]);
$router->put('/space/settings', [SpaceController::class, 'updateSettings'], [AuthMiddleware::class, RateLimiter::class]);

// --- Phase 2: Chat ---
$router->get('/chat/messages', [ChatController::class, 'messages'], [AuthMiddleware::class]);
$router->get('/chat/sync', [ChatController::class, 'sync'], [AuthMiddleware::class]);
$router->post('/chat/send', [ChatController::class, 'send'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/chat/mark-read', [ChatController::class, 'markRead'], [AuthMiddleware::class]);
$router->post('/chat/typing', [ChatController::class, 'typing'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/chat/upload', [ChatController::class, 'upload'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/chat/media/{id}', [ChatController::class, 'media'], [AuthMiddleware::class]);

// --- Phase 3: Moments ---
$router->post('/moments/create', [MomentsController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/moments/list', [MomentsController::class, 'list'], [AuthMiddleware::class]);
$router->get('/moments/highlights', [MomentsController::class, 'highlights'], [AuthMiddleware::class]);
$router->get('/moments/details/{id}', [MomentsController::class, 'details'], [AuthMiddleware::class]);
$router->put('/moments/update/{id}', [MomentsController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/moments/delete/{id}', [MomentsController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/moments/upload', [MomentsController::class, 'upload'], [AuthMiddleware::class, RateLimiter::class]);
$router->delete('/moments/media/{id}', [MomentsController::class, 'deleteMedia'], [AuthMiddleware::class]);
$router->get('/moments/media/{id}', [MomentsController::class, 'media'], [AuthMiddleware::class]);
$router->get('/moments/thumbnail/{id}', [MomentsController::class, 'thumbnail'], [AuthMiddleware::class]);
$router->post('/moments/react', [MomentsController::class, 'react'], [AuthMiddleware::class, RateLimiter::class]);
$router->delete('/moments/react', [MomentsController::class, 'unreact'], [AuthMiddleware::class]);
$router->post('/moments/comment', [MomentsController::class, 'comment'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/moments/comments/{id}', [MomentsController::class, 'comments'], [AuthMiddleware::class]);
$router->delete('/moments/comment/{id}', [MomentsController::class, 'deleteComment'], [AuthMiddleware::class]);

// --- Phase 3: Collections ---
$router->post('/collections/create', [CollectionsController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/collections/list', [CollectionsController::class, 'list'], [AuthMiddleware::class]);
$router->get('/collections/details/{id}', [CollectionsController::class, 'details'], [AuthMiddleware::class]);
$router->post('/collections/add-moment', [CollectionsController::class, 'addMoment'], [AuthMiddleware::class]);
$router->delete('/collections/remove-moment', [CollectionsController::class, 'removeMoment'], [AuthMiddleware::class]);
$router->delete('/collections/delete/{id}', [CollectionsController::class, 'delete'], [AuthMiddleware::class]);

// --- Phase 4: Wellness ---
$router->post('/mood/checkin', [MoodController::class, 'checkin'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/mood/today', [MoodController::class, 'today'], [AuthMiddleware::class]);
$router->get('/mood/history', [MoodController::class, 'history'], [AuthMiddleware::class]);
$router->post('/checkins/create', [CheckinController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/checkins/history', [CheckinController::class, 'history'], [AuthMiddleware::class]);
$router->get('/relationship/score', [RelationshipScoreController::class, 'score'], [AuthMiddleware::class]);
$router->get('/relationship/history', [RelationshipScoreController::class, 'history'], [AuthMiddleware::class]);
$router->get('/insights/latest', [InsightsController::class, 'latest'], [AuthMiddleware::class]);
$router->get('/insights/history', [InsightsController::class, 'history'], [AuthMiddleware::class]);

// --- Phase 5: Planner ---
$router->post('/tasks/create', [TaskController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/tasks/list', [TaskController::class, 'list'], [AuthMiddleware::class]);
$router->put('/tasks/update/{id}', [TaskController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/tasks/delete/{id}', [TaskController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/tasks/complete', [TaskController::class, 'complete'], [AuthMiddleware::class]);
$router->post('/events/create', [CalendarController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/events/list', [CalendarController::class, 'list'], [AuthMiddleware::class]);
$router->put('/events/update/{id}', [CalendarController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/events/delete/{id}', [CalendarController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/goals/create', [GoalController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/goals/list', [GoalController::class, 'list'], [AuthMiddleware::class]);
$router->put('/goals/update/{id}', [GoalController::class, 'update'], [AuthMiddleware::class]);
$router->post('/goals/progress', [GoalController::class, 'progress'], [AuthMiddleware::class]);
$router->post('/bucket-list/create', [BucketListController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/bucket-list/list', [BucketListController::class, 'list'], [AuthMiddleware::class]);
$router->put('/bucket-list/update/{id}', [BucketListController::class, 'update'], [AuthMiddleware::class]);
$router->post('/bucket-list/complete', [BucketListController::class, 'complete'], [AuthMiddleware::class]);
$router->post('/habits/create', [HabitController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/habits/list', [HabitController::class, 'list'], [AuthMiddleware::class]);
$router->post('/habits/log', [HabitController::class, 'log'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/habits/stats', [HabitController::class, 'stats'], [AuthMiddleware::class]);
$router->get('/planner/dashboard', [PlannerController::class, 'dashboard'], [AuthMiddleware::class]);

// --- Phase 6: Finance ---
$router->post('/finance/expenses/create', [ExpenseController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/finance/expenses/list', [ExpenseController::class, 'list'], [AuthMiddleware::class]);
$router->put('/finance/expenses/update/{id}', [ExpenseController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/finance/expenses/delete/{id}', [ExpenseController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/finance/expenses/receipt', [ExpenseController::class, 'receipt'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/finance/budgets/create', [BudgetController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/finance/budgets/list', [BudgetController::class, 'list'], [AuthMiddleware::class]);
$router->put('/finance/budgets/update/{id}', [BudgetController::class, 'update'], [AuthMiddleware::class]);
$router->post('/finance/savings/create', [SavingsController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/finance/savings/contribute', [SavingsController::class, 'contribute'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/finance/savings/list', [SavingsController::class, 'list'], [AuthMiddleware::class]);
$router->post('/finance/bills/create', [BillController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/finance/bills/list', [BillController::class, 'list'], [AuthMiddleware::class]);
$router->post('/finance/bills/pay', [BillController::class, 'pay'], [AuthMiddleware::class, RateLimiter::class]);
$router->put('/finance/bills/update/{id}', [BillController::class, 'update'], [AuthMiddleware::class]);
$router->get('/finance/reports/weekly', [FinanceReportController::class, 'weekly'], [AuthMiddleware::class]);
$router->get('/finance/reports/monthly', [FinanceReportController::class, 'monthly'], [AuthMiddleware::class]);
$router->get('/finance/reports/yearly', [FinanceReportController::class, 'yearly'], [AuthMiddleware::class]);
$router->get('/finance/analytics', [FinanceAnalyticsController::class, 'analytics'], [AuthMiddleware::class]);
$router->get('/finance/categories', [FinanceAnalyticsController::class, 'categories'], [AuthMiddleware::class]);
$router->get('/finance/trends', [FinanceAnalyticsController::class, 'trends'], [AuthMiddleware::class]);

// --- Phase 7: AI Assistant & Relationship Intelligence ---
$router->post('/ai/chat', [AIChatController::class, 'chat'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/ai/conversations', [AIChatController::class, 'conversations'], [AuthMiddleware::class]);
$router->get('/ai/conversation/{id}', [AIChatController::class, 'conversation'], [AuthMiddleware::class]);
$router->delete('/ai/conversation/{id}', [AIChatController::class, 'deleteConversation'], [AuthMiddleware::class]);
$router->get('/ai/insights', [AIInsightsController::class, 'insights'], [AuthMiddleware::class]);
$router->get('/ai/recommendations', [AIInsightsController::class, 'recommendations'], [AuthMiddleware::class]);
$router->post('/ai/insights/refresh', [AIInsightsController::class, 'refresh'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/ai/memory', [AIMemoryController::class, 'index'], [AuthMiddleware::class]);
$router->post('/ai/memory/save', [AIMemoryController::class, 'save'], [AuthMiddleware::class, RateLimiter::class]);
$router->delete('/ai/memory/{id}', [AIMemoryController::class, 'delete'], [AuthMiddleware::class]);
$router->get('/ai/analytics', [AIController::class, 'analytics'], [AuthMiddleware::class]);
$router->get('/ai/context', [AIController::class, 'context'], [AuthMiddleware::class]);
$router->get('/ai/models', [AIRoutingController::class, 'models'], [AuthMiddleware::class]);
$router->get('/ai/usage', [AIRoutingController::class, 'usage'], [AuthMiddleware::class]);

// --- Phase 8: Vault (Private Secure Storage) ---
$router->post('/vault/upload', [VaultUploadController::class, 'upload'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/vault/list', [VaultController::class, 'index'], [AuthMiddleware::class]);
$router->get('/vault/item/{id}', [VaultController::class, 'item'], [AuthMiddleware::class]);
$router->put('/vault/item/update/{id}', [VaultController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/vault/item/{id}', [VaultController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/vault/folder/create', [VaultFolderController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/vault/folders', [VaultFolderController::class, 'index'], [AuthMiddleware::class]);
$router->put('/vault/folder/update', [VaultFolderController::class, 'update'], [AuthMiddleware::class]);
$router->delete('/vault/folder/delete', [VaultFolderController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/vault/pin/set', [VaultSecurityController::class, 'setPin'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/vault/pin/status', [VaultSecurityController::class, 'pinStatus'], [AuthMiddleware::class]);
$router->post('/vault/unlock', [VaultSecurityController::class, 'unlock'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/vault/lock', [VaultSecurityController::class, 'lock'], [AuthMiddleware::class]);
$router->get('/vault/download/{id}', [VaultDownloadController::class, 'download'], [AuthMiddleware::class]);
$router->get('/vault/thumbnail/{id}', [VaultDownloadController::class, 'thumbnail'], [AuthMiddleware::class]);
$router->get('/vault/logs', [VaultController::class, 'logs'], [AuthMiddleware::class]);

// --- Phase 9: Notifications & Engagement ---
$router->get('/notifications/list', [NotificationController::class, 'list'], [AuthMiddleware::class]);
$router->get('/notifications/unread-count', [NotificationController::class, 'unreadCount'], [AuthMiddleware::class]);
$router->post('/notifications/mark-read', [NotificationController::class, 'markRead'], [AuthMiddleware::class]);
$router->delete('/notifications/delete', [NotificationController::class, 'delete'], [AuthMiddleware::class]);
$router->post('/notifications/device/register', [NotificationController::class, 'registerDevice'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/notifications/device/unregister', [NotificationController::class, 'unregisterDevice'], [AuthMiddleware::class]);
$router->get('/notifications/preferences', [NotificationController::class, 'preferences'], [AuthMiddleware::class]);
$router->put('/notifications/preferences', [NotificationController::class, 'updatePreference'], [AuthMiddleware::class]);
$router->post('/events/trigger', [EventController::class, 'trigger'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/events/logs', [EventController::class, 'logs'], [AuthMiddleware::class]);
$router->get('/engagement/streaks', [EngagementController::class, 'streaks'], [AuthMiddleware::class]);
$router->get('/engagement/summary', [EngagementController::class, 'summary'], [AuthMiddleware::class]);
$router->get('/engagement/nudges', [EngagementController::class, 'nudges'], [AuthMiddleware::class]);
$router->post('/engagement/refresh', [EngagementController::class, 'refresh'], [AuthMiddleware::class]);
$router->post('/schedule/create', [SchedulerController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/schedule/list', [SchedulerController::class, 'list'], [AuthMiddleware::class]);
$router->delete('/schedule/delete', [SchedulerController::class, 'delete'], [AuthMiddleware::class]);

// --- Phase 10: Analytics, Monetization & Launch ---
$router->post('/analytics/track', [AnalyticsController::class, 'track'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/analytics/usage', [AnalyticsController::class, 'usage'], [AuthMiddleware::class]);
$router->get('/analytics/overview', [AnalyticsController::class, 'overview'], [AuthMiddleware::class]);
$router->get('/plans', [SubscriptionController::class, 'plans'], [AuthMiddleware::class]);
$router->get('/subscription', [SubscriptionController::class, 'current'], [AuthMiddleware::class]);
$router->get('/subscription/features', [SubscriptionController::class, 'features'], [AuthMiddleware::class]);
$router->post('/subscription/subscribe', [SubscriptionController::class, 'subscribe'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/subscription/cancel', [SubscriptionController::class, 'cancel'], [AuthMiddleware::class]);
$router->post('/payments/checkout', [PaymentController::class, 'checkout'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/payments/webhook', [PaymentController::class, 'webhook'], [RateLimiter::class]);
$router->get('/payments/history', [PaymentController::class, 'history'], [AuthMiddleware::class]);
$router->get('/referral/code', [ReferralController::class, 'code'], [AuthMiddleware::class]);
$router->post('/referral/apply', [ReferralController::class, 'apply'], [AuthMiddleware::class, RateLimiter::class]);
$router->get('/referral/status', [ReferralController::class, 'status'], [AuthMiddleware::class]);
$router->get('/admin/dashboard', [AdminController::class, 'dashboard'], [AuthMiddleware::class]);
$router->get('/admin/users', [UserManagementController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/users/{id}', [UserManagementController::class, 'show'], [AdminAuthMiddleware::class]);
$router->put('/admin/users/suspend', [UserManagementController::class, 'suspend'], [AdminAuthMiddleware::class]);
$router->put('/admin/users/reactivate', [UserManagementController::class, 'reactivate'], [AdminAuthMiddleware::class]);
$router->post('/admin/users/force-logout', [UserManagementController::class, 'forceLogout'], [AdminAuthMiddleware::class]);
$router->put('/admin/users/verify', [UserManagementController::class, 'verify'], [AdminAuthMiddleware::class]);
$router->post('/admin/users/reset-link', [UserManagementController::class, 'resetLink'], [AdminAuthMiddleware::class]);
$router->get('/admin/usage', [AdminController::class, 'usage'], [AuthMiddleware::class]);
$router->get('/admin/logs', [AdminController::class, 'logs'], [AuthMiddleware::class]);

// --- Phase 11: Admin Platform (RBAC) ---
$router->post('/admin/auth/login', [AdminAuthController::class, 'login'], [RateLimiter::class]);
$router->post('/admin/auth/forgot-password', [AdminAuthController::class, 'forgotPassword'], [RateLimiter::class]);
$router->post('/admin/auth/reset-password', [AdminAuthController::class, 'resetPassword'], [RateLimiter::class]);
$router->post('/admin/auth/logout', [AdminAuthController::class, 'logout'], [AdminAuthMiddleware::class]);
$router->get('/admin/auth/me', [AdminAuthController::class, 'me'], [AdminAuthMiddleware::class]);
$router->post('/admin/auth/change-password', [AdminAuthController::class, 'changePassword'], [AdminAuthMiddleware::class]);
$router->get('/admin/roles', [AdminRoleController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/roles/create', [AdminRoleController::class, 'create'], [AdminAuthMiddleware::class]);
$router->put('/admin/roles/update', [AdminRoleController::class, 'update'], [AdminAuthMiddleware::class]);
$router->delete('/admin/roles/delete', [AdminRoleController::class, 'delete'], [AdminAuthMiddleware::class]);
$router->get('/admin/permissions', [AdminPermissionController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/permissions/assign', [AdminPermissionController::class, 'assign'], [AdminAuthMiddleware::class]);
$router->post('/admin/permissions/user-roles', [AdminPermissionController::class, 'userRoles'], [AdminAuthMiddleware::class]);
$router->get('/admin/sessions', [AdminSessionController::class, 'index'], [AdminAuthMiddleware::class]);
$router->delete('/admin/sessions/{id}', [AdminSessionController::class, 'destroy'], [AdminAuthMiddleware::class]);
$router->get('/admin/security/events', [AdminSecurityController::class, 'events'], [AdminAuthMiddleware::class]);
$router->get('/admin/security/alerts', [AdminSecurityController::class, 'alerts'], [AdminAuthMiddleware::class]);
$router->get('/admin/security/dashboard', [AdminSecurityController::class, 'dashboard'], [AdminAuthMiddleware::class]);
$router->get('/admin/activity', [AdminSecurityController::class, 'activity'], [AdminAuthMiddleware::class]);

// --- Phase 12: User, Couple, Moderation & Support Management ---
$router->get('/admin/couples', [CoupleManagementController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/couples/{id}', [CoupleManagementController::class, 'show'], [AdminAuthMiddleware::class]);
$router->put('/admin/couples/suspend', [CoupleManagementController::class, 'suspend'], [AdminAuthMiddleware::class]);
$router->put('/admin/couples/unpair', [CoupleManagementController::class, 'unpair'], [AdminAuthMiddleware::class]);
$router->put('/admin/couples/restore', [CoupleManagementController::class, 'restore'], [AdminAuthMiddleware::class]);
$router->get('/admin/moderation/queue', [ModerationController::class, 'queue'], [AdminAuthMiddleware::class]);
$router->post('/admin/moderation/action', [ModerationController::class, 'action'], [AdminAuthMiddleware::class]);
$router->get('/admin/reports', [ReportController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/reports/{id}', [ReportController::class, 'show'], [AdminAuthMiddleware::class]);
$router->put('/admin/reports/update-status', [ReportController::class, 'updateStatus'], [AdminAuthMiddleware::class]);
$router->get('/admin/tickets', [SupportTicketController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/tickets/{id}', [SupportTicketController::class, 'show'], [AdminAuthMiddleware::class]);
$router->post('/admin/tickets/respond', [SupportTicketController::class, 'respond'], [AdminAuthMiddleware::class]);
$router->put('/admin/tickets/update-status', [SupportTicketController::class, 'updateStatus'], [AdminAuthMiddleware::class]);
$router->get('/admin/cases', [CaseController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/cases/{id}', [CaseController::class, 'show'], [AdminAuthMiddleware::class]);
$router->post('/admin/cases/create', [CaseController::class, 'create'], [AdminAuthMiddleware::class]);
$router->put('/admin/cases/update', [CaseController::class, 'update'], [AdminAuthMiddleware::class]);
$router->get('/admin/notes', [AdminNotesController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/notes/create', [AdminNotesController::class, 'create'], [AdminAuthMiddleware::class]);

// --- Phase 12: Mobile ingest (support + reporting) ---
$router->post('/reports/create', [ReportController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/support/tickets', [SupportTicketController::class, 'create'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/support/tickets/{id}/messages', [SupportTicketController::class, 'addMessage'], [AuthMiddleware::class, RateLimiter::class]);

// --- Phase 13: Analytics, BI & Growth Intelligence (mobile ingest) ---
$router->post('/analytics/session', [AnalyticsController::class, 'sessionStart'], [AuthMiddleware::class, RateLimiter::class]);
$router->post('/analytics/session/end', [AnalyticsController::class, 'sessionEnd'], [AuthMiddleware::class, RateLimiter::class]);

// --- Phase 13: Admin analytics, BI & reporting ---
$router->post('/admin/analytics/event', [AnalyticsController::class, 'event'], [AdminAuthMiddleware::class, RateLimiter::class]);
$router->get('/admin/analytics/overview', [AnalyticsController::class, 'adminOverview'], [AdminAuthMiddleware::class]);
$router->get('/admin/analytics/growth', [GrowthController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/analytics/product', [GrowthController::class, 'product'], [AdminAuthMiddleware::class]);
$router->get('/admin/analytics/users', [GrowthController::class, 'users'], [AdminAuthMiddleware::class]);
$router->get('/admin/revenue', [RevenueController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/revenue/mrr', [RevenueController::class, 'mrr'], [AdminAuthMiddleware::class]);
$router->get('/admin/revenue/arr', [RevenueController::class, 'arr'], [AdminAuthMiddleware::class]);
$router->get('/admin/retention', [RetentionController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/cohorts', [RetentionController::class, 'cohorts'], [AdminAuthMiddleware::class]);
$router->post('/admin/cohorts/compute', [RetentionController::class, 'compute'], [AdminAuthMiddleware::class]);
$router->post('/admin/cohorts/create', [RetentionController::class, 'create'], [AdminAuthMiddleware::class]);
$router->get('/admin/analytics/reports', [ReportingController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/analytics/reports/generate', [ReportingController::class, 'generate'], [AdminAuthMiddleware::class]);
$router->get('/admin/analytics/reports/download', [ReportingController::class, 'download'], [AdminAuthMiddleware::class]);
$router->get('/admin/dashboards', [DashboardController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/dashboards/{id}', [DashboardController::class, 'show'], [AdminAuthMiddleware::class]);
$router->post('/admin/dashboards/create', [DashboardController::class, 'create'], [AdminAuthMiddleware::class]);
$router->put('/admin/dashboards/update', [DashboardController::class, 'update'], [AdminAuthMiddleware::class]);
$router->delete('/admin/dashboards/delete', [DashboardController::class, 'delete'], [AdminAuthMiddleware::class]);
$router->post('/admin/dashboards/widget', [DashboardController::class, 'addWidget'], [AdminAuthMiddleware::class]);
$router->delete('/admin/dashboards/widget/{id}', [DashboardController::class, 'removeWidget'], [AdminAuthMiddleware::class]);
$router->get('/admin/dashboards/{id}/widget-data', [DashboardController::class, 'widgetData'], [AdminAuthMiddleware::class]);

// --- Phase 14: Finance, Revenue & Monetization (admin) ---
$router->get('/admin/subscriptions', [SubscriptionController::class, 'adminIndex'], [AdminAuthMiddleware::class]);
$router->post('/admin/subscriptions/create', [SubscriptionController::class, 'adminCreate'], [AdminAuthMiddleware::class, RateLimiter::class]);
$router->put('/admin/subscriptions/update', [SubscriptionController::class, 'adminUpdate'], [AdminAuthMiddleware::class]);
$router->get('/admin/plans', [SubscriptionController::class, 'adminPlans'], [AdminAuthMiddleware::class]);
$router->post('/admin/plans/create', [SubscriptionController::class, 'adminPlanCreate'], [AdminAuthMiddleware::class, RateLimiter::class]);
$router->put('/admin/plans/update', [SubscriptionController::class, 'adminPlanUpdate'], [AdminAuthMiddleware::class]);
$router->put('/admin/plans/toggle', [SubscriptionController::class, 'adminPlanToggle'], [AdminAuthMiddleware::class]);
$router->get('/admin/payments', [PaymentController::class, 'adminIndex'], [AdminAuthMiddleware::class]);
$router->post('/admin/payments/verify', [PaymentController::class, 'adminVerify'], [AdminAuthMiddleware::class]);
$router->post('/admin/payments/flag-fraud', [PaymentController::class, 'adminFlagFraud'], [AdminAuthMiddleware::class]);
$router->get('/admin/billing', [BillingController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/billing/run', [BillingController::class, 'run'], [AdminAuthMiddleware::class]);
$router->get('/admin/billing/events', [BillingController::class, 'events'], [AdminAuthMiddleware::class]);
$router->get('/admin/fraud', [BillingController::class, 'fraud'], [AdminAuthMiddleware::class]);
$router->put('/admin/fraud/{id}/status', [BillingController::class, 'fraudStatus'], [AdminAuthMiddleware::class]);
$router->get('/admin/invoices', [InvoiceController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/invoices/{id}', [InvoiceController::class, 'show'], [AdminAuthMiddleware::class]);
$router->get('/admin/invoices/{id}/download', [InvoiceController::class, 'download'], [AdminAuthMiddleware::class]);
$router->post('/admin/invoices/generate', [InvoiceController::class, 'generate'], [AdminAuthMiddleware::class]);
$router->get('/admin/refunds', [RefundController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/refunds/create', [RefundController::class, 'create'], [AdminAuthMiddleware::class]);
$router->post('/admin/refunds/{id}/approve', [RefundController::class, 'approve'], [AdminAuthMiddleware::class]);
$router->post('/admin/refunds/{id}/reject', [RefundController::class, 'reject'], [AdminAuthMiddleware::class]);
$router->get('/admin/revenue/ledger', [RevenueController::class, 'ledger'], [AdminAuthMiddleware::class]);
$router->get('/admin/entitlements', [EntitlementController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/entitlements/couple', [EntitlementController::class, 'couple'], [AdminAuthMiddleware::class]);
$router->post('/admin/entitlements/update', [EntitlementController::class, 'update'], [AdminAuthMiddleware::class]);
$router->delete('/admin/entitlements/clear', [EntitlementController::class, 'clear'], [AdminAuthMiddleware::class]);

// --- Phase 15: AI Ops & Platform Control Center ---
$router->get('/admin/ai-ops/usage', [AIOpsController::class, 'usage'], [AdminAuthMiddleware::class]);
$router->get('/admin/ai-ops/costs', [AIOpsController::class, 'costs'], [AdminAuthMiddleware::class]);
$router->post('/admin/ai-ops/switch-model', [AIOpsController::class, 'switchModel'], [AdminAuthMiddleware::class]);
$router->post('/admin/ai-ops/cost-control', [AIOpsController::class, 'costControl'], [AdminAuthMiddleware::class]);
$router->get('/admin/system/metrics', [SystemMetricsController::class, 'metrics'], [AdminAuthMiddleware::class]);
$router->get('/admin/system/health', [SystemMetricsController::class, 'health'], [AdminAuthMiddleware::class]);
$router->get('/admin/system/infrastructure', [SystemMetricsController::class, 'infrastructure'], [AdminAuthMiddleware::class]);
$router->get('/admin/flags', [FeatureFlagController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/flags/update', [FeatureFlagController::class, 'update'], [AdminAuthMiddleware::class]);
$router->post('/admin/flags/seed', [FeatureFlagController::class, 'seed'], [AdminAuthMiddleware::class]);
$router->get('/admin/incidents', [IncidentController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/incidents/{id}', [IncidentController::class, 'show'], [AdminAuthMiddleware::class]);
$router->post('/admin/incidents/create', [IncidentController::class, 'create'], [AdminAuthMiddleware::class]);
$router->put('/admin/incidents/update', [IncidentController::class, 'update'], [AdminAuthMiddleware::class]);
$router->get('/admin/logs', [LogsController::class, 'index'], [AdminAuthMiddleware::class]);
$router->get('/admin/logs/search', [LogsController::class, 'search'], [AdminAuthMiddleware::class]);
$router->get('/admin/logs/trace', [LogsController::class, 'trace'], [AdminAuthMiddleware::class]);
$router->get('/admin/queue', [QueueController::class, 'index'], [AdminAuthMiddleware::class]);
$router->post('/admin/queue/retry', [QueueController::class, 'retry'], [AdminAuthMiddleware::class]);
$router->post('/admin/queue/retry-failed', [QueueController::class, 'retryFailed'], [AdminAuthMiddleware::class]);
$router->get('/admin/monitoring/alerts', [MonitoringController::class, 'alerts'], [AdminAuthMiddleware::class]);
$router->post('/admin/monitoring/evaluate', [MonitoringController::class, 'evaluate'], [AdminAuthMiddleware::class]);
$router->get('/admin/monitoring/health-score', [MonitoringController::class, 'healthScore'], [AdminAuthMiddleware::class]);

// Mobile: read public feature flags for runtime gating.
$router->get('/flags', [FeatureFlagController::class, 'publicFlags'], [AuthMiddleware::class]);

$router->dispatch($request);
