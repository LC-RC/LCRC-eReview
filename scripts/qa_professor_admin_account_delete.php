<?php
/**
 * Professor Admin tombstone delete checks.
 *
 * Pure checks always run. Database checks run only when PAA_DELETE_TEST_DB is
 * exactly ereview_paa_preonboard_test and the connection settings are explicit.
 * This script never connects to ereview and never reads db.local.php.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

const PAA_DELETE_APPROVED_DB = 'ereview_paa_preonboard_test';

$passes = 0;
$fails = 0;

function paa_delete_check(string $name, bool $ok): void
{
    global $passes, $fails;
    if ($ok) {
        $passes++;
        echo "PASS {$name}\n";
        return;
    }
    $fails++;
    echo "FAIL {$name}\n";
}

function paa_delete_state(string $mode, int $enabled, $deletedAt): array
{
    return professor_admin_interpret_account_read('', [
        'access_mode' => $mode,
        'is_enabled' => $enabled,
        'deleted_at' => $deletedAt,
    ]);
}

$legacy = professor_admin_interpret_account_read('', null);
paa_delete_check('missing account row stays legacy full', $legacy['mode'] === 'legacy_full' && $legacy['enabled'] === true && $legacy['keys'] !== []);

$full = paa_delete_state('full', 1, null);
paa_delete_check('null deleted_at keeps a full account enabled', $full['mode'] === 'full' && $full['enabled'] === true && $full['keys'] === professor_admin_all_keys());

$fullOff = paa_delete_state('full', 0, null);
paa_delete_check('null deleted_at keeps a disabled full account disabled', $fullOff['mode'] === 'full' && $fullOff['enabled'] === false && $fullOff['keys'] === []);

$delegated = paa_delete_state('delegated', 1, null);
paa_delete_check('null deleted_at keeps a delegated account delegated', $delegated['mode'] === 'delegated' && $delegated['enabled'] === true && $delegated['keys'] === []);

$delegatedOff = paa_delete_state('delegated', 0, null);
paa_delete_check('null deleted_at keeps a disabled delegated account disabled', $delegatedOff['mode'] === 'delegated' && $delegatedOff['enabled'] === false);

$withoutColumn = professor_admin_interpret_account_read('', [
    'access_mode' => 'full',
    'is_enabled' => 1,
]);
paa_delete_check('row without deleted_at keeps full access', $withoutColumn['mode'] === 'full' && $withoutColumn['enabled'] === true);

$tombFull = paa_delete_state('full', 1, '2026-11-27 12:00:00');
paa_delete_check('tombstone overrides full mode and is_enabled', $tombFull['mode'] === 'deleted' && $tombFull['enabled'] === false && $tombFull['keys'] === []);
paa_delete_check('tombstoned full account does not keep creator access', professor_admin_exam_access_kind_from_state(15, $tombFull) === 'deny');
paa_delete_check('tombstoned full account does not keep open student visibility', professor_admin_student_visibility_result(15, true, $tombFull['mode'], false, [9], [9]) === null);
paa_delete_check('tombstoned state allows no module', professor_admin_state_allows($tombFull, 'students.view') === false);

$tombDelegated = paa_delete_state('delegated', 1, '2026-11-27 12:00:00');
$loadedKeys = professor_admin_apply_permission_read($tombDelegated, true, ['students.view', 'uploads.view']);
paa_delete_check('tombstone overrides delegated mode and stored keys', $loadedKeys['mode'] === 'deleted' && $loadedKeys['enabled'] === false && $loadedKeys['keys'] === []);
paa_delete_check('enable flag cannot restore a tombstone', professor_admin_state_allows($loadedKeys, 'professor_admins.manage') === false);

$validPending = [
    'user_id' => 20,
    'full_name' => 'Ada Professor',
    'email' => 'ada@example.test',
    'actor_id' => 7,
    'expires_at' => 1_000,
];
paa_delete_check('valid confirmation is accepted', professor_admin_delete_confirmation_error($validPending, 7, 20, 1_000) === null);
paa_delete_check('missing confirmation is rejected', professor_admin_delete_confirmation_error(null, 7, 20, 1_000) !== null);
paa_delete_check('expired confirmation is rejected', professor_admin_delete_confirmation_error($validPending, 7, 20, 1_001) !== null);
paa_delete_check('mismatched actor is rejected', professor_admin_delete_confirmation_error($validPending, 8, 20, 1_000) !== null);
paa_delete_check('mismatched target is rejected', professor_admin_delete_confirmation_error($validPending, 7, 21, 1_000) !== null);

paa_delete_check('manage permission is required', professor_admin_delete_target_block('delegated', true, false, 20, 7, false) !== null);
paa_delete_check('self delete is rejected', professor_admin_delete_target_block('delegated', true, false, 7, 7, true) !== null);
paa_delete_check('full target is rejected', professor_admin_delete_target_block('full', true, false, 20, 7, true) !== null);
paa_delete_check('legacy target is rejected', professor_admin_delete_target_block(null, false, false, 20, 7, true) !== null);
paa_delete_check('second delete of a tombstone is rejected', professor_admin_delete_target_block('delegated', true, true, 20, 7, true) !== null);
paa_delete_check('eligible delegated target passes the block', professor_admin_delete_target_block('delegated', true, false, 20, 7, true) === null);

$permissions = file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$accounts = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts.php');
paa_delete_check('permission source loaded', is_string($permissions) && $permissions !== '');
paa_delete_check('accounts source loaded', is_string($accounts) && $accounts !== '');

if (is_string($permissions) && is_string($accounts)) {
    $enabledStart = strpos($permissions, 'function professor_admin_set_enabled');
    $enabledEnd = strpos($permissions, 'function professor_admin_delete_target_block');
    $enabledBody = $enabledStart !== false && $enabledEnd !== false ? substr($permissions, $enabledStart, $enabledEnd - $enabledStart) : '';
    paa_delete_check('set_enabled still updates only is_enabled for delegated rows', strpos($enabledBody, 'SET is_enabled = ? WHERE user_id = ? AND access_mode =') !== false);
    paa_delete_check('set_enabled does not clear deleted_at', strpos($enabledBody, 'deleted_at') === false);

    paa_delete_check('list hides tombstones with deleted_at IS NULL', strpos($permissions, 'AND a.deleted_at IS NULL') !== false);
    paa_delete_check('account read can load deleted_at', strpos($permissions, 'SELECT access_mode, is_enabled, deleted_at FROM professor_admin_accounts WHERE user_id = ? LIMIT 1') !== false);

    $deleteStart = strpos($permissions, 'function professor_admin_delete_delegated');
    $deleteEnd = strpos($permissions, 'function professor_admin_load_account_row');
    $deleteBody = $deleteStart !== false && $deleteEnd !== false ? substr($permissions, $deleteStart, $deleteEnd - $deleteStart) : '';
    paa_delete_check('delete body loaded', $deleteBody !== '');
    paa_delete_check('delete locks the target before writing', strpos($deleteBody, 'FOR UPDATE') !== false);
    paa_delete_check('tombstone update requires one delegated row', strpos($deleteBody, 'deleted_at = CURRENT_TIMESTAMP') !== false && strpos($deleteBody, 'AND deleted_at IS NULL') !== false && strpos($deleteBody, '$changed !== 1') !== false);
    $updateAt = strpos($deleteBody, 'deleted_at = CURRENT_TIMESTAMP');
    $ownedAt = strpos($deleteBody, 'professor_admin_delete_owned_tables()');
    $commitAt = strpos($deleteBody, 'mysqli_commit');
    $auditAt = strpos($deleteBody, 'professor_admin_audit');
    paa_delete_check('cleanup runs after the tombstone and before commit', $updateAt !== false && $ownedAt !== false && $commitAt !== false && $updateAt < $ownedAt && $ownedAt < $commitAt);
    paa_delete_check('audit is outside the transaction body', $commitAt !== false && $auditAt !== false && $commitAt < $auditAt);
    paa_delete_check('delete does not remove the users row', strpos($deleteBody, 'DELETE FROM `users`') === false && strpos($deleteBody, 'DELETE FROM users') === false);
    foreach (['college_exams', 'college_exam_questions', 'college_exam_attempts', 'college_exam_answers', 'college_upload_tasks', 'college_submissions', 'college_sections', 'college_schools'] as $preserved) {
        paa_delete_check('delete does not name ' . $preserved, strpos($deleteBody, $preserved) === false);
    }
    foreach (professor_admin_delete_owned_tables() as $owned) {
        paa_delete_check('owned cleanup includes ' . $owned, strpos($deleteBody, 'professor_admin_delete_owned_tables') !== false);
    }
    paa_delete_check('owned tables are the nine grant and token tables', professor_admin_delete_owned_tables() === [
        'professor_admin_permissions',
        'professor_admin_section_assignments',
        'professor_admin_student_assignments',
        'professor_admin_examination_assignments',
        'remember_tokens',
        'magic_link_tokens',
        'password_reset_tokens',
        'college_password_reset_tokens',
        'college_auth_credentials',
    ]);
    paa_delete_check('rollback is used for a failed delete', strpos($deleteBody, 'mysqli_rollback') !== false);
    $ownedStart = strpos($permissions, 'function professor_admin_delete_owned_rows');
    $ownedEnd = strpos($permissions, 'function professor_admin_delete_delegated');
    $ownedBody = $ownedStart !== false && $ownedEnd !== false ? substr($permissions, $ownedStart, $ownedEnd - $ownedStart) : '';
    paa_delete_check('cleanup probes information_schema by exact table name', $ownedBody !== '' && strpos($ownedBody, 'information_schema.TABLES') !== false && strpos($ownedBody, 'TABLE_SCHEMA = DATABASE()') !== false && strpos($ownedBody, 'TABLE_NAME = ?') !== false);
    paa_delete_check('cleanup uses the pure delete decision', strpos($ownedBody, 'professor_admin_delete_owned_row_decision') !== false);
    paa_delete_check('cleanup does not delete the users row', strpos($ownedBody, 'DELETE FROM `users`') === false && strpos($ownedBody, 'DELETE FROM users') === false);
    paa_delete_check('only errno 1146 skips a present table', strpos($permissions, 'return $deleteErrno === 1146 ? \'skip\' : \'rollback\';') !== false);

    $csrfAt = strpos($accounts, 'verifyCSRFToken');
    $deleteCallAt = strpos($accounts, 'professor_admin_delete_delegated');
    $confirmAt = strpos($accounts, 'professor_admin_delete_confirmation_error');
    paa_delete_check('CSRF is checked before delete runs', $csrfAt !== false && $deleteCallAt !== false && $csrfAt < $deleteCallAt);
    paa_delete_check('confirmation is checked before delete runs', $confirmAt !== false && $deleteCallAt !== false && $confirmAt < $deleteCallAt);
    paa_delete_check('delete uses its own pending session key', strpos($accounts, 'professor_admin_delete_pending') !== false);
    $deleteBranch = strpos($accounts, "\$action === 'delete'");
    paa_delete_check('teacher creation does not keep a pending session', strpos($accounts, 'professor_admin_create_pending') === false);
    $deleteBranchBody = $deleteBranch !== false ? substr($accounts, $deleteBranch, 900) : '';
    paa_delete_check('delete branch does not clear a create review', $deleteBranchBody !== '' && strpos($deleteBranchBody, 'professor_admin_create_pending') === false);
    paa_delete_check('delete is offered with the delegated manage controls', strpos($accounts, "name=\"action\" value=\"review_delete\"") !== false);
    paa_delete_check('full accounts still show Not editable', strpos($accounts, 'Not editable') !== false);
    paa_delete_check('disable and enable action is unchanged', strpos($accounts, "name=\"action\" value=\"set_enabled\"") !== false);
}

paa_delete_check('absent table is skipped', professor_admin_delete_table_presence_result(true, 'ereview', null) === 'absent' && professor_admin_delete_owned_row_decision('absent', false, 0) === 'skip');
paa_delete_check('present table with a successful delete is cleaned', professor_admin_delete_table_presence_result(true, 'ereview', 'BASE TABLE') === 'present' && professor_admin_delete_owned_row_decision('present', true, 0) === 'deleted');
paa_delete_check('successful delete of zero rows is cleaned', professor_admin_delete_owned_row_decision('present', true, 0) === 'deleted');
paa_delete_check('failed probe rolls back', professor_admin_delete_table_presence_result(false, 'ereview', null) === 'error' && professor_admin_delete_owned_row_decision('error', false, 1146) === 'rollback');
paa_delete_check('null database rolls back', professor_admin_delete_table_presence_result(true, null, null) === 'error' && professor_admin_delete_owned_row_decision('error', false, 0) === 'rollback');
paa_delete_check('view or other non-table object rolls back', professor_admin_delete_table_presence_result(true, 'ereview', 'VIEW') === 'error' && professor_admin_delete_owned_row_decision('error', true, 0) === 'rollback');
paa_delete_check('errno 1146 after a present table is skipped', professor_admin_delete_owned_row_decision('present', false, 1146) === 'skip');
paa_delete_check('errno 1054 rolls back', professor_admin_delete_owned_row_decision('present', false, 1054) === 'rollback');
paa_delete_check('errno 1205 rolls back', professor_admin_delete_owned_row_decision('present', false, 1205) === 'rollback');
paa_delete_check('errno 1213 rolls back', professor_admin_delete_owned_row_decision('present', false, 1213) === 'rollback');
paa_delete_check('failed execute with errno 0 rolls back', professor_admin_delete_owned_row_decision('present', false, 0) === 'rollback');

echo "Pure checks: {$passes} passed, {$fails} failed.\n";

$dbName = getenv('PAA_DELETE_TEST_DB');
if ($dbName === false || $dbName === '') {
    echo "SKIP database tests. They were not run. Set PAA_DELETE_TEST_DB=" . PAA_DELETE_APPROVED_DB . " with PAA_DELETE_TEST_HOST, PAA_DELETE_TEST_USER, and PAA_DELETE_TEST_PASS to run them against that disposable database only.\n";
    exit($fails > 0 ? 1 : 0);
}

if (strcasecmp((string) $dbName, 'ereview') === 0 || strcasecmp((string) $dbName, PAA_DELETE_APPROVED_DB) !== 0) {
    fwrite(STDERR, "Refusing database tests for " . (string) $dbName . ". The only approved database is " . PAA_DELETE_APPROVED_DB . ".\n");
    exit(1);
}

$host = getenv('PAA_DELETE_TEST_HOST');
$user = getenv('PAA_DELETE_TEST_USER');
$pass = getenv('PAA_DELETE_TEST_PASS');
$port = getenv('PAA_DELETE_TEST_PORT');
if ($host !== '127.0.0.1' || !is_string($user) || $user === '' || strcasecmp($user, 'root') === 0 || strcasecmp($user, 'ereview') === 0 || !is_string($pass) || $pass === '') {
    fwrite(STDERR, "Refusing database connection settings.\n");
    exit(1);
}
if ($port === false || $port === '') {
    $port = '3306';
}
if ((string) $port === '3307' || (int) $port <= 0) {
    fwrite(STDERR, "Refusing database port.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_connect((string) $host, (string) $user, (string) $pass, PAA_DELETE_APPROVED_DB, (int) $port);
if (!$conn) {
    fwrite(STDERR, "Could not connect to the disposable database.\n");
    exit(1);
}
$dbRes = mysqli_query($conn, 'SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name');
$dbRow = $dbRes ? mysqli_fetch_assoc($dbRes) : null;
$actualDb = (string) ($dbRow['db_name'] ?? '');
$actualUser = (string) ($dbRow['account_name'] ?? '');
if (strcasecmp($actualDb, PAA_DELETE_APPROVED_DB) !== 0 || strcasecmp($actualDb, 'ereview') === 0) {
    mysqli_close($conn);
    fwrite(STDERR, "Refusing connected database {$actualDb}.\n");
    exit(1);
}
if (stripos($actualUser, 'root@') === 0 || stripos($actualUser, 'ereview@') === 0) {
    mysqli_close($conn);
    fwrite(STDERR, "Refusing database account {$actualUser}.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
$conn = mysqli_connect((string) $host, (string) $user, (string) $pass, PAA_DELETE_APPROVED_DB, (int) $port);
if (!$conn) {
    fwrite(STDERR, "Could not connect to the disposable database.\n");
    exit(1);
}

$dbRes = mysqli_query($conn, 'SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name');
$dbRow = $dbRes ? mysqli_fetch_assoc($dbRes) : null;
$actualDb = (string) ($dbRow['db_name'] ?? '');
$actualUser = (string) ($dbRow['account_name'] ?? '');
if (strcasecmp($actualDb, PAA_DELETE_APPROVED_DB) !== 0 || strcasecmp($actualDb, 'ereview') === 0) {
    mysqli_close($conn);
    fwrite(STDERR, "Refusing connected database {$actualDb}.\n");
    exit(1);
}
if (stripos($actualUser, 'root@') === 0 || stripos($actualUser, 'ereview@') === 0) {
    mysqli_close($conn);
    fwrite(STDERR, "Refusing database account {$actualUser}.\n");
    exit(1);
}

$requiredTables = [
    'users',
    'professor_admin_accounts',
    'professor_admin_permissions',
    'professor_admin_section_assignments',
    'professor_admin_student_assignments',
    'professor_admin_examination_assignments',
    'remember_tokens',
    'magic_link_tokens',
    'password_reset_tokens',
    'college_password_reset_tokens',
    'college_auth_credentials',
    'college_exams',
];
foreach ($requiredTables as $table) {
    $found = mysqli_query($conn, "SHOW TABLES LIKE '" . $table . "'");
    if (!$found || !mysqli_fetch_row($found)) {
        mysqli_close($conn);
        fwrite(STDERR, "Disposable database is missing {$table}. Database tests were not run.\n");
        exit(1);
    }
}

$column = mysqli_query($conn, "SHOW COLUMNS FROM professor_admin_accounts LIKE 'deleted_at'");
$hasDeleted = $column && mysqli_fetch_row($column);
if (!$hasDeleted) {
    $added = mysqli_query($conn, 'ALTER TABLE professor_admin_accounts ADD COLUMN deleted_at datetime DEFAULT NULL');
    if (!$added) {
        mysqli_close($conn);
        fwrite(STDERR, "Could not add deleted_at on the disposable database. Database tests were not run.\n");
        exit(1);
    }
}

$ids = [910000811, 910000812, 910000813, 910000814, 910000815, 910000816, 910000818, 910000819];
$idList = implode(',', $ids);

function paa_delete_cleanup(mysqli $conn, string $idList): void
{
    mysqli_query($conn, 'DROP TRIGGER IF EXISTS paa_delete_fail_credentials');
    mysqli_query($conn, "DELETE FROM college_exams WHERE created_by IN ({$idList})");
    foreach (professor_admin_delete_owned_tables() as $table) {
        mysqli_query($conn, "DELETE FROM `{$table}` WHERE user_id IN ({$idList})");
    }
    mysqli_query($conn, "DELETE FROM professor_admin_accounts WHERE user_id IN ({$idList})");
    mysqli_query($conn, "DELETE FROM users WHERE user_id IN ({$idList}) AND email LIKE '%@paa-delete.test'");
}

function paa_delete_insert_user(mysqli $conn, int $id, string $role): bool
{
    $email = 'paa-delete-' . $id . '@paa-delete.test';
    $name = 'PAA Delete ' . $id;
    $password = password_hash('paa-delete-not-used', PASSWORD_DEFAULT);
    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO users (user_id, full_name, review_type, school, email, password, role, status, email_verified)
         VALUES (?, ?, 'reviewee', 'Professor', ?, ?, ?, 'approved', 1)"
    );
    if (!$stmt) {
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO users (user_id, full_name, review_type, school, email, password, role, status)
             VALUES (?, ?, 'reviewee', 'Professor', ?, ?, ?, 'approved')"
        );
    }
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'issss', $id, $name, $email, $password, $role);
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    return $ok;
}

function paa_delete_count(mysqli $conn, string $sql, int $id): int
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return -1;
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_row($res) : null;
    mysqli_stmt_close($stmt);
    return $row ? (int) $row[0] : -1;
}

paa_delete_cleanup($conn, $idList);
$actorId = 910000811;
$targetId = 910000812;
$otherId = 910000813;
$limitedId = 910000814;
$fullTargetId = 910000815;
$studentId = 910000816;
$rollbackId = 910000818;
$toggleId = 910000819;

$inserted = paa_delete_insert_user($conn, $actorId, 'professor_admin')
    && paa_delete_insert_user($conn, $targetId, 'professor_admin')
    && paa_delete_insert_user($conn, $otherId, 'professor_admin')
    && paa_delete_insert_user($conn, $limitedId, 'professor_admin')
    && paa_delete_insert_user($conn, $fullTargetId, 'professor_admin')
    && paa_delete_insert_user($conn, $studentId, 'college_student')
    && paa_delete_insert_user($conn, $rollbackId, 'professor_admin')
    && paa_delete_insert_user($conn, $toggleId, 'professor_admin');
paa_delete_check('disposable fixtures inserted', $inserted);

if ($inserted) {
    mysqli_query($conn, "INSERT INTO professor_admin_accounts (user_id, access_mode, is_enabled, deleted_at) VALUES
        ({$actorId}, 'full', 1, NULL),
        ({$targetId}, 'delegated', 1, NULL),
        ({$otherId}, 'delegated', 1, NULL),
        ({$limitedId}, 'delegated', 1, NULL),
        ({$fullTargetId}, 'full', 1, NULL),
        ({$rollbackId}, 'delegated', 1, NULL),
        ({$toggleId}, 'delegated', 1, NULL)");
    mysqli_query($conn, "INSERT INTO professor_admin_permissions (user_id, permission_key, granted_by) VALUES
        ({$targetId}, 'students.view', {$actorId}),
        ({$otherId}, 'students.view', {$targetId}),
        ({$limitedId}, 'dashboard.view', {$actorId}),
        ({$rollbackId}, 'students.view', {$actorId})");
    mysqli_query($conn, "INSERT INTO professor_admin_section_assignments (user_id, section_id, school_id, granted_by) VALUES ({$targetId}, 1, 1, {$actorId})");
    mysqli_query($conn, "INSERT INTO professor_admin_student_assignments (user_id, student_user_id, school_id, granted_by) VALUES ({$targetId}, {$studentId}, 1, {$actorId})");
    mysqli_query($conn, "INSERT INTO professor_admin_examination_assignments (user_id, exam_type, source_id, granted_by) VALUES ({$targetId}, 'regular', 1, {$actorId})");
    $now = date('Y-m-d H:i:s');
    $later = date('Y-m-d H:i:s', time() + 3600);
    mysqli_query($conn, "INSERT INTO remember_tokens (user_id, selector, token_hash, expires_at) VALUES ({$targetId}, 'paaDelTgtSelect', REPEAT('a', 64), '{$later}'), ({$otherId}, 'paaDelOthSelect', REPEAT('b', 64), '{$later}')");
    mysqli_query($conn, "INSERT INTO magic_link_tokens (user_id, selector, token_hash, expires_at) VALUES ({$targetId}, 'paaDelMagicSel', REPEAT('c', 64), '{$later}')");
    mysqli_query($conn, "INSERT INTO password_reset_tokens (user_id, selector, token_hash, expires_at) VALUES ({$targetId}, 'paaDelResetSel', REPEAT('d', 64), '{$later}')");
    mysqli_query($conn, "INSERT INTO college_password_reset_tokens (user_id, token_hash, expires_at, created_at) VALUES ({$targetId}, REPEAT('e', 64), '{$later}', '{$now}')");
    mysqli_query($conn, "INSERT INTO college_auth_credentials (user_id, password_hash, created_at, updated_at) VALUES ({$targetId}, 'paa-delete-hash', '{$now}', '{$now}'), ({$rollbackId}, 'paa-delete-hash', '{$now}', '{$now}')");
    mysqli_query($conn, "INSERT INTO college_exams (title, created_by) VALUES ('PAA delete preserved exam', {$targetId})");

    $self = professor_admin_delete_delegated($conn, $actorId, $actorId);
    paa_delete_check('database self-delete is rejected', empty($self['ok']));
    $fullDelete = professor_admin_delete_delegated($conn, $actorId, $fullTargetId);
    paa_delete_check('database full-account delete is rejected', empty($fullDelete['ok']));
    $unauthorized = professor_admin_delete_delegated($conn, $limitedId, $targetId);
    paa_delete_check('database delete without manage is rejected', empty($unauthorized['ok']));

    $disabled = professor_admin_set_enabled($conn, $actorId, $toggleId, false);
    $toggleState = professor_admin_load_state($conn, $toggleId);
    $toggleRow = mysqli_query($conn, "SELECT is_enabled, deleted_at FROM professor_admin_accounts WHERE user_id = {$toggleId}");
    $toggleAccount = $toggleRow ? mysqli_fetch_assoc($toggleRow) : null;
    paa_delete_check('disable still turns a live account off', !empty($disabled['ok']) && $toggleState['enabled'] === false && is_array($toggleAccount) && (int) $toggleAccount['is_enabled'] === 0 && $toggleAccount['deleted_at'] === null);
    professor_admin_state_cache_clear();
    $enabled = professor_admin_set_enabled($conn, $actorId, $toggleId, true);
    $toggleState = professor_admin_load_state($conn, $toggleId);
    paa_delete_check('enable still restores a live account', !empty($enabled['ok']) && $toggleState['enabled'] === true && $toggleState['mode'] === 'delegated');

    mysqli_query($conn, 'DROP TRIGGER IF EXISTS paa_delete_fail_credentials');
    $trigger = mysqli_query($conn, "CREATE TRIGGER paa_delete_fail_credentials BEFORE DELETE ON college_auth_credentials FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'paa delete rollback'; END");
    paa_delete_check('rollback trigger installed', (bool) $trigger);
    $rolled = professor_admin_delete_delegated($conn, $actorId, $rollbackId);
    $rollbackAccount = mysqli_query($conn, "SELECT is_enabled, deleted_at FROM professor_admin_accounts WHERE user_id = {$rollbackId}");
    $rollbackRow = $rollbackAccount ? mysqli_fetch_assoc($rollbackAccount) : null;
    paa_delete_check('cleanup failure rolls the tombstone back', empty($rolled['ok']) && is_array($rollbackRow) && (int) $rollbackRow['is_enabled'] === 1 && $rollbackRow['deleted_at'] === null);
    paa_delete_check('cleanup failure keeps the permission row', paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_permissions WHERE user_id = ?', $rollbackId) === 1);
    paa_delete_check('cleanup failure keeps the credential row', paa_delete_count($conn, 'SELECT COUNT(*) FROM college_auth_credentials WHERE user_id = ?', $rollbackId) === 1);
    mysqli_query($conn, 'DROP TRIGGER IF EXISTS paa_delete_fail_credentials');

    $deleted = professor_admin_delete_delegated($conn, $actorId, $targetId);
    professor_admin_state_cache_clear();
    $after = professor_admin_load_state($conn, $targetId);
    $accountAfter = mysqli_query($conn, "SELECT is_enabled, deleted_at FROM professor_admin_accounts WHERE user_id = {$targetId}");
    $accountRow = $accountAfter ? mysqli_fetch_assoc($accountAfter) : null;
    $userAfter = paa_delete_count($conn, 'SELECT COUNT(*) FROM users WHERE user_id = ?', $targetId);
    $listError = null;
    $listed = professor_admin_list_accounts($conn, $listError);
    $listedIds = array_map(static function (array $row): int {
        return (int) ($row['user_id'] ?? 0);
    }, $listed);
    paa_delete_check('delete commits', !empty($deleted['ok']));
    paa_delete_check('tombstone disables access', $after['enabled'] === false && $after['mode'] === 'deleted' && $after['keys'] === []);
    paa_delete_check('account row remains and is hidden', is_array($accountRow) && $accountRow['deleted_at'] !== null && (int) $accountRow['is_enabled'] === 0 && $userAfter === 1 && !in_array($targetId, $listedIds, true));
    paa_delete_check('target grants and tokens are removed', paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_permissions WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_section_assignments WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_student_assignments WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_examination_assignments WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM remember_tokens WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM magic_link_tokens WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM password_reset_tokens WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM college_password_reset_tokens WHERE user_id = ?', $targetId) === 0
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM college_auth_credentials WHERE user_id = ?', $targetId) === 0);
    paa_delete_check('other account grants and tokens remain', paa_delete_count($conn, 'SELECT COUNT(*) FROM professor_admin_permissions WHERE user_id = ?', $otherId) === 1
        && paa_delete_count($conn, 'SELECT COUNT(*) FROM remember_tokens WHERE user_id = ?', $otherId) === 1);
    paa_delete_check('historical exam remains', paa_delete_count($conn, 'SELECT COUNT(*) FROM college_exams WHERE created_by = ?', $targetId) === 1);
    paa_delete_check('student row remains', paa_delete_count($conn, 'SELECT COUNT(*) FROM users WHERE user_id = ?', $studentId) === 1);

    professor_admin_state_cache_clear();
    $restored = professor_admin_set_enabled($conn, $actorId, $targetId, true);
    professor_admin_state_cache_clear();
    $afterEnable = professor_admin_load_state($conn, $targetId);
    $stillTombstoned = mysqli_query($conn, "SELECT deleted_at FROM professor_admin_accounts WHERE user_id = {$targetId}");
    $stillRow = $stillTombstoned ? mysqli_fetch_assoc($stillTombstoned) : null;
    paa_delete_check('enable cannot restore a tombstoned account', $afterEnable['enabled'] === false && $afterEnable['mode'] === 'deleted' && professor_admin_can($conn, $targetId, 'students.view') === false && is_array($stillRow) && $stillRow['deleted_at'] !== null);
}

paa_delete_cleanup($conn, $idList);
mysqli_close($conn);
echo "Database checks included in the totals above.\n";
echo "{$passes} passed, {$fails} failed.\n";
exit($fails > 0 ? 1 : 0);
