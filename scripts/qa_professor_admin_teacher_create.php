<?php
/**
 * Direct teacher creation and automatic exam visibility.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function teacher_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function teacher_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function teacher_between(string $source, string $start, string $end): string
{
    $from = strpos($source, $start);
    $to = $end === '' ? false : strpos($source, $end, $from === false ? 0 : $from + strlen($start));
    if ($from === false) {
        return '';
    }
    if ($to === false) {
        return substr($source, $from);
    }

    return substr($source, $from, $to - $from);
}

$accounts = teacher_src('examination/professor/professor_admin_accounts.php');
$scope = teacher_src('examination/professor/professor_admin_accounts_scope.php');
$permissions = teacher_src('examination/includes/professor_admin_permissions.php');
$createBody = teacher_between($permissions, 'function professor_admin_create_delegated(', 'function professor_admin_save_delegated_permissions(');
$saveBody = teacher_between($permissions, 'function professor_admin_save_delegated_permissions(', 'function professor_admin_set_enabled(');
$enableBody = teacher_between($permissions, 'function professor_admin_set_enabled(', 'function professor_admin_delete_target_block(');
$csrf = strpos($accounts, 'verifyCSRFToken');
$createAction = strpos($accounts, "\$action === 'create'");
$duplicate = strpos($createBody, 'That email is already registered.');
$scopeCheck = strpos($createBody, 'professor_admin_validate_scope_submission(');
$begin = strpos($createBody, 'mysqli_begin_transaction($conn)');
$rollback = strpos($createBody, 'mysqli_rollback($conn)');

teacher_check($fails, $passes, 'create submits directly and has no review session', $createAction !== false && str_contains($accounts, 'name="action" value="create"') && str_contains($accounts, 'Create Teacher') && !str_contains($accounts, 'review_create') && !str_contains($accounts, 'professor_admin_create_pending'));
teacher_check($fails, $passes, 'CSRF is checked before teacher creation', $csrf !== false && $createAction !== false && $csrf < $createAction);
teacher_check($fails, $passes, 'duplicate email and invalid scope are rejected before the transaction', $duplicate !== false && $scopeCheck !== false && $begin !== false && $rollback !== false && $duplicate < $begin && $scopeCheck < $begin);
teacher_check($fails, $passes, 'creation does not store examination grants', !str_contains($createBody, 'professor_admin_replace_examination_rows') && !str_contains($createBody, 'professor_admin_validate_examination_submission') && str_contains($createBody, '$examKeys = [];'));
teacher_check($fails, $passes, 'editing permissions does not replace examination grants', !str_contains($saveBody, 'professor_admin_replace_examination_rows') && !str_contains($saveBody, 'DELETE FROM professor_admin_examination_assignments') && str_contains($saveBody, '$examKeys = null;') && str_contains($accounts, 'null'));
teacher_check($fails, $passes, 'manual examination selector is gone from add and edit', !str_contains($scope, 'name="exam_grants[]"') && !str_contains($accounts, 'exam_grants') && str_contains($scope, 'name="section_ids[]"'));
$standardKeys = professor_admin_standard_teacher_keys();
teacher_check($fails, $passes, 'new teachers receive the fixed view and report set', $standardKeys === ['dashboard.view', 'students.view', 'examinations.view', 'monitoring.view', 'monitoring.export', 'results.view', 'results.export']);
teacher_check($fails, $passes, 'the add and edit forms do not submit module permissions or individual students', !str_contains($accounts, 'name="permission_keys[]"') && !str_contains($scope, 'name="student_ids[]"') && !str_contains($scope, 'name="permission_keys[]"') && str_contains($scope, 'name="school_id"') && str_contains($createBody, 'professor_admin_standard_teacher_keys') && str_contains($saveBody, 'professor_admin_standard_teacher_keys'));
teacher_check($fails, $passes, 'disable and enable still update only a delegated account', str_contains($enableBody, 'SET is_enabled = ?') && str_contains($enableBody, 'access_mode = \\\'delegated\\\'') && str_contains($accounts, 'name="action" value="set_enabled"'));

$sameSchool = professor_admin_section_school_match(true, 4, 4);
$otherSchool = professor_admin_section_school_match(true, 4, 9);
teacher_check($fails, $passes, 'same section name at another school stays outside scope', $sameSchool && !$otherSchool);

teacher_check($fails, $passes, 'general exam is visible for an in-scope eligible student', professor_admin_exam_view_decision('assignment', false, false, true) && professor_admin_exam_audience_student_match('all', true, false, false, false));
teacher_check($fails, $passes, 'general exam stays hidden when the only match is out of examinee scope', !professor_admin_exam_audience_student_match('all', false, true, true, true) && !professor_admin_exam_view_decision('assignment', false, false, false));
teacher_check($fails, $passes, 'regular and diagnostic audience rules still require an eligible student', professor_admin_exam_audience_student_match('sections', true, true, false, true) && professor_admin_exam_audience_student_match('users', true, false, true, false) && !professor_admin_exam_view_decision('assignment', false, true, false));

$owner = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', true);
$diagnosticOwner = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'diagnostic', 'batch_id', true);
$creator = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'regular', 'exam_id', false);
$legacy = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'diagnostic', 'batch_id', false);
$writeBody = teacher_between($permissions, 'function professor_admin_exam_can_write_sql(', 'function professor_admin_delegated_visible_source_ids(');
teacher_check($fails, $passes, 'an explicit grant does not authorize a delegated write', $owner === ' AND 0=1' && $diagnosticOwner === ' AND 0=1');
teacher_check($fails, $passes, 'created_by does not authorize a delegated write or a delegated view', professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', false) === ' AND 0=1' && !professor_admin_exam_view_decision('assignment', true, false, false) && professor_admin_exam_view_decision('assignment', false, false, true));
teacher_check($fails, $passes, 'full and legacy write access stays on created_by', $creator === ' AND created_by = 9' && $legacy === ' AND created_by = 9');
teacher_check($fails, $passes, 'view access is not the write predicate', str_contains($writeBody, 'professor_admin_exam_owner_sql_for_kind') && !str_contains($writeBody, 'professor_admin_exam_view_sql') && !str_contains($writeBody, 'professor_admin_delegated_visible_source_ids'));
teacher_check($fails, $passes, 'stored grant replacement still exists for a later cleanup and is not used by teacher forms', str_contains($permissions, 'function professor_admin_replace_examination_rows') && str_contains($permissions, 'DELETE FROM professor_admin_examination_assignments') && !str_contains($createBody, 'professor_admin_replace_examination_rows') && !str_contains($saveBody, 'professor_admin_replace_examination_rows'));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
