<?php
require_once dirname(__DIR__, 2) . '/auth.php';
requireRole('professor_admin');
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';
professor_admin_require($conn, 'monitoring.view');
require_once dirname(__DIR__) . '/includes/college_schema.php';

$pageTitle = 'Monitor';

$attempts = [];
$monitorUserId = (int) getCurrentUserId();
$monitorStudentScope = professor_admin_and_user_scope($conn, $monitorUserId, 'a.user_id');
if (professor_admin_actor_is_full($conn, $monitorUserId)) {
    $q = mysqli_prepare($conn, "
      SELECT a.attempt_id, a.score, a.correct_count, a.total_count, a.submitted_at, a.status,
             u.full_name, u.email, t.title AS exam_title, t.exam_id,
             t.review_sheet_available_from, t.review_sheet_available_until
      FROM college_exam_attempts a
      INNER JOIN users u ON u.user_id=a.user_id AND u.role='college_student'
      INNER JOIN college_exams t ON t.exam_id=a.exam_id
      WHERE t.created_by=?" . $monitorStudentScope . "
      ORDER BY a.submitted_at DESC
      LIMIT 100
    ");
    if ($q) {
        mysqli_stmt_bind_param($q, 'i', $monitorUserId);
        mysqli_stmt_execute($q);
        $attemptResult = mysqli_stmt_get_result($q);
        if ($attemptResult) {
            while ($r = mysqli_fetch_assoc($attemptResult)) {
                $attempts[] = $r;
            }
        }
        mysqli_stmt_close($q);
    }
} else {
    $attemptOwner = professor_admin_exam_view_sql($conn, $monitorUserId, 't.created_by', 'regular', 't.exam_id');
    $q = @mysqli_query($conn, "
      SELECT a.attempt_id, a.score, a.correct_count, a.total_count, a.submitted_at, a.status,
             u.full_name, u.email, t.title AS exam_title, t.exam_id,
             t.review_sheet_available_from, t.review_sheet_available_until
      FROM college_exam_attempts a
      INNER JOIN users u ON u.user_id=a.user_id AND u.role='college_student'
      INNER JOIN college_exams t ON t.exam_id=a.exam_id
      WHERE 1=1" . $attemptOwner . $monitorStudentScope . "
      ORDER BY a.submitted_at DESC
      LIMIT 100
    ");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $attempts[] = $r;
        }
        mysqli_free_result($q);
    }
}
require_once dirname(__DIR__) . '/includes/professor_admin_answer_release.php';
$attempts = professor_admin_withhold_college_activity_scores($conn, $monitorUserId, $attempts);

