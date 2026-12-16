<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$uid = (int)$_SESSION['user_id'];
$preboardsTableExists = false;
$tb = @mysqli_query($conn, "SHOW TABLES LIKE 'preboards_subjects'");
if ($tb && mysqli_num_rows($tb) > 0) {
    $preboardsTableExists = true;
}
$preboardsSetsTableExists = false;
$preboardsSetsHasPublished = false;
$preboardsSetsHasSubjectId = false;
$ts = @mysqli_query($conn, "SHOW TABLES LIKE 'preboards_sets'");
if ($ts && mysqli_num_rows($ts) > 0) {
    $preboardsSetsTableExists = true;
    $colPub = @mysqli_query($conn, "SHOW COLUMNS FROM preboards_sets LIKE 'is_published'");
    $preboardsSetsHasPublished = (bool)($colPub && mysqli_num_rows($colPub) > 0);
    $colSid = @mysqli_query($conn, "SHOW COLUMNS FROM preboards_sets LIKE 'preboards_subject_id'");
    $preboardsSetsHasSubjectId = (bool)($colSid && mysqli_num_rows($colSid) > 0);
}

$subjectsResult = $preboardsTableExists
    ? mysqli_query($conn, "SELECT * FROM preboards_subjects WHERE status='active' ORDER BY subject_name ASC")
    : false;

