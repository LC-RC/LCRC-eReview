<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_cpa_review.php';
requireRole('student');

$userId = (int) getCurrentUserId();
student_cpa_review_ensure_schema($conn);
$csrf = generateCSRFToken();
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'subject_id' => (int) ($_GET['subject_id'] ?? 0),
    'page' => max(1, (int) ($_GET['page'] ?? 1)),
    'per_page' => 20,
];
$list = student_cpa_generic_list($conn, $userId, 'student_quick_review', 'quick_id', $filters, 'title,content,tags');
$subjects = student_cpa_list_subjects($conn);
$pageTitle = 'Quick Review';
$apiUrl = 'student_cpa_review_api';
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'quick_save') {
    if (!verifyCSRFToken((string) ($_POST['csrf_token'] ?? ''))) {
        $flash = 'Invalid CSRF token.';
    } else {
        $res = student_cpa_quick_save($conn, $userId, [
            'quick_id' => (int) ($_POST['quick_id'] ?? 0),
            'title' => (string) ($_POST['title'] ?? ''),
            'content' => (string) ($_POST['content'] ?? ''),
            'tags' => (string) ($_POST['tags'] ?? ''),
            'subject_id' => (int) ($_POST['subject_id'] ?? 0),
            'lesson_id' => (int) ($_POST['lesson_id'] ?? 0),
            'is_important' => !empty($_POST['is_important']) ? 1 : 0,
        ]);
        if (!empty($res['ok'])) {
            header('Location: student_cpa_quick_review');
            exit;
        }
        $flash = $res['error'] ?? 'Save failed.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require __DIR__ . '/includes/components/cpa_review_styles.php'; ?>
</head>
<body class="font-sans antialiased">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page cpa-page min-h-full pb-8">
    <header class="dash-anim delay-1" style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center; margin-bottom: 1.25rem;">
      <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">MY CPA REVIEW</span>
      <a href="student_profile#ereProfSectionCpaReview" class="cpa-sub-back-btn" style="grid-column: 1; grid-row: 2;" aria-label="Back to Profile" title="Back to Profile">
        <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
      </a>
      <div style="grid-column: 2; grid-row: 2; min-width: 0;">
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">QUICK REVIEW</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Short cards for rapid recall before exams.</p>
      </div>
    </header>

    <?php if ($flash !== ''): ?>
      <div class="mb-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-800 px-4 py-2 text-sm"><?php echo h($flash); ?></div>
    <?php endif; ?>

    <?php
      $cpaFilterAction = 'student_cpa_quick_review';
      $cpaSubjects = $subjects;
      $cpaShowLesson = false;
      $cpaShowSort = false;
      $cpaQ = $filters['q'];
      $cpaSubjectId = $filters['subject_id'];
      $cpaFilterActions = '<button type="button" class="cpa-toolbar-btn is-active" style="padding:0.52rem 1.05rem;" id="cpaOpenQuickModalBtn"><i class="bi bi-plus-lg"></i> Add card</button>';
      require __DIR__ . '/includes/components/cpa_review_filters.php';
    ?>

    <?php if (empty($list['rows'])): ?>
      <?php
        $cpaEmptyIcon = 'bi-lightning-charge';
        $cpaEmptyTitle = 'Build quick-recall cards';
        $cpaEmptyText = 'Write short cards for formulas, definitions, and rules. Mark important cards so they appear in Last-Minute Review.';
        $cpaEmptyCtaHref = '#';
        $cpaEmptyCtaLabel = 'Create your first card above';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <div class="cpa-list">
        <?php foreach ($list['rows'] as $q): ?>
          <div data-cpa-row class="cpa-list-row">
            <div class="cpa-list-main">
              <h2 class="cpa-list-title">
                <?php echo h($q['title']); ?>
                <?php if (!empty($q['is_important'])): ?>
                  <span class="cpa-tag">Important</span>
                <?php endif; ?>
              </h2>
              <p class="cpa-list-meta"><?php echo h($q['subject_name'] ?? 'No subject'); ?><?php if (!empty($q['tags'])): ?> · <?php echo h($q['tags']); ?><?php endif; ?></p>
              <p class="cpa-list-body whitespace-pre-wrap"><?php echo h($q['content']); ?></p>
            </div>
            <div class="cpa-kebab-wrap">
              <button type="button" class="cpa-kebab-btn" aria-label="Card actions" title="Actions">
                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
              </button>
              <div class="cpa-kebab-menu" role="menu">
                <button type="button" class="cpa-kebab-item cpa-kebab-item--danger" role="menuitem" data-cpa-action="quick_delete" data-quick-id="<?php echo (int) $q['quick_id']; ?>" data-confirm="Delete this card?">
                  <i class="bi bi-trash" aria-hidden="true"></i> Delete
                </button>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php
        $cpaTotal = $list['total'];
        $cpaPage = $filters['page'];
        $cpaPerPage = $filters['per_page'];
        $cpaBaseQuery = array_filter(['q' => $filters['q'], 'subject_id' => $filters['subject_id'] ?: null]);
        require __DIR__ . '/includes/components/cpa_review_pager.php';
      ?>
    <?php endif; ?>
  </div>

  <div id="cpaQuickModal" class="cpa-modal" hidden role="dialog" aria-modal="true" aria-labelledby="cpaQuickModalTitle">
    <div class="cpa-modal__backdrop" data-cpa-modal-close="cpaQuickModal"></div>
    <div class="cpa-modal__panel">
      <div class="cpa-modal__head">
        <h2 class="text-base font-bold text-slate-900 m-0" id="cpaQuickModalTitle">Add quick card</h2>
        <button type="button" class="cpa-modal__close" data-cpa-modal-close="cpaQuickModal" aria-label="Close">&times;</button>
      </div>
      <div class="cpa-modal__body">
        <form method="post" class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
          <input type="hidden" name="form" value="quick_save">
          <div class="md:col-span-2">
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Title</label>
            <input type="text" name="title" required maxlength="255" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white" placeholder="Card title">
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Subject</label>
            <select name="subject_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
              <option value="0">No subject</option>
              <?php foreach ($subjects as $s): ?>
                <option value="<?php echo (int) $s['subject_id']; ?>"><?php echo h($s['subject_name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Tags</label>
            <input type="text" name="tags" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white" placeholder="Tags (optional)">
          </div>
          <div class="md:col-span-2">
            <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Content</label>
            <textarea name="content" required rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white" placeholder="Condensed content"></textarea>
          </div>
          <div class="md:col-span-2">
            <label class="inline-flex items-center gap-2 text-sm font-medium text-slate-700">
              <input type="checkbox" name="is_important" value="1">
              Include in Last-Minute Review
            </label>
          </div>
          <div class="md:col-span-2 flex items-center justify-end gap-2 pt-2">
            <button type="button" class="cpa-toolbar-btn" data-cpa-modal-close="cpaQuickModal">Cancel</button>
            <button type="submit" class="cpa-toolbar-btn is-active">Save card</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script>
  window.CPA_REVIEW = { apiUrl: <?php echo json_encode($apiUrl); ?>, csrf: <?php echo json_encode($csrf); ?> };
  (function () {
    var modal = document.getElementById('cpaQuickModal');
    var openBtn = document.getElementById('cpaOpenQuickModalBtn');
    if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);
    if (openBtn && modal) {
      openBtn.addEventListener('click', function () {
        modal.hidden = false;
        var inp = modal.querySelector('input[name="title"]');
        if (inp) inp.focus();
      });
    }
    document.querySelectorAll('[data-cpa-modal-close="cpaQuickModal"]').forEach(function (el) {
      el.addEventListener('click', function () { modal.hidden = true; });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modal && !modal.hidden) modal.hidden = true;
    });
  })();
  </script>
  <script src="assets/js/student-cpa-review.js"></script>
</body>
</html>
