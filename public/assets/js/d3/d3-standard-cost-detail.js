document.querySelectorAll('.js-toggle-detail-cost').forEach((btn) => {
    const I18N = window.SC_I18N || {};
    btn.addEventListener('click', async () => {
        const ok = await JfnERP.confirm({
            title: btn.dataset.title,
            message: btn.dataset.msg,
            confirmText: I18N.confirm_continue || 'Ya, Lanjutkan',
            variant: 'danger',
        });
        if (!ok) return;

        try {
            const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D3' });
            JfnERP.toast(res.message || I18N.status_updated || 'Status harga standar berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 400);
        } catch (_) {}
    });
});
