<?php
/**
 * Phase 1 teacher exam visibility.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function view_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function view_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function view_between(string $source, string $start, string $end): string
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

view_check($fails, $passes, 'full creator visibility stays on created_by', professor_admin_exam_view_decision('creator', true, false, false) && !professor_admin_exam_view_decision('creator', false, true, true));
view_check($fails, $passes, 'legacy creator visibility is not widened by an in-scope student', professor_admin_exam_view_decision('creator', true, false, true) && !professor_admin_exam_view_decision('creator', false, false, true));
view_check($fails, $passes, 'an explicit grant does not open a delegated examination without an eligible student', !professor_admin_exam_view_decision('assignment', false, true, false));
view_check($fails, $passes, 'delegated view follows one in-scope eligible student', professor_admin_exam_view_decision('assignment', false, false, true));
view_check($fails, $passes, 'delegated view is closed when nobody in scope is eligible', !professor_admin_exam_view_decision('assignment', false, false, false));
view_check($fails, $passes, 'created_by does not open a delegated examination without an eligible student', !professor_admin_exam_view_decision('assignment', true, false, false));
view_check($fails, $passes, 'deny and deleted kinds stay closed', !professor_admin_exam_view_decision('deny', true, true, true) && !professor_admin_exam_view_decision('deleted', false, true, true));

view_check($fails, $passes, 'general exam matches an in-scope examinee', professor_admin_exam_audience_student_match('all', true, false, false, false));
view_check($fails, $passes, 'general exam ignores a student outside examinee scope', !professor_admin_exam_audience_student_match('all', false, true, true, true));
view_check($fails, $passes, 'section exam matches a targeted section', professor_admin_exam_audience_student_match('sections', true, true, false, true));
view_check($fails, $passes, 'section exam with an empty target list stays closed', !professor_admin_exam_audience_student_match('sections', true, true, false, false) && !professor_admin_exam_audience_student_match('sections', true, false, false, false));
view_check($fails, $passes, 'section name alone does not match without examinee scope', !professor_admin_exam_audience_student_match('sections', false, true, false, true));
view_check($fails, $passes, 'individual exam matches only the assigned user', professor_admin_exam_audience_student_match('users', true, true, true, true) && !professor_admin_exam_audience_student_match('users', true, true, false, true));
view_check($fails, $passes, 'sections and users accepts either audience', professor_admin_exam_audience_student_match('sections_and_users', true, true, false, true) && professor_admin_exam_audience_student_match('sections_and_users', true, false, true, false));
view_check($fails, $passes, 'sections and users stays closed with neither audience', !professor_admin_exam_audience_student_match('sections_and_users', true, false, false, false));
view_check($fails, $passes, 'unknown audience does not fall open', !professor_admin_exam_audience_student_match('school', true, false, false, false));

$permissions = view_src('examination/includes/professor_admin_permissions.php');
$ownerBody = view_between($permissions, 'function professor_admin_exam_owner_sql(mysqli $conn, int $userId, string $createdByExpr, string $examType, string $sourceIdExpr): string', '/**');
$writeBody = view_between($permissions, 'function professor_admin_exam_can_write_sql(', 'function professor_admin_delegated_visible_source_ids(');
$visibleBody = view_between($permissions, 'function professor_admin_delegated_visible_source_ids(', 'function professor_admin_exam_view_sql(');
$viewBody = view_between($permissions, 'function professor_admin_exam_view_sql(', 'function professor_admin_examination_grant_creator(');

view_check($fails, $passes, 'write SQL is the ownership predicate', str_contains($writeBody, 'professor_admin_exam_owner_sql_for_kind') && !str_contains($writeBody, 'professor_admin_exam_view_sql') && !str_contains($writeBody, 'professor_admin_delegated_visible_source_ids'));
view_check($fails, $passes, 'ownership SQL does not call the view predicate', !str_contains($ownerBody, 'professor_admin_exam_view_') && !str_contains($ownerBody, 'examination_user_is_assigned'));
view_check($fails, $passes, 'derived visibility starts from the student scope and the eligibility function', str_contains($visibleBody, 'professor_admin_student_scope_predicate') && str_contains($visibleBody, 'examination_user_is_assigned(') && strpos($visibleBody, 'professor_admin_student_scope_predicate') < strpos($visibleBody, 'examination_user_is_assigned('));
view_check($fails, $passes, 'derived visibility does not use attempt holders or stored grants', !str_contains($visibleBody, 'college_exam_attempts') && !str_contains($visibleBody, 'diagnostic_attempts') && !str_contains($visibleBody, 'examination_assigned_roster_user_ids') && !str_contains($visibleBody, 'professor_admin_examination_assignments') && str_contains($visibleBody, 'professor_admin_delegated_filter_visible_source_ids'));
view_check($fails, $passes, 'full and legacy view SQL stays on the creator predicate', str_contains($viewBody, "if (\$kind !== 'assignment')") && str_contains($viewBody, 'professor_admin_exam_owner_sql_for_kind'));
view_check($fails, $passes, 'delegated list SQL is the lifecycle-filtered source list', str_contains($viewBody, 'professor_admin_delegated_visible_source_ids') && str_contains($viewBody, '0=1') && !str_contains($viewBody, ' OR ') && str_contains($viewBody, "if (\$kind !== 'assignment')"));

$regular = view_src('examination/includes/types/examination_type_regular.php');
$diagnostic = view_src('examination/includes/types/examination_type_diagnostic.php');
$regularList = view_between($regular, 'function examination_type_regular_list_rows(', 'function examination_type_regular_load_raw(');
$regularLoad = view_between($regular, 'function examination_type_regular_load_raw(', 'function examination_type_regular_normalize(');
$regularSave = view_between($regular, 'function examination_type_regular_save_config(', 'function examination_type_regular_delete(');
$regularDelete = view_between($regular, 'function examination_type_regular_delete(', 'function examination_type_regular_duplicate(');
$diagnosticList = view_between($diagnostic, 'function examination_type_diagnostic_list_rows(', 'function examination_type_diagnostic_load_raw(');
$diagnosticLoad = view_between($diagnostic, 'function examination_type_diagnostic_load_raw(', 'function examination_type_diagnostic_normalize(');
$diagnosticSave = view_between($diagnostic, 'function examination_type_diagnostic_save_config(', 'function examination_type_diagnostic_delete(');
$diagnosticDelete = view_between($diagnostic, 'function examination_type_diagnostic_delete(', 'function examination_type_diagnostic_duplicate(');

view_check($fails, $passes, 'regular list is viewable and marks write separately', str_contains($regularList, 'professor_admin_exam_view_sql') && str_contains($regularList, 'professor_admin_exam_can_write_sql') && !str_contains($regularList, 'professor_admin_exam_owner_sql('));
view_check($fails, $passes, 'regular load, save, and delete stay on ownership', str_contains($regularLoad, 'professor_admin_exam_owner_sql(') && !str_contains($regularLoad, 'professor_admin_exam_view_sql') && str_contains($regularSave, 'professor_admin_exam_owner_sql(') && str_contains($regularDelete, 'professor_admin_exam_owner_sql(') && !str_contains($regularSave, 'professor_admin_exam_view_sql') && !str_contains($regularDelete, 'professor_admin_exam_view_sql'));
view_check($fails, $passes, 'diagnostic list is viewable and marks write separately', str_contains($diagnosticList, 'professor_admin_exam_view_sql') && str_contains($diagnosticList, 'professor_admin_exam_can_write_sql') && !str_contains($diagnosticList, 'professor_admin_exam_owner_sql('));
view_check($fails, $passes, 'diagnostic load, save, and delete stay on ownership', str_contains($diagnosticLoad, 'diagnostic_exam_load_batch') && !str_contains($diagnosticLoad, 'professor_admin_exam_view_sql') && str_contains($diagnosticSave, 'professor_admin_exam_owner_sql(') && str_contains($diagnosticDelete, 'professor_admin_exam_owner_sql(') && !str_contains($diagnosticSave, 'professor_admin_exam_view_sql') && !str_contains($diagnosticDelete, 'professor_admin_exam_view_sql'));

$diagnosticHelpers = view_src('examination/includes/diagnostic_exam_helpers.php');
$batchLoad = view_between($diagnosticHelpers, 'function diagnostic_exam_load_batch(', 'function diagnostic_exam_load_batch_sections(');
$sectionRows = view_between($diagnosticHelpers, 'function diagnostic_exam_monitor_section_rows(', 'function diagnostic_exam_monitor_subject_averages(');
$subjectAvgs = view_between($diagnosticHelpers, 'function diagnostic_exam_monitor_subject_averages(', 'function diagnostic_exam_student_card_status(');
$diagCount = view_between($diagnosticHelpers, 'function diagnostic_exam_count_assigned_examinees(', 'function diagnostic_exam_count_assigned_students(');
$individual = view_between($diagnosticHelpers, 'function diagnostic_exam_monitor_individual_rows(', 'function diagnostic_exam_suggest_sections(');
view_check($fails, $passes, 'diagnostic batch load used by editors stays on ownership', str_contains($batchLoad, 'professor_admin_exam_owner_sql') && !str_contains($batchLoad, 'professor_admin_exam_view_sql'));
view_check($fails, $passes, 'diagnostic section totals and subject averages use delegated student scope', str_contains($sectionRows, 'professor_admin_restricted_user_scope_sql') && str_contains($subjectAvgs, 'professor_admin_restricted_user_scope_sql'));
view_check($fails, $passes, 'diagnostic roster and individual rows stay inside visible students', str_contains($diagCount, 'professor_admin_visible_student_ids') && str_contains($individual, 'professor_admin_visible_student_ids'));

$college = view_src('examination/includes/college_exam_helpers.php');
$roster = view_between($college, 'function college_exam_professor_roster_count(', 'function college_exam_student_on_professor_monitor_roster(');
view_check($fails, $passes, 'regular roster keeps the full count before the delegated intersection', str_contains($roster, 'return $fullCount;') && str_contains($roster, 'professor_admin_visible_student_ids') && strpos($roster, 'return $fullCount;') < strpos($roster, 'professor_admin_visible_student_ids'));

$monitor = view_src('examination/includes/examination_monitor_helpers.php');
$metrics = view_between($monitor, 'function examination_monitor_metrics_for_diagnostic(', 'function examination_monitor_diagnostic_roster_user_ids(');
$collegeMetrics = view_between($monitor, 'function examination_monitor_metrics_for_college_exam(', 'function examination_monitor_metrics_for_diagnostic(');
view_check($fails, $passes, 'monitor reads use the view predicate', str_contains($monitor, 'professor_admin_exam_view_sql') && !str_contains($monitor, 'professor_admin_exam_owner_sql'));
view_check($fails, $passes, 'regular and diagnostic metrics keep student scope', str_contains($collegeMetrics, 'professor_admin_and_user_scope') && str_contains($metrics, 'professor_admin_and_user_scope'));

$archive = view_src('examination/includes/examination_archive.php');
$questions = view_src('examination/includes/examination_questions.php');
$legacyRegular = view_src('examination/professor/professor_exam_edit_legacy.php');
$legacyDiagnostic = view_src('examination/professor/professor_diagnostic_batch_edit_legacy.php');
$monitorPage = view_src('examination/professor/professor_examination_monitor.php');
view_check($fails, $passes, 'archive, questions, and legacy editors do not use the view predicate', str_contains($archive, 'professor_admin_exam_owner_sql') && str_contains($questions, 'professor_admin_exam_owner_sql') && str_contains($legacyRegular, 'professor_admin_exam_owner_sql') && str_contains($legacyDiagnostic, 'professor_admin_exam_owner_sql') && !str_contains($archive, 'professor_admin_exam_view_sql') && !str_contains($questions, 'professor_admin_exam_view_sql') && !str_contains($legacyRegular, 'professor_admin_exam_view_sql') && !str_contains($legacyDiagnostic, 'professor_admin_exam_view_sql'));
view_check($fails, $passes, 'review schedule changes still require ownership', str_contains($monitorPage, 'professor_admin_exam_owner_sql') && str_contains($monitorPage, 'You cannot change this examination.') && strpos($monitorPage, 'professor_admin_exam_owner_sql') < strpos($monitorPage, 'UPDATE college_exams SET review_sheet_available_from'));

$list = view_src('examination/includes/examination_list_view.php');
view_check($fails, $passes, 'view-only examinations hide edit, publish, and delete', str_contains($list, '$canManage') && str_contains($list, '$canManage && !$isArchived') && str_contains($list, 'examination_list_monitor_url'));

$accounts = view_src('examination/professor/professor_admin_accounts.php');
$scopeForm = view_src('examination/professor/professor_admin_accounts_scope.php');
view_check($fails, $passes, 'teacher forms no longer collect manual examination grants', !str_contains($scopeForm, 'name="exam_grants[]"') && !str_contains($accounts, "action === 'review_create'") && str_contains($accounts, "action === 'create'"));

$eligibility = view_src('examination/includes/examination_eligibility.php');
view_check($fails, $passes, 'student eligibility function is unchanged as the confirming predicate', str_contains($eligibility, 'function examination_user_is_assigned(') && str_contains($visibleBody, 'examination_user_is_assigned('));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
