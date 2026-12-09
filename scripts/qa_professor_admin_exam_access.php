<?php
/**
 * Phase 3B batch 3: examination ownership and assignment decisions.
 * Pure decisions and source order. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function b3_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function b3_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function b3_state(string $mode, bool $resolved = true): array
{
    return ['mode' => $mode, 'resolved' => $resolved, 'enabled' => true, 'keys' => []];
}

$full = professor_admin_exam_access_kind_from_state(9, b3_state('full'));
$legacy = professor_admin_exam_access_kind_from_state(9, b3_state('legacy_full'));
$delegated = professor_admin_exam_access_kind_from_state(9, b3_state('delegated'));
$unresolved = professor_admin_exam_access_kind_from_state(9, professor_admin_unresolved_account_state());
b3_check($fails, $passes, 'full account uses creator access', $full === 'creator');
b3_check($fails, $passes, 'legacy-full account uses creator access', $legacy === 'creator');
b3_check($fails, $passes, 'delegated account uses assignment access', $delegated === 'assignment');
b3_check($fails, $passes, 'unresolved account state is denied', $unresolved === 'deny' && professor_admin_exam_access_kind_from_state(0, b3_state('full')) === 'deny');

$creatorSql = professor_admin_exam_owner_sql_for_kind('creator', 9, 'created_by', 'regular', 'exam_id', false);
$regularSql = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'e.created_by', 'regular', 'e.exam_id', true);
$diagnosticSql = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'diagnostic', 'batch_id', true);
$missingTable = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'regular', 'exam_id', false);
$badType = professor_admin_exam_owner_sql_for_kind('assignment', 9, 'created_by', 'quiz', 'exam_id', true);
$deniedSql = professor_admin_exam_owner_sql_for_kind('deny', 9, 'created_by', 'regular', 'exam_id', true);
b3_check($fails, $passes, 'full and legacy-full SQL stays on created_by', $creatorSql === ' AND created_by = 9' && !str_contains($creatorSql, 'EXISTS'));
b3_check($fails, $passes, 'delegated regular write SQL ignores created_by and grants', $regularSql === ' AND 0=1');
b3_check($fails, $passes, 'delegated diagnostic write SQL ignores created_by and grants', $diagnosticSql === ' AND 0=1');
b3_check($fails, $passes, 'missing assignment table does not open a delegated write', $missingTable === ' AND 0=1');
b3_check($fails, $passes, 'invalid exam type does not open a delegated write', $badType === ' AND 0=1');
b3_check($fails, $passes, 'denied access stays closed', $deniedSql === ' AND 0=1');
b3_check($fails, $passes, 'creator status alone does not authorize a delegated account', !professor_admin_exam_visible(false, true, false, true) && professor_admin_exam_visible(false, false, true, true) && professor_admin_exam_visible(true, true, false, false) && !professor_admin_exam_visible(true, false, true, true) && !professor_admin_exam_visible(false, true, true, false));

b3_check($fails, $passes, 'supported assignment keys are accepted', professor_admin_examination_keys_valid([]) && professor_admin_examination_keys_valid(['regular:4', 'diagnostic:8', 'college_exam:2']));
b3_check($fails, $passes, 'invalid assignment types are rejected', !professor_admin_examination_keys_valid(['quiz:4']) && !professor_admin_examination_keys_valid(['regular:0']) && !professor_admin_examination_keys_valid(['regular:4abc']) && !professor_admin_examination_keys_valid(['regular:4', 'diagnostic']) && !professor_admin_examination_keys_valid([['exam_type' => 'quiz', 'source_id' => 4]]));

$permissions = b3_src('examination/includes/professor_admin_permissions.php');
$fetchStart = strpos($permissions, 'function professor_admin_fetch_examination_keys');
$fetchEnd = strpos($permissions, 'function professor_admin_grantable_examinations');
$fetchBody = ($fetchStart !== false && $fetchEnd !== false) ? substr($permissions, $fetchStart, $fetchEnd - $fetchStart) : '';
b3_check($fails, $passes, 'failed examination-key read is distinct from an empty result', str_contains($fetchBody, 'return null;') && str_contains($fetchBody, 'return $keys;') && str_contains($fetchBody, 'if ($userId <= 0)') && str_contains($fetchBody, 'return [];'));
$replaceStart = strpos($permissions, 'function professor_admin_replace_examination_rows');
$replaceEnd = strpos($permissions, 'function professor_admin_student_scope_predicate');
$replaceBody = ($replaceStart !== false && $replaceEnd !== false) ? substr($permissions, $replaceStart, $replaceEnd - $replaceStart) : '';
$nullPos = strpos($replaceBody, 'if ($existingKeys === null || $grantable === null)');
$deletePos = strpos($replaceBody, 'DELETE FROM professor_admin_examination_assignments');
b3_check($fails, $passes, 'failed examination-key read returns before deleting grants', $nullPos !== false && $deletePos !== false && $nullPos < $deletePos && str_contains($replaceBody, 'professor_admin_examination_keys_valid'));
$grantStart = strpos($permissions, 'function professor_admin_examination_grant_creator');
$grantEnd = strpos($permissions, 'function professor_admin_examination_keys_valid');
$grantBody = ($grantStart !== false && $grantEnd !== false) ? substr($permissions, $grantStart, $grantEnd - $grantStart) : '';
$creatorReturn = strpos($grantBody, "if (\$kind === 'creator')");
$grantInsert = strpos($grantBody, 'INSERT INTO professor_admin_examination_assignments');
b3_check($fails, $passes, 'full and legacy-full creation does not insert an assignment', $creatorReturn !== false && $grantInsert !== false && $creatorReturn < $grantInsert && str_contains($grantBody, 'return true;') && str_contains($grantBody, 'return false;'));

function b3_create_keeps_owner_without_grant(string $relative, string $insert, string $failedId): bool
{
    $src = b3_src($relative);
    $from = 0;
    $matched = false;
    while (($failed = strpos($src, $failedId, $from)) !== false) {
        $after = substr($src, $failed, 280);
        $from = $failed + strlen($failedId);
        if (!str_contains($after, 'mysqli_rollback($conn)') && !str_contains($after, 'throw new RuntimeException')) {
            continue;
        }
        $window = max(0, $failed - 2500);
        $before = substr($src, $window, $failed - $window);
        if (!str_contains($before, $insert) || !str_contains($before, 'created_by') || str_contains($before, 'professor_admin_examination_grant_creator')) {
            return false;
        }
        if (strpos($src, 'mysqli_commit($conn)', $failed) === false || strpos($src, 'mysqli_rollback($conn)') === false) {
            return false;
        }
        $matched = true;
    }

    return $matched
        && !str_contains($src, 'professor_admin_examination_grant_creator')
        && !str_contains($src, 'INSERT INTO professor_admin_examination_assignments');
}

b3_check($fails, $passes, 'regular save records created_by and rolls back a failed insert without a creator grant', b3_create_keeps_owner_without_grant('examination/includes/types/examination_type_regular.php', 'INSERT INTO college_exams', 'if ($sourceId <= 0)'));
b3_check($fails, $passes, 'regular duplicate records created_by and rolls back a failed insert without a creator grant', b3_create_keeps_owner_without_grant('examination/includes/types/examination_type_regular.php', 'INSERT INTO college_exams', 'if ($newId <= 0)'));
b3_check($fails, $passes, 'diagnostic save records created_by and rolls back a failed insert without a creator grant', b3_create_keeps_owner_without_grant('examination/includes/types/examination_type_diagnostic.php', 'INSERT INTO diagnostic_batches', 'if ($sourceId <= 0)'));
b3_check($fails, $passes, 'diagnostic duplicate records created_by and rolls back a failed insert without a creator grant', b3_create_keeps_owner_without_grant('examination/includes/types/examination_type_diagnostic.php', 'INSERT INTO diagnostic_batches', 'if ($newId <= 0)'));
$legacyRegular = b3_src('examination/professor/professor_exam_edit_legacy.php');
$legacyInsert = strpos($legacyRegular, 'INSERT INTO college_exams');
$legacyFailed = $legacyInsert === false ? false : strpos($legacyRegular, 'if ($examId <= 0)', $legacyInsert);
$legacyQuestions = strpos($legacyRegular, 'INSERT INTO college_exam_questions');
$legacyRollback = strpos($legacyRegular, 'mysqli_rollback($conn)');
b3_check($fails, $passes, 'legacy regular creation keeps created_by, rejects a failed insert before question writes, and does not insert a creator grant', $legacyFailed !== false && $legacyQuestions !== false && $legacyRollback !== false && $legacyFailed < $legacyQuestions && str_contains($legacyRegular, 'created_by') && !str_contains($legacyRegular, 'professor_admin_examination_grant_creator'));
$legacyDiagnostic = b3_src('examination/professor/professor_diagnostic_batch_edit_legacy.php');
$diagInsert = strpos($legacyDiagnostic, 'INSERT INTO diagnostic_batches');
$diagFailed = $diagInsert === false ? false : strpos($legacyDiagnostic, 'if ($batchId <= 0)', $diagInsert);
$diagQuestions = strpos($legacyDiagnostic, 'DELETE FROM diagnostic_questions');
$diagCommit = $diagQuestions === false ? false : strpos($legacyDiagnostic, 'mysqli_commit($conn)', $diagQuestions);
b3_check($fails, $passes, 'legacy diagnostic creation keeps created_by, rejects a failed insert before question replacement, and rolls back', $diagFailed !== false && $diagQuestions !== false && $diagCommit !== false && $diagFailed < $diagQuestions && $diagQuestions < $diagCommit && str_contains($legacyDiagnostic, 'created_by') && str_contains($legacyDiagnostic, 'mysqli_rollback($conn)') && !str_contains($legacyDiagnostic, 'professor_admin_examination_grant_creator'));

$ownerPaths = [
    'examination/includes/types/examination_type_regular.php',
    'examination/includes/types/examination_type_diagnostic.php',
    'examination/includes/examination_archive.php',
    'examination/includes/examination_questions.php',
    'examination/includes/diagnostic_exam_helpers.php',
];
$wired = true;
foreach ($ownerPaths as $path) {
    if (!str_contains(b3_src($path), 'professor_admin_exam_owner_sql')) {
        $wired = false;
    }
}
$monitorRead = b3_src('examination/includes/examination_monitor_helpers.php');
b3_check(
    $fails,
    $passes,
    'writes keep ownership SQL and monitor reads use the view predicate',
    $wired
    && str_contains($monitorRead, 'professor_admin_exam_view_sql')
    && !str_contains($monitorRead, 'professor_admin_exam_owner_sql')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
