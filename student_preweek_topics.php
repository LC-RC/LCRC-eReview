<?php
/**
 * Items inside a pre-week (DB: preweek_topics) - student picks one, then opens viewer.
 */
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');
require_once __DIR__ . '/includes/preweek_migrate.php';

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$legacySubject = sanitizeInt($_GET['subject_id'] ?? 0);
if ($legacySubject > 0) {
    header('Location: student_preweek');
    exit;
}

$unitId = (int)($_GET['preweek_unit_id'] ?? 0);
if ($unitId <= 0) {
    header('Location: student_preweek');
    exit;
}

$unitRes = mysqli_query($conn, 'SELECT preweek_unit_id, title FROM preweek_units WHERE preweek_unit_id=' . $unitId . ' AND subject_id=0 LIMIT 1');
$unit = $unitRes ? mysqli_fetch_assoc($unitRes) : null;
if (!$unit) {
    header('Location: student_preweek');
    exit;
}

$unitTitle = trim((string)($unit['title'] ?? 'Preweek')) ?: 'Preweek';

$userId = getCurrentUserId();
if (!sca_has_access($conn, (int)$userId, 'preweek_unit', $unitId)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: student_preweek');
    exit;
}

$listQ = mysqli_query($conn, '
  SELECT t.preweek_topic_id, t.title, t.description,
    (SELECT COUNT(*) FROM preweek_videos v WHERE v.preweek_topic_id = t.preweek_topic_id) AS videos_cnt,
    (SELECT COUNT(*) FROM preweek_handouts h WHERE h.preweek_topic_id = t.preweek_topic_id) AS handouts_cnt
  FROM preweek_topics t
  WHERE t.preweek_unit_id=' . (int)$unitId . '
  ORDER BY t.sort_order ASC, t.preweek_topic_id DESC
');
$topicRows = [];
if ($listQ) {
    while ($row = mysqli_fetch_assoc($listQ)) {
        $topicRows[] = $row;
    }
}

$itemsForAlpine = [];
foreach ($topicRows as $row) {
    $tid = (int)$row['preweek_topic_id'];
    $topicOpen = sca_has_access($conn, (int)$userId, 'preweek_topic', $tid);
    $itemsForAlpine[] = [
        'id' => $tid,
        'title' => trim((string)($row['title'] ?? '')) ?: 'Untitled',
        'desc' => trim((string)($row['description'] ?? '')),
        'href' => $topicOpen ? 'student_preweek_viewer?preweek_topic_id=' . $tid : '#',
        'videos' => (int)($row['videos_cnt'] ?? 0),
        'handouts' => (int)($row['handouts_cnt'] ?? 0),
        'locked' => !$topicOpen,
    ];
}

$rowTotal = count($itemsForAlpine);
$pageTitle = $unitTitle . ' - Materials';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require_once __DIR__ . '/includes/student_lock_styles.php'; ?>
  <?php require_once __DIR__ . '/includes/student_materials_list_styles.php'; ?>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    .preweek-inner-page { background: transparent; }
    .pw-sub-back-btn {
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
    .pw-sub-back-btn:hover { border-color: #1F58C3; color: #1F58C3; background: #f8fafc; }
    .pw-sub-title {
      background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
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
    .pw-toolbar__right { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
    .pw-toolbar .materials-search-wrap { flex: 1 1 240px; max-width: 24rem; }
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
    .pw-dd-trigger:hover { border-color: #94a3b8; color: #1F58C3; background: #f8fafc; }
    .pw-dd-caret { font-size: 0.7rem; color: #64748b; transition: transform 0.15s ease; }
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
    .pw-main-card .lesson-cards-wrap,
    .pw-main-card .lesson-list-wrap { padding: 0 !important; }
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
    .pw-main-card .lesson-card__title { color: #0f172a !important; font-weight: 700 !important; }
    .pw-main-card .lesson-card__cta { color: #1F58C3 !important; }
    .pw-main-card .lesson-card__meta {
      margin-top: 1.15rem !important;
      padding-top: 0.85rem !important;
      border-top: 1px solid #f1f5f9 !important;
    }
    .pw-main-card .lesson-no-match,
    .pw-main-card .lesson-empty-state {
      background: transparent !important;
      border: 0 !important;
      border-radius: 0 !important;
      padding: 3rem 1.25rem !important;
      color: #64748b !important;
    }
    .pw-main-card .lesson-no-match i,
    .pw-main-card .lesson-empty-state i {
      color: #94a3b8 !important;
      font-size: 2rem !important;
      margin-bottom: 0.5rem !important;
    }
    @media (max-width: 640px) {
      .student-dashboard-page { padding-left: 0.75rem !important; padding-right: 0.75rem !important; }
      .student-dashboard-page header h1 { font-size: 1.45rem !important; line-height: 1.18 !important; word-break: break-word; }
      .pw-main-card { padding: 1rem 0.9rem 1.15rem; }
      .pw-toolbar .materials-search-wrap { flex: 1 1 100%; max-width: 100%; }
    }
    [x-cloak] { display: none !important; }
    html[data-student-theme="dark"] .pw-main-card,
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
    html[data-student-theme="dark"] .pw-main-card .lesson-card,
    html[data-student-theme="dark"] .pw-main-card .lesson-card__body {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__title,
    html[data-student-theme="dark"] .pw-main-card .lesson-card__cta { color: #f1f5fb !important; }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__cta { color: #93c5fd !important; }
    html[data-student-theme="dark"] .pw-main-card .lesson-card__meta,
    html[data-student-theme="dark"] .pw-main-card .lesson-no-match,
    html[data-student-theme="dark"] .pw-main-card .lesson-empty-state { color: #93a4be !important; border-color: rgba(148, 183, 255, 0.14) !important; }
  </style>
  <script>
  window.__EREVIEW_PREWEEK_ITEMS__ = <?php echo json_encode($itemsForAlpine, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
  </script>
  <script>
  document.addEventListener('alpine:init', function() {
    Alpine.data('preweekMaterialsPage', function() {
      return {
        materialsView: 'cards',
        materialsItems: [],
        materialsSearch: '',
        materialsSort: 'id_desc',
        get materialsFiltered() {
          var list = this.materialsItems.slice();
          var q = (this.materialsSearch || '').trim().toLowerCase();
          if (q) {
            list = list.filter(function(it) {
              var t = (it.title || '').toLowerCase();
              var d = (it.desc || '').toLowerCase();
              return t.indexOf(q) !== -1 || d.indexOf(q) !== -1;
            });
          }
          var sort = this.materialsSort;
          if (sort === 'title_asc') {
            list.sort(function(a, b) { return (a.title || '').localeCompare(b.title || '', undefined, { sensitivity: 'base' }); });
          } else if (sort === 'title_desc') {
            list.sort(function(a, b) { return (b.title || '').localeCompare(a.title || '', undefined, { sensitivity: 'base' }); });
          } else if (sort === 'id_asc') {
            list.sort(function(a, b) { return a.id - b.id; });
          } else {
            list.sort(function(a, b) { return b.id - a.id; });
          }
          return list;
        },
        init: function() {
          try {
            if (window.__EREVIEW_PREWEEK_ITEMS__ && Array.isArray(window.__EREVIEW_PREWEEK_ITEMS__)) {
              this.materialsItems = window.__EREVIEW_PREWEEK_ITEMS__.slice();
            }
          } catch (e) {}
          try {
            var v = localStorage.getItem('ereview_preweek_materials_view');
            if (v === 'list' || v === 'cards') this.materialsView = v;
          } catch (e) {}
          try {
            var ms = localStorage.getItem('ereview_preweek_materials_sort');
            if (ms === 'id_asc' || ms === 'id_desc' || ms === 'title_asc' || ms === 'title_desc') {
              this.materialsSort = ms;
            }
          } catch (e) {}
        }
      };
    });
  });
  </script>
</head>
<body class="font-sans antialiased preweek-inner-page student-protected student-shell-page" x-data="preweekMaterialsPage()">
  <?php include 'student_sidebar.php'; ?>
  <?php include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full pb-8" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <section class="mb-6">
      <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">PRE-WEEK</span>
        <a href="student_preweek" class="pw-sub-back-btn" style="grid-column: 1; grid-row: 2;" aria-label="Back to Pre-week" title="Back to Pre-week">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <div style="grid-column: 2; grid-row: 2; min-width: 0;">
          <h1 class="pw-sub-title text-3xl sm:text-4xl font-extrabold m-0 tracking-tight inline-block" style="line-height: 1.12;"><?php echo h($unitTitle); ?></h1>
        </div>
        <p class="text-sm sm:text-base text-slate-500 mt-1 mb-0" style="grid-column: 2; grid-row: 3;">
          <?php echo (int)$rowTotal; ?> lecture<?php echo $rowTotal === 1 ? '' : 's'; ?> &middot; Videos and handouts
        </p>
      </header>
    </section>

    <div class="pw-main-card">
      <?php if ($rowTotal === 0): ?>
      <div class="lesson-empty-state" role="status">
        <i class="bi bi-inbox" aria-hidden="true"></i>
        No materials yet. Your school may add lectures here later.
      </div>
      <?php else: ?>
      <div class="pw-toolbar" role="search">
        <div class="materials-search-wrap">
          <i class="bi bi-search materials-search-icon" aria-hidden="true"></i>
          <label for="preweek-mat-search" class="sr-only">Search materials</label>
          <input
            id="preweek-mat-search"
            type="search"
            class="materials-search-input"
            placeholder="Search by title..."
            autocomplete="off"
            x-model.debounce.300ms="materialsSearch"
          >
        </div>
        <div class="pw-toolbar__right">
          <div class="materials-view-toggle" role="group" aria-label="Layout">
            <span class="materials-view-toggle__label">View</span>
            <div class="materials-view-seg">
              <button type="button"
                @click="materialsView = 'cards'; try { localStorage.setItem('ereview_preweek_materials_view', 'cards'); } catch (e) {}"
                :class="materialsView === 'cards' ? 'is-active' : ''"
                :aria-pressed="materialsView === 'cards'"
                aria-label="Card view">
                <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span class="hidden sm:inline">Cards</span>
              </button>
              <button type="button"
                @click="materialsView = 'list'; try { localStorage.setItem('ereview_preweek_materials_view', 'list'); } catch (e) {}"
                :class="materialsView === 'list' ? 'is-active' : ''"
                :aria-pressed="materialsView === 'list'"
                aria-label="List view">
                <i class="bi bi-list-ul" aria-hidden="true"></i><span class="hidden sm:inline">List</span>
              </button>
            </div>
          </div>
          <div class="materials-sort-group" x-data="{ sortOpen: false }" @click.outside="sortOpen = false" style="position: relative;">
            <span class="materials-sort-group__label" id="preweek-sort-lbl">Sort</span>
            <button type="button"
                    class="pw-dd-trigger"
                    @click="sortOpen = !sortOpen"
                    :aria-expanded="sortOpen"
                    aria-haspopup="true"
                    aria-labelledby="preweek-sort-lbl">
              <span x-text="materialsSort === 'id_asc' ? 'Oldest first' : (materialsSort === 'id_desc' ? 'Newest first' : (materialsSort === 'title_asc' ? 'Title A-Z' : 'Title Z-A'))"></span>
              <i class="bi bi-chevron-down pw-dd-caret" :class="sortOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="pw-dd-menu" x-show="sortOpen" x-cloak x-transition.opacity.duration.150ms role="menu">
              <button type="button" class="pw-dd-item" :class="materialsSort === 'id_desc' ? 'is-active' : ''" @click="materialsSort = 'id_desc'; try { localStorage.setItem('ereview_preweek_materials_sort', 'id_desc'); } catch (e) {} sortOpen = false"><span>Newest first</span></button>
              <button type="button" class="pw-dd-item" :class="materialsSort === 'id_asc' ? 'is-active' : ''" @click="materialsSort = 'id_asc'; try { localStorage.setItem('ereview_preweek_materials_sort', 'id_asc'); } catch (e) {} sortOpen = false"><span>Oldest first</span></button>
              <button type="button" class="pw-dd-item" :class="materialsSort === 'title_asc' ? 'is-active' : ''" @click="materialsSort = 'title_asc'; try { localStorage.setItem('ereview_preweek_materials_sort', 'title_asc'); } catch (e) {} sortOpen = false"><span>Title A-Z</span></button>
              <button type="button" class="pw-dd-item" :class="materialsSort === 'title_desc' ? 'is-active' : ''" @click="materialsSort = 'title_desc'; try { localStorage.setItem('ereview_preweek_materials_sort', 'title_desc'); } catch (e) {} sortOpen = false"><span>Title Z-A</span></button>
            </div>
          </div>
        </div>
      </div>

      <div x-show="materialsView === 'cards'" x-cloak class="lesson-cards-wrap">
        <div class="lesson-cards-grid" role="list">
          <template x-for="(it, idx) in materialsFiltered" :key="it.id">
            <a :href="it.locked ? '#' : it.href" @click="it.locked && $event.preventDefault()" class="lesson-card" :class="it.locked ? 'lms-locked-card' : ''" role="listitem">
              <span class="lms-lock-badge" x-show="it.locked"><i class="bi bi-lock-fill"></i> Locked</span>
              <div class="lesson-card__top">
                <span class="lesson-card__badge" aria-hidden="true" x-text="idx + 1"></span>
              </div>
              <h3 class="lesson-card__title" x-text="it.title"></h3>
              <p class="text-xs text-slate-500 mt-1 mb-0 line-clamp-2" x-show="it.desc" x-text="it.desc"></p>
              <p class="text-xs text-slate-500 mt-2 mb-0">
                <span class="inline-flex items-center gap-3 flex-wrap">
                  <span><i class="bi bi-play-circle"></i> <span x-text="it.videos"></span> video<span x-show="it.videos !== 1">s</span></span>
                  <span><i class="bi bi-file-earmark-pdf"></i> <span x-text="it.handouts"></span> handout<span x-show="it.handouts !== 1">s</span></span>
                </span>
              </p>
              <div class="lesson-card__meta" style="justify-content: flex-end;">
                <span class="lesson-card__cta">Open <i class="bi bi-arrow-right-short" aria-hidden="true"></i></span>
              </div>
            </a>
          </template>
        </div>
      </div>

      <div x-show="materialsView === 'list'" x-cloak class="lesson-list-wrap">
        <ul class="lesson-list" role="list">
          <template x-for="(it, idx) in materialsFiltered" :key="it.id">
            <li class="lesson-list__item" role="listitem">
              <a :href="it.locked ? '#' : it.href" @click="it.locked && $event.preventDefault()" class="lesson-list__link" :class="it.locked ? 'lms-locked-card' : ''">
                <span class="lesson-list__idx" aria-hidden="true" x-text="idx + 1"></span>
                <div class="lesson-list__body">
                  <h3 class="lesson-list__title" x-text="it.title"></h3>
                  <span class="lesson-list__sub"><span x-text="it.videos"></span> video<span x-show="it.videos !== 1">s</span> &middot; <span x-text="it.handouts"></span> handout<span x-show="it.handouts !== 1">s</span></span>
                </div>
              </a>
            </li>
          </template>
        </ul>
      </div>

      <div class="lesson-no-match" role="status" x-show="materialsFiltered.length === 0 && materialsItems.length > 0" x-cloak>
        <i class="bi bi-search" aria-hidden="true"></i>
        No lectures match your search. Try different keywords or clear the search box.
      </div>
      <?php endif; ?>
    </div>
  </div>
</main>
</body>
</html>
