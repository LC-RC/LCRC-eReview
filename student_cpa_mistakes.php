<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_cpa_review.php';
requireRole('student');

$userId = (int) getCurrentUserId();
student_cpa_review_ensure_schema($conn);
student_cpa_sync_quiz_mistakes($conn, $userId);
$csrf = generateCSRFToken();
$filters = [
    'q' => trim((string) ($_GET['q'] ?? '')),
    'subject_id' => (int) ($_GET['subject_id'] ?? 0),
    'reviewed' => 'all',
    'page' => max(1, (int) ($_GET['page'] ?? 1)),
    'per_page' => 20,
];
$list = student_cpa_mistakes_list($conn, $userId, $filters);
$subjects = student_cpa_list_subjects($conn);
$pageTitle = 'My Mistakes';
$apiUrl = 'student_cpa_review_api';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'update_note') {
    if (verifyCSRFToken((string) ($_POST['csrf_token'] ?? ''))) {
        student_cpa_mistake_update($conn, $userId, (int) ($_POST['mistake_id'] ?? 0), [
            'personal_note' => (string) ($_POST['personal_note'] ?? ''),
            'is_reviewed' => 0,
        ]);
    }
    header('Location: student_cpa_mistakes?' . http_build_query(array_filter([
        'q' => $filters['q'] ?: null,
        'subject_id' => $filters['subject_id'] ?: null,
        'page' => $filters['page'] > 1 ? $filters['page'] : null,
    ])));
    exit;
}

