<?php
/** Shared styles for My CPA Review subpages + modal (compact, blue-gold theme, gold primary). */
?>
<style>
  .cpa-page {
    padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem !important;
    color: #0F172A;
  }
  .cpa-sub-back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    border-radius: 9999px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #475569;
    text-decoration: none;
    flex-shrink: 0;
    transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
  }
  .cpa-sub-back-btn:hover {
    border-color: #1F58C3;
    color: #1F58C3;
    background: #f8fafc;
  }
  .cpa-page .rounded-2xl { border-radius: 0.875rem !important; }
  .cpa-page .rounded-xl { border-radius: 0.65rem !important; }
  .cpa-page article,
  .cpa-page form.mb-4,
  .cpa-page form.mb-5,
  .cpa-page section.rounded-2xl {
    background: #fff !important;
    border-color: #E2E8F0 !important;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04) !important;
    padding: 1.15rem 1.25rem;
  }
  .cpa-page button[type="submit"]:not(.cpa-toolbar-btn):not(.cpa-ed-btn),
  .cpa-page .bg-\[\#1665A0\] {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
    color: #fff !important;
    border-color: transparent !important;
    box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25) !important;
  }
  .cpa-page button[type="submit"]:not(.cpa-toolbar-btn):not(.cpa-ed-btn):hover,
  .cpa-page .bg-\[\#1665A0\]:hover {
    background: linear-gradient(135deg, #d97706 0%, #b45309 100%) !important;
  }
  .cpa-page .text-\[\#143D59\] { color: #0F172A !important; }
  .cpa-page .text-\[\#1665A0\] { color: #1F58C3 !important; }
  .cpa-page input[type="search"]:focus,
  .cpa-page input[type="text"]:focus,
  .cpa-page select:focus,
  .cpa-page textarea:focus {
    border-color: #F59E0B !important;
    box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15) !important;
    outline: none !important;
  }
  .cpa-page h1 { color: #0F172A; letter-spacing: -0.02em; }
  .cpa-hero {
    background: linear-gradient(120deg, #1F58C3 0%, #1E40AF 42%, #B45309 80%, #D97706 100%);
    color: #fff;
    border-radius: 0.875rem;
    box-shadow: 0 8px 24px -12px rgba(15, 23, 42, 0.3) !important;
  }
  .cpa-hero h1 { color: #fff; }
  .cpa-last-minute-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    padding: 0.55rem 1rem;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.84rem;
    text-decoration: none;
    color: #fff !important;
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
    border: 0;
    box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
  }
  .cpa-last-minute-btn:hover {
    background: linear-gradient(135deg, #d97706 0%, #b45309 100%) !important;
    color: #fff !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(217, 119, 6, 0.35);
  }
  .cpa-last-minute-btn i { color: #fff; }
  .cpa-count-card {
    display: block;
    border-radius: 0.75rem;
    border: 1px solid #E2E8F0;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    padding: 0.9rem 1rem;
    text-decoration: none;
    color: inherit;
    transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
  }
  .cpa-count-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px -10px rgba(217, 119, 6, 0.35);
    border-color: #D97706;
  }
  .cpa-workspace-card { min-height: 7.5rem; }
  .cpa-card-icon {
    display: inline-flex; align-items: center; justify-content: center;
    width: 2rem; height: 2rem; border-radius: 0.5rem;
    background: #FFFBEB; color: #B45309; font-size: 1rem;
  }
  .cpa-count-card .cpa-count { font-size: 1.5rem; font-weight: 800; color: #0F172A; line-height: 1.1; }
  .cpa-count-card .cpa-count-label { font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #64748B; }
  .cpa-tag {
    display: inline-block; font-size: 0.7rem; font-weight: 700; color: #B45309;
    background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 999px; padding: 0.15rem 0.55rem;
  }
  .cpa-note-body p { margin: 0 0 0.5rem; }
  .cpa-note-body p:last-child { margin-bottom: 0; }
  .cpa-toolbar-btn {
    display: inline-flex; align-items: center; gap: 0.4rem;
    padding: 0.48rem 0.9rem; border-radius: 10px; font-size: 0.8125rem; font-weight: 600;
    border: 1px solid #BFDBFE; background: #EFF6FF; color: #1F58C3; cursor: pointer;
    text-decoration: none;
    transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
  }
  .cpa-toolbar-btn:hover { background: #DBEAFE; border-color: #93C5FD; color: #1D4ED8; }
  .cpa-toolbar-btn.is-active {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);
  }
  .cpa-toolbar-btn.is-active:hover {
    background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
    color: #fff;
    box-shadow: 0 4px 12px rgba(217, 119, 6, 0.35);
  }
  .cpa-modal[hidden] { display: none !important; }
  .cpa-modal { position: fixed; inset: 0; z-index: 100050 !important; display: flex; align-items: center; justify-content: center; padding: 1rem; }
  .cpa-modal__backdrop { position: absolute; inset: 0; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(2px); }
  .cpa-modal__panel {
    position: relative; z-index: 1; width: min(560px, 100%); max-height: min(90vh, 720px);
    overflow: auto; background: #fff; border-radius: 14px;
    box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25); border: 1px solid #E2E8F0;
  }
  .cpa-modal__head { display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; border-bottom: 1px solid #F1F5F9; }
  .cpa-modal__close { border: 0; background: transparent; font-size: 1.5rem; line-height: 1; cursor: pointer; color: #64748B; }
  .cpa-modal__body { padding: 1.15rem 1.25rem 1.35rem; }
  .cpa-editor {
    min-height: 140px; border: 1px solid #CBD5E1; border-radius: 0.5rem;
    padding: 0.65rem 0.75rem; font-size: 0.875rem; outline: none; background: #fff;
  }
  .cpa-editor:focus { border-color: #D97706; box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.15); }
  .cpa-ed-btn {
    border: 1px solid #CBD5E1; background: #F8FAFC; border-radius: 0.375rem;
    padding: 0.2rem 0.5rem; font-size: 0.75rem; cursor: pointer; color: #334155;
  }
  .cpa-ed-btn:hover { background: #EFF6FF; border-color: #BFDBFE; color: #1F58C3; }
  .cpa-ed-btn.is-active {
    background: #D97706 !important;
    border-color: #D97706 !important;
    color: #ffffff !important;
  }
  #cpa-note-content,
  .cpa-modal input,
  .cpa-modal textarea {
    user-select: text !important;
    -webkit-user-select: text !important;
  }
  #cpa-note-content::selection,
  #cpa-note-content *::selection,
  .cpa-modal input::selection,
  .cpa-modal textarea::selection {
    background: #FDE68A !important;
    color: #0F172A !important;
  }
  #cpa-note-content ul {
    list-style-type: disc;
    padding-left: 1.35rem;
    margin: 0.35rem 0;
  }
  #cpa-note-content h2,
  #cpa-note-content h3 {
    font-size: 1.15rem;
    font-weight: 700;
    margin: 0.35rem 0;
    color: #0F172A;
  }
  #cpa-note-content a {
    color: #1F58C3;
    text-decoration: underline;
  }
  .cpa-pager { display: flex; flex-wrap: wrap; gap: 0.45rem; align-items: center; margin-top: 1rem; }
  .cpa-pager a, .cpa-pager span {
    display: inline-flex; padding: 0.35rem 0.7rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600;
    border: 1px solid #E2E8F0; text-decoration: none; color: #334155; background: #fff;
  }
  .cpa-pager a:hover { background: #EFF6FF; border-color: #BFDBFE; color: #1F58C3; }
  .cpa-pager .is-current {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: #fff;
    border-color: transparent;
  }
  @media (max-width: 640px) {
    .cpa-filters { flex-direction: column; align-items: stretch; }
    .cpa-filters .min-w-\[140px\], .cpa-filters .min-w-\[120px\], .cpa-filters .min-w-\[160px\] { min-width: 0 !important; width: 100%; }
  }

  /* Subjects-style clean list + three-dot submenu */
  .cpa-list {
    background: #fff;
    border: 1px solid #E2E8F0;
    border-radius: 0.875rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
  }
  .cpa-list-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.95rem 1.25rem;
    border-bottom: 1px solid #F1F5F9;
    transition: background 0.12s ease;
  }
  .cpa-list-row:first-child { border-top-left-radius: 0.875rem; border-top-right-radius: 0.875rem; }
  .cpa-list-row:last-child { border-bottom: 0; border-bottom-left-radius: 0.875rem; border-bottom-right-radius: 0.875rem; }
  .cpa-list-row:hover { background: #F8FAFC; }
  .cpa-list-main { min-width: 0; flex: 1; }
  .cpa-list-title {
    margin: 0;
    font-size: 0.95rem;
    font-weight: 700;
    color: #0F172A;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.45rem;
  }
  .cpa-list-meta {
    margin: 0.2rem 0 0;
    font-size: 0.78rem;
    color: #64748B;
  }
  .cpa-list-body {
    margin: 0.45rem 0 0;
    font-size: 0.85rem;
    color: #334155;
    line-height: 1.5;
  }
  .cpa-kebab-wrap {
    position: relative;
    flex-shrink: 0;
  }
  .cpa-kebab-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 0.5rem;
    border: 1px solid transparent;
    background: transparent;
    color: #64748B;
    cursor: pointer;
    transition: background 0.12s ease, color 0.12s ease, border-color 0.12s ease;
  }
  .cpa-kebab-btn:hover,
  .cpa-kebab-wrap.is-open .cpa-kebab-btn {
    background: #F1F5F9;
    color: #0F172A;
    border-color: #E2E8F0;
  }
  .cpa-kebab-menu {
    display: none;
    position: absolute;
    right: 0;
    top: calc(100% + 4px);
    min-width: 150px;
    background: #fff;
    border: 1px solid #E2E8F0;
    border-radius: 0.65rem;
    padding: 0.3rem;
    box-shadow: 0 10px 28px -6px rgba(15, 23, 42, 0.16);
    z-index: 40;
  }
  .cpa-kebab-wrap.is-open .cpa-kebab-menu { display: block; }
  .cpa-kebab-item {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    width: 100%;
    padding: 0.45rem 0.7rem;
    border: 0;
    border-radius: 0.45rem;
    background: transparent;
    color: #334155;
    font-size: 0.82rem;
    font-weight: 600;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.12s ease, color 0.12s ease;
  }
  .cpa-kebab-item:hover {
    background: #EFF6FF;
    color: #1F58C3;
  }
  .cpa-kebab-item--danger { color: #B91C1C; }
  .cpa-kebab-item--danger:hover {
    background: #FEF2F2;
    color: #B91C1C;
  }

  /* Dark mode for all My CPA Review subpages */
  html[data-student-theme="dark"] .cpa-page {
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .cpa-sub-back-btn {
    background: #121a2a !important;
    border-color: rgba(148, 183, 255, 0.22) !important;
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-sub-back-btn:hover {
    background: #182236 !important;
    border-color: #38bdf8 !important;
    color: #93c5fd !important;
  }
  html[data-student-theme="dark"] .cpa-page article,
  html[data-student-theme="dark"] .cpa-page form.mb-4,
  html[data-student-theme="dark"] .cpa-page form.mb-5,
  html[data-student-theme="dark"] .cpa-page section.rounded-2xl,
  html[data-student-theme="dark"] .cpa-list,
  html[data-student-theme="dark"] .cpa-count-card,
  html[data-student-theme="dark"] .cpa-modal__panel,
  html[data-student-theme="dark"] .cpa-kebab-menu,
  html[data-student-theme="dark"] .cpa-page .bg-white {
    background: #121a2a !important;
    border-color: rgba(148, 183, 255, 0.18) !important;
    color: #f1f5fb !important;
    box-shadow: none !important;
  }
  html[data-student-theme="dark"] .cpa-page li.bg-white {
    background: #182236 !important;
    border-color: rgba(148, 183, 255, 0.16) !important;
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-list-row {
    border-bottom-color: rgba(148, 183, 255, 0.14) !important;
  }
  html[data-student-theme="dark"] .cpa-list-row:hover {
    background: #182236 !important;
  }
  html[data-student-theme="dark"] .cpa-list-title,
  html[data-student-theme="dark"] .cpa-count-card .cpa-count,
  html[data-student-theme="dark"] .cpa-page .text-\[\#143D59\],
  html[data-student-theme="dark"] .cpa-page .text-slate-900,
  html[data-student-theme="dark"] .cpa-page .text-slate-800,
  html[data-student-theme="dark"] #cpa-note-content h2,
  html[data-student-theme="dark"] #cpa-note-content h3 {
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-list-body,
  html[data-student-theme="dark"] .cpa-page .text-slate-700,
  html[data-student-theme="dark"] .cpa-page .text-slate-600 {
    color: #cbd5e1 !important;
  }
  html[data-student-theme="dark"] .cpa-list-meta,
  html[data-student-theme="dark"] .cpa-count-card .cpa-count-label,
  html[data-student-theme="dark"] .cpa-page .text-slate-500,
  html[data-student-theme="dark"] .cpa-kebab-btn,
  html[data-student-theme="dark"] .cpa-modal__close {
    color: #93a4be !important;
  }
  html[data-student-theme="dark"] .cpa-page .text-\[\#1665A0\],
  html[data-student-theme="dark"] #cpa-note-content a {
    color: #93c5fd !important;
  }
  html[data-student-theme="dark"] .cpa-page input[type="search"],
  html[data-student-theme="dark"] .cpa-page input[type="text"],
  html[data-student-theme="dark"] .cpa-page select,
  html[data-student-theme="dark"] .cpa-page textarea,
  html[data-student-theme="dark"] .cpa-editor {
    background: #0c1220 !important;
    border-color: rgba(148, 183, 255, 0.22) !important;
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-toolbar-btn:not(.is-active),
  html[data-student-theme="dark"] .cpa-ed-btn:not(.is-active),
  html[data-student-theme="dark"] .cpa-pager a,
  html[data-student-theme="dark"] .cpa-pager span:not(.is-current) {
    background: #182236 !important;
    border-color: rgba(148, 183, 255, 0.2) !important;
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-kebab-btn:hover,
  html[data-student-theme="dark"] .cpa-kebab-wrap.is-open .cpa-kebab-btn {
    background: #182236 !important;
    color: #f1f5fb !important;
    border-color: rgba(148, 183, 255, 0.2) !important;
  }
  html[data-student-theme="dark"] .cpa-kebab-item {
    color: #f1f5fb !important;
  }
  html[data-student-theme="dark"] .cpa-kebab-item:hover {
    background: #182236 !important;
    color: #93c5fd !important;
  }
  html[data-student-theme="dark"] .cpa-kebab-item--danger {
    color: #fca5a5 !important;
  }
  html[data-student-theme="dark"] .cpa-kebab-item--danger:hover {
    background: rgba(127, 29, 29, 0.35) !important;
    color: #fecaca !important;
  }
  html[data-student-theme="dark"] .cpa-modal__head {
    border-bottom-color: rgba(148, 183, 255, 0.16) !important;
  }
  html[data-student-theme="dark"] .cpa-card-icon {
    background: transparent !important;
    color: #fbbf24 !important;
  }
  html[data-student-theme="dark"] .cpa-tag {
    background: rgba(245, 158, 11, 0.16) !important;
    border-color: rgba(245, 158, 11, 0.35) !important;
    color: #fcd34d !important;
  }
</style>
<script>
(function () {
  if (window.__cpaKebabBound) return;
  window.__cpaKebabBound = true;
  function closeAll(except) {
    document.querySelectorAll('.cpa-kebab-wrap.is-open').forEach(function (w) {
      if (w !== except) w.classList.remove('is-open');
    });
  }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.cpa-kebab-btn');
    if (btn) {
      e.preventDefault();
      e.stopPropagation();
      var wrap = btn.closest('.cpa-kebab-wrap');
      var willOpen = wrap && !wrap.classList.contains('is-open');
      closeAll(wrap);
      if (wrap) wrap.classList.toggle('is-open', willOpen);
      return;
    }
    if (!e.target.closest('.cpa-kebab-menu')) {
      closeAll(null);
    } else if (e.target.closest('.cpa-kebab-item')) {
      closeAll(null);
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll(null);
  });
})();
</script>
