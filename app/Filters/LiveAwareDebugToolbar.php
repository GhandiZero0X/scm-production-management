<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * DebugToolbar wrapper yang melewati injeksi toolbar untuk request
 * partial DOM live refresh (`X-Live-Refresh: 1`) agar respons tetap bersih.
 */
class LiveAwareDebugToolbar extends DebugToolbar
{
    /**
     * @param list<string>|null $arguments
     */
    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($request->getHeaderLine('X-Live-Refresh') === '1') {
            return null;
        }

        return parent::after($request, $response, $arguments);
    }
}
