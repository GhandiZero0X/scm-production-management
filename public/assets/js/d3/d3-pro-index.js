(function () {
  const storageKey = 'jfn_pro_index_active_tab';
  const tabsEl = document.getElementById('proIndexTabs');
  if (!tabsEl || typeof bootstrap === 'undefined') return;

  const activateTarget = (target) => {
    if (!target) return;
    const btn = tabsEl.querySelector('[data-bs-target="' + target + '"]');
    if (btn) bootstrap.Tab.getOrCreateInstance(btn).show();
  };

  const initialTarget = window.location.hash || sessionStorage.getItem(storageKey);
  if (initialTarget && tabsEl.querySelector('[data-bs-target="' + initialTarget + '"]')) {
    activateTarget(initialTarget);
  }

  tabsEl.querySelectorAll('[data-bs-toggle="tab"]').forEach((btn) => {
    btn.addEventListener('shown.bs.tab', (e) => {
      const target = e.target.getAttribute('data-bs-target');
      if (!target) return;
      try { sessionStorage.setItem(storageKey, target); } catch (_) {}
      if (history.replaceState) history.replaceState(null, '', target);
    });
  });
})();
