<style>
  .jfn-dt-toolbar {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 0.75rem;
  }
  .jfn-dt-length,
  .jfn-dt-search {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    font-size: 0.85rem;
    color: var(--jfn-text-muted, #64748b);
  }
  .jfn-dt-length select {
    width: auto;
    min-width: 72px;
  }
  .jfn-dt-search input {
    width: 220px;
    max-width: 100%;
  }
  .jfn-dt-footer {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: 0.75rem;
    margin-top: 0.85rem;
    padding-top: 0.75rem;
    border-top: 1px solid var(--jfn-border, #e2e8f0);
  }
  .jfn-dt-info {
    font-size: 0.82rem;
    color: var(--jfn-text-muted, #64748b);
  }
  .jfn-dt-pager {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    flex-wrap: wrap;
  }
  .jfn-dt-sort {
    cursor: pointer;
    user-select: none;
    white-space: nowrap;
  }
  .jfn-dt-sort::after {
    content: ' ↕';
    font-size: 0.72em;
    opacity: 0.45;
  }
  .jfn-dt-sort[data-sort-dir="asc"]::after {
    content: ' ↑';
    opacity: 0.9;
  }
  .jfn-dt-sort[data-sort-dir="desc"]::after {
    content: ' ↓';
    opacity: 0.9;
  }
</style>
