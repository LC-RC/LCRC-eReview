<?php
/**
 * Pre-onboarding security remediation.
 * Decision and source-order checks do not open MySQL.
 * The HTTP section creates one temporary file under uploads/college, requests it, then deletes it.
 * It does not write the ereview database.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';
require_once dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php';
require_once dirname(__DIR__) . '/examination/includes/college_upload_helpers.php';

$fails = [];
$passes = 0;

function pre_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function pre_src(string $relative): string
{
    $path = dirname(__DIR__) . '/' . $relative;
    $src = file_get_contents($path);

    return is_string($src) ? $src : '';
}

function pre_between(string $src, string $start, string $end): string
{
    $from = strpos($src, $start);
    $to = $from === false ? false : strpos($src, $end, $from);
    if ($from === false || $to === false) {
        return '';
    }

    return substr($src, $from, $to - $from);
}

$empty = professor_admin_keys_from_permission_read(true, []);
$failed = professor_admin_keys_from_permission_read(false, []);
$kept = professor_admin_keys_from_permission_read(true, ['dashboard.view', 'not-a-key']);
pre_check($fails, $passes, 'successful empty permission-key read stays an empty list', $empty === []);
pre_check($fails, $passes, 'failed permission-key read is null rather than an empty list', $failed === null);
pre_check($fails, $passes, 'successful permission-key read keeps only catalog keys', $kept === ['dashboard.view']);

$permissions = pre_src('examination/includes/professor_admin_permissions.php');
$fetchBody = pre_between($permissions, 'function professor_admin_keys_from_permission_read(', 'function professor_admin_can(');
pre_check(
    $fails,
    $passes,
    'fetch_keys returns the distinct read result',
    str_contains($fetchBody, 'if (!$readOk)')
    && str_contains($fetchBody, 'return null;')
    && str_contains($fetchBody, 'function professor_admin_fetch_keys(')
    && str_contains($fetchBody, 'professor_admin_keys_from_permission_read')
    && !str_contains($fetchBody, "return \$read['ok'] ? \$read['keys'] : [];")
);

$saveBody = pre_between($permissions, 'function professor_admin_save_delegated_permissions(', 'function professor_admin_set_enabled(');
$nullPos = strpos($saveBody, 'if ($existing === null)');
$beginPos = strpos($saveBody, 'mysqli_begin_transaction($conn)');
$replacePos = strpos($saveBody, 'if (!professor_admin_replace_permission_rows(');
$rollbackPos = $replacePos === false ? false : strpos($saveBody, 'mysqli_rollback($conn)', $replacePos);
$beforeTransaction = ($beginPos !== false) ? substr($saveBody, 0, $beginPos) : '';
pre_check(
    $fails,
    $passes,
    'failed permission-key read returns before a transaction or assignment write',
    $nullPos !== false
    && $beginPos !== false
    && $replacePos !== false
    && $rollbackPos !== false
    && $nullPos < $beginPos
    && $beginPos < $replacePos
    && $replacePos < $rollbackPos
    && str_contains($saveBody, 'Nothing was changed.')
    && !str_contains($beforeTransaction, 'DELETE FROM')
    && !str_contains($beforeTransaction, 'INSERT INTO')
    && !str_contains($beforeTransaction, 'mysqli_begin_transaction')
);

$accounts = pre_src('examination/professor/professor_admin_accounts.php');
$loadPos = strpos($accounts, '$loadedKeys = professor_admin_fetch_keys($conn, $editId);');
$nullForm = $loadPos === false ? false : strpos($accounts, 'if ($loadedKeys === null)', $loadPos);
$clearForm = $nullForm === false ? false : strpos($accounts, '$editAccount = null;', $nullForm);
$formGate = strpos($accounts, 'if ($editAccount):');
$formPos = strpos($accounts, 'name="action" value="save_permissions"');
pre_check(
    $fails,
    $passes,
    'accounts form does not stay saveable after a failed permission read',
    $loadPos !== false
    && $nullForm !== false
    && $clearForm !== false
    && $formPos !== false
    && $formGate !== false
    && $loadPos < $nullForm
    && $nullForm < $clearForm
    && $clearForm < $formGate
    && $formGate < $formPos
    && str_contains($accounts, 'Permissions could not be loaded. Nothing was changed.')
);

$replaceBody = pre_between($permissions, 'function professor_admin_replace_examination_rows(', 'function professor_admin_student_scope_predicate(');
$actorGuard = strpos($replaceBody, '|| $actorId <= 0');
$deletePos = strpos($replaceBody, 'DELETE FROM professor_admin_examination_assignments');
$insertPos = strpos($replaceBody, 'INSERT INTO professor_admin_examination_assignments');
pre_check(
    $fails,
    $passes,
    'assignment replacement with actor id at or below zero returns before any write',
    $actorGuard !== false && $deletePos !== false && $insertPos !== false && $actorGuard < $deletePos && $actorGuard < $insertPos
);

$uploads = pre_src('examination/professor/professor_upload_tasks.php');
$postBranch = strpos($uploads, "if ((\$_SERVER['REQUEST_METHOD'] ?? '') === 'POST')");
$manageGate = $postBranch === false ? false : strpos($uploads, "professor_admin_require(\$conn, 'uploads.manage')", $postBranch);
$saveAction = strpos($uploads, "if (\$action === 'save_uploads_module')");
$writePos = $saveAction === false ? false : strpos($uploads, 'college_student_uploads_set_enabled(', $saveAction);
$teacherKeys = professor_admin_standard_teacher_keys();
$storedUploadKeys = ['uploads.view', 'uploads.manage', 'dashboard.view'];
pre_check(
    $fails,
    $passes,
    'upload-task writes require uploads.manage before the setting write',
    $postBranch !== false
    && $manageGate !== false
    && $saveAction !== false
    && $writePos !== false
    && $postBranch < $manageGate
    && $manageGate < $saveAction
    && $saveAction < $writePos
    && !in_array('uploads.manage', $teacherKeys, true)
    && professor_admin_access_allows('delegated', true, $storedUploadKeys, 'uploads.manage') === false
    && professor_admin_effective_permission_keys('delegated', true) === $teacherKeys
);
pre_check(
    $fails,
    $passes,
    'delegated account cannot change the global uploads switch',
    professor_admin_global_uploads_switch_allowed('delegated', true, true) === false
    && professor_admin_global_uploads_switch_allowed('delegated', true, false) === false
);
pre_check(
    $fails,
    $passes,
    'full and legacy-full accounts retain the global uploads switch',
    professor_admin_global_uploads_switch_allowed('full', true, true) === true
    && professor_admin_global_uploads_switch_allowed('legacy_full', true, true) === true
);
pre_check(
    $fails,
    $passes,
    'disabled and unresolved accounts cannot change the global uploads switch',
    professor_admin_global_uploads_switch_allowed('full', false, true) === false
    && professor_admin_global_uploads_switch_allowed('legacy_full', true, false) === false
    && professor_admin_global_uploads_switch_allowed('unresolved', false, false) === false
);
$viewGate = strpos($uploads, "professor_admin_require(\$conn, 'uploads.view')");
pre_check(
    $fails,
    $passes,
    'delegated Teachers cannot open or change upload tasks',
    $viewGate !== false
    && $manageGate !== false
    && $viewGate < $saveAction
    && !in_array('uploads.view', $teacherKeys, true)
    && !in_array('uploads.manage', $teacherKeys, true)
    && professor_admin_access_allows('delegated', true, $storedUploadKeys, 'uploads.view') === false
    && professor_admin_access_allows('delegated', true, $storedUploadKeys, 'uploads.manage') === false
    && professor_admin_access_allows('full', true, [], 'uploads.view') === true
    && professor_admin_access_allows('full', true, [], 'uploads.manage') === true
    && professor_admin_access_allows('legacy_full', true, [], 'uploads.view') === true
    && professor_admin_access_allows('legacy_full', true, [], 'uploads.manage') === true
);

$fullState = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1]);
$legacyState = professor_admin_interpret_account_read('', null);
$delegatedState = professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]);
$disabledState = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 0]);
$deletedState = professor_admin_interpret_account_read('', [
    'access_mode' => 'full',
    'is_enabled' => 1,
    'deleted_at' => '2026-12-10 09:00:00',
]);
$failedState = professor_admin_interpret_account_read('execute', ['access_mode' => 'full', 'is_enabled' => 1]);
pre_check(
    $fails,
    $passes,
    'enabled full monitor finalization stays exam-wide',
    examination_monitor_allows_exam_wide_finalization(8, $fullState, false, null) === true
);
pre_check(
    $fails,
    $passes,
    'legacy-full monitor finalization requires a verified professor_admin identity',
    examination_monitor_allows_exam_wide_finalization(8, $legacyState, true, 'professor_admin') === true
    && examination_monitor_allows_exam_wide_finalization(8, $legacyState, true, null) === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacyState, true, 'student') === false
    && examination_monitor_allows_exam_wide_finalization(8, $legacyState, false, 'professor_admin') === false
);
pre_check(
    $fails,
    $passes,
    'a delegated Teacher does not finalize, including for assigned students',
    examination_monitor_allows_exam_wide_finalization(8, $delegatedState, true, 'professor_admin') === false
);
pre_check(
    $fails,
    $passes,
    'disabled, deleted, unresolved, and failed identity states do not finalize',
    examination_monitor_allows_exam_wide_finalization(8, $disabledState, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, $deletedState, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, $failedState, true, 'professor_admin') === false
    && examination_monitor_allows_exam_wide_finalization(8, professor_admin_unresolved_account_state(), true, 'professor_admin') === false
);

$monitorHelpers = pre_src('examination/includes/examination_monitor_helpers.php');
$finalizeBody = pre_between($monitorHelpers, 'function examination_monitor_finalize_expired(', 'function examination_monitor_roster_count(');
$wideCall = strpos($finalizeBody, 'college_exam_finalize_expired_in_progress($conn, (int)$scope[\'assessment_id\'], 0, 0)');
$diagWide = strpos($finalizeBody, 'diagnostic_exam_finalize_expired_in_progress($conn, (int)$scope[\'assessment_id\'], 0)');
$decisionCall = strpos($finalizeBody, 'examination_monitor_allows_exam_wide_finalization($actorId, $state, $identityLookupOk, $identityRole)');
pre_check(
    $fails,
    $passes,
    'exam-wide finalization uses the existing user-id-zero calls and no per-student finalizer',
    $decisionCall !== false
    && $wideCall !== false
    && $diagWide !== false
    && $decisionCall < $wideCall
    && $decisionCall < $diagWide
    && str_contains($finalizeBody, 'return 0;')
    && str_contains($finalizeBody, 'examination_monitor_read_professor_admin_identity($conn, $actorId)')
    && !str_contains($finalizeBody, 'college_exam_finalize_expired_in_progress($conn, $assessmentId, $userId, 0)')
    && !str_contains($monitorHelpers, 'function examination_monitor_finalize_plan(')
);

$take = pre_src('examination/examinee/college_take_exam.php');
$examAjax = pre_src('examination/examinee/college_exam_ajax.php');
$diagnosticTake = pre_src('examination/examinee/college_diagnostic_take.php');
$diagnosticAjax = pre_src('examination/examinee/college_diagnostic_ajax.php');
pre_check(
    $fails,
    $passes,
    'student exam runtime does not use monitor finalization',
    !str_contains($take, 'examination_monitor_finalize_expired')
    && !str_contains($examAjax, 'examination_monitor_finalize_expired')
    && !str_contains($diagnosticTake, 'examination_monitor_finalize_expired')
    && !str_contains($diagnosticAjax, 'examination_monitor_finalize_expired')
    && str_contains($take, 'college_exam_finalize_expired_in_progress($conn, (int)$examId, (int)$uid, 0)')
    && str_contains($diagnosticTake, 'diagnostic_exam_finalize_expired_in_progress($conn, $batchId, $uid)')
);

$monitorPage = pre_src('examination/professor/professor_examination_monitor.php');
$pdf = pre_src('examination/professor/professor_examination_monitor_pdf.php');
$xlsx = pre_src('examination/professor/professor_examination_monitor_xlsx.php');
pre_check(
    $fails,
    $passes,
    'monitor and progress exports finalize through the scoped helper',
    str_contains($monitorPage, 'examination_monitor_finalize_expired($conn, $scope)')
    && str_contains($pdf, 'examination_monitor_finalize_expired($conn, $scope)')
    && str_contains($xlsx, 'examination_monitor_finalize_expired($conn, $scope)')
);

$dashboard = pre_src('examination/professor/professor_admin_dashboard.php');
$activity = pre_src('examination/professor/professor_monitor.php');
$taskMonitor = pre_src('examination/professor/professor_upload_task_monitor.php');
pre_check(
    $fails,
    $passes,
    'dashboard and activity links use the authorized file endpoint',
    str_contains($dashboard, 'college_upload_file?s=<?php echo (int) $s[\'submission_id\']; ?>')
    && str_contains($activity, 'college_upload_file?s=<?php echo (int) $s[\'submission_id\']; ?>')
    && str_contains($taskMonitor, "college_upload_file?s=")
    && !str_contains($dashboard, 'file_path')
    && !str_contains($activity, 'file_path')
    && !str_contains($taskMonitor, 'file_path')
);

$fileEndpoint = pre_src('examination/examinee/college_upload_file.php');
$studentCheck = strpos($fileEndpoint, 'college_upload_user_can_read_submission');
$professorCheck = strpos($fileEndpoint, 'professor_admin_student_visible');
$resolvePos = strpos($fileEndpoint, 'college_upload_resolve_storage_path');
$sendPos = strpos($fileEndpoint, 'readfile($full)');
pre_check(
    $fails,
    $passes,
    'authorized file endpoint still checks the student and professor before sending the file',
    $studentCheck !== false
    && $professorCheck !== false
    && $resolvePos !== false
    && $sendPos !== false
    && $studentCheck < $resolvePos
    && $professorCheck < $resolvePos
    && $resolvePos < $sendPos
    && str_contains($fileEndpoint, "if (\$role === 'college_student'")
    && str_contains($fileEndpoint, "professor_admin_require(\$conn, 'uploads.view')")
);

$htaccess = pre_src('.htaccess');
$collegeDeny = 'RewriteRule ^uploads/college(?:/|$) - [F,L]';
$denyRule = strpos($htaccess, $collegeDeny);
$serveRule = strpos($htaccess, 'RewriteRule ^ - [L]');
pre_check(
    $fails,
    $passes,
    'root rewrite denies uploads/college before real files are served',
    $denyRule !== false && $serveRule !== false && $denyRule < $serveRule
);
pre_check(
    $fails,
    $passes,
    'root rewrite denies uploads/college without a nested htaccess and without blocking other uploads',
    $denyRule !== false
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/college') === 1
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/college/12/paper.pdf') === 1
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/other/file.pdf') !== 1
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/college_notes/file.pdf') !== 1
    && preg_match('#^uploads/college(?:/|$)#', 'college_upload_file') !== 1
    && preg_match('#^uploads/college(?:/|$)#', 'examination/examinee/college_upload_file.php') !== 1
);

$loginGate = strpos($fileEndpoint, 'if (!isLoggedIn())');
$fetchGate = strpos($fileEndpoint, 'college_upload_fetch_submission_for_access');
$readGate = strpos($fileEndpoint, 'readfile($full)');
$loginExit = ($loginGate !== false && $fetchGate !== false && $fetchGate > $loginGate)
    ? substr($fileEndpoint, $loginGate, $fetchGate - $loginGate)
    : '';
pre_check(
    $fails,
    $passes,
    'unauthenticated file endpoint exits before a submission lookup or file read',
    $loginGate !== false
    && $fetchGate !== false
    && $readGate !== false
    && $loginGate < $fetchGate
    && $fetchGate < $readGate
    && str_contains($loginExit, 'http_response_code(403)')
    && str_contains($loginExit, 'exit')
    && !str_contains($loginExit, 'readfile(')
);

$root = dirname(__DIR__);
$probeDir = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'college' . DIRECTORY_SEPARATOR . '900000001';
$probeRel = 'uploads/college/900000001/paa_http_deny_probe.txt';
$probeFile = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $probeRel);
$secret = 'paa-deny-probe-' . bin2hex(random_bytes(8));
$createdProbe = false;
if (is_dir($probeDir) || is_file($probeFile)) {
    pre_check($fails, $passes, 'direct HTTP probe did not touch an existing storage path', false);
} else {
    $createdProbe = @mkdir($probeDir, 0775, true) && file_put_contents($probeFile, $secret) !== false;
    $resolved = $createdProbe ? college_upload_resolve_storage_path($root, $probeRel) : null;
    $diskBody = is_string($resolved) ? (string) file_get_contents($resolved) : '';
    pre_check(
        $fails,
        $passes,
        'PHP can still read a stored submission path from disk',
        $createdProbe && $diskBody === $secret
    );

    $direct = pre_http('http://127.0.0.1/Ereview/' . $probeRel);
    if ($direct['status'] === 0) {
        echo "SKIP  direct HTTP access to uploads/college (no local web server responded)\n";
    } else {
        pre_check(
            $fails,
            $passes,
            'direct HTTP access to a file under uploads/college is denied',
            $direct['status'] === 403 && !str_contains($direct['body'], $secret)
        );
    }

    $endpoint = pre_http('http://127.0.0.1/Ereview/college_upload_file.php?s=1');
    if ($endpoint['status'] === 0) {
        echo "SKIP  unauthenticated file endpoint HTTP (no local web server responded)\n";
    } else {
        $endpointDenied = $endpoint['status'] === 403
            || ($endpoint['status'] === 301 && $endpoint['followed_status'] === 403);
        pre_check(
            $fails,
            $passes,
            'unauthenticated file endpoint response is a denial and not a submission file',
            $endpointDenied
            && !str_contains($endpoint['body'], $secret)
            && !str_contains($endpoint['body'], '%PDF')
        );
    }
}

if ($createdProbe) {
    @unlink($probeFile);
    @rmdir($probeDir);
    pre_check($fails, $passes, 'temporary HTTP probe file was removed', !is_file($probeFile) && !is_dir($probeDir));
}

echo $passes . " passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);

/**
 * @return array{ok:bool,status:int,followed_status:int,body:string}
 */
function pre_http(string $url): array
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 8,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "User-Agent: paa-preonboard-security\r\n",
        ],
    ]);
    $body = @file_get_contents($url, false, $context);
    $status = 0;
    $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : ($http_response_header ?? []);
    if (is_array($headers)) {
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $header, $match)) {
                $status = (int) $match[1];
            }
        }
    }
    $followed = $status;
    if ($status === 301 || $status === 302) {
        $location = '';
        if (is_array($headers)) {
            foreach ($headers as $header) {
                if (stripos((string) $header, 'Location:') === 0) {
                    $location = trim(substr((string) $header, 9));
                }
            }
        }
        if ($location !== '') {
            if (!preg_match('#^https?://#i', $location)) {
                $parts = parse_url($url);
                $location = ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '127.0.0.1') . $location;
            }
            $next = pre_http($location);
            $followed = $next['status'];
            $body = $next['body'];
        }
    }

    return [
        'ok' => $status !== 0,
        'status' => $status,
        'followed_status' => $followed,
        'body' => is_string($body) ? $body : '',
    ];
}
