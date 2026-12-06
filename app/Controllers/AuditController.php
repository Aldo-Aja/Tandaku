<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Models\Document;
use App\Models\User;
use App\Services\SigningDurationEstimator;

class AuditController extends Controller
{
    private function requireAuditAdmin(): array
    {
        Auth::requireAuth();
        Auth::requireRole(['super_admin', 'admin_prodi', 'admin_jurusan']);

        return Auth::user() ?? [];
    }

    // Halaman audit trail hash untuk Super Admin & Admin Prodi
    public function index(): void
    {
        $user = $this->requireAuditAdmin();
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

        $allSignerDurations = is_array($auditData['signer_durations'] ?? null) ? $auditData['signer_durations'] : [];
        $requestedSignerPer = is_scalar($_GET['signer_per_page'] ?? null) ? (int) $_GET['signer_per_page'] : 5;
        $signerPerPage = in_array($requestedSignerPer, $perOptions, true) ? $requestedSignerPer : 5;
        $totalSigners = count($allSignerDurations);
        $signerTotalPages = $totalSigners > 0 ? (int) ceil($totalSigners / $signerPerPage) : 1;
        $requestedSignerPage = is_scalar($_GET['signer_page'] ?? null) ? (int) $_GET['signer_page'] : 1;
        $signerCurrentPage = max(1, min($signerTotalPages, $requestedSignerPage));
        $signerOffset = ($signerCurrentPage - 1) * $signerPerPage;
        $pagedSignerDurations = array_slice($allSignerDurations, $signerOffset, $signerPerPage);

        $signerPagination = [
            'total'       => $totalSigners,
            'per_page'    => $signerPerPage,
            'per_options' => $perOptions,
            'page'        => $signerCurrentPage,
            'total_pages' => $signerTotalPages,
            'from'        => $totalSigners > 0 ? ($signerOffset + 1) : 0,
            'to'          => $totalSigners > 0 ? min($totalSigners, $signerOffset + count($pagedSignerDurations)) : 0,
            'sort'        => 'asc',
        ];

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
            'to'          => $totalAudit > 0 ? min($totalAudit, $offset + count($pagedAuditLogs)) : 0,
            'sort'        => 'desc',
        ];

        $requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/dashboard'), PHP_URL_PATH);
        $auditBasePath = ($requestPath === '/audit-trail') ? '/audit-trail' : '/dashboard';

