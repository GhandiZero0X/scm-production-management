<?php

namespace Config;

use CodeIgniter\Config\AutoloadConfig;

class Autoload extends AutoloadConfig
{
    public $psr4 = [
        APP_NAMESPACE  => APPPATH,
        'Config'       => APPPATH . 'Config',
        'Modules\Core' => APPPATH . 'Modules/Core',
        'Modules\D1'   => APPPATH . 'Modules/D1',
        'Modules\D2'   => APPPATH . 'Modules/D2',
        'Modules\D3'   => APPPATH . 'Modules/D3',
        'Modules\D4'   => APPPATH . 'Modules/D4',
    ];

    public $classmap = [];
    public $files = [];
    public $helpers = ['datetime', 'locale'];
}
