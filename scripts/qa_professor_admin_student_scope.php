<?php
/**
 * Phase 3B batch 4: delegated student-scope decisions.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function b4_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function b4_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

$candidates = [11, 22, 33];
b4_check($fails, $passes, 'full account keeps every candidate student', professor_admin_student_visibility_result(4, true, 'full', false, $candidates, []) === $candidates);
b4_check($fails, $passes, 'legacy-full account keeps every candidate student', professor_admin_student_visibility_result(4, true, 'legacy_full', true, $candidates, []) === $candidates);
b4_check(
    $fails,
    $passes,
    'delegated account keeps section and individually matched students',
    professor_admin_student_visibility_result(4, true, 'delegated', false, $candidates, [33, 11]) === [11, 33]
);
b4_check(
    $fails,
    $passes,
    'delegated account drops students outside the matched scope',
    professor_admin_student_visibility_result(4, true, 'delegated', false, $candidates, [22]) === [22]
);
b4_check($fails, $passes, 'successful empty scope returns no students', professor_admin_student_visibility_result(4, true, 'delegated', false, $candidates, []) === []);
b4_check($fails, $passes, 'failed student-scope query denies access', professor_admin_student_visibility_result(4, true, 'delegated', true, $candidates, [11]) === null);
b4_check($fails, $passes, 'unresolved actor denies access', professor_admin_student_visibility_result(4, false, 'delegated', false, $candidates, $candidates) === null);
b4_check($fails, $passes, 'actor id zero denies access', professor_admin_student_visibility_result(0, true, 'full', false, $candidates, $candidates) === null);
b4_check($fails, $passes, 'actor id below zero denies access', professor_admin_student_visibility_result(-3, true, 'delegated', false, $candidates, $candidates) === null);

b4_check($fails, $passes, 'review sheet allows a roster student inside scope', professor_admin_review_sheet_student_allowed(true, [22], 22));
b4_check($fails, $passes, 'forged review-sheet user id is rejected', !professor_admin_review_sheet_student_allowed(true, [22], 99));
b4_check($fails, $passes, 'review sheet rejects a student who is not on the exam roster', !professor_admin_review_sheet_student_allowed(false, [22], 22));
b4_check($fails, $passes, 'review sheet rejects a failed visibility read', !professor_admin_review_sheet_student_allowed(true, null, 22));
b4_check($fails, $passes, 'review sheet rejects an empty visibility result', !professor_admin_review_sheet_student_allowed(true, [], 22));

b4_check($fails, $passes, 'live timeline allows an in-scope attempt', professor_admin_attempt_timeline_allowed(true, 22, true));
b4_check($fails, $passes, 'live timeline rejects an out-of-scope student', !professor_admin_attempt_timeline_allowed(true, 22, false));
b4_check($fails, $passes, 'live timeline rejects an attempt on another exam', !professor_admin_attempt_timeline_allowed(false, 22, true));

$exportRows = [
    ['user_id' => 11, 'name' => 'A'],
    ['user_id' => 22, 'name' => 'B'],
    ['user_id' => 33, 'name' => 'C'],
];
$scopedExport = professor_admin_scoped_export_rows($exportRows, [22, 33]);
b4_check(
    $fails,
    $passes,
    'export rows and totals use the same authorized students',
    count($scopedExport) === 2
    && array_column($scopedExport, 'user_id') === [22, 33]
    && count(professor_admin_scoped_export_rows($exportRows, [])) === 0
    && professor_admin_scoped_export_rows($exportRows, null) === []
);
b4_check(
    $fails,
    $passes,
    'alert rows drop examinees outside the visible set',
    array_column(professor_admin_filter_alert_rows([
        ['user_id' => 11],
        ['user_id' => 22],
    ], [22], false), 'user_id') === [22]
);
b4_check(
    $fails,
    $passes,
    'full roster count helper keeps the supplied counter',
    professor_admin_visible_roster_count(40, [11, 22], [], true) === 40
    && professor_admin_visible_roster_count(40, [11, 22, 33], [22], false) === 1
);

$permissions = b4_src('examination/includes/professor_admin_permissions.php');
$predicateStart = strpos($permissions, 'function professor_admin_student_scope_predicate');
$predicateEnd = strpos($permissions, 'function professor_admin_user_school_column_ready');
$predicate = ($predicateStart !== false && $predicateEnd !== false) ? substr($permissions, $predicateStart, $predicateEnd - $predicateStart) : '';
$filterStart = strpos($permissions, 'function professor_admin_filter_student_ids');
$filterEnd = strpos($permissions, 'function professor_admin_student_visibility_result');
$filterBody = ($filterStart !== false && $filterEnd !== false) ? substr($permissions, $filterStart, $filterEnd - $filterStart) : '';
b4_check(
    $fails,
    $passes,
    'delegated predicate still matches section and individual assignments',
    str_contains($predicate, 'professor_admin_section_assignments')
    && str_contains($predicate, 'professor_admin_student_assignments')
    && str_contains($predicate, 'if ($actorId <= 0)')
    && str_contains($predicate, "return '0=1'")
    && str_contains($predicate, 'legacy_full')
);
b4_check($fails, $passes, 'display filter still collapses a failed read to an empty list', str_contains($filterBody, 'return $visible ?? [];'));

$review = b4_src('examination/professor/professor_exam_review_sheet.php');
$answersPos = strpos($review, 'college_exam_answers');
$visiblePos = strpos($review, 'professor_admin_visible_student_ids');
b4_check(
    $fails,
    $passes,
    'review sheet checks visibility before answers and keeps the results gate',
    str_contains($review, "professor_admin_require(\$conn, 'results.view')")
    && str_contains($review, 'professor_admin_exam_view_sql')
    && !str_contains($review, 'professor_admin_exam_owner_sql')
    && str_contains($review, 'professor_admin_student_visible')
    && str_contains($review, 'professor_admin_review_sheet_student_allowed')
    && $visiblePos !== false
    && $answersPos !== false
    && $visiblePos < $answersPos
);

$monitor = b4_src('examination/includes/examination_monitor_helpers.php');
$export = b4_src('examination/includes/exam_monitor_progress_rows.php');
$dashboard = b4_src('examination/professor/professor_admin_dashboard.php');
$activity = b4_src('examination/professor/professor_monitor.php');
$live = b4_src('examination/professor/professor_examination_monitor_live.php');
$pdf = b4_src('examination/professor/professor_examination_monitor_pdf.php');
$xlsx = b4_src('examination/professor/professor_examination_monitor_xlsx.php');
$helpers = b4_src('examination/includes/college_exam_helpers.php');
$uploadMonitor = b4_src('examination/professor/professor_upload_task_monitor.php');
$uploadFile = b4_src('examination/examinee/college_upload_file.php');
$uploadHelpers = b4_src('examination/includes/college_upload_helpers.php');
$diagnosticAjax = b4_src('examination/examinee/college_diagnostic_ajax.php');
$collegeAjax = b4_src('examination/examinee/college_exam_ajax.php');

$exportApply = strpos($export, 'examination_monitor_apply_professor_student_scope');
$exportSelect = strpos($export, 'FROM users u');
b4_check(
    $fails,
    $passes,
    'progress export scopes student ids before the row query',
    $exportApply !== false && $exportSelect !== false && $exportApply < $exportSelect
);
b4_check(
    $fails,
    $passes,
    'pdf and xlsx exports use the scoped export rows',
    str_contains($pdf, 'examination_monitor_export_rows')
    && str_contains($xlsx, 'examination_monitor_export_rows')
    && str_contains($pdf, "professor_admin_require(\$conn, 'monitoring.export')")
    && str_contains($xlsx, "professor_admin_require(\$conn, 'monitoring.export')")
);
b4_check(
    $fails,
    $passes,
    'live polling checks the student before loading events',
    (bool) preg_match('/professor_admin_attempt_timeline_allowed[\s\S]{0,500}college_exam_attempt_events_list/', $monitor)
    && str_contains($monitor, 'examination_monitor_apply_professor_student_scope')
    && str_contains($monitor, "professor_admin_and_user_scope(\$conn, \$actorId, 'a.user_id')")
    && strpos($live, 'ereview_release_session_lock') < strpos($live, "professor_admin_require(\$conn, 'monitoring.view'")
    && strpos($live, "professor_admin_require(\$conn, 'monitoring.view'") < strpos($live, 'examination_monitor_load_context')
);
b4_check(
    $fails,
    $passes,
    'dashboard student counts and exam activity keep read visibility and student scope',
    str_contains($dashboard, '$dashExamOwner')
    && str_contains($dashboard, 'professor_admin_exam_view_sql')
    && str_contains($dashboard, '$dashDirectoryScope')
    && str_contains($dashboard, '$dashStudentScope')
    && str_contains($dashboard, "professor_admin_require(\$conn, 'dashboard.view')")
);
b4_check(
    $fails,
    $passes,
    'activity attempts keep read visibility and student scope',
    str_contains($activity, 'WHERE t.created_by=?')
    && str_contains($activity, 'professor_admin_exam_view_sql')
    && !str_contains($activity, 'professor_admin_exam_owner_sql')
    && str_contains($activity, 'professor_admin_and_user_scope')
    && str_contains($activity, 'ORDER BY a.submitted_at DESC')
    && str_contains($activity, "professor_admin_require(\$conn, 'monitoring.view')")
);
$rosterStart = strpos($helpers, 'function college_exam_professor_roster_count');
$rosterEnd = strpos($helpers, 'function college_exam_student_on_professor_monitor_roster');
$rosterBody = ($rosterStart !== false && $rosterEnd !== false) ? substr($helpers, $rosterStart, $rosterEnd - $rosterStart) : '';
$fullReturn = strpos($rosterBody, 'return $fullCount;');
$visibleCall = strpos($rosterBody, 'professor_admin_visible_student_ids');
b4_check(
    $fails,
    $passes,
    'full roster count returns the existing counter before a delegated intersection',
    str_contains($rosterBody, 'examination_count_assigned_examinees')
    && str_contains($rosterBody, 'professor_admin_student_scope_restricted')
    && $fullReturn !== false
    && $visibleCall !== false
    && $fullReturn < $visibleCall
);
b4_check(
    $fails,
    $passes,
    'student exam runtime files are not student-scoped',
    !str_contains($diagnosticAjax, 'professor_admin_student')
    && !str_contains($collegeAjax, 'professor_admin_student')
);
b4_check(
    $fails,
    $passes,
    'upload authorization uses student scope rather than the exam-monitor helper',
    !str_contains($uploadMonitor, 'examination_monitor_apply_professor_student_scope')
    && str_contains($uploadFile, 'professor_admin_student_visible')
    && substr_count($uploadHelpers, 'professor_admin_and_user_scope') >= 2
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
if ($fails !== []) {
    exit(1);
}
exit(0);
