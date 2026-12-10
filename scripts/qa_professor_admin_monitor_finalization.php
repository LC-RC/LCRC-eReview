<?php
/**
 * Exam-wide monitor finalization authorization.
 * Account states come from the real readers. Identity results are injected.
 * No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';
require_once dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php';

$fails = [];
$passes = 0;

function monitor_finalize_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function monitor_finalize_src(string $relative): string
{
    $src = file_get_contents(dirname(__DIR__) . '/' . $relative);

    return is_string($src) ? $src : '';
}

function monitor_finalize_between(string $src, string $start, string $end): string
{
    $from = strpos($src, $start);
    $to = $from === false ? false : strpos($src, $end, $from + strlen($start));
    if ($from === false || $to === false) {
        return '';
    }

    return substr($src, $from, $to - $from);
}

$full = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1]);
$legacy = professor_admin_interpret_account_read('', null);
$delegated = professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]);
$disabledFull = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 0]);
$disabledDelegated = professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 0]);
$deleted = professor_admin_interpret_account_read('', [
    'access_mode' => 'full',
    'is_enabled' => 1,
    'deleted_at' => '2026-12-10 09:00:00',
]);
$failedRead = professor_admin_interpret_account_read('execute', ['access_mode' => 'full', 'is_enabled' => 1]);
$unresolved = professor_admin_unresolved_account_state();
$unknownStoredMode = professor_admin_interpret_account_read('', ['access_mode' => 'custom', 'is_enabled' => 1]);

monitor_finalize_check(
    $fails,
    $passes,
    'an enabled full account may finalize without an identity lookup',
    $full['mode'] === 'full'
    && $full['enabled'] === true
    && $full['resolved'] === true
    && examination_monitor_allows_exam_wide_finalization(8, $full, false, null) === true
);
monitor_finalize_check(
    $fails,
    $passes,
    'enabled legacy-full is allowed only for a verified professor_admin user',
    $legacy['mode'] === 'legacy_full'
    && $legacy['enabled'] === true
    && $legacy['resolved'] === true
    && examination_monitor_legacy_full_identity_verified(true, 'professor_admin') === true
    && examination_monitor_allows_exam_wide_finalization(8, $legacy, true, 'professor_admin') === true
);
monitor_finalize_check(
    $fails,
    $passes,
    'legacy-full with a missing user is denied',
    examination_monitor_legacy_full_identity_verified(true, null) === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacy, true, null) === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'legacy-full with another role is denied',
    examination_monitor_allows_exam_wide_finalization(8, $legacy, true, 'student') === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacy, true, 'college_student') === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacy, true, 'admin') === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'legacy-full with a failed identity lookup is denied',
    examination_monitor_legacy_full_identity_verified(false, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacy, false, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacy) === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'an enabled delegated Teacher is denied, including for assigned students',
    $delegated['mode'] === 'delegated'
    && examination_monitor_allows_exam_wide_finalization(8, $delegated, true, 'professor_admin') === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'disabled and deleted accounts are denied',
    $disabledFull['enabled'] === false
    && examination_monitor_allows_exam_wide_finalization(8, $disabledFull, true, 'professor_admin') === false
    && $disabledDelegated['enabled'] === false
    && examination_monitor_allows_exam_wide_finalization(8, $disabledDelegated, true, 'professor_admin') === false
    && $deleted['mode'] === 'deleted'
    && examination_monitor_allows_exam_wide_finalization(8, $deleted, true, 'professor_admin') === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'unresolved, failed, and unknown modes are denied',
    $failedRead === $unresolved
    && examination_monitor_allows_exam_wide_finalization(8, $failedRead, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, $unresolved, true, 'professor_admin') === false
    && $unknownStoredMode['mode'] === 'delegated'
    && examination_monitor_allows_exam_wide_finalization(8, $unknownStoredMode, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, [
        'mode' => 'custom',
        'enabled' => true,
        'resolved' => true,
    ], true, 'professor_admin') === false
);
monitor_finalize_check(
    $fails,
    $passes,
    'actor id zero and negative ids are denied',
    examination_monitor_allows_exam_wide_finalization(0, $full, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(-1, $legacy, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(0, $delegated, true, 'professor_admin') === false
);

$helpers = monitor_finalize_src('examination/includes/examination_monitor_helpers.php');
$finalizeBody = monitor_finalize_between(
    $helpers,
    'function examination_monitor_finalize_expired(',
    'function examination_monitor_roster_count('
);
$readerBody = monitor_finalize_between(
    $helpers,
    'function examination_monitor_read_professor_admin_identity(',
    'function examination_monitor_allows_exam_wide_finalization('
);
$decisionCall = strpos($finalizeBody, 'examination_monitor_allows_exam_wide_finalization($actorId, $state, $identityLookupOk, $identityRole)');
$identityCall = strpos($finalizeBody, 'examination_monitor_read_professor_admin_identity($conn, $actorId)');
$wideCall = strpos($finalizeBody, 'college_exam_finalize_expired_in_progress($conn, (int)$scope[\'assessment_id\'], 0, 0)');
$diagWide = strpos($finalizeBody, 'diagnostic_exam_finalize_expired_in_progress($conn, (int)$scope[\'assessment_id\'], 0)');
monitor_finalize_check(
    $fails,
    $passes,
    'production verifies legacy-full identity before the existing user-id-zero finalizers',
    $identityCall !== false
    && $decisionCall !== false
    && $wideCall !== false
    && $diagWide !== false
    && $identityCall < $decisionCall
    && $decisionCall < $wideCall
    && $decisionCall < $diagWide
    && str_contains($finalizeBody, "=== 'legacy_full'")
    && str_contains($readerBody, 'SELECT role FROM users WHERE user_id = ? LIMIT 1')
    && str_contains($readerBody, "mysqli_stmt_bind_param(\$stmt, 'i', \$actorId)")
    && !str_contains($finalizeBody, 'college_exam_finalize_expired_in_progress($conn, $assessmentId, $userId, 0)')
    && !str_contains($helpers, 'examination_monitor_finalize_plan')
);

$monitorPage = monitor_finalize_src('examination/professor/professor_examination_monitor.php');
$livePage = monitor_finalize_src('examination/professor/professor_examination_monitor_live.php');
$livePayload = monitor_finalize_between(
    $helpers,
    'function examination_monitor_live_payload(',
    'function examination_monitor_examinee_type_label('
);
$pdf = monitor_finalize_src('examination/professor/professor_examination_monitor_pdf.php');
$xlsx = monitor_finalize_src('examination/professor/professor_examination_monitor_xlsx.php');
monitor_finalize_check(
    $fails,
    $passes,
    'monitor, live poll, and progress exports still enter through the guarded helper',
    str_contains($monitorPage, 'examination_monitor_finalize_expired($conn, $scope)')
    && str_contains($livePage, 'examination_monitor_live_payload(')
    && str_contains($livePayload, '$autoFinalized = examination_monitor_finalize_expired($conn, $scope)')
    && str_contains($pdf, 'examination_monitor_finalize_expired($conn, $scope)')
    && str_contains($xlsx, 'examination_monitor_finalize_expired($conn, $scope)')
);

$take = monitor_finalize_src('examination/examinee/college_take_exam.php');
$examAjax = monitor_finalize_src('examination/examinee/college_exam_ajax.php');
$diagnosticTake = monitor_finalize_src('examination/examinee/college_diagnostic_take.php');
$diagnosticAjax = monitor_finalize_src('examination/examinee/college_diagnostic_ajax.php');
monitor_finalize_check(
    $fails,
    $passes,
    'student take and AJAX finalization paths remain unchanged',
    !str_contains($take, 'examination_monitor_finalize_expired')
    && !str_contains($examAjax, 'examination_monitor_finalize_expired')
    && !str_contains($diagnosticTake, 'examination_monitor_finalize_expired')
    && !str_contains($diagnosticAjax, 'examination_monitor_finalize_expired')
    && str_contains($take, 'college_exam_finalize_expired_in_progress($conn, (int)$examId, (int)$uid, 0)')
    && str_contains($examAjax, 'college_exam_finalize_expired_in_progress($conn, 0, $userId, 0)')
    && str_contains($diagnosticTake, 'diagnostic_exam_finalize_expired_in_progress($conn, $batchId, $uid)')
    && str_contains($diagnosticAjax, 'diagnostic_exam_finalize_expired_in_progress($conn, 0, $userId)')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
