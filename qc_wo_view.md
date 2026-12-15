<!DOCTYPE html><html lang="id"><head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Inspeksi QC Lini Work Order — Snack Kentang ERP</title>
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <script>
    globalThis.tailwind = globalThis.tailwind || {};
    globalThis.tailwind.config = {
      theme: {
        extend: {
          colors: {
            'erp-bg': '#FFFFFF',
            'erp-surface': '#FFFFFF',
            'erp-border': '#E9E6E0',
            'erp-thead': '#FFFFFF',
            'erp-hover': '#F9FAFB',
            'erp-selected': '#FFF8E6',
            'erp-text': '#2B2622',
            'erp-muted': '#6B645C',
            'erp-disabled': '#D9D5CE',
          },
          fontFamily: {
            sans: ['"Plus Jakarta Sans"', 'sans-serif'],
            mono: ['"JetBrains Mono"', 'monospace'],
          },
        },
      },
    };
  </script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600&amp;family=Plus+Jakarta+Sans:wght@400;500;600;700&amp;display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=block" rel="stylesheet">
  <style>
    :root {
      --bg-page: #FFFFFF;
      --bg-surface: #FFFFFF;
      --border-subtle: #E9E6E0;
      --bg-table-head: #FFFFFF;
      --bg-hover-row: #F9FAFB;
      --bg-selected-row: #FFF8E6;
      --text-primary: #2B2622;
      --text-secondary: #6B645C;
      --grad-gold: linear-gradient(135deg, #F9B115 0%, #E07A15 100%);
      --grad-gold-hover: linear-gradient(135deg, #F4A910 0%, #DA7310 100%);
    }

    * { box-sizing: border-box; }

    html, body {
      margin: 0;
      font-family: 'Plus Jakarta Sans', sans-serif;
      background-color: var(--bg-page);
      color: var(--text-primary);
      font-size: 14px;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
    }

    .font-doc-mono { font-family: 'JetBrains Mono', monospace; font-variant-numeric: tabular-nums; }

    .material-symbols-outlined {
      display: inline-block;
      width: 1em;
      height: 1em;
      line-height: 1 !important;
      box-sizing: content-box;
      overflow: hidden;
      white-space: nowrap;
      direction: ltr;
      vertical-align: middle;
      font-size: 18px;
    }

    [hidden] { display: none !important; }

    .erp-card {
      background: var(--bg-surface);
      border: 1px solid var(--border-subtle);
      border-radius: 12px;
      padding: 20px;
      box-shadow: 0 1px 3px rgba(43, 38, 34, 0.04);
    }

    .btn-base {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 6px;
      border-radius: 8px;
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-weight: 600;
      font-size: 13px;
      height: 38px;
      padding: 0 16px;
      cursor: pointer;
      white-space: nowrap;
      border: 1px solid transparent;
      text-decoration: none;
      transition: background 120ms ease, box-shadow 120ms ease;
    }
    .btn-sm { height: 32px; padding: 0 12px; font-size: 12px; }
    .btn-primary { background: var(--grad-gold); color: #3E2723; box-shadow: 0 1px 2px rgba(224, 122, 21, 0.25); }
    .btn-primary:hover { background: var(--grad-gold-hover); color: #2B1915; }
    .btn-outline { background: #FFFFFF; border-color: var(--border-subtle); color: var(--text-primary); }
    .btn-outline:hover { background: var(--bg-hover-row); }
    .btn-ghost { background: transparent; color: var(--text-secondary); }
    .btn-ghost:hover { background: var(--bg-table-head); color: var(--text-primary); }

    .erp-input {
      width: 100%;
      height: 38px;
      border-radius: 8px;
      border: 1px solid var(--border-subtle);
      background: #FFFFFF;
      color: var(--text-primary);
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 13px;
      padding: 0 12px;
      outline: none;
    }
    .erp-input:focus {
      border: 2px solid #F9B115;
      box-shadow: 0 0 0 3px rgba(249, 177, 21, 0.14);
    }
    .erp-input:disabled, .erp-input[readonly] {
      background: #F9FAFB;
      color: var(--text-secondary);
    }

    .erp-textarea {
      width: 100%;
      border-radius: 8px;
      border: 1px solid var(--border-subtle);
      background: #FFFFFF;
      color: var(--text-primary);
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-size: 13px;
      padding: 10px 12px;
      outline: none;
      resize: vertical;
    }
    .erp-textarea:focus {
      border: 2px solid #F9B115;
      box-shadow: 0 0 0 3px rgba(249, 177, 21, 0.14);
    }

    .nav-item-active {
      background: var(--bg-selected-row);
      color: var(--text-primary);
      font-weight: 700;
      position: relative;
    }
    .nav-item-active::before {
      content: '';
      position: absolute;
      left: 0;
      top: 4px;
      bottom: 4px;
      width: 3px;
      border-radius: 0 3px 3px 0;
      background: var(--grad-gold);
    }

    .chip {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 10px;
      border-radius: 9999px;
      font-size: 12px;
      font-weight: 600;
      line-height: 16px;
      white-space: nowrap;
      border: 1px solid transparent;
    }
    .chip-green { background: #ECFDF5; color: #166534; border-color: #BBF7D0; }
    .chip-amber { background: #FFFBEB; color: #92400E; border-color: #FDE68A; }
    .chip-red { background: #FEF2F2; color: #991B1B; border-color: #FECACA; }
    .chip-gray { background: #F3F4F6; color: #4B5563; border-color: #E5E7EB; }

    .erp-table th {
      background: var(--bg-table-head);
      color: var(--text-primary);
      font-weight: 700;
      font-size: 12px;
      padding: 10px 12px;
      border-bottom: 1px solid var(--border-subtle);
      white-space: nowrap;
    }
    .erp-table td {
      padding: 10px 12px;
      border-bottom: 1px solid var(--border-subtle);
      font-size: 13px;
      color: var(--text-primary);
    }
    .erp-table tbody tr:hover { background: var(--bg-hover-row); }
  </style>
</head>
<body>
  <div class="w-full bg-erp-bg text-erp-text">

    <!-- LEFT SIDEBAR (FIXED) -->
    <aside class="fixed top-0 bottom-0 left-0 w-[260px] z-30 flex flex-col bg-erp-surface border-r border-erp-border">
      <div class="px-5 py-4 border-b border-erp-border flex items-center gap-3 shrink-0">
        <img src="https://lh3.googleusercontent.com/aida/ALJJyrBWxhbnLZV2AZR3gGmLTlUcxkK5bzEuHHTVlE097LAi1s6uroEBjBmfnveF3WlxC_x_hhjTyHqZhZqOA_QLG2JqC98NZnalkRbdrNURlq7zo9nG5fH3FU4DyAv86IKIw_jbQXWsDxDadGiiaLxddXyvZBokgG1wJjHHi6YS06abaLE6bv0r1_seMzXxXGuOw2LRii-obdV4eZj31g5ZkBtHs2Xsy_EVnMdldyFKaYL8hvNTa8r1t55uBvw" alt="Logo Snack Kentang" class="w-9 h-9 rounded-lg object-cover border border-erp-border shrink-0">
        <div class="min-w-0">
          <div class="text-[14px] font-bold text-erp-text leading-tight">Snack Kentang</div>
          <div class="text-[11px] font-medium text-erp-muted leading-tight">PT Jatim Food Nusantara</div>
        </div>
      </div>

      <nav class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-3 flex flex-col gap-4" aria-label="Navigasi Utama">
        <div class="flex flex-col gap-0.5">
          <div class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-erp-muted">PENJUALAN</div>
          <a href="../delivery-order/DeliveryOrderManagement.html" class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] text-erp-muted hover:bg-erp-hover">
            <span class="material-symbols-outlined text-[17px]">local_shipping</span><span>Surat Jalan (DO)</span>
          </a>
        </div>

        <div class="flex flex-col gap-0.5">
          <div class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-erp-muted">PENGENDALIAN MUTU</div>
          <a href="WoQcRequirements.html" class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] text-erp-muted hover:bg-erp-hover">
            <span class="material-symbols-outlined text-[17px]">science</span><span>Kebutuhan WO-QC</span>
          </a>
          <a href="WoLineQcInspection.html" aria-current="page" class="nav-item-active flex items-center gap-2.5 px-3 py-2 rounded-lg text-[13px]">
            <span class="material-symbols-outlined text-[17px]">rule</span><span>Inspeksi QC Lini WO</span>
          </a>
          <a href="InspectionReportManagement.html" class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] text-erp-muted hover:bg-erp-hover">
            <span class="material-symbols-outlined text-[17px]">fact_check</span><span>Laporan Inspeksi (IR)</span>
          </a>
          <a href="ReturnInspectionManagement.html" class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg text-[13px] text-erp-muted hover:bg-erp-hover">
            <span class="material-symbols-outlined text-[17px]">assignment_return</span><span>Inspeksi Retur (IRR)</span>
          </a>
        </div>
      </nav>
    </aside>

    <!-- RIGHT WORKSPACE -->
    <div class="ml-[260px] min-w-0 bg-erp-bg">

      <!-- WHITE TOP BAR -->
      <header class="fixed top-0 left-[260px] right-0 h-[64px] z-20 bg-erp-surface border-b border-erp-border px-6 flex items-center justify-between">
        <div class="min-w-0">
          <div class="text-[12px] text-erp-muted flex items-center gap-1.5">
            <span>Pengendalian Mutu</span>
            <span>/</span>
            <span class="text-erp-text font-medium">Inspeksi QC Lini Work Order</span>
          </div>
          <div class="text-[16px] font-semibold text-erp-text leading-tight truncate">Manajemen Rantai Pasok &amp; Produksi</div>
        </div>

        <div class="flex items-center gap-3 shrink-0">
          <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-full bg-erp-selected border border-[#F9B115] flex items-center justify-center text-[12px] font-bold text-[#3E2723]">SA</div>
            <div class="leading-tight">
              <div class="text-[13px] font-semibold text-erp-text">Siti Aminah</div>
              <div class="text-[11px] text-erp-muted">Inspektur QC</div>
            </div>
          </div>
          <button type="button" class="btn-base btn-ghost btn-sm" title="Keluar">
            <span class="material-symbols-outlined text-[17px]">logout</span>
            <span>Keluar</span>
          </button>
        </div>
      </header>

      <!-- MAIN CONTENT -->
      <main class="pt-[88px] px-6 pb-8 flex flex-col gap-4">

        <!-- Page Title & Actions -->
        <div class="flex flex-wrap items-center justify-between gap-4">
          <div class="min-w-0">
            <h1 class="text-[28px] font-bold text-erp-text leading-tight">Inspeksi QC Lini Work Order</h1>
            <p class="text-[14px] text-erp-muted mt-0.5">
              Pemeriksaan mutu in-process pada lini WO L1 Penggorengan, WO L2 Pembumbuan, dan WO L3 Pengemasan berdasarkan master parameter QC.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button" class="btn-base btn-outline">
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">download</span>
              <span>Unduh CSV</span>
            </button>
            <button type="button" class="btn-base bg-erp-surface border-[#FECACA] text-[#B91C1C] hover:bg-[#FEF2F2]">
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">picture_as_pdf</span>
              <span>Unduh PDF</span>
            </button>
          </div>
        </div>

        <!-- Primary Form Card -->
        <section class="erp-card flex flex-col gap-4">

          <!-- Tabs Bar -->
          <div role="tablist" aria-label="Alur Inspeksi QC Lini Work Order" class="flex items-center gap-6 border-b border-erp-border">
            <button role="tab" id="tab-input-qci" aria-selected="true" aria-controls="panel-input-qci" tabindex="0" onclick="switchTab(&#39;input-qci&#39;)" class="qci-tab inline-flex items-center gap-2 pb-3 border-b-2 border-[#E07A15] text-erp-text text-[13px] font-bold whitespace-nowrap">
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">rule</span>
              <span>Input Inspeksi WO</span>
            </button>

            <button role="tab" id="tab-recheck-qci" aria-selected="false" aria-controls="panel-recheck-qci" tabindex="-1" onclick="switchTab(&#39;recheck-qci&#39;)" class="qci-tab inline-flex items-center gap-2 pb-3 border-b-2 border-transparent text-erp-muted hover:text-erp-text text-[13px] font-medium whitespace-nowrap">
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">replay</span>
              <span>Perlu Inspeksi Ulang</span>
              <span id="recheck-counter" class="px-2 py-0.5 rounded-full text-[11px] font-bold tabular-nums" style="background: linear-gradient(135deg,#F9B115 0%,#E07A15 100%); color: #3E2723;">2</span>
            </button>

            <button role="tab" id="tab-history-qci" aria-selected="false" aria-controls="panel-history-qci" tabindex="-1" onclick="switchTab(&#39;history-qci&#39;)" class="qci-tab inline-flex items-center gap-2 pb-3 border-b-2 border-transparent text-erp-muted hover:text-erp-text text-[13px] font-medium whitespace-nowrap">
              <span class="material-symbols-outlined text-[17px]" aria-hidden="true">assignment</span>
              <span>Daftar &amp; Riwayat QCI</span>
            </button>
          </div>

          <!-- TAB PANEL 1: Input Inspeksi WO -->
          <div role="tabpanel" id="panel-input-qci" aria-labelledby="tab-input-qci" class="flex flex-col gap-4">

            <!-- HEADER -->
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-erp-border">
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded text-[11px] font-bold uppercase" style="background: linear-gradient(135deg,#F9B115 0%,#E07A15 100%); color: #3E2723;">DATA UTAMA</span>
                <h2 class="text-[16px] font-semibold text-erp-text">Data Utama Inspeksi Work Order</h2>
              </div>
              <span class="text-[12px] text-erp-muted">Referensi Work Order, Urutan Cek &amp; Nomor Dokumen QCI</span>
            </div>

            <!-- 4-Column Metadata Grid -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 pb-4 border-b border-erp-border">
              <label class="flex flex-col gap-1 md:col-span-2">
                <span class="text-[12px] font-semibold text-erp-text">Work Order (WO) &amp; Referensi PRO</span>
                <select id="wo-select" onchange="onWoChange()" class="erp-input">
                  <option value="L1" data-wo="WO-L1-0089" data-pro="PRO-202612-0088" data-seq="1" data-qci="QCI-202612-0045">WO-L1-0089 • Penggorengan — PRO-202612-0088 (Keripik Kentang Original)</option>
                  <option value="L2" data-wo="WO-L2-0090" data-pro="PRO-202612-0088" data-seq="1" data-qci="QCI-202612-0046">WO-L2-0090 • Pembumbuan — PRO-202612-0088 (Keripik Kentang Original)</option>
                  <option value="L3" data-wo="WO-L3-0091" data-pro="PRO-202612-0088" data-seq="1" data-qci="QCI-202612-0047">WO-L3-0091 • Pengemasan — PRO-202612-0088 (Keripik Kentang Original)</option>
                </select>
                <span class="text-[12px] text-erp-muted">Memilih WO otomatis memuat parameter mutu aktif sesuai lini (WO_L1 / WO_L2 / WO_L3).</span>
              </label>

              <label class="flex flex-col gap-1">
                <span class="text-[12px] font-semibold text-erp-text">Urutan &amp; Waktu Cek</span>
                <input id="input-seq-time" type="text" value="Cek ke-1 • 14/12/2026 08:30" readonly class="erp-input font-doc-mono">
              </label>

              <label class="flex flex-col gap-1">
                <span class="text-[12px] font-semibold text-erp-text">Nomor Inspeksi</span>
                <input id="input-qci-number" type="text" value="QCI-202612-0045" readonly class="erp-input font-doc-mono font-semibold">
              </label>
            </div>

            <!-- Compact Stage & Consumable Info Strip -->
            <div class="flex flex-wrap items-center justify-between gap-3 pb-1">
              <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Pilih Tahap Lini WO">
                <button type="button" id="stage-pill-L1" onclick="selectStage(&#39;L1&#39;)" class="px-3 py-1.5 rounded-full text-[12px] font-bold border border-[#E07A15] bg-erp-selected text-[#3E2723] transition">
                  WO L1 – Penggorengan
                </button>
                <button type="button" id="stage-pill-L2" onclick="selectStage(&#39;L2&#39;)" class="px-3 py-1.5 rounded-full text-[12px] font-medium border border-erp-border bg-erp-surface text-erp-muted hover:bg-erp-hover transition">
                  WO L2 – Pembumbuan
                </button>
                <button type="button" id="stage-pill-L3" onclick="selectStage(&#39;L3&#39;)" class="px-3 py-1.5 rounded-full text-[12px] font-medium border border-erp-border bg-erp-surface text-erp-muted hover:bg-erp-hover transition">
                  WO L3 – Pengemasan
                </button>
              </div>

              <div class="chip chip-gray">
                <span class="material-symbols-outlined text-[15px] text-erp-muted" aria-hidden="true">lock</span>
                <span>Consumables WO-QC (Terkunci): Plastik Sampel 5 Pcs • Label Karantina 2 Pcs</span>
              </div>
            </div>

            <!-- DETAILS: Parameter Pemeriksaan Mutu -->
            <div class="flex flex-col gap-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                  <span class="px-2 py-0.5 rounded bg-erp-thead border border-erp-border text-erp-text text-[11px] font-bold uppercase">RINCIAN</span>
                  <h2 class="text-[16px] font-semibold text-erp-text">Parameter Pemeriksaan Mutu</h2>
                </div>
                <span class="text-[12px] text-erp-muted">Semua parameter bertanda Wajib harus lulus agar status WO otomatis LULUS.</span>
              </div>

              <!-- Dynamic 2-column Parameter Cards Grid -->
              <div id="parameter-cards-grid" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
            </div>

            <!-- Evaluation & Findings Section -->
            <div class="p-4 rounded-xl border border-erp-border bg-erp-surface flex flex-col gap-3">
              <!-- Conditional Red Alert Banner -->
              <div id="fail-alert-banner" class="p-3.5 rounded-lg bg-[#FEF2F2] border border-[#FECACA] text-[#991B1B] flex items-start gap-2.5">
                <span class="material-symbols-outlined text-[18px] shrink-0 mt-0.5" aria-hidden="true">lock</span>
                <div class="flex flex-col gap-0.5">
                  <p class="text-[13px] font-semibold">Parameter Wajib Tidak Memenuhi Standar — Status Otomatis TIDAK LULUS</p>
                  <p class="text-[12px]">Lanjut ke WO berikutnya / PRO Result ditahan hingga perbaikan selesai dan inspeksi ulang dinyatakan LULUS. Catatan temuan wajib diisi.</p>
                </div>
              </div>

              <!-- Textarea Catatan Temuan QC -->
              <label class="flex flex-col gap-1.5">
                <span class="text-[12px] font-semibold text-erp-text">
                  Catatan Temuan QC <span id="notes-required-star" class="text-[#B91C1C]">*</span>
                </span>
                <textarea id="input-qc-notes" rows="2" oninput="evaluateInspection()" placeholder="Jelaskan temuan ketidaksesuaian dan instruksi perbaikan pada lini WO..." class="erp-textarea"></textarea>
                <span id="notes-validation-hint" class="text-[12px] text-[#991B1B]">Wajib diisi apabila status otomatis TIDAK LULUS sebelum melakukan posting.</span>
              </label>

              <!-- Summary Output Bar -->
              <div class="border-t border-erp-border pt-3 flex flex-wrap justify-between items-center gap-2">
                <span id="evaluation-summary-text" class="text-[13px] font-semibold text-erp-text">
                  Ringkasan Evaluasi: 2 dari 3 Parameter Wajib Lulus
                </span>
                <span id="evaluation-status-chip" class="chip chip-red">
                  Status Otomatis: TIDAK LULUS
                </span>
              </div>
            </div>

            <!-- Form Footer Action -->
            <div class="flex flex-wrap items-center justify-end gap-3 pt-1">
              <button type="button" id="btn-post-qci" onclick="openConfirmModal()" disabled class="btn-base btn-primary opacity-50 cursor-not-allowed">
                <span class="material-symbols-outlined text-[17px]" aria-hidden="true">send</span>
                <span>Posting Hasil Inspeksi WO</span>
              </button>
            </div>
          </div>

          <!-- TAB PANEL 2: Perlu Inspeksi Ulang -->
          <div role="tabpanel" id="panel-recheck-qci" aria-labelledby="tab-recheck-qci" hidden class="flex flex-col gap-4">
            <div>
              <h2 class="text-[16px] font-semibold text-erp-text">Antrean Perlu Inspeksi Ulang</h2>
              <p class="text-[13px] text-erp-muted">
                Work Order yang sebelumnya berstatus TIDAK LULUS dan menunggu verifikasi ulang (urutan cek berikutnya).
              </p>
            </div>

            <div class="border border-erp-border rounded-lg overflow-x-auto">
              <table class="w-full text-left border-collapse erp-table">
                <thead>
                  <tr>
                    <th scope="col">Nomor QCI Terakhir</th>
                    <th scope="col">Work Order &amp; PRO</th>
                    <th scope="col">Tahap WO</th>
                    <th scope="col">Urutan Cek</th>
                    <th scope="col">Catatan Temuan</th>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0044</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L1-0087 • Penggorengan</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0085 • Keripik Kentang Original</div>
                    </td>
                    <td class="whitespace-nowrap">WO L1 – Penggorengan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-1</td>
                    <td class="text-erp-muted">Kadar air 2,40% di atas batas 2,00%</td>
                    <td class="whitespace-nowrap"><span class="chip chip-red">TIDAK LULUS</span></td>
                    <td class="text-right whitespace-nowrap">
                      <button type="button" onclick="startRecheck(&#39;L1&#39;, &#39;WO-L1-0087&#39;, &#39;PRO-202612-0085&#39;, 2, &#39;QCI-202612-0048&#39;)" class="btn-base btn-primary btn-sm">Inspeksi Ulang (Cek ke-2)</button>
                    </td>
                  </tr>
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0041</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L3-0082 • Pengemasan</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0081 • Keripik Kentang Balado</div>
                    </td>
                    <td class="whitespace-nowrap">WO L3 – Pengemasan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-1</td>
                    <td class="text-erp-muted">Berat per pak 96,50 gram</td>
                    <td class="whitespace-nowrap"><span class="chip chip-red">TIDAK LULUS</span></td>
                    <td class="text-right whitespace-nowrap">
                      <button type="button" onclick="startRecheck(&#39;L3&#39;, &#39;WO-L3-0082&#39;, &#39;PRO-202612-0081&#39;, 2, &#39;QCI-202612-0049&#39;)" class="btn-base btn-primary btn-sm">Inspeksi Ulang (Cek ke-2)</button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <!-- TAB PANEL 3: Daftar & Riwayat QCI -->
          <div role="tabpanel" id="panel-history-qci" aria-labelledby="tab-history-qci" hidden class="flex flex-col gap-4">
            <div>
              <h2 class="text-[16px] font-semibold text-erp-text">Daftar &amp; Riwayat Inspeksi QC Lini WO</h2>
              <p class="text-[13px] text-erp-muted">
                Seluruh riwayat pemeriksaan mutu in-process lintas lini WO L1, WO L2, dan WO L3.
              </p>
            </div>

            <div class="border border-erp-border rounded-lg overflow-x-auto">
              <table class="w-full text-left border-collapse erp-table">
                <thead>
                  <tr>
                    <th scope="col">Nomor QCI</th>
                    <th scope="col">Work Order &amp; PRO</th>
                    <th scope="col">Tahap</th>
                    <th scope="col">Cek Ke-</th>
                    <th scope="col">Ringkasan Parameter</th>
                    <th scope="col">Inspektur &amp; Waktu</th>
                    <th scope="col">Status</th>
                  </tr>
                </thead>
                <tbody id="history-table-body">
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0044</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L1-0087</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0085</div>
                    </td>
                    <td class="whitespace-nowrap">L1 • Penggorengan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-1</td>
                    <td class="text-erp-muted">Kadar Air 2,40% • Warna OK</td>
                    <td class="whitespace-nowrap">
                      <div class="text-erp-text font-medium">Siti Aminah</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">14/12/2026 07:45</div>
                    </td>
                    <td class="whitespace-nowrap"><span class="chip chip-red">TIDAK LULUS</span></td>
                  </tr>
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0043</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L2-0086</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0084</div>
                    </td>
                    <td class="whitespace-nowrap">L2 • Pembumbuan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-1</td>
                    <td class="text-erp-muted">Kerataan: Merata • Organoleptik: Lulus</td>
                    <td class="whitespace-nowrap">
                      <div class="text-erp-text font-medium">Siti Aminah</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">14/12/2026 07:10</div>
                    </td>
                    <td class="whitespace-nowrap"><span class="chip chip-green">LULUS</span></td>
                  </tr>
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0042</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L3-0083</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0083</div>
                    </td>
                    <td class="whitespace-nowrap">L3 • Pengemasan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-2</td>
                    <td class="text-erp-muted">Segel: Lulus • Berat: 102,40 gram • Visual: OK</td>
                    <td class="whitespace-nowrap">
                      <div class="text-erp-text font-medium">Siti Aminah</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">13/12/2026 16:20</div>
                    </td>
                    <td class="whitespace-nowrap"><span class="chip chip-green">LULUS</span></td>
                  </tr>
                  <tr>
                    <td class="font-doc-mono font-semibold whitespace-nowrap">QCI-202612-0041</td>
                    <td>
                      <div class="font-doc-mono font-semibold text-erp-text">WO-L3-0082</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">PRO-202612-0081</div>
                    </td>
                    <td class="whitespace-nowrap">L3 • Pengemasan</td>
                    <td class="font-doc-mono whitespace-nowrap">Cek ke-1</td>
                    <td class="text-erp-muted">Segel: Lulus • Berat: 96,50 gram • Visual: OK</td>
                    <td class="whitespace-nowrap">
                      <div class="text-erp-text font-medium">Siti Aminah</div>
                      <div class="font-doc-mono text-[12px] text-erp-muted">13/12/2026 15:05</div>
                    </td>
                    <td class="whitespace-nowrap"><span class="chip chip-red">TIDAK LULUS</span></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

        </section>
      </main>
    </div>
  </div>

  <!-- Confirmation Modal -->
  <div id="modal-confirm-post" hidden role="dialog" aria-modal="true" aria-labelledby="modal-confirm-title" class="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
    <div class="w-full max-w-lg rounded-xl bg-erp-surface border border-erp-border p-5 flex flex-col gap-4 shadow-xl">
      <div class="flex items-start justify-between gap-3 pb-3 border-b border-erp-border">
        <div class="flex items-center gap-2.5">
          <span class="w-9 h-9 rounded-full bg-[#FFFBEB] border border-[#FDE68A] text-[#92400E] flex items-center justify-center shrink-0">
            <span class="material-symbols-outlined text-[18px]" aria-hidden="true">rule</span>
          </span>
          <div>
            <h3 id="modal-confirm-title" class="text-[16px] font-semibold text-erp-text">Konfirmasi Posting Inspeksi QC WO</h3>
            <p class="text-[12px] text-erp-muted">Status QC pada Work Order akan diperbarui secara otomatis.</p>
          </div>
        </div>
        <button type="button" onclick="closeConfirmModal()" aria-label="Tutup dialog" class="p-1 rounded-lg text-erp-muted hover:bg-erp-hover">
          <span class="material-symbols-outlined text-[18px]" aria-hidden="true">close</span>
        </button>
      </div>

      <div class="flex flex-col gap-3">
        <div class="p-3.5 rounded-lg bg-erp-thead border border-erp-border flex flex-col gap-1">
          <span class="text-[11px] font-semibold uppercase text-erp-muted">Dokumen &amp; Work Order</span>
          <span id="confirm-doc-info" class="text-[13px] font-semibold text-erp-text font-doc-mono">QCI-202612-0045 • WO-L1-0089 / PRO-202612-0088</span>
          <span id="confirm-seq-info" class="text-[12px] text-erp-muted">Urutan Pemeriksaan: Cek ke-1</span>
        </div>

        <div class="p-3.5 rounded-lg bg-erp-thead border border-erp-border flex flex-col gap-1.5">
          <span class="text-[11px] font-semibold uppercase text-erp-muted">Hasil Parameter Pemeriksaan Mutu</span>
          <div id="confirm-params-list" class="flex flex-col gap-1 text-[12.5px] text-erp-text"></div>
        </div>

        <div class="p-3.5 rounded-lg bg-erp-thead border border-erp-border flex flex-col gap-1.5">
          <div class="flex items-center justify-between gap-2">
            <span class="text-[11px] font-semibold uppercase text-erp-muted">Status Otomatis</span>
            <span id="confirm-status-chip" class="chip chip-red">TIDAK LULUS</span>
          </div>
          <p id="confirm-notes-text" class="text-[12px] text-erp-muted pt-1 border-t border-erp-border">Catatan Temuan: —</p>
        </div>
      </div>

      <div class="flex items-center justify-end gap-3 pt-2 border-t border-erp-border">
        <button type="button" onclick="closeConfirmModal()" class="btn-base btn-outline">Periksa Kembali</button>
        <button type="button" onclick="submitConfirmedQci()" class="btn-base btn-primary">
          <span class="material-symbols-outlined text-[17px]" aria-hidden="true">check</span>
          <span>Ya, Posting Sekarang</span>
        </button>
      </div>
    </div>
  </div>

  <script>
    var stageConfigs = {
      L1: {
        label: 'WO L1 – Penggorengan',
        shortStage: 'L1 • Penggorengan',
        params: [
          {
            id: 'QCP-L1-01',
            order: 1,
            name: 'Kadar Air Keripik (%)',
            desc: 'Memastikan kadar air keripik matang maksimal 2,00% agar tetap renyah dan tahan simpan.',
            type: 'NUMERIC_MAX',
            ruleLabel: 'Maksimal: ≤ 2,00 %',
            max: 2.0,
            unit: '%',
            defaultValue: 2.35,
            value: '2.35',
            note: ''
          },
          {
            id: 'QCP-L1-02',
            order: 2,
            name: 'Warna & Kematangan',
            desc: 'Memastikan keripik tidak gosong, dan tidak pucat.',
            type: 'BOOLEAN_STATUS',
            passLabel: 'OK',
            failLabel: 'Tidak OK',
            value: 'OK',
            note: ''
          }
        ]
      },
      L2: {
        label: 'WO L2 – Pembumbuan',
        shortStage: 'L2 • Pembumbuan',
        params: [
          {
            id: 'QCP-L2-01',
            order: 1,
            name: 'Kerataan Bumbu',
            desc: 'Memastikan bumbu menempel merata pada keripik dan tidak menggumpal.',
            type: 'BOOLEAN_STATUS',
            passLabel: 'Merata',
            failLabel: 'Tidak Merata',
            value: 'Merata',
            note: ''
          },
          {
            id: 'QCP-L2-02',
            order: 2,
            name: 'Organoleptik (Rasa & Kerenyahan)',
            desc: 'Memastikan rasa dan aroma sesuai sampel acuan.',
            type: 'BOOLEAN_STATUS',
            passLabel: 'Lulus',
            failLabel: 'Tidak Lulus',
            value: 'Lulus',
            note: ''
          }
        ]
      },
      L3: {
        label: 'WO L3 – Pengemasan',
        shortStage: 'L3 • Pengemasan',
        params: [
          {
            id: 'QCP-L3-01',
            order: 1,
            name: 'Kerapatan Segel',
            desc: 'Memastikan kemasan tertutup rapat dan tidak bocor.',
            type: 'BOOLEAN_STATUS',
            passLabel: 'Lulus',
            failLabel: 'Bocor',
            value: 'Lulus',
            note: ''
          },
          {
            id: 'QCP-L3-02',
            order: 2,
            name: 'Berat per Pak (gram)',
            desc: 'Memastikan berat produk minimal 100,00 gram per pak sesuai standar mutu.',
            type: 'NUMERIC_MIN',
            ruleLabel: 'Minimal: ≥ 100,00 gram',
            min: 100,
            unit: 'gram',
            defaultValue: 102.00,
            value: '102.00',
            note: ''
          },
          {
            id: 'QCP-L3-03',
            order: 3,
            name: 'Visual Kemasan & Integritas Gas',
            desc: 'Memastikan kemasan utuh dan tidak penyok.',
            type: 'BOOLEAN_STATUS',
            passLabel: 'OK',
            failLabel: 'Tidak OK',
            value: 'OK',
            note: ''
          }
        ]
      }
    };

    var currentStage = 'L1';
    var currentWoCode = 'WO-L1-0089';
    var currentProCode = 'PRO-202612-0088';
    var currentSeq = 1;
    var currentQciCode = 'QCI-202612-0045';

    function switchTab(tabKey) {
      var tabs = [
        { key: 'input-qci', btn: 'tab-input-qci', panel: 'panel-input-qci' },
        { key: 'recheck-qci', btn: 'tab-recheck-qci', panel: 'panel-recheck-qci' },
        { key: 'history-qci', btn: 'tab-history-qci', panel: 'panel-history-qci' }
      ];
      for (var i = 0; i < tabs.length; i++) {
        var t = tabs[i];
        var btnEl = document.getElementById(t.btn);
        var panelEl = document.getElementById(t.panel);
        var active = (t.key === tabKey);
        btnEl.setAttribute('aria-selected', active ? 'true' : 'false');
        btnEl.setAttribute('tabindex', active ? '0' : '-1');
        if (active) {
          btnEl.classList.add('border-[#E07A15]', 'text-erp-text', 'font-bold');
          btnEl.classList.remove('border-transparent', 'text-erp-muted', 'font-medium');
          panelEl.removeAttribute('hidden');
        } else {
          btnEl.classList.remove('border-[#E07A15]', 'text-erp-text', 'font-bold');
          btnEl.classList.add('border-transparent', 'text-erp-muted', 'font-medium');
          panelEl.setAttribute('hidden', '');
        }
      }
    }

    function updateStagePills() {
      var stages = ['L1', 'L2', 'L3'];
      for (var i = 0; i < stages.length; i++) {
        var st = stages[i];
        var pill = document.getElementById('stage-pill-' + st);
        if (!pill) continue;
        if (st === currentStage) {
          pill.className = 'px-3 py-1.5 rounded-full text-[12px] font-bold border border-[#E07A15] bg-erp-selected text-[#3E2723] transition';
        } else {
          pill.className = 'px-3 py-1.5 rounded-full text-[12px] font-medium border border-erp-border bg-erp-surface text-erp-muted hover:bg-erp-hover transition';
        }
      }
    }

    function onWoChange() {
      var sel = document.getElementById('wo-select');
      var opt = sel.options[sel.selectedIndex];
      currentStage = sel.value;
      currentWoCode = opt.getAttribute('data-wo');
      currentProCode = opt.getAttribute('data-pro');
      currentSeq = parseInt(opt.getAttribute('data-seq'), 10) || 1;
      currentQciCode = opt.getAttribute('data-qci');

      document.getElementById('input-seq-time').value = 'Cek ke-' + currentSeq + ' • 14/12/2026 08:30';
      document.getElementById('input-qci-number').value = currentQciCode;
      updateStagePills();
      renderParameterCards();
      evaluateInspection();
    }

    function selectStage(stage) {
      var sel = document.getElementById('wo-select');
      sel.value = stage;
      onWoChange();
    }

    function startRecheck(stage, woCode, proCode, seq, nextQci) {
      var sel = document.getElementById('wo-select');
      sel.value = stage;
      currentStage = stage;
      currentWoCode = woCode;
      currentProCode = proCode;
      currentSeq = seq;
      currentQciCode = nextQci;

      document.getElementById('input-seq-time').value = 'Cek ke-' + seq + ' • 14/12/2026 09:05';
      document.getElementById('input-qci-number').value = nextQci;
      updateStagePills();
      renderParameterCards();
      evaluateInspection();
      switchTab('input-qci');
    }

    function checkParamPass(param) {
      if (param.type === 'BOOLEAN_STATUS') {
        return param.value === param.passLabel;
      }
      var num = parseFloat(param.value);
      if (isNaN(num)) return { pass: false, label: 'Belum Diisi' };
      if (param.type === 'NUMERIC_RANGE') {
        var ok = num >= param.min && num <= param.max;
        return { pass: ok, label: ok ? 'Memenuhi Standar' : 'Di Luar Standar' };
      }
      if (param.type === 'NUMERIC_MAX') {
        var okMax = num <= param.max;
        return { pass: okMax, label: okMax ? 'Memenuhi Standar' : 'Di Atas Standar' };
      }
      if (param.type === 'NUMERIC_MIN') {
        var okMin = num >= param.min;
        return { pass: okMin, label: okMin ? 'Memenuhi Standar' : 'Di Bawah Standar' };
      }
      return { pass: true, label: 'Memenuhi Standar' };
    }

    function renderParameterCards() {
      var grid = document.getElementById('parameter-cards-grid');
      var cfg = stageConfigs[currentStage];
      grid.innerHTML = '';

      for (var i = 0; i < cfg.params.length; i++) {
        var p = cfg.params[i];
        var card = document.createElement('div');
        card.className = 'p-4 rounded-xl bg-erp-surface border border-erp-border flex flex-col justify-between gap-3';

        var headerHtml =
          '<div class="flex flex-col gap-1">' +
            '<div class="flex items-center justify-between gap-2">' +
              '<span class="font-doc-mono text-[11px] font-semibold text-erp-muted">' + p.id + '</span>' +
              '<span class="chip chip-amber !text-[11px] !py-0.5 !px-2">Wajib</span>' +
            '</div>' +
            '<p class="text-[14px] font-semibold text-erp-text">' + p.order + '. ' + p.name + '</p>' +
            '<p class="text-[12px] text-erp-muted">' + p.desc + '</p>' +
          '</div>';

        var controlHtml = '';
        if (p.type === 'BOOLEAN_STATUS') {
          var isPass = p.value === p.passLabel;
          var passCls = isPass
            ? 'flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg border border-[#BBF7D0] bg-[#ECFDF5] text-[#166534] font-semibold text-[13px]'
            : 'flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg border border-erp-border bg-erp-surface text-erp-muted hover:bg-erp-hover font-semibold text-[13px]';
          var failCls = !isPass
            ? 'flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg border border-[#FECACA] bg-[#FEF2F2] text-[#991B1B] font-semibold text-[13px]'
            : 'flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-lg border border-erp-border bg-erp-surface text-erp-muted hover:bg-erp-hover font-semibold text-[13px]';

          controlHtml =
            '<div class="grid grid-cols-2 gap-2.5" role="group" aria-label="' + p.name + '">' +
              '<button type="button" onclick="setBoolParam(' + i + ', \'' + p.passLabel + '\')" aria-pressed="' + (isPass ? 'true' : 'false') + '" class="' + passCls + '">' +
                '<span class="material-symbols-outlined text-[18px]" ' + (isPass ? 'style="font-variation-settings: \'FILL\' 1;"' : '') + ' aria-hidden="true">check_circle</span>' +
                '<span>' + p.passLabel + '</span>' +
              '</button>' +
              '<button type="button" onclick="setBoolParam(' + i + ', \'' + p.failLabel + '\')" aria-pressed="' + (!isPass ? 'true' : 'false') + '" class="' + failCls + '">' +
                '<span class="material-symbols-outlined text-[18px]" ' + (!isPass ? 'style="font-variation-settings: \'FILL\' 1;"' : '') + ' aria-hidden="true">cancel</span>' +
                '<span>' + p.failLabel + '</span>' +
              '</button>' +
            '</div>';
        } else {
          var evalRes = checkParamPass(p);
          var badgeCls = evalRes.pass ? 'chip chip-green' : 'chip chip-red';
          controlHtml =
            '<div class="flex flex-col gap-2">' +
              '<div class="flex items-center justify-between gap-2">' +
                '<span class="chip chip-gray !text-[11px] font-doc-mono">' + p.ruleLabel + '</span>' +
                '<span id="param-badge-' + i + '" class="' + badgeCls + '">' + evalRes.label + '</span>' +
              '</div>' +
              '<div class="flex items-center gap-2">' +
                '<input type="number" step="0.01" value="' + p.value + '" oninput="setNumParam(' + i + ', this.value)" class="erp-input font-doc-mono text-right font-semibold" aria-label="' + p.name + '">' +
                '<span class="text-[12px] font-semibold text-erp-muted shrink-0">' + p.unit + '</span>' +
              '</div>' +
            '</div>';
        }

        var noteHtml =
          '<input type="text" value="' + p.note + '" oninput="setParamNote(' + i + ', this.value)" placeholder="Catatan parameter (opsional)..." class="erp-input !h-[34px] text-[12px]">';

        card.innerHTML = headerHtml + '<div class="flex flex-col gap-2.5">' + controlHtml + noteHtml + '</div>';
        grid.appendChild(card);
      }
    }

    function setBoolParam(idx, val) {
      stageConfigs[currentStage].params[idx].value = val;
      renderParameterCards();
      evaluateInspection();
    }

    function setNumParam(idx, val) {
      var p = stageConfigs[currentStage].params[idx];
      p.value = val;
      var evalRes = checkParamPass(p);
      var bdg = document.getElementById('param-badge-' + idx);
      if (bdg) {
        bdg.className = evalRes.pass ? 'chip chip-green' : 'chip chip-red';
        bdg.textContent = evalRes.label;
      }
      evaluateInspection();
    }

    function setParamNote(idx, val) {
      stageConfigs[currentStage].params[idx].note = val;
    }

    function evaluateInspection() {
      var params = stageConfigs[currentStage].params;
      var passCount = 0;
      for (var i = 0; i < params.length; i++) {
        var res = checkParamPass(params[i]);
        var isOk = (typeof res === 'boolean') ? res : res.pass;
        if (isOk) passCount++;
      }

      var allPass = (passCount === params.length);
      var failBanner = document.getElementById('fail-alert-banner');
      var star = document.getElementById('notes-required-star');
      var hint = document.getElementById('notes-validation-hint');
      var summaryText = document.getElementById('evaluation-summary-text');
      var statusChip = document.getElementById('evaluation-status-chip');
      var notesVal = document.getElementById('input-qc-notes').value.trim();
      var submitBtn = document.getElementById('btn-post-qci');

      summaryText.textContent = 'Ringkasan Evaluasi: ' + passCount + ' dari ' + params.length + ' Parameter Wajib Lulus';

      if (allPass) {
        failBanner.setAttribute('hidden', '');
        star.setAttribute('hidden', '');
        hint.setAttribute('hidden', '');
        statusChip.className = 'chip chip-green';
        statusChip.textContent = 'Status Otomatis: LULUS';
        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
      } else {
        failBanner.removeAttribute('hidden');
        star.removeAttribute('hidden');
        statusChip.className = 'chip chip-red';
        statusChip.textContent = 'Status Otomatis: TIDAK LULUS';

        var needsNotes = notesVal.length === 0;
        if (needsNotes) {
          hint.removeAttribute('hidden');
        } else {
          hint.setAttribute('hidden', '');
        }
        submitBtn.disabled = needsNotes;
        submitBtn.classList.toggle('opacity-50', needsNotes);
        submitBtn.classList.toggle('cursor-not-allowed', needsNotes);
      }

      return { allPass: allPass, passCount: passCount, total: params.length };
    }

    function openConfirmModal() {
      var ev = evaluateInspection();
      var params = stageConfigs[currentStage].params;
      var notesVal = document.getElementById('input-qc-notes').value.trim();

      document.getElementById('confirm-doc-info').textContent = currentQciCode + ' • ' + currentWoCode + ' / ' + currentProCode;
      document.getElementById('confirm-seq-info').textContent = 'Urutan Pemeriksaan: Cek ke-' + currentSeq + ' (' + stageConfigs[currentStage].label + ')';

      var listEl = document.getElementById('confirm-params-list');
      listEl.innerHTML = '';
      for (var i = 0; i < params.length; i++) {
        var p = params[i];
        var res = checkParamPass(p);
        var isOk = (typeof res === 'boolean') ? res : res.pass;
        var valDisplay = p.type === 'BOOLEAN_STATUS'
          ? p.value
          : (parseFloat(p.value) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + p.unit;
        var row = document.createElement('div');
        row.className = 'flex items-center justify-between gap-2';
        row.innerHTML =
          '<span>' + p.order + '. ' + p.name + '</span>' +
          '<span class="font-doc-mono font-semibold ' + (isOk ? 'text-[#166534]' : 'text-[#991B1B]') + '">' + valDisplay + ' (' + (isOk ? 'Lulus' : 'Gagal') + ')</span>';
        listEl.appendChild(row);
      }

      var statusChip = document.getElementById('confirm-status-chip');
      statusChip.className = ev.allPass ? 'chip chip-green' : 'chip chip-red';
      statusChip.textContent = ev.allPass ? 'LULUS' : 'TIDAK LULUS';

      document.getElementById('confirm-notes-text').textContent = 'Catatan Temuan: ' + (notesVal || 'Tidak ada catatan temuan');
      document.getElementById('modal-confirm-post').removeAttribute('hidden');
    }

    function closeConfirmModal() {
      document.getElementById('modal-confirm-post').setAttribute('hidden', '');
    }

    function submitConfirmedQci() {
      var ev = evaluateInspection();
      var params = stageConfigs[currentStage].params;
      var summaryParts = [];
      for (var i = 0; i < params.length; i++) {
        var p = params[i];
        var valStr = p.type === 'BOOLEAN_STATUS'
          ? p.value
          : (parseFloat(p.value) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ' + p.unit;
        summaryParts.push(p.name.split(' ')[0] + ': ' + valStr);
      }

      var tbody = document.getElementById('history-table-body');
      var tr = document.createElement('tr');
      tr.innerHTML =
        '<td class="font-doc-mono font-semibold whitespace-nowrap">' + currentQciCode + '</td>' +
        '<td><div class="font-doc-mono font-semibold text-erp-text">' + currentWoCode + '</div><div class="font-doc-mono text-[12px] text-erp-muted">' + currentProCode + '</div></td>' +
        '<td class="whitespace-nowrap">' + stageConfigs[currentStage].shortStage + '</td>' +
        '<td class="font-doc-mono whitespace-nowrap">Cek ke-' + currentSeq + '</td>' +
        '<td class="text-erp-muted">' + summaryParts.join(' • ') + '</td>' +
        '<td class="whitespace-nowrap"><div class="text-erp-text font-medium">Siti Aminah</div><div class="font-doc-mono text-[12px] text-erp-muted">14/12/2026 08:30</div></td>' +
        '<td class="whitespace-nowrap"><span class="chip ' + (ev.allPass ? 'chip-green' : 'chip-red') + '">' + (ev.allPass ? 'LULUS' : 'TIDAK LULUS') + '</span></td>';
      tbody.insertBefore(tr, tbody.firstChild);

      closeConfirmModal();
      switchTab('history-qci');
    }

    renderParameterCards();
    evaluateInspection();
  </script>


</body></html>