$subs = [];
$monitorSubmissionScope = professor_admin_and_user_scope($conn, $monitorUserId, 's.user_id');
$s = @mysqli_query($conn, "
  SELECT s.submission_id, s.file_name, s.submitted_at, s.status, u.full_name, u.email, t.title AS task_title, t.task_id
  FROM college_submissions s
  INNER JOIN users u ON u.user_id=s.user_id
  INNER JOIN college_upload_tasks t ON t.task_id=s.task_id
  WHERE t.created_by=" . (int) $monitorUserId . $monitorSubmissionScope . "
  ORDER BY s.submitted_at DESC
  LIMIT 100
");
if ($s) {
    while ($r = mysqli_fetch_assoc($s)) {
        $subs[] = $r;
    }
    mysqli_free_result($s);
}

$pageTitle = 'Monitor';
$professorFeatureHero = true;
$adminHeroIcon = 'graph-up';
$adminHeroEyebrow = 'Live operations';
$adminHeroTitle = 'Activity monitor';
$adminHeroSubtitle = 'Recent exam participation and file submissions across your account.';
$adminBreadcrumbs = [['Dashboard', 'professor_admin_dashboard'], ['Monitoring', 'professor_examination_monitor'], ['Activity']];
$adminBackHref = 'professor_examination_monitor';
$adminBackLabel = 'Back to Monitoring';
$adminHeroActions = '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once dirname(__DIR__) . '/includes/examination_head_admin.php'; ?>
</head>
<body class="font-sans antialiased admin-app admin-students-page examination-admin-page professor-admin">
  <?php include __DIR__ . '/professor_admin_sidebar.php'; ?>

  <?php include dirname(__DIR__, 2) . '/includes/components/admin_page_hero.php'; ?>

  <div class="examination-page-shell">
    <h2 class="examination-section-title"><i class="bi bi-clipboard-check"></i> Exam attempts</h2>
    <div class="rounded-xl overflow-hidden page-table students-table-shell mb-6">
      <div class="students-table-scroll">
      <table class="w-full text-left admin-students-table students-table--compact pex-legacy-monitor-table pex-list-table">
        <colgroup>
          <col style="width:18%">
          <col style="width:22%">
          <col style="width:22%">
          <col style="width:10%">
          <col style="width:12%">
          <col style="width:16%">
        </colgroup>
        <thead>
          <tr>
            <th>Student</th>
            <th>Email</th>
            <th>Exam</th>
            <th>Score</th>
            <th>Status</th>
            <th>Submitted</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($attempts)): ?>
          <tr><td colspan="6" class="students-empty-cell">No data yet.</td></tr>
          <?php else: ?>
            <?php foreach ($attempts as $a): ?>
            <tr>
              <td class="font-medium pcs-primary-cell" data-label="Student"><?php echo h($a['full_name']); ?></td>
              <td class="pcs-meta-cell" data-label="Email"><?php echo h($a['email']); ?></td>
              <td class="pcs-meta-cell" data-label="Exam"><?php echo h($a['exam_title']); ?></td>
              <td class="font-bold pcs-meta-cell" data-label="Score"><?php echo $a['score'] !== null ? h((string)$a['score']) . '%' : '-'; ?></td>
              <td class="pcs-badge-cell" data-label="Status"><span class="admin-badge admin-badge--neutral"><?php echo h($a['status']); ?></span></td>
              <td class="pcs-meta-cell" data-label="Submitted"><?php echo $a['submitted_at'] ? h(date('M j, g:i A', strtotime($a['submitted_at']))) : '-'; ?></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>
    </div>

    <h2 class="examination-section-title"><i class="bi bi-folder2-open"></i> File submissions</h2>
    <div class="rounded-xl overflow-hidden page-table students-table-shell">
      <div class="students-table-scroll">
      <table class="w-full text-left admin-students-table students-table--compact pex-legacy-monitor-table pex-list-table">
        <colgroup>
          <col style="width:18%">
          <col style="width:22%">
          <col style="width:22%">
          <col style="width:22%">
          <col style="width:16%">
        </colgroup>
        <thead>
          <tr>
            <th>Student</th>
            <th>Email</th>
            <th>Task</th>
            <th>File</th>
            <th>Submitted</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($subs)): ?>
          <tr><td colspan="5" class="students-empty-cell">No submissions yet.</td></tr>
          <?php else: ?>
            <?php foreach ($subs as $s): ?>
            <tr>
              <td class="font-medium pcs-primary-cell" data-label="Student"><?php echo h($s['full_name']); ?></td>
              <td class="pcs-meta-cell" data-label="Email"><?php echo h($s['email']); ?></td>
              <td class="pcs-meta-cell" data-label="Task"><?php echo h($s['task_title']); ?></td>
              <td class="pcs-meta-cell" data-label="File">
                <?php if (!empty($s['file_name']) && (int) ($s['submission_id'] ?? 0) > 0): ?>
                  <a href="college_upload_file?s=<?php echo (int) $s['submission_id']; ?>" class="font-semibold hover:underline" target="_blank" rel="noopener"><?php echo h($s['file_name']); ?></a>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td class="pcs-meta-cell" data-label="Submitted"><?php echo h(date('M j, g:i A', strtotime($s['submitted_at']))); ?></td>
            </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      </div>
    </div>
  </div>
</body>
</html>
