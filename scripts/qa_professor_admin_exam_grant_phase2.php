<?php
/**
 * Phase 2 examination grant retirement.
 * Create and duplicate paths keep created_by and do not insert a creator grant.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function phase2_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function phase2_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function phase2_between(string $source, string $start, string $end): string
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

function phase2_create_path(string $body, string $insert, string $ownerBind, string $failedId): bool
{
    if (str_contains($body, 'professor_admin_examination_grant_creator')
        || str_contains($body, 'INSERT INTO professor_admin_examination_assignments')
        || str_contains($body, 'DELETE FROM professor_admin_examination_assignments')
        || str_contains($body, 'professor_admin_replace_examination_rows')) {
        return false;
    }
    $from = 0;
    $guardAt = false;
    while (($failed = strpos($body, $failedId, $from)) !== false) {
        $after = substr($body, $failed, 280);
        $from = $failed + strlen($failedId);
        if (!str_contains($after, 'mysqli_rollback($conn)') && !str_contains($after, 'throw new RuntimeException')) {
            continue;
        }
        $window = max(0, $failed - 2500);
        $before = substr($body, $window, $failed - $window);
        if (!str_contains($before, $insert) || !str_contains($before, 'created_by') || !str_contains($before, $ownerBind)) {
            return false;
        }
        $guardAt = $failed;
        break;
    }
    $commit = strpos($body, 'mysqli_commit($conn)');
    $rollback = strpos($body, 'mysqli_rollback($conn)');

    return $guardAt !== false && $commit !== false && $rollback !== false && $guardAt < $commit;
}

$regular = phase2_src('examination/includes/types/examination_type_regular.php');
$diagnostic = phase2_src('examination/includes/types/examination_type_diagnostic.php');
$legacyRegular = phase2_src('examination/professor/professor_exam_edit_legacy.php');
$legacyDiagnostic = phase2_src('examination/professor/professor_diagnostic_batch_edit_legacy.php');
$permissions = phase2_src('examination/includes/professor_admin_permissions.php');

$regularSave = phase2_between($regular, 'function examination_type_regular_save_config(', 'function examination_type_regular_delete(');
$regularDuplicate = phase2_between($regular, 'function examination_type_regular_duplicate(', '');
$diagnosticSave = phase2_between($diagnostic, 'function examination_type_diagnostic_save_config(', 'function examination_type_diagnostic_delete(');
$diagnosticDuplicate = phase2_between($diagnostic, 'function examination_type_diagnostic_duplicate(', '');
$regularInsert = 'INSERT INTO college_exams';
$diagnosticInsert = 'INSERT INTO diagnostic_batches';

phase2_check($fails, $passes, 'regular save stores created_by and rolls back a failed insert without a creator grant', phase2_create_path($regularSave, $regularInsert, '$professorId', 'if ($sourceId <= 0)'));
phase2_check($fails, $passes, 'regular duplicate stores created_by and rolls back a failed insert without a creator grant', phase2_create_path($regularDuplicate, $regularInsert, '$professorId', 'if ($newId <= 0)') && str_contains($regularDuplicate, "throw new RuntimeException('copy sections failed')") && str_contains($regularDuplicate, 'examination_duplicate_copy_regular_paper'));
phase2_check($fails, $passes, 'diagnostic save stores created_by and rolls back a failed insert without a creator grant', phase2_create_path($diagnosticSave, $diagnosticInsert, '$professorId', 'if ($sourceId <= 0)'));
phase2_check($fails, $passes, 'diagnostic duplicate stores created_by and rolls back a failed insert without a creator grant', phase2_create_path($diagnosticDuplicate, $diagnosticInsert, '$professorId', 'if ($newId <= 0)') && str_contains($diagnosticDuplicate, "throw new RuntimeException('copy subjects failed')"));
phase2_check($fails, $passes, 'legacy regular save stores created_by and rejects a failed insert before questions', phase2_create_path($legacyRegular, $regularInsert, '$uid', 'if ($examId <= 0)') && str_contains($legacyRegular, 'INSERT INTO college_exam_questions') && strpos($legacyRegular, 'if ($examId <= 0)') < strpos($legacyRegular, 'INSERT INTO college_exam_questions'));
phase2_check($fails, $passes, 'legacy diagnostic save stores created_by and rejects a failed insert before questions', phase2_create_path($legacyDiagnostic, $diagnosticInsert, '$uid', 'if ($batchId <= 0)') && str_contains($legacyDiagnostic, 'INSERT INTO diagnostic_questions') && strpos($legacyDiagnostic, 'if ($batchId <= 0)') < strpos($legacyDiagnostic, 'INSERT INTO diagnostic_questions'));

$domain = phase2_src('examination/includes/examination_domain.php');
$domainDuplicate = phase2_between($domain, 'function examination_domain_duplicate(', 'function ');
phase2_check($fails, $passes, 'domain duplicate delegates to the type duplicate and does not insert a grant', str_contains($domainDuplicate, "examination_domain_call(\$examType, 'duplicate'") && !str_contains($domainDuplicate, 'professor_admin_examination_assignments'));

$questionCopy = phase2_src('examination/includes/examination_duplicate_copy.php');
$questionDup = phase2_src('examination/includes/examination_questions.php');
phase2_check($fails, $passes, 'question copy helpers do not create an examination grant', !str_contains($questionCopy, 'professor_admin_examination_assignments') && !str_contains($questionDup, 'professor_admin_examination_grant_creator') && !str_contains($questionDup, 'INSERT INTO professor_admin_examination_assignments'));

$grantBody = phase2_between($permissions, 'function professor_admin_examination_grant_creator(', 'function professor_admin_examination_keys_valid(');
$replaceBody = phase2_between($permissions, 'function professor_admin_replace_examination_rows(', 'function professor_admin_student_scope_predicate(');
$creatorReturn = strpos($grantBody, "if (\$kind === 'creator')");
$grantInsert = strpos($grantBody, 'INSERT INTO professor_admin_examination_assignments');
phase2_check($fails, $passes, 'the grant helper and replacement helper remain', $creatorReturn !== false && $grantInsert !== false && $creatorReturn < $grantInsert && str_contains($replaceBody, 'INSERT INTO professor_admin_examination_assignments') && is_file(dirname(__DIR__) . '/migrations/064_professor_admin_examination_assignments.sql'));

$creatorSql = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'regular', 'exam_id', true);
$legacySql = professor_admin_exam_owner_sql_for_kind('creator', 4, 'created_by', 'diagnostic', 'batch_id', true);
$ownerSql = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', true);
$otherSql = professor_admin_exam_owner_sql_for_kind('assignment', 10, 'created_by', 'regular', 'exam_id', true);
$withoutTable = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', false);
phase2_check($fails, $passes, 'created_by and a missing grant table do not authorize a delegated write', $withoutTable === ' AND 0=1' && $ownerSql === ' AND 0=1');
phase2_check($fails, $passes, 'another delegated teacher cannot write through created_by or a grant', $otherSql === ' AND 0=1');
phase2_check($fails, $passes, 'an existing manual grant does not authorize a delegated write', !str_contains($ownerSql, 'professor_admin_examination_assignments'));
phase2_check($fails, $passes, 'full and legacy_full remain created_by-only', $creatorSql === ' AND created_by = 9' && $legacySql === ' AND created_by = 4' && !str_contains($creatorSql, 'EXISTS') && !str_contains($legacySql, 'EXISTS'));
phase2_check($fails, $passes, 'creator visibility stays on created_by and delegated created_by does not open a view', professor_admin_exam_view_decision('creator', true, false, false) && !professor_admin_exam_view_decision('assignment', true, false, false) && !professor_admin_access_allows('delegated', true, ['examinations.view'], 'examinations.edit') && !professor_admin_access_allows('delegated', true, ['examinations.edit'], 'examinations.publish') && !professor_admin_access_allows('delegated', true, ['examinations.edit'], 'examinations.delete'));

$edit = phase2_src('examination/professor/professor_examination_edit.php');
$questionsAjax = phase2_src('examination/professor/professor_examination_questions_ajax.php');
$list = phase2_src('examination/professor/professor_examinations.php');
$editSave = strpos($edit, 'examination_domain_save_config(');
phase2_check($fails, $passes, 'edit, publish, and question management still require their permission keys', strpos($edit, "professor_admin_require(\$conn, 'examinations.edit')") < $editSave && strpos($edit, "professor_admin_require(\$conn, 'examinations.publish')") < $editSave && str_contains($questionsAjax, "professor_admin_require(\$conn, 'examinations.edit', 'json')") && str_contains($list, "professor_admin_require(\$conn, 'examinations.delete')"));

$accounts = phase2_src('examination/professor/professor_admin_accounts.php');
phase2_check($fails, $passes, 'teacher forms still do not assign or delete examination grants', !str_contains($accounts, 'exam_grants') && !str_contains($accounts, 'professor_admin_replace_examination_rows'));

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
