(function () {
    const I18N = window.SC_I18N || {};

    document.querySelectorAll('.js-toggle-standard-cost').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const ok = await JfnERP.confirm({
                title: btn.dataset.title,
                message: btn.dataset.msg,
                confirmText: I18N.confirm_continue || 'Ya, Lanjutkan',
                variant: btn.dataset.variant || 'danger',
            });
            if (!ok) return;

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'PATCH', domain: 'D3' });
                JfnERP.toast(res.message || I18N.status_updated || 'Status harga standar berhasil diperbarui.', 'success');
                setTimeout(() => window.location.reload(), 400);
            } catch (_) {}
        });
    });

    const modalEl = document.getElementById('historyModal');
    const modalSubtitle = document.getElementById('historyModalSubtitle');
    const modalBody = document.getElementById('historyModalBody');
    const bsModal = modalEl && window.bootstrap ? new window.bootstrap.Modal(modalEl) : null;

    function createCell(text, cls) {
        const td = document.createElement('td');
        if (cls) td.className = cls;
        td.textContent = text;
        return td;
    }

    document.querySelectorAll('.js-item-history').forEach((btn) => {
        btn.addEventListener('click', async () => {
            if (!bsModal || !modalBody) return;
            if (modalSubtitle) modalSubtitle.textContent = btn.dataset.itemLabel || '-';

            modalBody.replaceChildren(window.D3Ui.skeletonRow(4, I18N.loading_history || 'Memuat riwayat'));
            bsModal.show();

            try {
                const res = await JfnERP.apiFetch(btn.dataset.url, { method: 'GET', domain: 'D3' });
                const rows = (res.data && Array.isArray(res.data.history)) ? res.data.history : [];
                if (rows.length === 0) {
                    const emptyTr = document.createElement('tr');
                    const emptyTd = createCell(I18N.empty_history || 'Belum ada riwayat perubahan tarif untuk item ini.', 'jfn-empty-state');
                    emptyTd.colSpan = 4;
                    emptyTr.appendChild(emptyTd);
                    modalBody.replaceChildren(emptyTr);
                    return;
                }

                const frag = document.createDocumentFragment();
                rows.forEach((r) => {
                    const tr = document.createElement('tr');
                    const unit = r.unit_code ? ' / ' + r.unit_code : '';
                    const actorTxt = (I18N.by_actor || 'oleh __ACTOR__').replace('__ACTOR__', r.actor_name || '-');
                    tr.appendChild(createCell(JfnERP.formatDate(r.effective_date), 'jfn-num jfn-nowrap'));
                    tr.appendChild(createCell(window.D3Format.rupiah(r.standard_cost) + unit, 'jfn-num fw-bold jfn-nowrap'));
                    tr.appendChild(createCell((window.JfnERP && window.JfnERP.formatDateTimeWib ? window.JfnERP.formatDateTimeWib(r.updated_at, true) + ' WIB' : (r.updated_at || '-')) + ' ' + actorTxt, 'jfn-nowrap'));

                    const statusTd = document.createElement('td');
                    statusTd.className = 'jfn-nowrap';
                    const chip = document.createElement('span');
                    chip.className = r.is_active ? 'jfn-chip jfn-chip-green' : 'jfn-chip jfn-chip-gray';
                    chip.textContent = r.is_active ? (I18N.status_active || 'Aktif') : (I18N.status_inactive || 'Nonaktif');
                    statusTd.appendChild(chip);
                    tr.appendChild(statusTd);

                    frag.appendChild(tr);
                });
                modalBody.replaceChildren(frag);
            } catch (_) {
                const errTr = document.createElement('tr');
                const errTd = createCell(I18N.load_error || 'Gagal memuat riwayat tarif item.', 'jfn-empty-state text-danger');
                errTd.colSpan = 4;
                errTr.appendChild(errTd);
                modalBody.replaceChildren(errTr);
            }
        });
    });
})();
