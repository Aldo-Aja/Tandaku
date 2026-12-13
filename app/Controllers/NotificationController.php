<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\Auth;
use App\Helpers\Csrf;
use App\Helpers\Session;
use App\Models\Notification;

class NotificationController extends Controller
{
    /**
     * Halaman daftar Pesan Notifikasi milik pengguna yang sedang login.
     */
    public function index(): void
    {
        Auth::requireAuth();

        $user = Auth::user();
        if ($user === null) {
            $this->redirect('/login');
            return;
        }

        $userId = (int) ($user['id'] ?? 0);
        $userName = (string) ($user['name'] ?? 'Pengguna');
        $userRole = (string) ($user['role'] ?? 'mahasiswa');

        $searchQuery = $this->scalarInput($_GET, 'q');
        $statusParam = strtolower($this->scalarInput($_GET, 'status'));
        $allowedFilters = ['all', 'unread', 'read'];
        $activeFilter = in_array($statusParam, $allowedFilters, true) ? $statusParam : 'all';

        $allNotifications = Notification::forUser($userId, 100);
        $searchLower = mb_strtolower($searchQuery, 'UTF-8');

        $searched = array_values(array_filter($allNotifications, static function (array $item) use ($searchLower): bool {
            if ($searchLower === '') {
                return true;
            }
            $haystack = mb_strtolower(implode(' ', [
                (string) ($item['title'] ?? ''),
                (string) ($item['message'] ?? ''),
                (string) ($item['doc_code'] ?? ''),
                (string) ($item['rev_code'] ?? ''),
                (string) ($item['document_title'] ?? ''),
            ]), 'UTF-8');

            return str_contains($haystack, $searchLower);
        }));

        $counts = [
            'all'    => count($searched),
            'unread' => 0,
            'read'   => 0,
        ];
        foreach ($searched as $notif) {
            if (!empty($notif['is_read'])) {
                $counts['read']++;
            } else {
                $counts['unread']++;
            }
        }

        $filtered = array_values(array_filter($searched, static function (array $item) use ($activeFilter): bool {
            if ($activeFilter === 'unread') {
                return empty($item['is_read']);
            }
            if ($activeFilter === 'read') {
                return !empty($item['is_read']);
            }
            return true;
        }));

        $totalUnread = Notification::countUnread($userId);

        $this->render('notification/index', [
            'pageTitle'     => 'Pesan Notifikasi - Tandaku',
            'activeMenu'    => 'notifikasi',
            'searchAction'  => '/notifikasi',
            'userName'      => $userName,
            'userRole'      => $userRole,
            'notifications' => $filtered,
            'counts'        => $counts,
            'totalUnread'   => $totalUnread,
            'activeFilter'  => $activeFilter,
            'searchQuery'   => $searchQuery,
            'hasFilters'    => ($searchQuery !== '' || $activeFilter !== 'all'),
            'extraStyles'   => ['/assets/css/mahasiswa-account.css'],
        ], 'main');
    }

    /**
     * Tandai satu notifikasi milik pengguna sebagai sudah dibaca (POST /notifikasi/baca).
     */
    public function markRead(): void
    {
        Auth::requireAuth();

        $userId = (int) (Auth::id() ?? 0);
        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Token keamanan formulir tidak valid.'], 403);
            }
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman.');
            $this->redirect('/notifikasi');
            return;
        }

        $notificationId = (int) $this->scalarInput($_POST, 'notification_id');
        if ($notificationId <= 0 || $userId <= 0) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Identitas notifikasi tidak valid.'], 400);
            }
            Session::setFlash('danger', 'Identitas notifikasi tidak valid.');
            $this->redirect('/notifikasi');
            return;
        }

        // Kepemilikan ditegakkan di query (WHERE id = :id AND user_id = :user_id)
        $updated = Notification::markRead($notificationId, $userId);
        if (!$updated) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Notifikasi tidak ditemukan atau Anda tidak memiliki akses.'], 404);
            }
            Session::setFlash('danger', 'Notifikasi tidak ditemukan atau Anda tidak memiliki akses.');
            $this->redirect('/notifikasi');
            return;
        }

        if ($this->wantsJson()) {
            $this->json([
                'ok'           => true,
                'unread_count' => Notification::countUnread($userId),
            ]);
        }

        Session::setFlash('success', 'Notifikasi telah ditandai sudah dibaca.');
        $this->redirect('/notifikasi');
    }

    /**
     * Tandai notifikasi sebagai sudah dibaca lalu arahkan ke halaman tujuan (POST /notifikasi/buka).
     */
    public function open(): void
    {
        Auth::requireAuth();

        $userId = (int) (Auth::id() ?? 0);
        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman.');
            $this->redirect('/notifikasi');
            return;
        }

        $notificationId = (int) $this->scalarInput($_POST, 'notification_id');
        if ($notificationId <= 0 || $userId <= 0) {
            Session::setFlash('danger', 'Identitas notifikasi tidak valid.');
            $this->redirect('/notifikasi');
            return;
        }

        $notif = Notification::findForUser($notificationId, $userId);
        if ($notif === null) {
            Session::setFlash('danger', 'Notifikasi tidak ditemukan atau Anda tidak memiliki akses.');
            $this->redirect('/notifikasi');
            return;
        }

        Notification::markRead($notificationId, $userId);

        $targetUrl = (string) ($notif['target_url'] ?? '');
        if ($targetUrl === '' || !str_starts_with($targetUrl, '/') || str_starts_with($targetUrl, '//')) {
            $targetUrl = '/notifikasi';
        }
        $this->redirect($targetUrl);
    }

    /**
     * Tandai seluruh notifikasi milik pengguna sebagai sudah dibaca (POST /notifikasi/baca-semua).
     */
    public function markAllRead(): void
    {
        Auth::requireAuth();

        $userId = (int) (Auth::id() ?? 0);
        $csrfToken = $this->scalarInput($_POST, '_csrf_token');
        if (!Csrf::validate($csrfToken)) {
            if ($this->wantsJson()) {
                $this->json(['ok' => false, 'error' => 'Token keamanan formulir tidak valid.'], 403);
            }
            Session::setFlash('danger', 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman.');
            $this->redirect('/notifikasi');
            return;
        }

        $markedCount = Notification::markAllRead($userId);

        if ($this->wantsJson()) {
            $this->json([
                'ok'           => true,
                'marked_count' => $markedCount,
                'unread_count' => 0,
            ]);
        }

        if ($markedCount > 0) {
            Session::setFlash('success', "{$markedCount} notifikasi berhasil ditandai sudah dibaca.");
        } else {
            Session::setFlash('info', 'Semua notifikasi Anda sudah berstatus dibaca.');
        }

        $this->redirect('/notifikasi');
    }

    private function scalarInput(array $source, string $key): string
    {
        $val = $source[$key] ?? null;
        if (is_string($val)) {
            return trim($val);
        }
        if (is_int($val) || is_float($val)) {
            return trim((string) $val);
        }
        return '';
    }

    private function wantsJson(): bool
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
        return str_contains($accept, 'application/json') || $xhr === 'xmlhttprequest';
    }
}