        $this->render('audit/index', [
            'pageTitle'        => 'Dasbor Admin - Jejak Audit Hash',
            'activeMenu'       => 'dashboard',
            'searchAction'     => '/dashboard',
            'searchQuery'      => $searchQuery,
            'userName'         => $userName,
            'userRole'         => $userRole,
            'summary'          => $auditData['summary'],
            'stageDurations'   => $auditData['stage_durations'],
            'signerDurations'  => $pagedSignerDurations,
            'signerPagination' => $signerPagination,
            'auditLogs'        => $pagedAuditLogs,
            'auditPagination'  => $auditPagination,
            'auditBasePath'    => $auditBasePath,
            'extraStyles'      => ['/assets/css/admin-monitoring.css'],
            'extraScripts'     => ['/assets/js/admin-monitoring.js'],
        ], 'main');
    }

    // Halaman penuh Rata-Rata Durasi TTD per Dosen dengan pencarian & filter
    public function signerDurations(): void
    {
        $user = $this->requireAuditAdmin();
        $userName = $user['name'] ?? 'Admin Jurusan TIK';
        $userRole = $user['role'] ?? 'super_admin';
        $isSuperAdmin = User::isSuperAdminRole((string) $userRole);
        $prodiScope = Document::resolveAdminProdiScope($user);

        $allSigners = SigningDurationEstimator::signerAverages($prodiScope, null);

        $prodiMap = [];
        foreach ($allSigners as $item) {
            $p = trim((string) ($item['prodi'] ?? ''));
            if ($p !== '') {
                $prodiMap[strtolower($p)] = $p;
            }
        }
        $prodiOptions = array_values($prodiMap);
        sort($prodiOptions, SORT_NATURAL | SORT_FLAG_CASE);

        $searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $selectedProdi = (!$isSuperAdmin || $prodiScope !== null)
            ? ''
            : (is_string($_GET['prodi'] ?? null) ? trim($_GET['prodi']) : '');

        $allowedSorts = ['fastest', 'slowest', 'most_docs', 'name_asc'];
        $rawSort = is_string($_GET['sort'] ?? null) ? strtolower(trim($_GET['sort'])) : 'fastest';
        $sort = in_array($rawSort, $allowedSorts, true) ? $rawSort : 'fastest';

        $filtered = array_values(array_filter($allSigners, static function (array $item) use ($searchQuery, $selectedProdi): bool {
            if ($selectedProdi !== '') {
                $itemProdi = trim((string) ($item['prodi'] ?? ''));
                if (strcasecmp($itemProdi, $selectedProdi) !== 0) {
                    return false;
                }
            }
            if ($searchQuery !== '') {
                $haystack = implode(' ', [
                    (string) ($item['name'] ?? ''),
                    (string) ($item['prodi'] ?? ''),
                    (string) ($item['position'] ?? ''),
                ]);
                if (mb_stripos($haystack, $searchQuery, 0, 'UTF-8') === false) {
                    return false;
                }
            }
            return true;
        }));

        usort($filtered, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'slowest'   => (($b['avg_hours'] <=> $a['avg_hours']) ?: ($b['completed_count'] <=> $a['completed_count']) ?: strcasecmp((string) $a['name'], (string) $b['name'])),
                'most_docs' => (($b['completed_count'] <=> $a['completed_count']) ?: ($a['avg_hours'] <=> $b['avg_hours']) ?: strcasecmp((string) $a['name'], (string) $b['name'])),
                'name_asc'  => strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? '')),
                default     => (($a['avg_hours'] <=> $b['avg_hours']) ?: ($b['completed_count'] <=> $a['completed_count']) ?: strcasecmp((string) $a['name'], (string) $b['name'])),
            };
        });

        $perOptions = Document::ALLOWED_PER_PAGE;
        $requestedPer = is_scalar($_GET['per_page'] ?? null) ? (int) $_GET['per_page'] : 10;
        $perPage = in_array($requestedPer, $perOptions, true) ? $requestedPer : 10;

        $total = count($filtered);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $requestedPage = is_scalar($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        $currentPage = max(1, min($totalPages, $requestedPage));
        $offset = ($currentPage - 1) * $perPage;
        $pagedItems = array_slice($filtered, $offset, $perPage);

        $pagination = [
            'total'       => $total,
            'per_page'    => $perPage,
            'per_options' => $perOptions,
            'page'        => $currentPage,
            'total_pages' => $totalPages,
            'from'        => $total > 0 ? ($offset + 1) : 0,
            'to'          => $total > 0 ? min($total, $offset + count($pagedItems)) : 0,
            'sort'        => $sort,
        ];

        $this->render('audit/signers', [
            'pageTitle'       => 'Rata-Rata Durasi TTD per Dosen - Tandaku',
            'activeMenu'      => 'dashboard',
            'searchAction'    => '/audit-trail/durasi-dosen',
            'userName'        => $userName,
            'userRole'        => $userRole,
            'isSuperAdmin'    => $isSuperAdmin,
            'prodiScope'      => $prodiScope,
            'prodiOptions'    => $prodiOptions,
            'signerDurations' => $pagedItems,
            'pagination'      => $pagination,
            'filters'         => [
                'q'     => $searchQuery,
                'prodi' => $selectedProdi,
                'sort'  => $sort,
            ],
            'extraStyles'     => ['/assets/css/admin-monitoring.css'],
            'extraScripts'    => ['/assets/js/admin-monitoring.js'],
        ], 'main');
    }

    // Halaman penuh Riwayat Rantai Hash SHA-256 dengan pencarian & filter
    public function logs(): void
    {
        $user = $this->requireAuditAdmin();
        $userName = $user['name'] ?? 'Admin Jurusan TIK';
        $userRole = $user['role'] ?? 'super_admin';
        $prodiScope = Document::resolveAdminProdiScope($user);

        $allowedStatuses = ['VALID', 'DIPROSES', 'PERLU REVISI', 'DITOLAK', 'TIDAK SAH'];
        $searchQuery = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        $rawStatus = is_string($_GET['status'] ?? null) ? strtoupper(trim($_GET['status'])) : '';
        $statusFilter = in_array($rawStatus, $allowedStatuses, true) ? $rawStatus : '';
        $roleFilter = is_string($_GET['role'] ?? null) ? trim($_GET['role']) : '';

        $rawDateFrom = is_string($_GET['date_from'] ?? null) ? trim($_GET['date_from']) : '';
        $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateFrom) === 1 ? $rawDateFrom : '';
        $rawDateTo = is_string($_GET['date_to'] ?? null) ? trim($_GET['date_to']) : '';
        $dateTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDateTo) === 1 ? $rawDateTo : '';
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $filters = [
            'q'         => $searchQuery,
            'status'    => $statusFilter,
            'role'      => $roleFilter,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        ];

        $result = Document::listAuditLogs($filters, $prodiScope);
        $allLogs = $result['items'] ?? [];
        $roleOptions = $result['role_options'] ?? [];

        $perOptions = Document::ALLOWED_PER_PAGE;
        $requestedPer = is_scalar($_GET['per_page'] ?? null) ? (int) $_GET['per_page'] : 10;
        $perPage = in_array($requestedPer, $perOptions, true) ? $requestedPer : 10;

        $total = count($allLogs);
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $requestedPage = is_scalar($_GET['page'] ?? null) ? (int) $_GET['page'] : 1;
        $currentPage = max(1, min($totalPages, $requestedPage));
        $offset = ($currentPage - 1) * $perPage;
        $pagedLogs = array_slice($allLogs, $offset, $perPage);

        $pagination = [
            'total'       => $total,
            'per_page'    => $perPage,
            'per_options' => $perOptions,
            'page'        => $currentPage,
            'total_pages' => $totalPages,
            'from'        => $total > 0 ? ($offset + 1) : 0,
            'to'          => $total > 0 ? min($total, $offset + count($pagedLogs)) : 0,
            'sort'        => 'desc',
        ];

        $this->render('audit/logs', [
            'pageTitle'      => 'Riwayat Rantai Hash SHA-256 - Tandaku',
            'activeMenu'     => 'dashboard',
            'searchAction'   => '/audit-trail/riwayat',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'prodiScope'     => $prodiScope,
            'auditLogs'      => $pagedLogs,
            'statusOptions'  => $allowedStatuses,
            'roleOptions'    => $roleOptions,
            'pagination'     => $pagination,
            'filters'        => $filters,
            'extraStyles'    => ['/assets/css/admin-monitoring.css'],
            'extraScripts'   => ['/assets/js/admin-monitoring.js'],
        ], 'main');
    }
}
