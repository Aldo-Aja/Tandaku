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

        $this->render('audit/index', [
            'pageTitle'      => 'Dashboard Admin - Audit Trail Hash',
            'activeMenu'     => 'dashboard',
            'searchAction'   => '/dashboard',
            'searchQuery'    => $searchQuery,
            'userName'       => $userName,
            'userRole'       => $userRole,
            'summary'        => $auditData['summary'],
            'stageDurations' => $auditData['stage_durations'],
            'auditLogs'      => $auditLogs,
            'extraStyles'    => ['/assets/css/admin-monitoring.css'],
            'extraScripts'   => ['/assets/js/admin-monitoring.js'],
        ], 'main');
    }
}
