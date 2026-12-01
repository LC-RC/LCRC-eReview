<?php
/**
 * Delegated Teacher examination policy: view and monitor only.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function viewonly_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function viewonly_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

$storedWrite = ['examinations.view', 'examinations.create', 'examinations.edit', 'examinations.delete', 'examinations.publish'];
$delegated = ['mode' => 'delegated', 'enabled' => true, 'resolved' => true, 'keys' => $storedWrite];
$full = ['mode' => 'full', 'enabled' => true, 'resolved' => true, 'keys' => []];
$legacy = ['mode' => 'legacy_full', 'enabled' => true, 'resolved' => true, 'keys' => []];

viewonly_check($fails, $passes, 'a stored create key does not let a delegated teacher create or duplicate', !professor_admin_state_allows($delegated, 'examinations.create') && !professor_admin_access_allows('delegated', true, $storedWrite, 'examinations.create'));
viewonly_check($fails, $passes, 'a stored edit key does not let a delegated teacher edit or change questions', !professor_admin_state_allows($delegated, 'examinations.edit') && !professor_admin_access_allows('delegated', true, $storedWrite, 'examinations.edit'));
viewonly_check($fails, $passes, 'a stored publish key does not let a delegated teacher publish or unpublish', !professor_admin_state_allows($delegated, 'examinations.publish'));
viewonly_check($fails, $passes, 'a stored delete key does not let a delegated teacher archive, restore, or delete', !professor_admin_state_allows($delegated, 'examinations.delete'));
viewonly_check($fails, $passes, 'created_by does not authorize a delegated write', professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', false) === ' AND 0=1');
viewonly_check($fails, $passes, 'an explicit manual grant does not authorize a delegated write', professor_admin_exam_owner_sql_for_kind('assignment', 9, 'e.created_by', 'regular', 'e.exam_id', true) === ' AND 0=1' && professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'diagnostic', 'batch_id', true) === ' AND 0=1');
viewonly_check($fails, $passes, 'full and legacy_full keep created_by writes and every examination permission', professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'regular', 'exam_id', true) === ' AND created_by = 9' && professor_admin_exam_owner_sql_for_kind('creator', 4, 'created_by', 'diagnostic', 'batch_id', false) === ' AND created_by = 4' && professor_admin_state_allows($full, 'examinations.edit') && professor_admin_state_allows($full, 'examinations.publish') && professor_admin_state_allows($full, 'examinations.delete') && professor_admin_state_allows($legacy, 'examinations.create') && professor_admin_access_allows('legacy_full', true, [], 'examinations.edit'));
viewonly_check($fails, $passes, 'view, monitoring, and export permissions stay available', professor_admin_access_allows('delegated', true, ['examinations.view'], 'examinations.view') && professor_admin_access_allows('delegated', true, ['monitoring.view', 'monitoring.export'], 'monitoring.export') && professor_admin_access_allows('delegated', true, ['results.view', 'results.export'], 'results.export'));
viewonly_check($fails, $passes, 'an eligible assigned student still makes an exam visible', professor_admin_exam_view_decision('assignment', false, false, true) && professor_admin_exam_audience_student_match('all', true, false, false, false));
viewonly_check($fails, $passes, 'a general exam does not include a student outside examinee scope', !professor_admin_exam_audience_student_match('all', false, true, true, true) && professor_admin_filter_ids_to_scope([10, 20, 30], [10], false) === [10]);
viewonly_check($fails, $passes, 'the same section name at another school stays outside scope', professor_admin_section_school_match(true, 4, 4) && !professor_admin_section_school_match(true, 4, 9));
viewonly_check($fails, $passes, 'saving a teacher drops examination-management keys and keeps view', professor_admin_without_exam_management_keys($storedWrite) === ['examinations.view']);

$permissions = viewonly_src('examination/includes/professor_admin_permissions.php');
$regular = viewonly_src('examination/includes/types/examination_type_regular.php');
$diagnostic = viewonly_src('examination/includes/types/examination_type_diagnostic.php');
$legacyRegular = viewonly_src('examination/professor/professor_exam_edit_legacy.php');
$legacyDiagnostic = viewonly_src('examination/professor/professor_diagnostic_batch_edit_legacy.php');
$fields = viewonly_src('examination/professor/professor_admin_accounts_fields.php');
$archive = viewonly_src('examination/includes/examination_archive.php');
$questions = viewonly_src('examination/includes/examination_questions.php');
$monitor = viewonly_src('examination/professor/professor_examination_monitor.php');
$edit = viewonly_src('examination/professor/professor_examination_edit.php');
$list = viewonly_src('examination/professor/professor_examinations.php');
$listView = viewonly_src('examination/includes/examination_list_view.php');
$ajax = viewonly_src('examination/professor/professor_examination_questions_ajax.php');
$topbar = viewonly_src('includes/components/app_shell_topbar.php');
$ai = viewonly_src('examination/professor/professor_exam_ai.php');
$createBody = substr($permissions, (int) strpos($permissions, 'function professor_admin_create_delegated('), 2500);
$saveBody = substr($permissions, (int) strpos($permissions, 'function professor_admin_save_delegated_permissions('), 4000);

viewonly_check($fails, $passes, 'regular and diagnostic saves, duplicates, and deletes refuse a delegated teacher before writing', substr_count($regular, 'professor_admin_exam_management_allowed') >= 3 && substr_count($diagnostic, 'professor_admin_exam_management_allowed') >= 3 && str_contains($regular, 'You cannot change this examination.') && str_contains($diagnostic, 'You cannot change this examination.'));
viewonly_check($fails, $passes, 'legacy editors refuse a delegated teacher before the examination insert', str_contains($legacyRegular, 'professor_admin_exam_management_allowed') && str_contains($legacyDiagnostic, 'professor_admin_exam_management_allowed') && strpos($legacyRegular, 'professor_admin_exam_management_allowed') < strpos($legacyRegular, 'INSERT INTO college_exams') && strpos($legacyDiagnostic, 'professor_admin_exam_management_allowed') < strpos($legacyDiagnostic, 'INSERT INTO diagnostic_batches'));
viewonly_check($fails, $passes, 'archive, questions, and review-sheet updates stay on the closed ownership predicate', str_contains($archive, 'professor_admin_exam_owner_sql') && str_contains($questions, 'professor_admin_exam_owner_sql') && str_contains($monitor, 'professor_admin_exam_owner_sql') && strpos($monitor, "professor_admin_require(\$conn, 'examinations.edit')") < strpos($monitor, 'UPDATE college_exams SET review_sheet_available_from'));
viewonly_check($fails, $passes, 'edit, publish, delete, duplicate, questions, and AI still require permission keys', str_contains($edit, "professor_admin_require(\$conn, 'examinations.publish')") && str_contains($edit, "professor_admin_require(\$conn, 'examinations.edit')") && str_contains($edit, "professor_admin_require(\$conn, 'examinations.create')") && str_contains($list, "professor_admin_require(\$conn, 'examinations.delete')") && str_contains($list, "professor_admin_require(\$conn, 'examinations.create')") && str_contains($ajax, "professor_admin_require(\$conn, 'examinations.edit', 'json')") && str_contains($ai, "professor_admin_require(\$conn, 'examinations.edit', 'json')"));
viewonly_check($fails, $passes, 'the teacher form no longer offers examination-management permissions', str_contains($fields, 'professor_admin_exam_management_key') && str_contains($fields, 'examinations') && !str_contains($fields, "value=\"examinations.edit\"") && str_contains($createBody, 'professor_admin_without_exam_management_keys') && str_contains($saveBody, 'professor_admin_without_exam_management_keys'));
viewonly_check($fails, $passes, 'teacher save does not rewrite examination grant rows', !str_contains($saveBody, 'DELETE FROM professor_admin_examination_assignments') && !str_contains($saveBody, 'INSERT INTO professor_admin_examination_assignments') && !str_contains($createBody, 'professor_admin_replace_examination_rows'));
viewonly_check($fails, $passes, 'the examinations list shows New Examination only when create is allowed', str_contains($listView, "professor_admin_can(\$conn, (int) (\$_SESSION['user_id'] ?? 0), 'examinations.create')") && str_contains($listView, '$examinationListCanCreate') && strpos($listView, "examinations.create'") < strpos($listView, 'New Examination') && str_contains($listView, 'if (!empty($examinationListCanCreate))'));
viewonly_check($fails, $passes, 'the creation page authorizes before schema setup or a configuration save', strpos($edit, "professor_admin_require(\$conn, 'examinations.create')") < strpos($edit, 'college_schema.php') && strpos($edit, 'college_schema.php') < strpos($edit, 'examination_domain_save_config('));
viewonly_check($fails, $passes, 'question saves authorize before schema setup', strpos($ajax, "professor_admin_require(\$conn, 'examinations.edit', 'json')") < strpos($ajax, 'college_schema.php'));
viewonly_check($fails, $passes, 'a delegated teacher header can change without changing the full-account label', str_contains($topbar, 'System administrator') && str_contains($topbar, "=== 'delegated'") && str_contains($topbar, "\$ereviewStaffSubtitle = 'Teacher'") && strpos($topbar, 'System administrator') < strpos($topbar, "=== 'delegated'"));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