$itemsForAlpine = [];
if ($subjectsResult && mysqli_num_rows($subjectsResult) > 0) {
    while ($s = mysqli_fetch_assoc($subjectsResult)) {
        $sid = (int)($s['preboards_subject_id'] ?? 0);
        $setsCount = 0;
        if ($sid > 0 && $preboardsSetsTableExists && $preboardsSetsHasSubjectId) {
            $subjectCountSql = $preboardsSetsHasPublished
                ? "SELECT COUNT(*) AS c FROM preboards_sets WHERE preboards_subject_id={$sid} AND is_published=1"
                : "SELECT COUNT(*) AS c FROM preboards_sets WHERE preboards_subject_id={$sid}";
            $sr = @mysqli_query($conn, $subjectCountSql);
            if ($sr && ($srow = mysqli_fetch_assoc($sr))) {
                $setsCount = (int)($srow['c'] ?? 0);
            }
        }
        $pbsOpen = sca_preboard_subject_has_any_access($conn, $uid, $sid);
        $itemsForAlpine[] = [
            'id' => $sid,
            'title' => trim((string)($s['subject_name'] ?? '')) ?: 'Preboards Subject',
            'description' => trim((string)($s['description'] ?? '')) ?: 'Preboards preparation and set-based assessments for this subject.',
            'sets' => $setsCount,
            'href' => $pbsOpen ? 'student_preboards_view?preboards_subject_id=' . $sid : '#',
            'locked' => !$pbsOpen,
        ];
    }
}
$totalSubjects = count($itemsForAlpine);
$pageTitle = 'Preboards';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require_once __DIR__ . '/includes/student_lock_styles.php'; ?>
  <?php require_once __DIR__ . '/includes/student_materials_list_styles.php'; ?>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    .student-dashboard-page { background: transparent; }
    .pw-main-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      padding: 1.25rem 1.5rem 1.5rem;
    }
    .pw-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding-bottom: 1rem;
      margin-bottom: 1.15rem;
      border-bottom: 1px solid #e2e8f0;
    }
    .pw-toolbar__right {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 1rem;
    }
    .pw-toolbar .materials-search-wrap {
      flex: 1 1 240px;
      max-width: 24rem;
    }
    .pw-toolbar .materials-search-input {
      height: 36px !important;
      min-height: 36px !important;
      border-radius: 9999px !important;
      border: 1px solid #d1d5db !important;
      background: #ffffff !important;
      box-shadow: none !important;
      font-size: 0.8125rem !important;
      padding-top: 0 !important;
      padding-bottom: 0 !important;
      padding-right: 0.9rem !important;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .pw-toolbar .materials-search-input:focus {
      border-color: #F59E0B !important;
      box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15) !important;
      outline: none !important;
    }
    .pw-toolbar .materials-search-input::-webkit-search-cancel-button {
      cursor: pointer;
    }
    .pw-toolbar .materials-view-seg {
      height: 36px;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      padding: 2px;
      gap: 0.2rem;
    }
    .pw-toolbar .materials-view-seg button {
      height: 30px;
      padding: 0 0.7rem;
      border-radius: 9999px;
      font-size: 0.8rem;
      font-weight: 600;
    }
    .pw-toolbar .materials-view-seg button.is-active {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
      color: #ffffff;
      border-radius: 9999px;
      box-shadow: 0 2px 6px rgba(217, 119, 6, 0.25);
    }
    .pw-dd-trigger {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      height: 36px;
      padding: 0 0.85rem;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
      font-size: 0.8rem;
      font-weight: 600;
      cursor: pointer;
      transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }
    .pw-dd-trigger:hover {
      border-color: #94a3b8;
      color: #1F58C3;
      background: #f8fafc;
    }
    .pw-dd-caret {
      font-size: 0.7rem;
      color: #64748b;
      transition: transform 0.15s ease;
    }
    .pw-dd-caret.is-open { transform: rotate(180deg); }
    .pw-dd-menu {
      position: absolute;
      top: calc(100% + 6px);
      right: 0;
      z-index: 60;
      min-width: 175px;
      padding: 0.35rem;
      border-radius: 14px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
      display: flex;
      flex-direction: column;
      gap: 0.15rem;
    }
    .pw-dd-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      width: 100%;
      padding: 0.48rem 0.75rem;
      border: 0;
      border-radius: 10px;
      background: transparent;
      color: #334155;
      font-size: 0.8rem;
      font-weight: 600;
      text-align: left;
      cursor: pointer;
      transition: background 0.12s ease, color 0.12s ease;
    }
    .pw-dd-item:hover { background: #f8fafc; color: #1F58C3; }
    .pw-dd-item.is-active { background: #1F58C3; color: #ffffff; }
    .pw-main-card .lesson-no-match {
      background: transparent !important;
      border: 0 !important;
      border-radius: 0 !important;
      padding: 3rem 1.25rem !important;
      color: #64748b !important;
    }
    .pw-main-card .lesson-no-match i {
      color: #94a3b8 !important;
      font-size: 2rem !important;
      margin-bottom: 0.5rem !important;
    }
    .pw-main-card .lesson-cards-wrap,
    .pw-main-card .lesson-list-wrap { padding: 0 !important; }
    .pw-main-card .materials-results-hint { padding: 0 0 0.75rem !important; margin: 0 !important; font-size: 0.8rem; color: #64748b; }
    .pw-main-card .lesson-card {
      background: #ffffff !important;
      border: 1px solid #e2e8f0 !important;
      border-radius: 14px !important;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04) !important;
    }
    .pw-main-card .lesson-card:hover {
      border-color: #cbd5e1 !important;
      box-shadow: 0 6px 18px rgba(15, 23, 42, 0.07) !important;
    }
    .pw-main-card .lesson-card::before { display: none !important; }
    .pw-main-card .lesson-card__badge {
      background: #f1f5f9 !important;
      color: #475569 !important;
      border: 1px solid #e2e8f0 !important;
      box-shadow: none !important;
    }
    .pw-main-card .lesson-card__title {
      color: #0f172a !important;
      font-weight: 700 !important;
    }
    .pw-main-card .lesson-card__cta {
      color: #1F58C3 !important;
    }
    .pw-main-card .lesson-card__meta {
      margin-top: 1.15rem !important;
      padding-top: 0.85rem !important;
      border-top: 1px solid #f1f5f9 !important;
    }
    .pw-empty-state {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      padding: 3rem 1.5rem;
      text-align: center;
      color: #64748b;
    }
    @media (max-width: 640px) {
      .pw-main-card { padding: 1rem 0.9rem 1.15rem; }
      .pw-toolbar .materials-search-wrap { flex: 1 1 100%; }
    }
    [x-cloak] { display: none !important; }
    html[data-student-theme="dark"] .pw-main-card,
    html[data-student-theme="dark"] .pw-empty-state,
    html[data-student-theme="dark"] .pw-dd-menu {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .pw-toolbar { border-bottom-color: rgba(148, 183, 255, 0.16) !important; }
    html[data-student-theme="dark"] .pw-toolbar .materials-search-input,
    html[data-student-theme="dark"] .pw-toolbar .materials-view-seg,
    html[data-student-theme="dark"] .pw-dd-trigger {
      background: #0c1220 !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .pw-dd-item { color: #f1f5fb !important; background: transparent !important; }
    html[data-student-theme="dark"] .pw-dd-trigger:hover,
    html[data-student-theme="dark"] .pw-dd-item:hover { background: #182236 !important; color: #93c5fd !important; }
    html[data-student-theme="dark"] .pw-dd-caret,
    html[data-student-theme="dark"] .pw-main-card .materials-results-hint,
    html[data-student-theme="dark"] .pw-main-card .lesson-card__meta,
    html[data-student-theme="dark"] .pw-main-card .lesson-no-match { color: #93a4be !important; }
    html[data-student-theme="dark"] .pw-main-card .lesson-card,
    html[data-student-theme="dark"] .pw-main-card .lesson-card__body {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__title { color: #f1f5fb !important; }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__cta { color: #93c5fd !important; }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__badge {
      background: transparent !important;
      color: #fbbf24 !important;
      border-color: transparent !important;
    }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__meta { border-top-color: rgba(148, 183, 255, 0.14) !important; }
  </style>
  <script>
  window.__EREVIEW_PREBOARDS_ITEMS__ = <?php echo json_encode($itemsForAlpine, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
  document.addEventListener('alpine:init', function() {
    Alpine.data('preboardsHomePage', function() {
      return {
        pbView: 'cards',
        pbItems: [],
        pbSearch: '',
        pbSort: 'title_asc',
        get pbFiltered() {
          var list = this.pbItems.slice();
          var q = (this.pbSearch || '').trim().toLowerCase();
          if (q) {
            list = list.filter(function(it) {
              return (it.title || '').toLowerCase().indexOf(q) !== -1 || (it.description || '').toLowerCase().indexOf(q) !== -1;
            });
          }
          if (this.pbSort === 'title_desc') {
            list.sort(function(a, b) { return (b.title || '').localeCompare(a.title || '', undefined, { sensitivity: 'base' }); });
          } else {
            list.sort(function(a, b) { return (a.title || '').localeCompare(b.title || '', undefined, { sensitivity: 'base' }); });
          }
          return list;
        },
        init: function() {
          try {
            if (window.__EREVIEW_PREBOARDS_ITEMS__ && Array.isArray(window.__EREVIEW_PREBOARDS_ITEMS__)) {
              this.pbItems = window.__EREVIEW_PREBOARDS_ITEMS__.slice();
            }
          } catch (e) {}
          try {
            var v = localStorage.getItem('ereview_preboards_home_view');
            if (v === 'list' || v === 'cards') this.pbView = v;
          } catch (e) {}
        }
      };
    });
  });
  </script>
</head>
<body class="font-sans antialiased student-protected student-shell-page" x-data="preboardsHomePage()">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full pb-8" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <header style="margin-bottom: 1.25rem;">
      <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">PREBOARDS</h1>
      <p class="text-sm sm:text-base text-slate-600 mt-1.5 mb-0">Open a preboard subject and practice with real set-based assessments.</p>
    </header>

    <?php if (isset($_SESSION['error'])): ?>
      <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-2 text-red-800">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo h($_SESSION['error']); ?></span>
        <?php unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>

    <?php if ($totalSubjects === 0): ?>
      <div class="pw-empty-state">
        <i class="bi bi-inbox text-4xl text-slate-400 block mb-3" aria-hidden="true"></i>
        <p class="text-base font-bold text-slate-800 m-0">No preboards subjects available yet</p>
        <p class="text-sm text-slate-500 mt-1 mb-0">Check back later or contact your administrator.</p>
      </div>
    <?php else: ?>
      <div class="pw-main-card">
        <div class="pw-toolbar" role="search">
          <div class="materials-search-wrap">
            <i class="bi bi-search materials-search-icon" aria-hidden="true"></i>
            <label for="preboards-search" class="sr-only">Search preboard subjects</label>
            <input
              id="preboards-search"
              type="search"
              class="materials-search-input"
              placeholder="Search by subject..."
              autocomplete="off"
              x-model.debounce.250ms="pbSearch"
            >
          </div>
          <div class="pw-toolbar__right">
            <div class="materials-view-toggle" role="group" aria-label="Layout">
              <span class="materials-view-toggle__label">View</span>
              <div class="materials-view-seg">
                <button type="button"
                  @click="pbView = 'cards'; try { localStorage.setItem('ereview_preboards_home_view', 'cards'); } catch (e) {}"
                  :class="pbView === 'cards' ? 'is-active' : ''"
                  :aria-pressed="pbView === 'cards'"
                  aria-label="Card view">
                  <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span class="hidden sm:inline">Cards</span>
                </button>
                <button type="button"
                  @click="pbView = 'list'; try { localStorage.setItem('ereview_preboards_home_view', 'list'); } catch (e) {}"
                  :class="pbView === 'list' ? 'is-active' : ''"
                  :aria-pressed="pbView === 'list'"
                  aria-label="List view">
                  <i class="bi bi-list-ul" aria-hidden="true"></i><span class="hidden sm:inline">List</span>
                </button>
              </div>
            </div>
            <div class="materials-sort-group" x-data="{ sortOpen: false }" @click.outside="sortOpen = false" style="position: relative;">
              <span class="materials-sort-group__label" id="preboards-sort-lbl">Sort</span>
              <button type="button"
                      class="pw-dd-trigger"
                      @click="sortOpen = !sortOpen"
                      :aria-expanded="sortOpen"
                      aria-haspopup="true"
                      aria-labelledby="preboards-sort-lbl">
                <span x-text="pbSort === 'title_desc' ? 'Title Z-A' : 'Title A-Z'"></span>
                <i class="bi bi-chevron-down pw-dd-caret" :class="sortOpen ? 'is-open' : ''" aria-hidden="true"></i>
              </button>
              <div class="pw-dd-menu" x-show="sortOpen" x-cloak x-transition.opacity.duration.150ms role="menu">
                <button type="button" class="pw-dd-item" :class="pbSort === 'title_asc' ? 'is-active' : ''" @click="pbSort = 'title_asc'; sortOpen = false"><span>Title A-Z</span></button>
                <button type="button" class="pw-dd-item" :class="pbSort === 'title_desc' ? 'is-active' : ''" @click="pbSort = 'title_desc'; sortOpen = false"><span>Title Z-A</span></button>
              </div>
            </div>
          </div>
        </div>

        <div x-show="pbView === 'cards'" x-cloak class="lesson-cards-wrap">
          <div class="lesson-cards-grid" role="list">
            <template x-for="(it, idx) in pbFiltered" :key="it.id">
              <a :href="it.locked ? '#' : it.href" @click="it.locked && $event.preventDefault()" class="lesson-card" :class="it.locked ? 'lms-locked-card' : ''" role="listitem">
                <span class="lms-lock-badge" x-show="it.locked"><i class="bi bi-lock-fill"></i> Locked</span>
                <div class="lesson-card__top">
                  <span class="lesson-card__badge" aria-hidden="true" x-text="idx + 1"></span>
                </div>
                <h3 class="lesson-card__title" x-text="it.title"></h3>
                <p class="text-xs text-slate-500 mt-1.5 mb-0 line-clamp-2" x-text="it.description"></p>
                <div class="lesson-card__meta">
                  <span class="text-xs font-semibold text-slate-500">
                    <i class="bi bi-collection mr-1" aria-hidden="true"></i><span x-text="it.sets"></span> set<span x-show="it.sets !== 1">s</span>
                  </span>
                  <span class="lesson-card__cta" x-show="!it.locked">Open <i class="bi bi-arrow-right-short" aria-hidden="true"></i></span>
                  <span class="text-xs font-semibold text-slate-400" x-show="it.locked"><i class="bi bi-lock-fill mr-1"></i>Locked</span>
                </div>
              </a>
            </template>
          </div>
        </div>

        <div x-show="pbView === 'list'" x-cloak class="lesson-list-wrap">
          <ul class="lesson-list" role="list">
            <template x-for="(it, idx) in pbFiltered" :key="it.id">
              <li class="lesson-list__item" role="listitem">
                <a :href="it.locked ? '#' : it.href" @click="it.locked && $event.preventDefault()" class="lesson-list__link" :class="it.locked ? 'lms-locked-card' : ''">
                  <span class="lesson-list__idx" aria-hidden="true" x-text="idx + 1"></span>
                  <div class="lesson-list__body">
                    <h3 class="lesson-list__title" x-text="it.title"></h3>
                    <span class="lesson-list__sub" x-text="it.description"></span>
                  </div>
                  <span class="text-xs font-semibold text-slate-500 self-center shrink-0">
                    <span x-text="it.sets"></span> set<span x-show="it.sets !== 1">s</span>
                  </span>
                </a>
              </li>
            </template>
          </ul>
        </div>

        <div class="lesson-no-match" role="status" x-show="pbFiltered.length === 0 && pbItems.length > 0" x-cloak>
          <i class="bi bi-search" aria-hidden="true"></i>
          No preboard subjects match your search.
        </div>
      </div>
    <?php endif; ?>
  </div>
</main>
</div>
</body>
</html>