$resolveChoiceText = static function (array $row, string $letter): string {
    $l = strtoupper(trim($letter));
    if ($l === '') {
        return '—';
    }
    $map = [
        'A' => trim((string) ($row['choice_a'] ?? '')),
        'B' => trim((string) ($row['choice_b'] ?? '')),
        'C' => trim((string) ($row['choice_c'] ?? '')),
        'D' => trim((string) ($row['choice_d'] ?? '')),
    ];
    $txt = $map[$l] ?? '';
    return $txt !== '' ? ($l . '. ' . $txt) : $l;
};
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
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">MISTAKE NOTEBOOK</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Wrong answers from your submitted quizzes — with your personal notes.</p>
      </div>
    </header>

    <?php
      $cpaFilterAction = 'student_cpa_mistakes';
      $cpaSubjects = $subjects;
      $cpaShowLesson = false;
      $cpaShowSort = false;
      $cpaQ = $filters['q'];
      $cpaSubjectId = $filters['subject_id'];
      $cpaExtraFilters = '';
      require __DIR__ . '/includes/components/cpa_review_filters.php';
    ?>

    <?php if (empty($list['rows'])): ?>
      <?php
        $cpaEmptyIcon = 'bi-exclamation-diamond';
        $cpaEmptyTitle = 'Mistake notebook is empty';
        $cpaEmptyText = 'Wrong answers from your submitted quizzes will appear here automatically.';
        $cpaEmptyCtaHref = 'student_subjects';
        $cpaEmptyCtaLabel = 'Go to quizzes';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <div class="cpa-list">
        <?php foreach ($list['rows'] as $m):
          $mid = (int) $m['mistake_id'];
          $qText = trim((string) ($m['question_text'] ?? $m['question_preview'] ?? 'Question'));
          $wrongText = $resolveChoiceText($m, (string) ($m['selected_answer'] ?? ''));
          $correctText = $resolveChoiceText($m, (string) ($m['correct_answer'] ?? ''));
          $noteText = trim((string) ($m['personal_note'] ?? ''));
        ?>
          <div data-cpa-row class="cpa-list-row">
            <div class="cpa-list-main">
              <p class="cpa-list-meta" style="margin:0 0 0.25rem;">
                <?php echo h($m['quiz_title'] ?? 'Quiz'); ?><?php if (!empty($m['subject_name'])): ?> · <?php echo h($m['subject_name']); ?><?php endif; ?>
              </p>
              <p class="cpa-list-title" style="font-weight:600;line-height:1.45;"><?php echo h($qText); ?></p>
              <div style="display:flex;flex-direction:column;gap:0.35rem;margin-top:0.55rem;font-size:0.82rem;">
                <div style="color:#B91C1C;background:#FEF2F2;border:1px solid #FECACA;border-radius:0.5rem;padding:0.35rem 0.65rem;">
                  <strong>Your answer:</strong> <?php echo h($wrongText); ?>
                </div>
                <div style="color:#047857;background:#ECFDF5;border:1px solid #A7F3D0;border-radius:0.5rem;padding:0.35rem 0.65rem;">
                  <strong>Correct answer:</strong> <?php echo h($correctText); ?>
                </div>
              </div>
              <?php if ($noteText !== ''): ?>
                <p class="cpa-mistake-note-view" data-note-view="<?php echo $mid; ?>" style="margin:0.55rem 0 0;font-size:0.8rem;color:#64748B;line-height:1.45;">
                  <strong style="color:#475569;">Note:</strong> <?php echo nl2br(h($noteText)); ?>
                </p>
              <?php endif; ?>
              <form method="post" class="cpa-mistake-note-form" data-note-form="<?php echo $mid; ?>" style="display:none;margin-top:0.65rem;">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <input type="hidden" name="form" value="update_note">
                <input type="hidden" name="mistake_id" value="<?php echo $mid; ?>">
                <textarea name="personal_note" rows="2" placeholder="Add a short personal note…" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white"><?php echo h($noteText); ?></textarea>
                <div style="display:flex;align-items:center;gap:0.5rem;margin-top:0.45rem;">
                  <button type="submit" class="cpa-toolbar-btn is-active" style="padding:0.38rem 0.85rem;font-size:0.78rem;">Save</button>
                  <button type="button" class="cpa-toolbar-btn" data-note-cancel="<?php echo $mid; ?>" style="padding:0.38rem 0.85rem;font-size:0.78rem;">Cancel</button>
                </div>
              </form>
            </div>
            <div class="cpa-kebab-wrap">
              <button type="button" class="cpa-kebab-btn" aria-label="Mistake actions" title="Actions">
                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
              </button>
              <div class="cpa-kebab-menu" role="menu">
                <button type="button" class="cpa-kebab-item" role="menuitem" data-note-edit="<?php echo $mid; ?>">
                  <i class="bi bi-pencil" aria-hidden="true"></i> <?php echo $noteText !== '' ? 'Edit note' : 'Add note'; ?>
                </button>
                <button type="button" class="cpa-kebab-item cpa-kebab-item--danger" role="menuitem" data-cpa-action="mistake_delete"
                  data-mistake-id="<?php echo $mid; ?>"
                  data-confirm="Remove from mistake notebook?">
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
        $cpaBaseQuery = array_filter([
            'q' => $filters['q'] ?: null,
            'subject_id' => $filters['subject_id'] ?: null,
        ]);
        require __DIR__ . '/includes/components/cpa_review_pager.php';
      ?>
    <?php endif; ?>
  </div>
  <script>
  window.CPA_REVIEW = { apiUrl: <?php echo json_encode($apiUrl); ?>, csrf: <?php echo json_encode($csrf); ?> };
  (function () {
    document.addEventListener('click', function (e) {
      var editBtn = e.target.closest('[data-note-edit]');
      if (editBtn) {
        var id = editBtn.getAttribute('data-note-edit');
        var form = document.querySelector('[data-note-form="' + id + '"]');
        var view = document.querySelector('[data-note-view="' + id + '"]');
        if (form) {
          form.style.display = 'block';
          var ta = form.querySelector('textarea');
          if (ta) ta.focus();
        }
        if (view) view.style.display = 'none';
        return;
      }
      var cancelBtn = e.target.closest('[data-note-cancel]');
      if (cancelBtn) {
        var cid = cancelBtn.getAttribute('data-note-cancel');
        var cform = document.querySelector('[data-note-form="' + cid + '"]');
        var cview = document.querySelector('[data-note-view="' + cid + '"]');
        if (cform) cform.style.display = 'none';
        if (cview) cview.style.display = '';
      }
    });
  })();
  </script>
  <script src="assets/js/student-cpa-review.js"></script>
</body>
</html>
