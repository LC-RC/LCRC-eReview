<?php
declare(strict_types=1);

/**
 * Excel (.xlsx) download: per-examinee progress — finished assessments only.
 */
require_once dirname(__DIR__, 2) . '/auth.php';
requireRole('professor_admin');
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';
professor_admin_require($conn, 'monitoring.export');
require_once dirname(__DIR__) . '/includes/college_schema.php';
require_once dirname(__DIR__) . '/includes/examination_monitor_helpers.php';
require_once dirname(__DIR__) . '/includes/exam_progress_report_xlsx.php';

$uid = (int)getCurrentUserId();
$scope = examination_monitor_parse_scope($_GET);
if ($scope === null) {
    $_SESSION['message'] = 'Invalid assessment selected.';
    header('Location: professor_examination_monitor');
    exit;
}

$ctx = examination_monitor_load_context($conn, $uid, $scope['exam_type'], $scope['assessment_id']);
if (!$ctx) {
    $_SESSION['message'] = 'Assessment not found.';
    header('Location: professor_examination_monitor');
    exit;
}

$now = date('Y-m-d H:i:s');
examination_monitor_finalize_expired($conn, $scope);
$metrics = examination_monitor_metrics($conn, $scope);
$window = examination_monitor_running_finished($conn, $ctx, $metrics, $now);
$isFinished = $window['is_finished'];

if (!$isFinished) {
    $_SESSION['message'] = 'Excel report is only available after the exam is finished.';
    header('Location: ' . examination_monitor_scoped_url($scope));
    exit;
}

$rows = examination_monitor_export_rows($conn, $ctx, $isFinished);
require_once dirname(__DIR__) . '/includes/professor_admin_answer_release.php';
if (!professor_admin_monitor_scores_released($conn, $uid, (string)($scope['exam_type'] ?? ''), (int)$scope['assessment_id'], is_array($ctx['row'] ?? null) ? $ctx['row'] : [])) {
    $rows = professor_admin_withhold_progress_scores($rows);
}

$lookupRows = [];
foreach (examination_monitor_progress_rows($conn, $scope) as $st) {
    $sn = trim((string)($st['student_number'] ?? ''));
    if ($sn === '') {
        continue;
    }
    $lookupRows[] = [
        'student_number' => $sn,
        'full_name' => (string)($st['full_name'] ?? ''),
        'email' => (string)($st['email'] ?? ''),
    ];
}

ereview_output_exam_progress_xlsx((string)$ctx['title'], $rows, $lookupRows);
exit;
