<?php

declare(strict_types=1);

namespace Emberlyn\Controllers;

use Emberlyn\Core\Request;
use Emberlyn\Core\Response;
use Emberlyn\Models\Invoice;
use Emberlyn\Services\ActivityLogService;
use Emberlyn\Services\InvoiceService;
use Emberlyn\Services\PermissionService;

/**
 * Phase 14 — Invoices (admin).
 */
final class InvoiceController
{
    /**
     * GET /admin/invoices?status=&limit=&offset=
     */
    public function index(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'finance.view');
        $status = (string) $request->input('status', '');
        Response::success(InvoiceService::list($status !== '' ? $status : null, (int) $request->input('limit', 50), (int) $request->input('offset', 0)));
    }

    /**
     * GET /admin/invoices/{id}
     */
    public function show(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'finance.view');
        $invoice = InvoiceService::show((int) $request->params['id']);
        if ($invoice === null) {
            Response::error('Invoice not found.', 'NOT_FOUND', 404);
        }
        Response::success($invoice);
    }

    /**
     * GET /admin/invoices/{id}/download
     */
    public function download(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'reports.export');
        $invoice = Invoice::findById((int) $request->params['id']);
        if ($invoice === null || $invoice['pdf_path'] === null || !is_file($invoice['pdf_path'])) {
            Response::error('Invoice PDF not found.', 'NOT_FOUND', 404);
        }
        ActivityLogService::log((int) $request->admin['id'], 'invoices.download', 'invoice', (int) $invoice['id'], [], $request->ip());
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . basename((string) $invoice['pdf_path']) . '"');
        header('Content-Length: ' . (string) filesize($invoice['pdf_path']));
        readfile($invoice['pdf_path']);
        exit;
    }

    /**
     * POST /admin/invoices/generate  {subscription_id}
     */
    public function generate(Request $request): void
    {
        PermissionService::requirePermission($request->admin, 'billing.manage');
        $invoice = InvoiceService::generateManual((int) $request->input('subscription_id'), (int) $request->admin['id']);
        ActivityLogService::log((int) $request->admin['id'], 'invoices.generate', 'invoice', (int) $invoice['id'], [], $request->ip());
        Response::success(['invoice' => $invoice], 'Invoice generated.', 201);
    }
}
