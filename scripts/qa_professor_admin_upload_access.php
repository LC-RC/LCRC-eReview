<?php
/**
 * Phase 3B batch 5: upload task ownership and delegated student scope.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';
require_once dirname(__DIR__) . '/examination/includes/college_upload_helpers.php';

$fails = [];
$passes = 0;

function b5_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function b5_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function b5_between(string $source, string $start, string $end): string
{
    $from = strpos($source, $start);
    $to = $from === false ? false : strpos($source, $end, $from + strlen($start));
    if ($from === false || $to === false || $to <= $from) {
        return '';
    }

    return substr($source, $from, $to - $from);
}

b5_check($fails, $passes, 'task owner with a visible student may read the submission', college_upload_professor_may_read_submission(true, true) && college_upload_submission_access_decision(true, [8, 9], 8));
b5_check($fails, $passes, 'full visibility still requires task ownership', !college_upload_submission_access_decision(false, [8, 9], 8) && !college_upload_professor_may_read_submission(false, true));
b5_check($fails, $passes, 'delegated account cannot read an out-of-scope submission', !college_upload_submission_access_decision(true, [8], 9) && !college_upload_professor_may_read_submission(true, false));
b5_check($fails, $passes, 'empty scope returns no submission access', !college_upload_submission_access_decision(true, [], 8));
b5_check($fails, $passes, 'failed scope read denies submission access', !college_upload_submission_access_decision(true, null, 8));
b5_check($fails, $passes, 'invalid student id is denied', !college_upload_submission_access_decision(true, [8], 0));
b5_check(
    $fails,
    $passes,
    'resubmission approval requires the stored student and task ownership',
    college_upload_resubmission_actor_authorized(9, 1, true, true)
    && !college_upload_resubmission_actor_authorized(9, 1, false, true)
    && !college_upload_resubmission_actor_authorized(9, 9, true, false)
    && !college_upload_resubmission_actor_authorized(0, 0, true, true)
    && !college_upload_resubmission_actor_authorized(9, -1, true, true)
);

$helpers = b5_src('examination/includes/college_upload_helpers.php');
$monitor = b5_src('examination/professor/professor_upload_task_monitor.php');
$tasks = b5_src('examination/professor/professor_upload_tasks.php');
$file = b5_src('examination/examinee/college_upload_file.php');
$activity = b5_src('examination/professor/professor_monitor.php');
$studentCan = b5_between($helpers, 'function college_upload_user_can_read_submission', 'function college_upload_mime_for_extension');
$requestBody = b5_between($helpers, 'function college_upload_professor_request_resubmission', 'function college_upload_professor_resolve_resubmission');
$resolveBody = b5_between($helpers, 'function college_upload_professor_resolve_resubmission', 'function college_upload_resubmission_label');
$eligibleBody = b5_between($helpers, 'function college_upload_count_eligible_students', 'function college_upload_count_latest_submissions');
$latestBody = b5_between($helpers, 'function college_upload_count_latest_submissions', 'function college_upload_submission_access_decision');

b5_check($fails, $passes, 'student download still compares the viewer with the submission owner', str_contains($studentCan, "\$role === 'college_student'") && str_contains($studentCan, "\$viewerUserId === (int)\$submissionRow['user_id']"));
b5_check($fails, $passes, 'professor file access still requires the task creator', str_contains($studentCan, "\$role === 'professor_admin'") && str_contains($studentCan, "\$viewerUserId === (int)\$submissionRow['created_by']"));
b5_check(
    $fails,
    $passes,
    'eligible and latest counts append student scope only for a professor',
    substr_count($helpers, 'professor_admin_and_user_scope') >= 2
    && str_contains($eligibleBody, "\$role === 'professor_admin'")
    && str_contains($eligibleBody, 'professor_admin_and_user_scope')
    && str_contains($latestBody, "\$role === 'professor_admin'")
    && str_contains($latestBody, 'professor_admin_and_user_scope')
);
$authPos = strpos($requestBody, 'college_upload_resubmission_actor_authorized');
$insertPos = strpos($requestBody, 'INSERT INTO college_upload_resubmission_requests');
b5_check($fails, $passes, 'resubmission request is authorized before any insert', $authPos !== false && $insertPos !== false && $authPos < $insertPos);
$resolveAuth = strpos($resolveBody, 'college_upload_resubmission_actor_authorized');
$updatePos = strpos($resolveBody, 'UPDATE college_upload_resubmission_requests');
b5_check($fails, $passes, 'resubmission approval is authorized before any update', str_contains($resolveBody, 'college_upload_resubmission_request_owner') && $resolveAuth !== false && $updatePos !== false && $resolveAuth < $updatePos);

$ownerPos = strpos($monitor, 'college_upload_resubmission_request_owner');
$resolveCall = strpos($monitor, 'college_upload_professor_resolve_resubmission');
b5_check(
    $fails,
    $passes,
    'upload monitor keeps task ownership and scopes submission queries',
    str_contains($monitor, 'WHERE task_id=? AND created_by=?')
    && str_contains($monitor, 'professor_admin_and_user_scope')
    && $ownerPos !== false
    && $resolveCall !== false
    && $ownerPos < $resolveCall
);
b5_check(
    $fails,
    $passes,
    'upload task list edit and delete stay on the creator',
    str_contains($tasks, 'WHERE t.created_by=')
    && str_contains($tasks, 'WHERE task_id=? AND created_by=?')
    && str_contains($tasks, 'AND created_by=?')
);
$visiblePos = strpos($file, 'professor_admin_student_visible');
$pathPos = strpos($file, 'college_upload_resolve_storage_path');
$readPos = strpos($file, 'readfile(');
b5_check(
    $fails,
    $passes,
    'file endpoint checks the student before resolving or sending the file',
    str_contains($file, "if (\$role === 'professor_admin')")
    && str_contains($file, 'college_upload_professor_may_read_submission')
    && $visiblePos !== false
    && $pathPos !== false
    && $readPos !== false
    && $visiblePos < $pathPos
    && $pathPos < $readPos
    && str_contains($file, "echo 'Forbidden'")
);
b5_check(
    $fails,
    $passes,
    'activity submission feed requires the task creator and student scope',
    str_contains($activity, 't.created_by=')
    && str_contains($activity, 'professor_admin_and_user_scope')
    && str_contains($activity, 'WHERE t.created_by=?')
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
if ($fails !== []) {
    exit(1);
}
exit(0);
