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
    'lesson_id' => (int) ($_GET['lesson_id'] ?? 0),
    'sort' => (string) ($_GET['sort'] ?? 'updated_desc'),
    'page' => max(1, (int) ($_GET['page'] ?? 1)),
    'per_page' => 20,
];
$list = student_cpa_notes_list($conn, $userId, $filters);
$subjects = student_cpa_list_subjects($conn);
$lessons = student_cpa_list_lessons($conn, $filters['subject_id']);
$pageTitle = 'My Notes';
$apiUrl = 'student_cpa_review_api';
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
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">NOTES</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Your digital notebook — capture ideas while studying lessons.</p>
      </div>
    </header>

    <?php
      $cpaFilterAction = 'student_cpa_notes';
      $cpaSubjects = $subjects;
      $cpaLessons = $lessons;
      $cpaShowLesson = true;
      $cpaQ = $filters['q'];
      $cpaSubjectId = $filters['subject_id'];
      $cpaLessonId = $filters['lesson_id'];
      $cpaSort = $filters['sort'];
      $cpaFilterActions = '<button type="button" class="cpa-toolbar-btn is-active" style="padding:0.52rem 1.05rem;" data-cpa-action="open_note_modal"><i class="bi bi-plus-lg"></i> Add note</button>';
      require __DIR__ . '/includes/components/cpa_review_filters.php';
    ?>

    <?php if (empty($list['rows'])): ?>
      <?php
        $cpaEmptyIcon = 'bi-journal-text';
        $cpaEmptyTitle = 'No notes yet';
        $cpaEmptyText = 'Use Add Note on a lesson, or create one here.';
        $cpaEmptyCtaHref = 'student_subjects';
        $cpaEmptyCtaLabel = 'Browse subjects';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <div class="cpa-list">
        <?php foreach ($list['rows'] as $n):
          $tags = array_filter(array_map('trim', preg_split('/[,#]+/', (string) ($n['tags'] ?? '')) ?: []));
        ?>
          <div data-cpa-row class="cpa-list-row">
            <div class="cpa-list-main">
              <h2 class="cpa-list-title">
                <?php echo h($n['title'] ?: 'Untitled note'); ?>
              </h2>
              <p class="cpa-list-meta">
                <?php echo !empty($n['subject_name']) ? h($n['subject_name']) : 'No subject'; ?>
                <?php if (!empty($n['lesson_title'])): ?> · <?php echo h($n['lesson_title']); ?><?php endif; ?>
                <?php if (!empty($n['updated_at'])): ?> · <?php echo h(date('M j, Y', strtotime($n['updated_at']))); ?><?php endif; ?>
              </p>
              <div class="cpa-list-body cpa-note-body"><?php echo student_cpa_sanitize_html((string) ($n['content'] ?? '')); ?></div>
              <?php if ($tags): ?>
                <div class="flex flex-wrap gap-1.5 mt-2">
                  <?php foreach ($tags as $tag): ?>
                    <span class="cpa-tag">#<?php echo h(ltrim($tag, '#')); ?></span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            <div class="cpa-kebab-wrap">
              <button type="button" class="cpa-kebab-btn" aria-label="Note actions" title="Actions">
                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
              </button>
              <div class="cpa-kebab-menu" role="menu">
                <?php if (!empty($n['lesson_id'])): ?>
                  <a href="student_lesson_viewer?lesson_id=<?php echo (int) $n['lesson_id']; ?>&subject_id=<?php echo (int) ($n['subject_id'] ?? 0); ?>" class="cpa-kebab-item" role="menuitem">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Open lesson
                  </a>
                <?php endif; ?>
                <button type="button" class="cpa-kebab-item cpa-kebab-item--danger" role="menuitem" data-cpa-action="note_delete" data-note-id="<?php echo (int) $n['note_id']; ?>" data-confirm="Delete this note?">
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
            'q' => $filters['q'],
            'subject_id' => $filters['subject_id'] ?: null,
            'lesson_id' => $filters['lesson_id'] ?: null,
            'sort' => $filters['sort'],
        ], static fn($v) => $v !== null && $v !== '');
        require __DIR__ . '/includes/components/cpa_review_pager.php';
      ?>
    <?php endif; ?>
  </div>

  <?php
    $csrfToken = $csrf;
    $cpaNoteSubjectId = $filters['subject_id'];
    $cpaNoteLessonId = $filters['lesson_id'];
    require __DIR__ . '/includes/components/cpa_review_note_modal.php';
  ?>
  <script>window.CPA_REVIEW = Object.assign(window.CPA_REVIEW || {}, { apiUrl: <?php echo json_encode($apiUrl); ?>, csrf: <?php echo json_encode($csrf); ?>, reloadOnSave: true });</script>
  <script src="assets/js/student-cpa-review.js"></script>
</body>
</html>
