<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Models\Document;

class AuditController extends Controller
{
    // Halaman audit trail hash untuk Super Admin & Admin Prodi
    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_prodi', 'admin_jurusan']);

        $user = Auth::user();
        $userName = $user['name'] ?? 'Admin Jurusan TIK';
        $userRole = $user['role'] ?? 'super_admin';
        $prodiScope = Document::resolveAdminProdiScope($user);

        $searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $auditData = Document::auditDashboardData($searchQuery, $prodiScope);
        $auditLogs = array_map(static function (array $log): array {
            $rawTimestamp = (string) ($log['timestamp'] ?? '');
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(\s*\|\s*\d{2}:\d{2}(?::\d{2})?)?$/', $rawTimestamp, $m)) {
                $log['timestamp'] = $m[3] . '-' . $m[2] . '-' . $m[1] . ($m[4] ?? '');
            }
            return $log;
        }, $auditData['audit_logs'] ?? []);

        $perOptions = Document::ALLOWED_PER_PAGE;
        $requestedPer = is_scalar($_GET['per_page'] ?? null) ? (int) $_GET['per_page'] : 5;
        $perPage = in_array($requestedPer, $perOptions, true) ? $requestedPer : 5;

        $totalAudit = count($auditLogs);
        $totalPages = $totalAudit > 0 ? (int) ceil($totalAudit / $perPage) : 1;
        $requestedPage = is_scalar($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        $currentPage = max(1, min($totalPages, $requestedPage));
        $offset = ($currentPage - 1) * $perPage;
        $pagedAuditLogs = array_slice($auditLogs, $offset, $perPage);

        $auditPagination = [
            'total'       => $totalAudit,
            'per_page'    => $perPage,
            'per_options' => $perOptions,
            'page'        => $currentPage,
            'total_pages' => $totalPages,
            'from'        => $totalAudit > 0 ? ($offset + 1) : 0,
            'to'          => min($totalAudit, $offset + count($pagedAuditLogs)),
            'sort'        => 'desc',
        ];

        $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/dashboard'), PHP_URL_PATH);
        $auditBasePath = ($requestPath === '/audit-trail') ? '/audit-trail' : '/dashboard';

        $this->render('audit/index', [
            'pageTitle'       => 'Dasbor Admin - Jejak Audit Hash',
            'activeMenu'      => 'dashboard',
            'searchAction'    => '/dashboard',
            'searchQuery'     => $searchQuery,
            'userName'        => $userName,
            'userRole'        => $userRole,
            'summary'         => $auditData['summary'],
            'stageDurations'  => $auditData['stage_durations'],
            'auditLogs'       => $pagedAuditLogs,
            'auditPagination' => $auditPagination,
            'auditBasePath'   => $auditBasePath,
            'extraStyles'     => ['/assets/css/admin-monitoring.css'],
            'extraScripts'    => ['/assets/js/admin-monitoring.js'],
        ], 'main');
    }
}
