<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/auth.php';
requireRole('professor_admin');
ereview_release_session_lock();
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';
professor_admin_require($conn, 'monitoring.view', 'json');
require_once dirname(__DIR__) . '/includes/college_schema.php';
require_once dirname(__DIR__) . '/includes/examination_monitor_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$uid = (int)getCurrentUserId();
// Professor poll only. Session values are already read; later work is DB/JSON.
// $_SESSION remains readable in memory and is not written again on this GET.
if (function_exists('ereview_release_session_lock')) {
    ereview_release_session_lock();
}
$scope = examination_monitor_parse_scope($_GET);
if ($scope === null) {
    echo json_encode(['ok' => false, 'error' => 'Invalid scope']);
    exit;
}

$ctx = examination_monitor_load_context($conn, $uid, $scope['exam_type'], $scope['assessment_id']);
if (!$ctx) {
    echo json_encode(['ok' => false, 'error' => 'Not found']);
    exit;
}

$sectionFilter = '';
if ($scope['exam_type'] === 'college_exam') {
    $sectionFilter = examination_monitor_resolve_college_section_filter(
        $conn,
        (int)$scope['assessment_id'],
        $_GET['section'] ?? ''
    )['filter'];
}
echo json_encode(examination_monitor_live_payload($conn, $ctx, $sectionFilter));
exit;
