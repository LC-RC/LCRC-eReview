/**
 * Professor Admin & Delegated Teacher responsive sidebar controller.
 * Scoped strictly to body.professor-admin (excludes College Student & System Admin).
 *
 * Breakpoints:
 * - Desktop (>= 1200px): expanded by default; toggle switches expanded <-> compact icon rail.
 * - Tablet (768px - 1199px): compact icon rail by default; toggle switches compact <-> expanded.
 * - Mobile (< 768px): off-canvas drawer hidden by default; backdrop, nav click, close button,
 *   and Escape key close it; locks body scroll while open.
 */
(function () {
  var body = document.body;
  if (!body || !body.classList.contains('professor-admin') || body.classList.contains('college-student-app')) {
    return;
  }

  // Professor Admin & Teacher UI is designed on the light canvas + navy hero.
  // Force the light token set for this scope only (no localStorage write, so
  // System Admin / College Student / eReview preferences are not affected).
  document.documentElement.setAttribute('data-admin-theme', 'light');
  document.documentElement.style.colorScheme = 'light';

  var aside = document.getElementById('app-sidebar');
  if (!aside) return;

  // Scope topbar search placeholder to Professor Admin / Teacher features only
  // (avoids touching shared app_shell_topbar.php used by System Admin).
  var topbarSearch = document.querySelector('.admin-topbar-search');
  if (topbarSearch) {
    topbarSearch.setAttribute('placeholder', 'Search students, examinations, monitoring...');
    topbarSearch.setAttribute('aria-label', 'Search students, examinations, and monitoring');
  }

  var STORAGE_KEY = aside.getAttribute('data-storage-key') || 'ereview_app_shell_sidebar_admin';

  function getMode() {
    var w = window.innerWidth || document.documentElement.clientWidth || 1280;
    if (w < 768) return 'mobile';
    if (w < 1024) return 'tablet';
    return 'desktop';
  }

  function populateTooltips() {
    var links = aside.querySelectorAll('.app-shell-nav-link');
    for (var i = 0; i < links.length; i++) {
      var link = links[i];
      var textEl = link.querySelector('.app-shell-nav-text');
      var label = textEl ? (textEl.textContent || '').trim() : (link.getAttribute('title') || '').trim();
      if (!label) continue;
      link.setAttribute('data-pa-tooltip', label);
      if (!link.getAttribute('title')) {
        link.setAttribute('title', label);
      }
      if (!link.getAttribute('aria-label')) {
        link.setAttribute('aria-label', label);
      }
    }
  }

  function clearInlineBrandStyle() {
    var brandTexts = aside.querySelectorAll('.app-shell-sidebar-brand-text');
    for (var i = 0; i < brandTexts.length; i++) {
      if (brandTexts[i].style.display) {
        brandTexts[i].style.display = '';
      }
    }
  }

  function syncState() {
    var mode = getMode();
    var expanded = body.classList.contains('sidebar-expanded');
    body.setAttribute('data-pa-nav-mode', mode);
    var shouldLock = (mode === 'mobile' && expanded);
    if (body.classList.contains('pa-drawer-open') !== shouldLock) {
      body.classList.toggle('pa-drawer-open', shouldLock);
    }

    var btn = document.getElementById('app-sidebar-toggle-btn');
    if (btn) {
      btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }
    clearInlineBrandStyle();
  }

  function applyInitialForMode(mode) {
    if (mode === 'mobile' || mode === 'tablet') {
      body.classList.remove('sidebar-expanded');
    } else {
      var saved = null;
      try { saved = localStorage.getItem(STORAGE_KEY); } catch (e) {}
      if (saved === '0') {
        body.classList.remove('sidebar-expanded');
      } else {
        body.classList.add('sidebar-expanded');
      }
    }
    syncState();
  }

  function closeSidebar() {
    var mode = getMode();
    body.classList.remove('sidebar-expanded');
    if (mode === 'desktop') {
      try { localStorage.setItem(STORAGE_KEY, '0'); } catch (e) {}
    }
    syncState();
  }

  function openSidebar() {
    var mode = getMode();
    body.classList.add('sidebar-expanded');
    if (mode === 'desktop') {
      try { localStorage.setItem(STORAGE_KEY, '1'); } catch (e) {}
    }
    syncState();
    if (mode === 'mobile') {
      try { window.dispatchEvent(new CustomEvent('professor-close-profile')); } catch (e) {}
      try { window.dispatchEvent(new CustomEvent('ereview-close-profile')); } catch (e) {}
    }
  }

  function toggleSidebar() {
    if (body.classList.contains('sidebar-expanded')) {
      closeSidebar();
    } else {
      openSidebar();
    }
  }

  window.toggleAppShellSidebar = toggleSidebar;
  window.toggleAdminSidebar = toggleSidebar;
  window.closeAppShellSidebar = closeSidebar;

  var backdrop = document.getElementById('sidebar-backdrop');
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      if (getMode() === 'mobile') closeSidebar();
    });
  }

  var closeBtn = document.getElementById('app-sidebar-close-btn');
  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      closeSidebar();
    });
  }

  aside.addEventListener('click', function (ev) {
    if (getMode() !== 'mobile') return;
    var target = ev.target;
    if (target && target.closest && target.closest('.app-shell-nav-link')) {
      closeSidebar();
    }
  });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && getMode() === 'mobile' && body.classList.contains('sidebar-expanded')) {
      closeSidebar();
    }
  });

  var lastMode = getMode();
  window.addEventListener('resize', function () {
    var nextMode = getMode();
    if (nextMode !== lastMode) {
      lastMode = nextMode;
      applyInitialForMode(nextMode);
    } else {
      syncState();
    }
  });

  if (typeof MutationObserver !== 'undefined') {
    var observer = new MutationObserver(function () {
      syncState();
    });
    observer.observe(body, { attributes: true, attributeFilter: ['class'] });
  }

  populateTooltips();
  applyInitialForMode(lastMode);
})();
