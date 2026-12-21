<?php

declare(strict_types=1);

namespace App\Modules\D3\Controllers;

use App\Controllers\BaseController;
use App\Modules\D3\Services\D3NotificationService;
use App\Modules\D3\Support\FinancialVisibility;
use Config\Services;

class D3Notifications extends BaseController
{
    private D3NotificationService $notifications;

    public function __construct()
    {
        $this->notifications = new D3NotificationService();
    }

    public function index(): string
    {
        $roleCode = (string) session()->get('role_code');
        $result = $this->notifications->listForUser((int) session()->get('user_id'), $roleCode, 50);
        $ppicData = $roleCode === 'ppic_manager'
            ? FinancialVisibility::sanitize(Services::spbbLanjutan()->getPpicNotifications())
            : ['pending_material' => [], 'spbb_lanjutan' => [], 'near_expiry' => []];

        return view('d3/notifications/index', [
            'title' => 'Notifikasi - PT Jatim Food Nusantara',
            'userName' => session()->get('full_name'),
            'roleCode' => $roleCode,
            'userRole' => session()->get('role_name'),
            'domainCode' => 'D3',
            'activeMenu' => 'd3_notifications',
            'canManage' => $this->hasPermission('d3.production.manage'),
            'canViewWo' => $this->hasPermission('d3.production.manage', 'd3.ppic.manage'),
            'canViewFinancials' => FinancialVisibility::canViewCurrent(),
            'success' => session()->getFlashdata('success'),
            'error' => session()->getFlashdata('error'),
            'events' => $result['events'],
            'unreadCount' => $result['unread_count'],
            'storageAvailable' => $result['storage_available'],
            'notifData' => $ppicData,
            'notifCount' => $result['unread_count'],
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? 'PPIC' : 'Production', 'url' => site_url($roleCode === 'ppic_manager' ? 'dashboard/ppic' : 'dashboard/production')],
                ['label' => 'Notifikasi', 'url' => null],
            ],
        ]);
    }

    public function poll()
    {
        $result = $this->notifications->listForUser(
            (int) session()->get('user_id'),
            (string) session()->get('role_code'),
            50
        );

        return $this->response->setJSON([
            'events' => $result['events'],
            'unread_count' => $result['unread_count'],
            'storage_available' => $result['storage_available'],
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function markRead()
    {
        $key = trim((string) $this->request->getPost('event_key'));
        $ok = $this->notifications->markRead(
            (int) session()->get('user_id'),
            (string) session()->get('role_code'),
            $key
        );

        $result = $this->notifications->listForUser(
            (int) session()->get('user_id'),
            (string) session()->get('role_code'),
            1
        );

        return $this->response->setStatusCode($ok ? 200 : 422)->setJSON([
            'ok' => $ok,
            'unread_count' => $result['unread_count'],
            'csrf_hash' => csrf_hash(),
        ]);
    }

    public function markAllRead()
    {
        $count = $this->notifications->markAllRead(
            (int) session()->get('user_id'),
            (string) session()->get('role_code')
        );

        $result = $this->notifications->listForUser(
            (int) session()->get('user_id'),
            (string) session()->get('role_code'),
            1
        );

        return $this->response->setJSON([
            'ok' => true,
            'marked' => $count,
            'unread_count' => $result['unread_count'],
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }
}
