<?php
/**
 * Phase 1 examination grant retirement.
 * Delegated write and list visibility accept created_by without deleting grants.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function own_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function own_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function own_between(string $source, string $start, string $end): string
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

$creatorOnly = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', false);
$manualGrant = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'e.created_by', 'regular', 'e.exam_id', true);
$diagnosticGrant = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'diagnostic', 'batch_id', true);
$fullSql = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'regular', 'exam_id', true);
$legacySql = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'diagnostic', 'batch_id', true);
$deniedSql = professor_admin_exam_owner_sql_for_kind('deny', 9, 'created_by', 'regular', 'exam_id', true);
$deletedSql = professor_admin_exam_owner_sql_for_kind('deleted', 9, 'created_by', 'regular', 'exam_id', true);
$badColumn = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by;drop', 'regular', 'exam_id', true);
$stranger = professor_admin_exam_owner_sql_for_kind('assignment', 0, 'created_by', 'regular', 'exam_id', true);

own_check($fails, $passes, 'created_by does not authorize a delegated write', $creatorOnly === ' AND 0=1');
own_check($fails, $passes, 'an explicit manual grant does not authorize a delegated write', $manualGrant === ' AND 0=1' && !str_contains($manualGrant, 'professor_admin_examination_assignments'));
own_check($fails, $passes, 'a diagnostic grant does not authorize a delegated write', $diagnosticGrant === ' AND 0=1');
own_check($fails, $passes, 'a delegated teacher without ownership or a grant is not matched', $manualGrant === ' AND 0=1' && $stranger === ' AND 0=1' && $deniedSql === ' AND 0=1' && $deletedSql === ' AND 0=1' && $badColumn === ' AND 0=1');
own_check($fails, $passes, 'full and legacy_full remain created_by-only', $fullSql === ' AND created_by = 9' && $legacySql === ' AND created_by = 9' && !str_contains($fullSql, 'EXISTS') && !str_contains($legacySql, 'EXISTS') && professor_admin_exam_access_kind_from_state(9, ['mode' => 'full', 'resolved' => true]) === 'creator' && professor_admin_exam_access_kind_from_state(9, ['mode' => 'legacy_full', 'resolved' => true]) === 'creator');

$noEdit = ['mode' => 'delegated', 'enabled' => true, 'resolved' => true, 'keys' => ['examinations.view']];
$editOnly = ['mode' => 'delegated', 'enabled' => true, 'resolved' => true, 'keys' => ['examinations.edit']];
own_check(
    $fails,
    $passes,
    'created_by does not bypass examination permission keys',
    !professor_admin_state_allows($noEdit, 'examinations.edit')
    && !professor_admin_state_allows($noEdit, 'examinations.publish')
    && !professor_admin_state_allows($noEdit, 'examinations.delete')
    && !professor_admin_state_allows($editOnly, 'examinations.publish')
    && !professor_admin_state_allows($editOnly, 'examinations.delete')
    && !professor_admin_state_allows($editOnly, 'examinations.edit')
    && professor_admin_state_allows(['mode' => 'full', 'enabled' => true, 'resolved' => true, 'keys' => []], 'examinations.edit')
    && !professor_admin_access_allows('delegated', true, ['examinations.view'], 'examinations.edit')
);

own_check($fails, $passes, 'a teacher cannot see an exam they created when no assigned student is eligible', !professor_admin_exam_view_decision('assignment', true, false, false));
own_check($fails, $passes, 'an explicit grant stays hidden without a current eligible student', !professor_admin_exam_view_decision('assignment', false, true, false));
own_check($fails, $passes, 'an in-scope eligible student still makes an exam visible', professor_admin_exam_view_decision('assignment', false, false, true));
own_check($fails, $passes, 'another teacher exam stays hidden without a grant or an eligible student', !professor_admin_exam_view_decision('assignment', false, false, false));
own_check($fails, $passes, 'full and legacy visibility stay on created_by', professor_admin_exam_view_decision('creator', true, false, false) && !professor_admin_exam_view_decision('creator', false, true, true));
own_check($fails, $passes, 'a general exam does not match a student outside examinee scope', !professor_admin_exam_audience_student_match('all', false, true, true, true) && professor_admin_exam_audience_student_match('all', true, false, false, false));
own_check($fails, $passes, 'a general exam roster keeps only in-scope students', professor_admin_filter_ids_to_scope([10, 20, 30], [10], false) === [10] && professor_admin_visible_roster_count(3, [10, 20, 30], [10], false) === 1 && professor_admin_visible_roster_count(3, [10, 20, 30], [10], true) === 3);

$permissions = own_src('examination/includes/professor_admin_permissions.php');
$ownerBody = own_between($permissions, 'function professor_admin_exam_owner_sql_for_kind(', 'function professor_admin_exam_owner_sql(');
$ownerBrace = strpos($ownerBody, '{');
$ownerCode = $ownerBrace === false ? '' : substr($ownerBody, $ownerBrace);
$viewBody = own_between($permissions, 'function professor_admin_exam_view_sql(', 'function professor_admin_examination_grant_creator(');
$visibleBody = own_between($permissions, 'function professor_admin_delegated_visible_source_ids(', 'function professor_admin_exam_view_sql(');
$grantBody = own_between($permissions, 'function professor_admin_examination_grant_creator(', 'function professor_admin_examination_keys_valid(');
$writeBody = own_between($permissions, 'function professor_admin_exam_can_write_sql(', 'function professor_admin_delegated_visible_source_ids(');

own_check($fails, $passes, 'the write fragment does not consult permission keys', !str_contains($ownerCode, 'professor_admin_can(') && !str_contains($ownerCode, 'professor_admin_require(') && !str_contains($ownerCode, 'professor_admin_access_allows(') && !str_contains($ownerCode, 'professor_admin_state_allows('));
own_check($fails, $passes, 'write SQL stays on ownership and not the view list', str_contains($writeBody, 'professor_admin_exam_owner_sql_for_kind') && !str_contains($writeBody, 'professor_admin_exam_view_sql') && !str_contains($writeBody, 'professor_admin_delegated_visible_source_ids'));
own_check($fails, $passes, 'delegated list SQL uses the filtered source list and full accounts stay on created_by', str_contains($viewBody, 'professor_admin_delegated_visible_source_ids') && str_contains($viewBody, '0=1') && !str_contains($viewBody, ' OR ') && str_contains($viewBody, "if (\$kind !== 'assignment')") && str_contains($viewBody, 'professor_admin_exam_owner_sql_for_kind'));
own_check($fails, $passes, 'eligibility visibility still starts from student scope and does not use attempt holders or grants', str_contains($visibleBody, 'professor_admin_student_scope_predicate') && str_contains($visibleBody, 'examination_user_is_assigned(') && str_contains($visibleBody, 'professor_admin_delegated_filter_visible_source_ids') && !str_contains($visibleBody, 'college_exam_attempts') && !str_contains($visibleBody, 'diagnostic_attempts') && !str_contains($visibleBody, 'professor_admin_examination_assignments'));
own_check($fails, $passes, 'the grant helper remains and create paths no longer call it', str_contains($grantBody, 'INSERT INTO professor_admin_examination_assignments') && !str_contains($grantBody, 'DELETE FROM professor_admin_examination_assignments') && !str_contains(own_src('examination/includes/types/examination_type_regular.php'), 'professor_admin_examination_grant_creator') && !str_contains(own_src('examination/includes/types/examination_type_diagnostic.php'), 'professor_admin_examination_grant_creator'));

$edit = own_src('examination/professor/professor_examination_edit.php');
$list = own_src('examination/professor/professor_examinations.php');
$questions = own_src('examination/professor/professor_examination_questions_ajax.php');
$archive = own_src('examination/includes/examination_archive.php');
$questionSave = own_src('examination/includes/examination_questions.php');
$monitor = own_src('examination/professor/professor_examination_monitor.php');
$monitorHelpers = own_src('examination/includes/examination_monitor_helpers.php');
$pdf = own_src('examination/professor/professor_examination_monitor_pdf.php');
$xlsx = own_src('examination/professor/professor_examination_monitor_xlsx.php');
$analyticsPdf = own_src('examination/professor/professor_examination_monitor_analytics_pdf.php');
$analyticsXlsx = own_src('examination/professor/professor_examination_monitor_analytics_xlsx.php');
$roster = own_between(own_src('examination/includes/college_exam_helpers.php'), 'function college_exam_professor_roster_count(', 'function college_exam_student_on_professor_monitor_roster(');
$editRequire = strpos($edit, "professor_admin_require(\$conn, 'examinations.edit')");
$publishRequire = strpos($edit, "professor_admin_require(\$conn, 'examinations.publish')");
$editSave = strpos($edit, 'examination_domain_save_config(');
$deleteRequire = strpos($list, "professor_admin_require(\$conn, 'examinations.delete')");
$deleteCall = strpos($list, 'examination_domain_delete(');

own_check($fails, $passes, 'edit and publish still require their permission keys before a save', $editRequire !== false && $publishRequire !== false && $editSave !== false && $editRequire < $editSave && $publishRequire < $editSave);
own_check($fails, $passes, 'delete still requires examinations.delete before the delete call', $deleteRequire !== false && $deleteCall !== false && $deleteRequire < $deleteCall);
own_check($fails, $passes, 'question changes still require examinations.edit and then ownership', str_contains($questions, "professor_admin_require(\$conn, 'examinations.edit', 'json')") && str_contains($questionSave, 'professor_admin_exam_owner_sql'));
own_check($fails, $passes, 'archive still uses the ownership predicate', str_contains($archive, 'professor_admin_exam_owner_sql') && !str_contains($archive, 'professor_admin_exam_view_sql'));
own_check($fails, $passes, 'monitoring and exports stay on student scope', str_contains($monitor, "professor_admin_require(\$conn, 'monitoring.view')") && str_contains($monitorHelpers, 'professor_admin_and_user_scope') && str_contains($roster, 'professor_admin_visible_student_ids') && strpos($roster, 'return $fullCount;') < strpos($roster, 'professor_admin_visible_student_ids') && str_contains($pdf, "professor_admin_require(\$conn, 'monitoring.export')") && str_contains($xlsx, "professor_admin_require(\$conn, 'monitoring.export')") && str_contains($analyticsPdf, "professor_admin_require(\$conn, 'results.export')") && str_contains($analyticsXlsx, "professor_admin_require(\$conn, 'results.export')"));

$accounts = own_src('examination/professor/professor_admin_accounts.php');
$scope = own_src('examination/professor/professor_admin_accounts_scope.php');
own_check($fails, $passes, 'teacher forms are unchanged and still do not collect examination grants', !str_contains($accounts, 'exam_grants') && !str_contains($scope, 'name="exam_grants[]"') && str_contains($accounts, 'name="action" value="create"'));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
