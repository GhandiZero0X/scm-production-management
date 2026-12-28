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
        $events = $result['events'];
        $pendingCount = (int) $result['pending_count'];
        if ($roleCode === 'ppic_manager') {
            $events = array_values(array_filter(
                $events,
                static fn (array $event): bool => ($event['type'] ?? '') !== 'spbb_posted'
            ));
            $pendingCount = count(array_filter(
                $events,
                static fn (array $event): bool => empty($event['is_resolved'])
            ));
        }
        $ppicData = $roleCode === 'ppic_manager'
            ? FinancialVisibility::sanitize(Services::spbbLanjutan()->getPpicNotifications())
            : ['pending_material' => [], 'spbb_lanjutan' => [], 'near_expiry' => []];

        return view('d3/notifications/index', [
            'title' => lang('Production.notifications.title') . ' - PT Jatim Food Nusantara',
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
            'events' => $events,
            'pendingCount' => $pendingCount,
            'notifData' => $ppicData,
            'notifCount' => $pendingCount,
            'breadcrumbs' => [
                ['label' => $roleCode === 'ppic_manager' ? lang('Production.notifications.crumb_ppic') : lang('Production.notifications.crumb_production'), 'url' => site_url($roleCode === 'ppic_manager' ? 'dashboard/ppic' : 'dashboard/production')],
                ['label' => lang('Production.notifications.title'), 'url' => null],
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
            'pending_count' => $result['pending_count'],
            'csrf_hash' => csrf_hash(),
        ]);
    }

    private function hasPermission(string ...$codes): bool
    {
        return array_intersect($codes, session()->get('permissions') ?? []) !== [];
    }
}
