<?php $d3ToastLink = session()->getFlashdata('success_link'); ?>
<?php if (is_array($d3ToastLink) && ! empty($d3ToastLink['url'])): ?>
  <span hidden data-d3-toast-link="<?= esc((string) $d3ToastLink['url'], 'attr') ?>" data-d3-toast-label="<?= esc((string) ($d3ToastLink['label'] ?? 'Lihat dokumen'), 'attr') ?>"></span>
<?php endif; ?>
