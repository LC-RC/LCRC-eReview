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
$list = student_cpa_generic_list($conn, $userId, 'student_bookmarks', 'bookmark_id', $filters, 'title,url');
$subjects = student_cpa_list_subjects($conn);
$pageTitle = 'Bookmarks';
$apiUrl = function_exists('ereview_url') ? ereview_url('student_cpa_review_api') : 'student_cpa_review_api';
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
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">BOOKMARKS</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Lessons and resources to return to later before quizzes or preboards.</p>
      </div>
    </header>

    <?php
      $cpaFilterAction = 'student_cpa_bookmarks';
      $cpaSubjects = $subjects;
      $cpaShowLesson = false;
      $cpaShowSort = false;
      $cpaQ = $filters['q'];
      $cpaSubjectId = $filters['subject_id'];
      require __DIR__ . '/includes/components/cpa_review_filters.php';
    ?>

    <?php if (empty($list['rows'])): ?>
      <?php
        $cpaEmptyIcon = 'bi-bookmark';
        $cpaEmptyTitle = 'No bookmarks yet';
        $cpaEmptyText = 'Bookmark a lesson from the lesson viewer to see it here.';
        $cpaEmptyCtaHref = 'student_subjects';
        $cpaEmptyCtaLabel = 'Browse subjects';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <div class="cpa-list">
        <?php foreach ($list['rows'] as $b):
          $href = trim((string) ($b['url'] ?? ''));
          if ($href === '' && ($b['item_type'] ?? '') === 'lesson' && !empty($b['item_id'])) {
              $href = 'student_lesson_viewer?lesson_id=' . (int) $b['item_id'] . '&subject_id=' . (int) ($b['subject_id'] ?? 0);
          }
        ?>
          <div data-cpa-row class="cpa-list-row" style="align-items:center;">
            <div class="cpa-list-main">
              <h2 class="cpa-list-title"><?php echo h($b['title'] ?: 'Bookmark'); ?></h2>
              <p class="cpa-list-meta">
                <?php echo h(ucfirst((string) ($b['item_type'] ?? 'item'))); ?>
                <?php if (!empty($b['subject_name'])): ?> · <?php echo h($b['subject_name']); ?><?php endif; ?>
                · <?php echo !empty($b['created_at']) ? h(date('M j, Y', strtotime($b['created_at']))) : ''; ?>
              </p>
            </div>
            <div class="cpa-kebab-wrap">
              <button type="button" class="cpa-kebab-btn" aria-label="Bookmark actions" title="Actions">
                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
              </button>
              <div class="cpa-kebab-menu" role="menu">
                <?php if ($href !== ''): ?>
                  <a href="<?php echo h($href); ?>" class="cpa-kebab-item" role="menuitem">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Open
                  </a>
                <?php endif; ?>
                <button type="button" class="cpa-kebab-item cpa-kebab-item--danger" role="menuitem" data-cpa-action="bookmark_toggle"
                  data-item-type="<?php echo h($b['item_type']); ?>"
                  data-item-id="<?php echo (int) $b['item_id']; ?>"
                  data-title="<?php echo h($b['title']); ?>"
                  data-subject-id="<?php echo (int) ($b['subject_id'] ?? 0); ?>"
                  data-lesson-id="<?php echo (int) ($b['lesson_id'] ?? 0); ?>">
                  <i class="bi bi-trash" aria-hidden="true"></i> <span data-cpa-label>Remove</span>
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
