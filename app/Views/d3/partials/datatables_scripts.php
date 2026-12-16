<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    if (typeof DataTable === 'undefined') return;
    document.querySelectorAll('table[data-jfn-datatable="true"]').forEach(function (tableEl) {
      const orderCol = parseInt(tableEl.getAttribute('data-dt-order-col') || '0', 10);
      const orderDir = tableEl.getAttribute('data-dt-order-dir') || 'asc';
      const pageLength = parseInt(tableEl.getAttribute('data-dt-page-length') || '10', 10);
      const searching = tableEl.getAttribute('data-dt-searching') !== 'false';
      new DataTable(tableEl, {
        searching: searching,
        pageLength: pageLength,
        lengthMenu: [10, 25, 50, 100],
        order: [[orderCol, orderDir]],
        language: {
          search: 'Cari cepat:',
          lengthMenu: 'Tampilkan _MENU_ data',
          info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
          infoEmpty: 'Tidak ada data',
          infoFiltered: '(disaring dari _MAX_ total data)',
          zeroRecords: 'Tidak ada data yang cocok',
          emptyTable: 'Belum ada data tersedia',
          paginate: { first: 'Awal', previous: 'Sebelumnya', next: 'Berikutnya', last: 'Akhir' }
        },
        columnDefs: [{ targets: 'no-sort', orderable: false }]
      });
    });
  });
</script>
