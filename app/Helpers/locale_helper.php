<?php

declare(strict_types=1);

use App\Filters\LocaleFilter;
use Config\Services;

if (! function_exists('ui_locale')) {
    function ui_locale(): string
    {
        try {
            $langLocale = Services::language()->getLocale();
            if (LocaleFilter::isSupported($langLocale)) {
                return LocaleFilter::normalize($langLocale);
            }
        } catch (\Throwable) {
            // Fallback ke resolusi filter
        }

        return LocaleFilter::resolveLocale();
    }
}

if (! function_exists('ui_html_lang')) {
    function ui_html_lang(): string
    {
        return match (ui_locale()) {
            'en'    => 'en',
            'ja'    => 'ja',
            default => 'id',
        };
    }
}

if (! function_exists('ui_status_label')) {
    function ui_status_label(?string $status): string
    {
        $raw = trim((string) $status);
        if ($raw === '') {
            return '—';
        }

        $map = [
            'draft'                  => 'Common.status.draft',
            'pending'                => 'Common.status.pending',
            'pending approval'       => 'Common.status.pending_approval',
            'pending_approval'       => 'Common.status.pending_approval',
            'pending qc'             => 'Common.status.pending_qc',
            'pending_qc'             => 'Common.status.pending_qc',
            'pending material'       => 'Common.status.pending_material',
            'pending_material'       => 'Common.status.pending_material',
            'menunggu bahan'         => 'Common.status.pending_material',
            'submitted'              => 'Common.status.submitted',
            'requested'              => 'Common.status.requested',
            'approved'               => 'Common.status.approved',
            'rejected'               => 'Common.status.rejected',
            'revision'               => 'Common.status.revision',
            'revisi'                 => 'Common.status.revision',
            'released'               => 'Common.status.released',
            'in progress'            => 'Common.status.in_progress',
            'in_progress'            => 'Common.status.in_progress',
            'rework'                 => 'Common.status.rework',
            'completed'              => 'Common.status.completed',
            'posted'                 => 'Common.status.posted',
            'cancelled'              => 'Common.status.cancelled',
            'canceled'               => 'Common.status.cancelled',
            'dibatalkan'             => 'Common.status.cancelled',
            'closed'                 => 'Common.status.closed',
            'partially delivered'    => 'Common.status.partially_delivered',
            'fully delivered'        => 'Common.status.fully_delivered',
            'siap kirim'             => 'Common.status.ready_to_ship',
            'dalam perjalanan'       => 'Common.status.in_transit',
            'diterima'               => 'Common.status.received',
            'lulus'                  => 'Common.status.passed',
            'tidak_lulus'            => 'Common.status.failed',
            'tidak lulus'            => 'Common.status.failed',
            'hold'                   => 'Common.status.hold',
            'verified defect'        => 'Common.status.verified_defect',
            'aktif'                  => 'Common.status.active',
            'active'                 => 'Common.status.active',
            'nonaktif'               => 'Common.status.inactive',
            'inactive'               => 'Common.status.inactive',
            'perusahaan'             => 'Common.customer_type.perusahaan',
            'umkm'                   => 'Common.customer_type.umkm',
            'aman'                   => 'Common.zone.safe',
            'zona aman'              => 'Common.zone.safe',
            'kuning'                 => 'Common.zone.warning',
            'peringatan'             => 'Common.zone.warning',
            'zona peringatan'        => 'Common.zone.warning',
            'bahaya'                 => 'Common.zone.danger',
            'zona bahaya'            => 'Common.zone.danger',
        ];

        $key = strtolower($raw);
        if (isset($map[$key])) {
            return (string) lang($map[$key]);
        }

        return $raw;
    }
}

if (! function_exists('ui_role_label')) {
    function ui_role_label(string $roleCode, ?string $fallback = null): string
    {
        $code = strtolower(trim($roleCode));
        $known = [
            'admin_master',
            'sales',
            'manager_sales',
            'ppic_manager',
            'production',
            'warehouse',
            'qc_inspector',
            'logistics',
            'manajemen',
        ];

        if (in_array($code, $known, true)) {
            return (string) lang('Nav.roles.' . $code);
        }

        return $fallback !== null && $fallback !== '' ? $fallback : (string) lang('Nav.roles.internal_user');
    }
}

if (! function_exists('ui_warehouse_name')) {
    function ui_warehouse_name(?string $code, ?string $fallback = null): string
    {
        $whCode = strtoupper(trim((string) $code));
        if ($whCode !== '') {
            $key        = 'Admin.warehouses.warehouse_names.' . $whCode;
            $translated = (string) lang($key);
            if ($translated !== $key) {
                return $translated;
            }
        }

        return (string) ($fallback ?? $whCode);
    }
}

