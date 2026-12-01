<?php
/**
 * Delegated Teacher examination lifecycle and answer-release decisions.
 * Pure checks and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php';
require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function lifecycle_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function lifecycle_src(string $relative): string
{
    $path = dirname(__DIR__) . '/' . ltrim($relative, '/');
    $src = file_get_contents($path);

    return is_string($src) ? $src : '';
}

$submitted = ['status' => 'submitted', 'submitted_at' => '2026-01-02 09:00:00'];
$inProgress = ['status' => 'in_progress', 'submitted_at' => null];
$notStarted = null;
$expiredOpen = ['status' => 'expired', 'submitted_at' => ''];
$expiredFinal = ['status' => 'expired', 'submitted_at' => '2026-01-02 10:00:00'];

lifecycle_check($fails, $passes, 'a submitted attempt is completed', professor_admin_examinee_attempt_completed($submitted));
lifecycle_check($fails, $passes, 'an in-progress attempt stays unfinished', !professor_admin_examinee_attempt_completed($inProgress));
lifecycle_check($fails, $passes, 'a student who has not started stays unfinished', !professor_admin_examinee_attempt_completed($notStarted));
lifecycle_check($fails, $passes, 'an expired attempt without finalization stays unfinished', !professor_admin_examinee_attempt_completed($expiredOpen));
lifecycle_check($fails, $passes, 'an expired attempt already finalized by the existing rule counts as completed', professor_admin_examinee_attempt_completed($expiredFinal));

lifecycle_check(
    $fails,
    $passes,
    'one submitted student does not release keys while another eligible student is unfinished',
    !professor_admin_answer_release_ready(true, 'open', 2, 1)
);
lifecycle_check(
    $fails,
    $passes,
    'keys stay blocked when every student finished and the review window is closed',
    !professor_admin_answer_release_ready(true, 'pending', 2, 2)
    && !professor_admin_answer_release_ready(true, 'no_schedule', 2, 2)
    && !professor_admin_answer_release_ready(true, 'ended', 2, 2)
);
lifecycle_check(
    $fails,
    $passes,
    'keys are available when the full audience is finished and the review window is open',
    professor_admin_answer_release_ready(true, 'open', 2, 2)
);
lifecycle_check(
    $fails,
    $passes,
    'a smaller teacher scope does not replace the full eligible count',
    !professor_admin_answer_release_ready(true, 'open', 5, 1)
);
lifecycle_check(
    $fails,
    $passes,
    'full and legacy answer review is not given a new restriction',
    professor_admin_answer_release_ready(false, 'no_schedule', 0, 0)
    && professor_admin_answer_release_ready(false, 'pending', 4, 1)
);

$withheld = professor_admin_withhold_item_answer_keys([
    'questions' => [['question_id' => 9, 'correct' => 4, 'stem' => 'Secret stem']],
    'weak_questions' => [['question_id' => 9]],
    'subjects' => [['name' => 'Math', 'accuracy' => 80]],
]);
lifecycle_check(
    $fails,
    $passes,
    'withheld item analytics drops question stems and correctness',
    !empty($withheld['answer_keys_withheld'])
    && ($withheld['questions'] ?? null) === []
    && ($withheld['weak_questions'] ?? null) === []
    && ($withheld['subjects'][0]['name'] ?? '') === 'Math'
);
$redacted = professor_admin_withhold_export_response_keys([
    ['question_id' => 3, 'selected' => 'B', 'stored_is_correct' => 1, 'user_id' => 10],
]);
lifecycle_check(
    $fails,
    $passes,
    'analytics export responses drop the selected answer and correctness flag',
    ($redacted[0]['selected'] ?? 'x') === ''
    && array_key_exists('stored_is_correct', $redacted[0])
    && $redacted[0]['stored_is_correct'] === null
    && (int) ($redacted[0]['user_id'] ?? 0) === 10
);

lifecycle_check($fails, $passes, 'a normal draft is hidden', !professor_admin_delegated_exam_row_visible(['is_published' => 0]));
lifecycle_check($fails, $passes, 'an archived draft is hidden', !professor_admin_delegated_exam_row_visible([
    'is_published' => 0,
    'archived_at' => '2026-02-01 00:00:00',
    'archived_was_published' => 0,
]));
lifecycle_check($fails, $passes, 'a published examination stays visible', professor_admin_delegated_exam_row_visible(['is_published' => 1]));
lifecycle_check($fails, $passes, 'an archived published examination stays visible', professor_admin_delegated_exam_row_visible([
    'is_published' => 0,
    'archived_at' => '2026-02-01 00:00:00',
    'archived_was_published' => 1,
]));

$permissions = lifecycle_src('examination/includes/professor_admin_permissions.php');
$visibleBody = '';
$visibleStart = strpos($permissions, 'function professor_admin_delegated_visible_source_ids(');
$viewStart = strpos($permissions, 'function professor_admin_exam_view_sql(');
if ($visibleStart !== false && $viewStart !== false && $viewStart > $visibleStart) {
    $visibleBody = substr($permissions, $visibleStart, $viewStart - $visibleStart);
}
$viewBody = '';
$grantStart = strpos($permissions, 'function professor_admin_examination_grant_creator(');
if ($viewStart !== false && $grantStart !== false && $grantStart > $viewStart) {
    $viewBody = substr($permissions, $viewStart, $grantStart - $viewStart);
}
lifecycle_check(
    $fails,
    $passes,
    'stored examination grants cannot add a delegated examination',
    !str_contains($visibleBody, 'professor_admin_examination_assignments')
    && str_contains($visibleBody, 'professor_admin_delegated_filter_visible_source_ids')
    && str_contains($visibleBody, 'examination_user_is_assigned(')
);
lifecycle_check(
    $fails,
    $passes,
    'delegated view SQL does not fall back to created_by',
    str_contains($viewBody, 'professor_admin_delegated_visible_source_ids')
    && str_contains($viewBody, '0=1')
    && !str_contains($viewBody, ' OR ')
    && str_contains($viewBody, 'professor_admin_exam_owner_sql_for_kind')
);

$release = lifecycle_src('examination/includes/professor_admin_answer_release.php');
lifecycle_check(
    $fails,
    $passes,
    'release uses a complete audience lookup and the existing completion rule',
    str_contains($release, 'professor_admin_release_audience_lookup')
    && str_contains($release, 'professor_admin_answer_release_from_audience')
    && !str_contains($release, 'examination_pure_assigned_user_ids')
    && str_contains($release, 'college_exam_attempt_is_effectively_submitted')
    && str_contains($release, 'college_exam_review_access_status')
    && !str_contains($release, 'professor_admin_student_scope_predicate')
);

$review = lifecycle_src('examination/professor/professor_exam_review_sheet.php');
$reviewRelease = strpos($review, 'professor_admin_college_answer_keys_released');
$reviewQuestions = strpos($review, 'college_exam_questions_for_student_attempt');
lifecycle_check(
    $fails,
    $passes,
    'the review sheet enforces release before loading questions',
    $reviewRelease !== false && $reviewQuestions !== false && $reviewRelease < $reviewQuestions
);

$monitor = lifecycle_src('examination/professor/professor_examination_monitor.php');
$scoped = lifecycle_src('examination/includes/examination_monitor_scoped_view.php');
$export = lifecycle_src('examination/includes/examination_monitor_analytics_export.php');
$progressPdf = lifecycle_src('examination/professor/professor_examination_monitor_pdf.php');
$progressXlsx = lifecycle_src('examination/professor/professor_examination_monitor_xlsx.php');
lifecycle_check(
    $fails,
    $passes,
    'monitoring and analytics exports enforce the same release decision',
    str_contains($monitor, 'professor_admin_monitor_scores_released')
    && str_contains($release, 'return professor_admin_college_answer_keys_released')
    && str_contains($monitor, 'professor_admin_withhold_item_answer_keys')
    && str_contains($scoped, '$delegatedAnswerKeysReleased')
    && str_contains($export, 'professor_admin_college_answer_keys_released')
    && str_contains($export, 'professor_admin_withhold_export_response_keys')
    && str_contains($progressPdf, 'professor_admin_monitor_scores_released')
    && str_contains($progressXlsx, 'professor_admin_monitor_scores_released')
);

$students = lifecycle_src('examination/professor/professor_college_students.php');
$studentView = lifecycle_src('examination/professor/professor_college_student_view.php');
$dashboard = lifecycle_src('examination/professor/professor_admin_dashboard.php');
lifecycle_check(
    $fails,
    $passes,
    'teacher navigation hides register, school management, and upload shortcuts',
    str_contains($students, '$teacherViewOnly')
    && str_contains($students, 'Register Student')
    && str_contains($studentView, '$teacherViewOnly')
    && str_contains($studentView, 'Manage Schools')
    && str_contains($dashboard, 'professor_upload_tasks')
    && str_contains($dashboard, 'professor_admin_student_scope_restricted')
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
