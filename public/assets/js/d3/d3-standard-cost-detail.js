document.querySelectorAll('.js-toggle-detail-cost').forEach((btn) => {
    btn.addEventListener('click', async () => {
        const ok = await JfnERP.confirm({
            title: btn.dataset.title,
            message: btn.dataset.msg,
            confirmText: 'Ya, Lanjutkan',
            variant: 'danger',
        });
        if (!ok) return;

        try {
            const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D3' });
            JfnERP.toast(res.message || 'Status harga standar berhasil diperbarui.', 'success');
            setTimeout(() => window.location.reload(), 400);
        } catch (_) {}
    });
});
