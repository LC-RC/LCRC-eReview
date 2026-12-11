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
$list = student_cpa_concepts_list($conn, $userId, $filters);
$subjects = student_cpa_list_subjects($conn);
$pageTitle = 'Important Concepts';
$apiUrl = 'student_cpa_review_api';
$flash = '';
$editId = (int) ($_GET['edit'] ?? 0);
$editRow = $editId > 0 ? student_cpa_concept_get($conn, $userId, $editId) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'save_concept') {
    if (!verifyCSRFToken((string) ($_POST['csrf_token'] ?? ''))) {
        $flash = 'Invalid CSRF token.';
    } else {
        $res = student_cpa_concept_save($conn, $userId, [
            'important_id' => (int) ($_POST['important_id'] ?? 0),
            'title' => (string) ($_POST['title'] ?? ''),
            'topic' => (string) ($_POST['topic'] ?? ''),
            'body' => (string) ($_POST['body'] ?? ''),
            'subject_id' => (int) ($_POST['subject_id'] ?? 0),
            'is_last_minute' => !empty($_POST['is_last_minute']) ? 1 : 0,
        ]);
        if (!empty($res['ok'])) {
            header('Location: student_cpa_important');
            exit;
        }
        $flash = $res['error'] ?? 'Could not save concept.';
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
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">IMPORTANT CONCEPTS</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Must-know CPA concepts you write yourself — separate from notes.</p>
      </div>
    </header>

    <?php if ($flash !== ''): ?>
      <div class="mb-3 rounded-xl border border-rose-200 bg-rose-50 text-rose-800 px-4 py-2 text-sm"><?php echo h($flash); ?></div>
    <?php endif; ?>

    <form method="post" class="mb-5 rounded-2xl border border-[#1665A0]/12 bg-white p-4 sm:p-5 grid grid-cols-1 md:grid-cols-2 gap-3">
      <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
      <input type="hidden" name="form" value="save_concept">
      <input type="hidden" name="important_id" value="<?php echo (int) ($editRow['important_id'] ?? 0); ?>">
      <div class="md:col-span-2">
        <label class="block text-xs font-bold uppercase text-[#64748b] mb-1"><?php echo $editRow ? 'Edit concept' : 'Add concept'; ?></label>
        <input type="text" name="title" required maxlength="255" value="<?php echo h((string) ($editRow['title'] ?? '')); ?>" class="w-full rounded-lg border border-[#1665A0]/25 px-3 py-2 text-sm" placeholder="Concept title (e.g. Lower of Cost and NRV)">
      </div>
      <div>
        <label class="block text-xs font-bold uppercase text-[#64748b] mb-1">Subject</label>
        <select name="subject_id" class="w-full rounded-lg border border-[#1665A0]/25 px-3 py-2 text-sm">
          <option value="0">Select subject</option>
          <?php foreach ($subjects as $s): ?>
            <option value="<?php echo (int) $s['subject_id']; ?>" <?php echo (int) ($editRow['subject_id'] ?? 0) === (int) $s['subject_id'] ? 'selected' : ''; ?>><?php echo h($s['subject_name']); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-bold uppercase text-[#64748b] mb-1">Topic</label>
        <input type="text" name="topic" maxlength="255" value="<?php echo h((string) ($editRow['topic'] ?? '')); ?>" class="w-full rounded-lg border border-[#1665A0]/25 px-3 py-2 text-sm" placeholder="e.g. Inventories">
      </div>
      <div class="md:col-span-2">
        <label class="block text-xs font-bold uppercase text-[#64748b] mb-1">Why is this important?</label>
        <textarea name="body" rows="3" class="w-full rounded-lg border border-[#1665A0]/25 px-3 py-2 text-sm" placeholder="Used when determining inventory valuation…"><?php echo h((string) ($editRow['body'] ?? '')); ?></textarea>
      </div>
      <div class="md:col-span-2 flex flex-wrap items-center gap-3">
        <label class="inline-flex items-center gap-2 text-sm font-medium text-[#143D59]">
          <input type="checkbox" name="is_last_minute" value="1" <?php echo !empty($editRow['is_last_minute']) ? 'checked' : ''; ?>>
          Pin to Last-Minute Review
        </label>
        <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold bg-[#1665A0] text-white"><?php echo $editRow ? 'Update concept' : 'Save concept'; ?></button>
        <?php if ($editRow): ?>
          <a href="student_cpa_important" class="text-sm font-semibold text-[#64748b] hover:underline">Cancel edit</a>
        <?php endif; ?>
      </div>
    </form>

    <?php
      $cpaFilterAction = 'student_cpa_important';
      $cpaSubjects = $subjects;
      $cpaShowLesson = false;
      $cpaShowSort = false;
      $cpaQ = $filters['q'];
      $cpaSubjectId = $filters['subject_id'];
      require __DIR__ . '/includes/components/cpa_review_filters.php';
    ?>

    <?php if (empty($list['rows'])): ?>
      <?php
        $cpaEmptyIcon = 'bi-star';
        $cpaEmptyTitle = 'Start your concept bank';
        $cpaEmptyText = 'Add must-know CPA rules here (title, subject, topic, why it matters). Pin any concept to Last-Minute Review before the exam.';
        $cpaEmptyCtaHref = '#';
        $cpaEmptyCtaLabel = 'Scroll up to add a concept';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <div class="cpa-list">
        <?php foreach ($list['rows'] as $row): ?>
          <div data-cpa-row class="cpa-list-row">
            <div class="cpa-list-main">
              <h2 class="cpa-list-title">
                <i class="bi bi-star-fill text-amber-500" aria-hidden="true"></i>
                <?php echo h($row['title'] ?: 'Concept'); ?>
              </h2>
              <p class="cpa-list-meta">
                <?php echo h($row['subject_name'] ?? 'No subject'); ?>
                <?php if (!empty($row['topic'])): ?> · <?php echo h($row['topic']); ?><?php endif; ?>
              </p>
              <?php if (!empty($row['body'])): ?>
                <p class="cpa-list-body whitespace-pre-wrap"><?php echo h($row['body']); ?></p>
              <?php endif; ?>
            </div>
            <div class="cpa-kebab-wrap">
              <button type="button" class="cpa-kebab-btn" aria-label="Concept actions" title="Actions">
                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
              </button>
              <div class="cpa-kebab-menu" role="menu">
                <?php if (!empty($row['subject_id'])): ?>
                  <a href="student_subject?subject_id=<?php echo (int) $row['subject_id']; ?>" class="cpa-kebab-item" role="menuitem">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Open
                  </a>
                <?php endif; ?>
                <a href="student_cpa_important?edit=<?php echo (int) $row['important_id']; ?>" class="cpa-kebab-item" role="menuitem">
                  <i class="bi bi-pencil" aria-hidden="true"></i> Edit
                </a>
                <button type="button" class="cpa-kebab-item" role="menuitem" data-cpa-action="concept_last_minute"
                  data-important-id="<?php echo (int) $row['important_id']; ?>"
                  data-is-last-minute="<?php echo empty($row['is_last_minute']) ? '1' : '0'; ?>">
                  <i class="bi bi-pin-angle" aria-hidden="true"></i> <?php echo empty($row['is_last_minute']) ? 'Pin last-minute' : 'Unpin'; ?>
                </button>
                <button type="button" class="cpa-kebab-item cpa-kebab-item--danger" role="menuitem" data-cpa-action="concept_delete"
                  data-important-id="<?php echo (int) $row['important_id']; ?>"
                  data-confirm="Remove this concept?">
                  <i class="bi bi-trash" aria-hidden="true"></i> Remove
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
  <script>window.CPA_REVIEW = { apiUrl: <?php echo json_encode($apiUrl); ?>, csrf: <?php echo json_encode($csrf); ?> };</script>
  <script src="assets/js/student-cpa-review.js"></script>
</body>
</html>