if (! function_exists('ui_location_name')) {
    function ui_location_name(?string $code, ?string $fallback = null): string
    {
        $locCode = strtoupper(trim((string) $code));
        if ($locCode !== '') {
            $key        = 'Admin.warehouses.location_names.' . $locCode;
            $translated = (string) lang($key);
            if ($translated !== $key) {
                return $translated;
            }
        }

        return (string) ($fallback ?? $locCode);
    }
}

if (! function_exists('ui_qc_parameter_name')) {
    function ui_qc_parameter_name(?string $code, ?string $fallback = null): string
    {
        $paramCode = strtoupper(trim((string) $code));
        if ($paramCode !== '') {
            $key        = 'QualityLogistics.parameters.names.' . $paramCode;
            $translated = (string) lang($key);
            if ($translated !== $key) {
                return $translated;
            }
        }

        return (string) ($fallback ?? $paramCode);
    }
}

if (! function_exists('ui_js_i18n')) {
    /**
     * @return array<string, mixed>
     */
    function ui_js_i18n(): array
    {
        return [
            'locale'                    => ui_locale(),
            'html_lang'                 => ui_html_lang(),
            'close'                     => lang('Common.actions.close'),
            'cancel'                    => lang('Common.actions.cancel'),
            'continue'                  => lang('Common.actions.continue'),
            'confirm_title'             => lang('Common.confirm.default_title'),
            'confirm_message'           => lang('Common.confirm.default_message'),
            'confirm_ok'                => lang('Common.confirm.default_ok'),
            'processing'                => lang('Common.status.processing'),
            'saving'                    => lang('Common.status.saving'),
            'search_option'             => lang('Common.placeholders.search_option'),
            'select_placeholder'        => lang('Common.placeholders.select'),
            'prev_page'                 => lang('Common.pagination.previous'),
            'next_page'                 => lang('Common.pagination.next'),
            'showing_range'             => lang('Common.pagination.showing_js'),
            'default_item_label'        => lang('Common.pagination.default_item'),
            'chars_counter'             => lang('Common.validation.chars_counter'),
            'required_not_blank'        => lang('Common.validation.required_not_blank'),
            'positive_number_required'  => lang('Common.validation.positive_number'),
            'network_error'             => lang('Common.errors.network_disconnected'),
            'session_expired_title'     => lang('Common.session.expired_title'),
            'session_expired_login_btn' => lang('Common.session.relogin_btn'),
            'session_expired_24h'       => lang('Common.session.expired_24h'),
            'session_expired_other_tab' => lang('Common.session.expired_other_tab'),
            'session_warn_5m'           => lang('Common.session.warn_5m'),
            'http_errors'               => [
                400 => lang('Common.errors.http_400'),
                401 => lang('Common.errors.http_401'),
                403 => lang('Common.errors.http_403'),
                404 => lang('Common.errors.http_404'),
                409 => lang('Common.errors.http_409'),
                422 => lang('Common.errors.http_422'),
                423 => lang('Common.errors.http_423'),
                500 => lang('Common.errors.http_500'),
            ],
            'notifications'             => [
                'title'              => lang('Common.notifications.title'),
                'loading'            => lang('Common.notifications.loading'),
                'empty'              => lang('Common.notifications.empty'),
                'items_suffix'       => lang('Common.notifications.items_suffix'),
                'queue_suffix'       => lang('Common.notifications.queue_suffix'),
                'important'          => lang('Common.notifications.important'),
                'info'               => lang('Common.notifications.info'),
                'resolved'           => lang('Common.notifications.resolved'),
                'action_needed'      => lang('Common.notifications.action_needed'),
                'action_needed_none' => lang('Common.notifications.action_needed_none'),
                'view_detail'        => lang('Common.notifications.view_detail'),
                'close_label'        => lang('Common.notifications.close_label'),
                'manual_close'       => lang('Common.notifications.manual_close'),
                'sec_short'          => lang('Common.time.sec_short'),
                'new_queue'          => lang('Common.notifications.new_queue'),
                'd3_toast'           => [
                    'so_approved'      => lang('Production.notifications.toast_so_approved'),
                    'spbb_posted'      => lang('Production.notifications.toast_spbb_posted'),
                    'qc_pass'          => lang('Production.notifications.toast_qc_pass'),
                    'qc_fail'          => lang('Production.notifications.toast_qc_fail'),
                    'pending_material' => lang('Production.notifications.toast_pending_mat'),
                    'spbb_lanjutan'    => lang('Production.notifications.toast_spbb_lanjutan'),
                    'default'          => lang('Production.notifications.toast_default'),
                ],
            ],
            'theme'                     => [
                'active_prefix'  => lang('Common.settings.active_prefix'),
                'changed_toast'  => lang('Common.settings.theme_changed_toast'),
                'saved_toast'    => lang('Common.settings.theme_saved_toast'),
                'labels'         => [
                    'outdoor' => lang('Common.settings.theme_outdoor_title'),
                    'dark'    => lang('Common.settings.theme_dark_title'),
                    'light'   => lang('Common.settings.theme_light_title'),
                ],
            ],
        ];
    }
}
