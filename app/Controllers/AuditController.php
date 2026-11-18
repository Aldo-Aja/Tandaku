<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Models\Document;

class AuditController extends Controller
{
    // Halaman audit trail hash untuk admin jurusan
    public function index(): void
    {
        Auth::requireAuth();
        Auth::requireRole(['admin_jurusan']);

        $user = Auth::user();
        $userName = $user['name'] ?? 'Admin Jurusan TIK';
        $userRole = $user['role'] ?? 'admin_jurusan';

        $auditData = Document::auditDashboardData();

        $this->render('audit/index', [
            'pageTitle'      => 'Dashboard Admin - Audit Trail Hash',
            'activeMenu'     => 'dashboard',
            'userName'       => $userName,
            'userRole'       => $userRole,
            'summary'        => $auditData['summary'],
            'stageDurations' => $auditData['stage_durations'],
            'auditLogs'      => $auditData['audit_logs'],
        ], 'main');
    }
}
