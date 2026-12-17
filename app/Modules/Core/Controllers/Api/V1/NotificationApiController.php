<?php

declare(strict_types=1);

namespace Modules\Core\Controllers\Api\V1;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Modules\Core\Services\NotificationService;
use Modules\Core\Traits\ApiResponseTrait;

class NotificationApiController extends BaseController
{
    use ApiResponseTrait;

    private NotificationService $notifications;

    public function __construct(?NotificationService $notifications = null)
    {
        $this->notifications = $notifications ?? Services::coreNotification();
    }

    public function index(): ResponseInterface
    {
        $roleCode = (string) session()->get('role_code');
        $items    = $this->notifications->getForRole($roleCode);
        $badges   = $this->notifications->getBadgesForRole($roleCode);

        return $this->jsonSuccess([
            'count'  => count($items),
            'items'  => $items,
            'badges' => $badges,
        ], 'Notifikasi berhasil dimuat.', 200, 'SYS');
    }
}
