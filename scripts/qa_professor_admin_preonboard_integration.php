<?php
/**
 * Isolated Professor Admin pre-onboarding integration harness.
 *
 * Connects only with PROFACL_TEST_* and only to ereview_paa_preonboard_test.
 * Does not include the project db.php or db.local.php.
 *
 * This file does not create the database or the test user. An administrator
 * must do that first, then clone table structure with CREATE TABLE LIKE.
 * Do not grant this user any privilege on ereview.
 *
 * Shutdown recovery runs on ordinary PHP shutdown and fatal-error paths only.
 * It does not run after forced process termination or power loss.
 *
 * Run later, after that setup:
 *   $env:PROFACL_TEST_HOST = '127.0.0.1'
 *   $env:PROFACL_TEST_USER = 'paa_preonboard'
 *   $env:PROFACL_TEST_PASS = '<password>'
 *   $env:PROFACL_TEST_DB   = 'ereview_paa_preonboard_test'
 *   C:\xampp\php\php.exe scripts\qa_professor_admin_preonboard_integration.php
 *
 * Optional: PROFACL_TEST_PORT (default 3306). Port 3307 is refused.
 * Static check, no database connection:
 *   C:\xampp\php\php.exe scripts\qa_professor_admin_preonboard_integration.php --static-check
 */
declare(strict_types=1);

const PAA_DB_NAME = 'ereview_paa_preonboard_test';
const PAA_DB_USER = 'paa_preonboard';
const PAA_DB_HOST = '127.0.0.1';
const PAA_DB_USER_AT_HOST = 'paa_preonboard@127.0.0.1';
const PAA_SECRET = 'PAA-PREONBOARD-SYNTHETIC-FILE-BYTES';
const PAA_FILE_NAME = 'paa_preonboard_submission.pdf';
const PAA_ID_MIN = 910000100;
const PAA_ID_MAX = 910000999;
const PAA_ACTOR_ID = 910000101;
const PAA_TARGET_ID = 910000102;
const PAA_STUDENT_ID = 910000201;
const PAA_OWNER_ID = 910000202;
const PAA_OUTSIDER_ID = 910000203;
const PAA_DELEGATED_ID = 910000301;
const PAA_FULL_ID = 910000302;
const PAA_LEGACY_ID = 910000303;
const PAA_IN_SCOPE_STUDENT = 910000401;
const PAA_OUT_SCOPE_STUDENT = 910000402;

const PAA_REQUIRED_TABLES = [
    'users',
    'professor_admin_accounts',
    'professor_admin_permissions',
    'professor_admin_student_assignments',
    'professor_admin_section_assignments',
    'professor_admin_examination_assignments',
    'college_schools',
    'college_sections',
    'college_upload_tasks',
    'college_submissions',
    'college_exams',
    'college_exam_questions',
    'college_exam_attempts',
    'college_exam_answers',
    'college_exam_attempt_questions',
];

if (PHP_SAPI === 'cli' && isset($argv) && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    if (in_array('--static-check', $argv, true)) {
        paa_static_check(dirname(__DIR__));
        exit(0);
    }
    try {
        paa_main();
    } catch (Throwable $e) {
        fwrite(STDERR, 'FAIL ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }
}

/**
 * @return array{host:string,user:string,pass:string,db:string,port:int}
 */
function paa_environment(): array
{
    $host = getenv('PROFACL_TEST_HOST');
    $user = getenv('PROFACL_TEST_USER');
    $pass = getenv('PROFACL_TEST_PASS');
    $db = getenv('PROFACL_TEST_DB');
    $portRaw = getenv('PROFACL_TEST_PORT');
    if ($host === false || $user === false || $pass === false || $db === false) {
        throw new RuntimeException('PROFACL_TEST_HOST, PROFACL_TEST_USER, PROFACL_TEST_PASS, and PROFACL_TEST_DB are required.');
    }
    if ($host !== PAA_DB_HOST) {
        throw new RuntimeException('PROFACL_TEST_HOST must be exactly 127.0.0.1.');
    }
    if ($user !== PAA_DB_USER) {
        throw new RuntimeException('PROFACL_TEST_USER must be exactly paa_preonboard.');
    }
    if ($user === 'root' || $pass === '') {
        throw new RuntimeException('The test password must be non-empty and the user must not be root.');
    }
    if ($db !== PAA_DB_NAME || strcasecmp($db, 'ereview') === 0) {
        throw new RuntimeException('PROFACL_TEST_DB must be exactly ereview_paa_preonboard_test.');
    }
    $port = 3306;
    if ($portRaw !== false && $portRaw !== '') {
        if (!preg_match('/^[0-9]+$/', $portRaw)) {
            throw new RuntimeException('PROFACL_TEST_PORT must be a numeric port.');
        }
        $port = (int) $portRaw;
    }
    if ($port <= 0 || $port > 65535) {
        throw new RuntimeException('PROFACL_TEST_PORT is not a valid port.');
    }
    if ($port === 3307) {
        throw new RuntimeException('Port 3307 is the XAMPP MariaDB port and is refused.');
    }

    return ['host' => $host, 'user' => $user, 'pass' => $pass, 'db' => $db, 'port' => $port];
}

function paa_connect(array $env): mysqli
{
    if ($env['user'] === 'root' || $env['db'] !== PAA_DB_NAME || $env['host'] !== PAA_DB_HOST) {
        throw new RuntimeException('Connection guard refused root, ereview, or a non-local host.');
    }
    try {
        $conn = mysqli_connect($env['host'], $env['user'], $env['pass'], $env['db'], $env['port']);
    } catch (Throwable $e) {
        $message = str_replace($env['pass'], '[redacted]', $e->getMessage());
        throw new RuntimeException('Could not connect to the disposable database: ' . $message, 0, $e);
    }
    if (!$conn instanceof mysqli) {
        throw new RuntimeException('Could not connect to the disposable database.');
    }
    mysqli_set_charset($conn, 'utf8mb4');
    paa_guard($conn, $env);
    paa_arm_recovery($conn);

    return $conn;
}

function paa_guard(mysqli $conn, array $env): void
{
    if ($env['host'] !== PAA_DB_HOST || $env['user'] !== PAA_DB_USER || $env['pass'] === '' || $env['db'] !== PAA_DB_NAME) {
        throw new RuntimeException('Environment no longer matches the disposable database guard.');
    }
    if ($env['user'] === 'root' || strcasecmp($env['db'], 'ereview') === 0) {
        throw new RuntimeException('Refusing root or the ereview database.');
    }
    $result = mysqli_query($conn, 'SELECT DATABASE() AS d, CURRENT_USER() AS u');
    $row = $result instanceof mysqli_result ? mysqli_fetch_assoc($result) : null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }
    $database = (string) ($row['d'] ?? '');
    $currentUser = str_replace('`', '', (string) ($row['u'] ?? ''));
    if ($database !== PAA_DB_NAME || strcasecmp($currentUser, PAA_DB_USER_AT_HOST) !== 0) {
        throw new RuntimeException('Stopped because SELECT DATABASE() / CURRENT_USER() returned ' . $database . ' / ' . $currentUser . '.');
    }
}

function paa_require_tables(mysqli $conn): void
{
    $missing = [];
    foreach (PAA_REQUIRED_TABLES as $table) {
        if (!paa_table_exists($conn, $table)) {
            $missing[] = $table;
        }
    }
    if ($missing !== []) {
        throw new RuntimeException(
            'Disposable database is missing cloned tables: ' . implode(', ', $missing)
            . '. The administrator must CREATE TABLE LIKE those tables before this harness runs.'
        );
    }
}

function paa_table_exists(mysqli $conn, string $table): bool
{
    $table = paa_ident($table);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '" . $table . "'");
    $ok = $result instanceof mysqli_result && mysqli_fetch_row($result) !== null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }

    return $ok;
}

function paa_column_exists(mysqli $conn, string $table, string $column): bool
{
    $table = paa_ident($table);
    $column = paa_ident($column);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    $ok = $result instanceof mysqli_result && mysqli_fetch_assoc($result) !== null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }

    return $ok;
}

/**
 * @return list<array<string,mixed>>
 */
function paa_columns(mysqli $conn, string $table): array
{
    $table = paa_ident($table);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$table}`");
    if (!$result instanceof mysqli_result) {
        throw new RuntimeException('Could not read columns for ' . $table . '.');
    }
    $columns = [];
    while ($row = mysqli_fetch_assoc($result)) {
        if (is_array($row)) {
            $columns[] = $row;
        }
    }
    mysqli_free_result($result);

    return $columns;
}

function paa_ident(string $name): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new RuntimeException('Refusing an unsafe SQL identifier.');
    }

    return $name;
}

/**
 * @param array<string,mixed> $overrides
 */
function paa_insert(mysqli $conn, string $table, array $overrides): int
{
    $table = paa_ident($table);
    $known = [];
    foreach (paa_columns($conn, $table) as $column) {
        $known[(string) $column['Field']] = $column;
    }
    $values = [];
    foreach ($overrides as $name => $value) {
        if ($value !== null && isset($known[$name])) {
            $values[$name] = $value;
        }
    }
    foreach ($known as $name => $column) {
        if (array_key_exists($name, $values)) {
            continue;
        }
        $filled = paa_required_fill($column);
        if ($filled !== null || paa_force_include($column)) {
            if ($filled !== null) {
                $values[$name] = $filled;
            }
        }
    }
    if ($values === []) {
        throw new RuntimeException('No columns to insert into ' . $table . '.');
    }
    $names = array_keys($values);
    $placeholders = implode(', ', array_fill(0, count($names), '?'));
    $sql = 'INSERT INTO `' . $table . '` (`' . implode('`, `', array_map('paa_ident', $names)) . '`) VALUES (' . $placeholders . ')';
    $params = array_values($values);
    $stmt = paa_execute($conn, $sql, paa_types($params), $params);
    $id = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);

    return $id;
}

/**
 * @param array<string,mixed> $column
 */
function paa_required_fill(array $column): mixed
{
    $extra = strtolower((string) ($column['Extra'] ?? ''));
    if (str_contains($extra, 'auto_increment')) {
        return null;
    }
    if (array_key_exists('Default', $column) && $column['Default'] !== null) {
        return null;
    }
    if (strtoupper((string) ($column['Null'] ?? '')) === 'YES') {
        return null;
    }
    $type = strtolower((string) ($column['Type'] ?? ''));
    if (preg_match("/^enum\\('([^']+)'/", $type, $match) === 1) {
        return $match[1];
    }
    if (str_contains($type, 'int') || str_contains($type, 'decimal') || str_contains($type, 'float') || str_contains($type, 'double')) {
        return 0;
    }
    if (str_contains($type, 'date') || str_contains($type, 'time')) {
        return date('Y-m-d H:i:s');
    }

    return 'paa';
}

/**
 * @param array<string,mixed> $column
 */
function paa_force_include(array $column): bool
{
    return false;
}

/**
 * @param list<mixed> $params
 */
function paa_types(array $params): string
{
    $types = '';
    foreach ($params as $value) {
        $types .= is_int($value) ? 'i' : (is_float($value) ? 'd' : 's');
    }

    return $types;
}

/**
 * @param list<mixed> $params
 */
function paa_execute(mysqli $conn, string $sql, string $types, array $params): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt instanceof mysqli_stmt) {
        throw new RuntimeException('Could not prepare a disposable-database statement.');
    }
    if ($types !== '') {
        paa_bind($stmt, $types, $params);
    }
    if (!mysqli_stmt_execute($stmt)) {
        $error = mysqli_stmt_error($stmt);
        mysqli_stmt_close($stmt);
        throw new RuntimeException('Disposable-database statement failed: ' . $error);
    }

    return $stmt;
}

/**
 * @param list<mixed> $params
 */
function paa_bind(mysqli_stmt $stmt, string $types, array $params): void
{
    $bound = [$types];
    foreach ($params as $index => $value) {
        $bound[] = &$params[$index];
    }
    call_user_func_array([$stmt, 'bind_param'], $bound);
}

/**
 * @param list<mixed> $params
 * @return list<array<string,mixed>>
 */
function paa_rows(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = paa_execute($conn, $sql, $types, $params);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        mysqli_free_result($result);
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

/**
 * Ordinary PHP shutdown and fatal-error unwinding only.
 * Forced process termination and power loss do not run this handler.
 *
 * @return array{
 *   conn:?mysqli,
 *   active:bool,
 *   snapshot:?array,
 *   fixtures_cleaned:bool,
 *   shutdown_registered:bool,
 *   tracked:array<string,array<int,int>>,
 *   settings:?array
 * }
 */
function &paa_recovery_state(): array
{
    static $state = [
        'conn' => null,
        'active' => false,
        'snapshot' => null,
        'fixtures_cleaned' => false,
        'shutdown_registered' => false,
        'tracked' => [
            'user_ids' => [],
            'school_ids' => [],
            'section_ids' => [],
            'exam_ids' => [],
            'question_ids' => [],
            'attempt_ids' => [],
            'task_ids' => [],
            'submission_ids' => [],
            'permission_ids' => [],
            'student_assignment_ids' => [],
            'section_assignment_ids' => [],
            'examination_assignment_ids' => [],
            'account_user_ids' => [],
        ],
        'settings' => null,
    ];

    return $state;
}

function paa_arm_recovery(mysqli $conn): void
{
    $state = &paa_recovery_state();
    $state['conn'] = $conn;
    if ($state['shutdown_registered']) {
        return;
    }
    $state['shutdown_registered'] = true;
    register_shutdown_function('paa_shutdown_recover');
}

function paa_shutdown_recover(): void
{
    $state = &paa_recovery_state();
    $needsSchema = $state['active'] === true;
    $needsFixtures = $state['fixtures_cleaned'] !== true;
    if (!$needsSchema && !$needsFixtures) {
        return;
    }
    $conn = $state['conn'];
    if (!$conn instanceof mysqli) {
        fwrite(STDERR, "DISPOSABLE SCHEMA DAMAGED: recovery connection is unavailable.\nThis handler does not run after forced process termination or power loss.\n");
        return;
    }
    try {
        if ($needsSchema) {
            paa_recover_permission_schema($conn);
        }
        if ($needsFixtures) {
            paa_cleanup_fixtures($conn);
        }
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\nThis handler does not run after forced process termination or power loss.\n");
    }
}

function paa_track(string $bucket, int $id): void
{
    if ($id <= 0) {
        return;
    }
    $state = &paa_recovery_state();
    $state['fixtures_cleaned'] = false;
    $state['tracked'][$bucket][$id] = $id;
}

/**
 * @return list<int>
 */
function paa_known_user_ids(): array
{
    return [
        PAA_ACTOR_ID,
        PAA_TARGET_ID,
        PAA_STUDENT_ID,
        PAA_OWNER_ID,
        PAA_OUTSIDER_ID,
        PAA_DELEGATED_ID,
        PAA_FULL_ID,
        PAA_LEGACY_ID,
        PAA_IN_SCOPE_STUDENT,
        PAA_OUT_SCOPE_STUDENT,
    ];
}

/**
 * @return list<int>
 */
function paa_fixture_user_ids(): array
{
    $state = &paa_recovery_state();
    $ids = paa_known_user_ids();
    foreach ($state['tracked']['user_ids'] as $id) {
        $ids[] = (int) $id;
    }
    $unique = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $unique[$id] = $id;
        }
    }

    return array_values($unique);
}

/**
 * @param list<int> $ids
 */
function paa_id_list(array $ids): string
{
    $unique = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $unique[$id] = $id;
        }
    }
    if ($unique === []) {
        return '';
    }

    return implode(',', $unique);
}

function paa_must_query(mysqli $conn, string $sql): mysqli_result|true
{
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        throw new RuntimeException('Disposable-database statement failed: ' . mysqli_error($conn));
    }
    if ($result instanceof mysqli_result) {
        return $result;
    }

    return true;
}

/**
 * @return list<int>
 */
function paa_int_column(mysqli $conn, string $sql): array
{
    $result = paa_must_query($conn, $sql);
    $ids = [];
    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_row($result)) {
            $ids[] = (int) ($row[0] ?? 0);
        }
        mysqli_free_result($result);
    }

    return $ids;
}

function paa_count_query(mysqli $conn, string $sql): int
{
    $ids = paa_int_column($conn, $sql);

    return (int) ($ids[0] ?? 0);
}

function paa_clear_synthetic(mysqli $conn): void
{
    paa_cleanup_fixtures($conn);
}

function paa_guard_connection_only(mysqli $conn): void
{
    $result = mysqli_query($conn, 'SELECT DATABASE() AS d, CURRENT_USER() AS u');
    $row = $result instanceof mysqli_result ? mysqli_fetch_assoc($result) : null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }
    $database = (string) ($row['d'] ?? '');
    $currentUser = str_replace('`', '', (string) ($row['u'] ?? ''));
    if ($database !== PAA_DB_NAME || strcasecmp($currentUser, PAA_DB_USER_AT_HOST) !== 0) {
        throw new RuntimeException('Stopped because the connection is ' . $database . ' / ' . $currentUser . '.');
    }
}

function paa_cleanup_fixtures(mysqli $conn): void
{
    paa_guard_connection_only($conn);
    $users = paa_id_list(paa_fixture_user_ids());
    $state = &paa_recovery_state();
    $examIds = paa_tracked_ids('exam_ids');
    $attemptIds = paa_tracked_ids('attempt_ids');
    $questionIds = paa_tracked_ids('question_ids');
    $taskIds = paa_tracked_ids('task_ids');
    $submissionIds = paa_tracked_ids('submission_ids');
    $schoolIds = paa_tracked_ids('school_ids');
    $sectionIds = paa_tracked_ids('section_ids');
    if ($users !== '' && paa_table_exists($conn, 'college_exams')) {
        foreach (paa_int_column($conn, 'SELECT exam_id FROM college_exams WHERE created_by IN (' . $users . ')') as $id) {
            $examIds[] = $id;
        }
    }
    $examList = paa_id_list($examIds);
    if ($users !== '' && paa_table_exists($conn, 'college_exam_attempts')) {
        foreach (paa_int_column($conn, 'SELECT attempt_id FROM college_exam_attempts WHERE user_id IN (' . $users . ')') as $id) {
            $attemptIds[] = $id;
        }
    }
    if ($examList !== '' && paa_table_exists($conn, 'college_exam_attempts')) {
        foreach (paa_int_column($conn, 'SELECT attempt_id FROM college_exam_attempts WHERE exam_id IN (' . $examList . ')') as $id) {
            $attemptIds[] = $id;
        }
    }
    $attemptList = paa_id_list($attemptIds);
    if ($examList !== '' && paa_table_exists($conn, 'college_exam_questions')) {
        foreach (paa_int_column($conn, 'SELECT question_id FROM college_exam_questions WHERE exam_id IN (' . $examList . ')') as $id) {
            $questionIds[] = $id;
        }
    }
    if ($users !== '' && paa_table_exists($conn, 'college_upload_tasks')) {
        foreach (paa_int_column($conn, 'SELECT task_id FROM college_upload_tasks WHERE created_by IN (' . $users . ')') as $id) {
            $taskIds[] = $id;
        }
    }
    $taskList = paa_id_list($taskIds);
    if ($users !== '' && paa_table_exists($conn, 'college_submissions')) {
        foreach (paa_int_column($conn, 'SELECT submission_id FROM college_submissions WHERE user_id IN (' . $users . ')') as $id) {
            $submissionIds[] = $id;
        }
    }
    if ($taskList !== '' && paa_table_exists($conn, 'college_submissions')) {
        foreach (paa_int_column($conn, 'SELECT submission_id FROM college_submissions WHERE task_id IN (' . $taskList . ')') as $id) {
            $submissionIds[] = $id;
        }
    }
    if (paa_table_exists($conn, 'college_schools')) {
        foreach (paa_int_column($conn, "SELECT school_id FROM college_schools WHERE school_name LIKE 'PAA Preonboard School %'") as $id) {
            $schoolIds[] = $id;
        }
    }
    paa_delete_ids($conn, 'college_exam_answers', 'attempt_id', $attemptList);
    paa_delete_ids($conn, 'college_exam_attempt_questions', 'attempt_id', $attemptList);
    paa_delete_ids($conn, 'college_exam_attempts', 'attempt_id', $attemptList);
    paa_delete_ids($conn, 'college_exam_questions', 'question_id', paa_id_list($questionIds));
    paa_delete_ids($conn, 'college_exams', 'exam_id', $examList);
    paa_delete_ids($conn, 'college_submissions', 'submission_id', paa_id_list($submissionIds));
    paa_delete_ids($conn, 'college_upload_tasks', 'task_id', $taskList);
    if ($users !== '') {
        foreach ([
            'professor_admin_permissions',
            'professor_admin_student_assignments',
            'professor_admin_section_assignments',
            'professor_admin_examination_assignments',
            'professor_admin_accounts',
        ] as $table) {
            paa_delete_ids($conn, $table, 'user_id', $users);
        }
        paa_delete_ids($conn, 'users', 'user_id', $users);
    }
    paa_delete_ids($conn, 'college_sections', 'section_id', paa_id_list($sectionIds));
    paa_delete_ids($conn, 'college_schools', 'school_id', paa_id_list($schoolIds));
    paa_restore_settings($conn);
    if ($state['active'] !== true) {
        paa_remove_dml_log($conn);
    }
    $remaining = paa_remaining_fixtures($conn);
    if ($remaining !== []) {
        throw new RuntimeException('Harness fixture rows remain: ' . implode(', ', $remaining));
    }
    $state['tracked'] = [
        'user_ids' => [],
        'school_ids' => [],
        'section_ids' => [],
        'exam_ids' => [],
        'question_ids' => [],
        'attempt_ids' => [],
        'task_ids' => [],
        'submission_ids' => [],
        'permission_ids' => [],
        'student_assignment_ids' => [],
        'section_assignment_ids' => [],
        'examination_assignment_ids' => [],
        'account_user_ids' => [],
    ];
    $state['settings'] = null;
    $state['fixtures_cleaned'] = true;
    echo 'Fixture cleanup verified. Remaining harness rows: none.' . PHP_EOL;
}

/**
 * @return list<int>
 */
function paa_tracked_ids(string $bucket): array
{
    $state = &paa_recovery_state();
    $ids = [];
    foreach ($state['tracked'][$bucket] ?? [] as $id) {
        $ids[] = (int) $id;
    }

    return $ids;
}

function paa_delete_ids(mysqli $conn, string $table, string $column, string $idList): void
{
    if ($idList === '' || !paa_table_exists($conn, $table)) {
        return;
    }
    $table = paa_ident($table);
    $column = paa_ident($column);
    paa_must_query($conn, 'DELETE FROM `' . $table . '` WHERE `' . $column . '` IN (' . $idList . ')');
}

function paa_restore_settings(mysqli $conn): void
{
    $state = &paa_recovery_state();
    $settings = $state['settings'];
    if (!is_array($settings) || empty($settings['applied'])) {
        return;
    }
    paa_guard_connection_only($conn);
    $exists = paa_table_exists($conn, 'ereview_app_settings');
    if (!$exists) {
        if (!empty($settings['table_existed'])) {
            throw new RuntimeException('ereview_app_settings was present before the test and is now missing.');
        }
        return;
    }
    if (empty($settings['table_existed'])) {
        $others = paa_count_query($conn, "SELECT COUNT(*) FROM ereview_app_settings WHERE setting_key <> 'college_student_uploads_enabled'");
        if ($others === 0) {
            paa_must_query($conn, 'DROP TABLE `ereview_app_settings`');
            return;
        }
        paa_must_query($conn, "DELETE FROM ereview_app_settings WHERE setting_key = 'college_student_uploads_enabled'");
        echo 'ereview_app_settings contains unrelated rows, so the harness left the table and removed only its fixture key.' . PHP_EOL;
        return;
    }
    if (!empty($settings['had_key'])) {
        $previous = (string) ($settings['previous'] ?? '');
        $stmt = paa_execute(
            $conn,
            'UPDATE ereview_app_settings SET setting_value = ? WHERE setting_key = \'college_student_uploads_enabled\'',
            's',
            [$previous]
        );
        mysqli_stmt_close($stmt);
        return;
    }
    paa_must_query($conn, "DELETE FROM ereview_app_settings WHERE setting_key = 'college_student_uploads_enabled'");
}

/**
 * @return list<string>
 */
function paa_remaining_fixtures(mysqli $conn): array
{
    paa_guard_connection_only($conn);
    $left = [];
    $users = paa_id_list(paa_fixture_user_ids());
    if ($users !== '') {
        $checks = [
            'users' => 'user_id',
            'professor_admin_accounts' => 'user_id',
            'professor_admin_permissions' => 'user_id',
            'professor_admin_student_assignments' => 'user_id',
            'professor_admin_section_assignments' => 'user_id',
            'professor_admin_examination_assignments' => 'user_id',
            'college_exam_attempts' => 'user_id',
            'college_submissions' => 'user_id',
            'college_upload_tasks' => 'created_by',
            'college_exams' => 'created_by',
        ];
        foreach ($checks as $table => $column) {
            if (!paa_table_exists($conn, $table)) {
                continue;
            }
            $count = paa_count_query($conn, 'SELECT COUNT(*) FROM `' . paa_ident($table) . '` WHERE `' . paa_ident($column) . '` IN (' . $users . ')');
            if ($count > 0) {
                $left[] = $table . '=' . $count;
            }
        }
    }
    $state = &paa_recovery_state();
    $idChecks = [
        'college_exam_questions' => ['question_id', 'question_ids'],
        'college_exam_attempts' => ['attempt_id', 'attempt_ids'],
        'college_submissions' => ['submission_id', 'submission_ids'],
        'college_upload_tasks' => ['task_id', 'task_ids'],
        'college_schools' => ['school_id', 'school_ids'],
        'college_sections' => ['section_id', 'section_ids'],
        'professor_admin_permissions' => ['permission_id', 'permission_ids'],
        'professor_admin_student_assignments' => ['assignment_id', 'student_assignment_ids'],
        'professor_admin_section_assignments' => ['assignment_id', 'section_assignment_ids'],
        'professor_admin_examination_assignments' => ['assignment_id', 'examination_assignment_ids'],
    ];
    foreach ($idChecks as $table => $spec) {
        $list = paa_id_list(paa_tracked_ids($spec[1]));
        if ($list === '' || !paa_table_exists($conn, $table)) {
            continue;
        }
        $count = paa_count_query($conn, 'SELECT COUNT(*) FROM `' . paa_ident($table) . '` WHERE `' . paa_ident($spec[0]) . '` IN (' . $list . ')');
        if ($count > 0) {
            $left[] = $table . ' id=' . $count;
        }
    }
    if (paa_table_exists($conn, 'college_schools')) {
        $schools = paa_count_query($conn, "SELECT COUNT(*) FROM college_schools WHERE school_name LIKE 'PAA Preonboard School %'");
        if ($schools > 0) {
            $left[] = 'college_schools name=' . $schools;
        }
    }
    if (paa_table_exists($conn, 'college_exams') && paa_table_exists($conn, 'college_exam_questions')) {
        $orphans = paa_count_query(
            $conn,
            'SELECT COUNT(*) FROM college_exam_questions q LEFT JOIN college_exams e ON e.exam_id = q.exam_id WHERE e.exam_id IS NULL AND q.question_text = \'PAA synthetic question\''
        );
        if ($orphans > 0) {
            $left[] = 'college_exam_questions orphan=' . $orphans;
        }
    }
    $settings = $state['settings'];
    if (is_array($settings) && !empty($settings['applied']) && paa_table_exists($conn, 'ereview_app_settings')) {
        $keyCount = paa_count_query($conn, "SELECT COUNT(*) FROM ereview_app_settings WHERE setting_key = 'college_student_uploads_enabled'");
        if (empty($settings['table_existed']) || empty($settings['had_key'])) {
            if ($keyCount > 0) {
                $left[] = 'ereview_app_settings fixture key';
            }
        } elseif ($keyCount !== 1) {
            $left[] = 'ereview_app_settings restored key missing';
        } else {
            $rows = paa_rows($conn, "SELECT setting_value FROM ereview_app_settings WHERE setting_key = 'college_student_uploads_enabled' LIMIT 1");
            if ((string) ($rows[0]['setting_value'] ?? '') !== (string) ($settings['previous'] ?? '')) {
                $left[] = 'ereview_app_settings value';
            }
        }
    }
    if (paa_table_exists($conn, 'paa_dml_log')) {
        $left[] = 'paa_dml_log';
    }
    $triggerResult = mysqli_query(
        $conn,
        "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ('paa_perm_before_delete', 'paa_perm_before_insert')"
    );
    if ($triggerResult === false) {
        throw new RuntimeException('Could not verify disposable triggers: ' . mysqli_error($conn));
    }
    if ($triggerResult instanceof mysqli_result) {
        while ($row = mysqli_fetch_row($triggerResult)) {
            $left[] = 'trigger ' . (string) ($row[0] ?? '');
        }
        mysqli_free_result($triggerResult);
    }

    return $left;
}

function paa_show_create_table(mysqli $conn, string $table): string
{
    $table = paa_ident($table);
    $result = paa_must_query($conn, 'SHOW CREATE TABLE `' . $table . '`');
    $sql = '';
    if ($result instanceof mysqli_result) {
        $row = mysqli_fetch_assoc($result);
        mysqli_free_result($result);
        $sql = (string) ($row['Create Table'] ?? '');
    }
    if ($sql === '') {
        throw new RuntimeException('SHOW CREATE TABLE returned no definition for ' . $table . '.');
    }

    return $sql;
}

/**
 * @return array{column_sql:string,after:?string,indexes:list<array{name:string,sql:string}>}
 */
function paa_capture_permission_schema(mysqli $conn): array
{
    paa_guard_connection_only($conn);
    $create = paa_show_create_table($conn, 'professor_admin_permissions');
    $lines = preg_split('/\r\n|\n|\r/', $create) ?: [];
    $columnSql = null;
    $previous = null;
    $lastColumn = null;
    $indexes = [];
    foreach ($lines as $line) {
        $trim = rtrim(trim($line), ',');
        if (preg_match('/^`([^`]+)`\s+/', $trim, $match) === 1) {
            if ($match[1] === 'permission_key') {
                $columnSql = $trim;
                $previous = $lastColumn;
            }
            $lastColumn = $match[1];
            continue;
        }
        if (preg_match('/^(?:UNIQUE KEY|FULLTEXT KEY|SPATIAL KEY|KEY|INDEX)\s+`([^`]+)`\s*\(/i', $trim, $match) === 1
            && str_contains($trim, '`permission_key`')) {
            $indexes[] = ['name' => $match[1], 'sql' => $trim];
        }
    }
    if ($columnSql === null || $indexes === []) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: refusing to drop permission_key because the clone has no permission_key column or index.');
    }

    return [
        'column_sql' => $columnSql,
        'after' => $previous,
        'indexes' => $indexes,
    ];
}

function paa_recover_permission_schema(mysqli $conn): void
{
    $state = &paa_recovery_state();
    if ($state['active'] !== true) {
        return;
    }
    if (!is_array($state['snapshot'])) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: permission_key snapshot is missing.');
    }
    paa_guard_connection_only($conn);
    paa_restore_permission_schema($conn, $state['snapshot']);
    paa_remove_dml_log($conn);
    paa_assert_dml_artifacts_gone($conn);
    $state['active'] = false;
}

/**
 * @param array{column_sql:string,after:?string,indexes:list<array{name:string,sql:string}>} $snapshot
 */
function paa_restore_permission_schema(mysqli $conn, array $snapshot): void
{
    paa_guard_connection_only($conn);
    if (!paa_column_exists($conn, 'professor_admin_permissions', 'permission_key')) {
        paa_prepare_exact_column_restore($conn, $snapshot['column_sql']);
        $position = $snapshot['after'] === null ? ' FIRST' : ' AFTER `' . paa_ident((string) $snapshot['after']) . '`';
        $sql = 'ALTER TABLE `professor_admin_permissions` ADD COLUMN ' . $snapshot['column_sql'] . $position;
        if (!mysqli_query($conn, $sql)) {
            throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: ALTER TABLE ADD COLUMN permission_key failed: ' . mysqli_error($conn));
        }
    }
    foreach ($snapshot['indexes'] as $index) {
        $name = paa_ident($index['name']);
        if (!paa_index_exists($conn, 'professor_admin_permissions', $name)) {
            $sql = 'ALTER TABLE `professor_admin_permissions` ADD ' . $index['sql'];
            if (!mysqli_query($conn, $sql)) {
                throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: ALTER TABLE ADD ' . $name . ' failed: ' . mysqli_error($conn));
            }
        }
    }
    paa_assert_permission_snapshot($conn, $snapshot);
}

function paa_prepare_exact_column_restore(mysqli $conn, string $columnSql): void
{
    $notNull = preg_match('/\bNOT NULL\b/i', $columnSql) === 1;
    $hasDefault = preg_match('/\bDEFAULT\b/i', $columnSql) === 1;
    if (!$notNull || $hasDefault) {
        return;
    }
    $users = paa_id_list(paa_fixture_user_ids());
    if ($users === '') {
        return;
    }
    $outside = paa_count_query($conn, 'SELECT COUNT(*) FROM professor_admin_permissions WHERE user_id NOT IN (' . $users . ')');
    if ($outside > 0) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: permission_key cannot be restored to the clone definition while non-synthetic permission rows exist.');
    }
    paa_must_query($conn, 'DELETE FROM professor_admin_permissions WHERE user_id IN (' . $users . ')');
}

function paa_index_exists(mysqli $conn, string $table, string $name): bool
{
    $table = paa_ident($table);
    $name = paa_ident($name);
    $result = paa_must_query($conn, "SHOW INDEX FROM `{$table}` WHERE Key_name = '{$name}'");
    $exists = $result instanceof mysqli_result && mysqli_fetch_row($result) !== null;
    if ($result instanceof mysqli_result) {
        mysqli_free_result($result);
    }

    return $exists;
}

/**
 * @param array{column_sql:string,after:?string,indexes:list<array{name:string,sql:string}>} $snapshot
 */
function paa_assert_permission_snapshot(mysqli $conn, array $snapshot): void
{
    paa_guard_connection_only($conn);
    $current = paa_capture_permission_schema($conn);
    if (paa_norm_ddl($current['column_sql']) !== paa_norm_ddl($snapshot['column_sql']) || $current['after'] !== $snapshot['after']) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: restored permission_key does not match the clone snapshot.');
    }
    $expected = [];
    foreach ($snapshot['indexes'] as $index) {
        $expected[paa_norm_ddl($index['sql'])] = $index['name'];
    }
    $actual = [];
    foreach ($current['indexes'] as $index) {
        $actual[paa_norm_ddl($index['sql'])] = $index['name'];
    }
    foreach ($expected as $sql => $name) {
        if (!isset($actual[$sql])) {
            throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: restored index ' . $name . ' does not match the clone snapshot.');
        }
    }
}

function paa_norm_ddl(string $sql): string
{
    $sql = strtolower(trim(rtrim(trim($sql), ',')));
    $sql = preg_replace('/\s+/', ' ', $sql);

    return $sql ?? '';
}

function paa_assert_dml_artifacts_gone(mysqli $conn): void
{
    paa_guard_connection_only($conn);
    if (paa_table_exists($conn, 'paa_dml_log')) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: paa_dml_log is still present.');
    }
    $result = mysqli_query(
        $conn,
        "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN ('paa_perm_before_delete', 'paa_perm_before_insert')"
    );
    if ($result === false) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: trigger verification failed: ' . mysqli_error($conn));
    }
    $names = [];
    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_row($result)) {
            $names[] = (string) ($row[0] ?? '');
        }
        mysqli_free_result($result);
    }
    if ($names !== []) {
        throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: triggers still present: ' . implode(', ', $names));
    }
}

/**
 * @param array<string,mixed> $overrides
 */
function paa_user(mysqli $conn, int $id, string $role, string $email, array $overrides = []): void
{
    if ($id < PAA_ID_MIN || $id > PAA_ID_MAX || $id === 2 || $id === 6192) {
        throw new RuntimeException('Refusing a synthetic user id outside the disposable range.');
    }
    $row = array_merge([
        'user_id' => $id,
        'email' => $email,
        'password' => 'paa-synthetic-not-used',
        'full_name' => 'PAA Preonboard ' . $id,
        'role' => $role,
        'status' => 'approved',
        'section' => 'PAA-SYNTHETIC',
    ], $overrides);
    paa_insert($conn, 'users', $row);
    paa_track('user_ids', $id);
}

function paa_account(mysqli $conn, int $userId, string $mode): void
{
    paa_insert($conn, 'professor_admin_accounts', [
        'user_id' => $userId,
        'access_mode' => $mode,
        'is_enabled' => 1,
        'created_by' => $userId,
    ]);
    paa_track('account_user_ids', $userId);
}

function paa_permission(mysqli $conn, int $userId, string $key, int $grantedBy): void
{
    $permissionId = paa_insert($conn, 'professor_admin_permissions', [
        'user_id' => $userId,
        'permission_key' => $key,
        'granted_by' => $grantedBy,
    ]);
    paa_track('permission_ids', $permissionId);
}

function paa_main(): void
{
    $env = paa_environment();
    $conn = paa_connect($env);
    paa_require_tables($conn);
    $temp = null;
    $server = null;
    $testError = null;
    try {
        paa_group_permission_failure($conn, $env);
        $temp = paa_prepare_copy(dirname(__DIR__), $env);
        $server = paa_start_server($temp);
        paa_assert_probe($server['base']);
        paa_group_downloads($conn, $env, $temp, $server['base']);
        paa_group_monitor($conn, $env, $temp, $server['base']);
        echo 'PASS permission-read failure, authorized downloads, and monitor finalization.' . PHP_EOL;
    } catch (Throwable $e) {
        $testError = $e;
    }
    $cleanupError = null;
    try {
        paa_finish_harness($conn, $server, $temp);
    } catch (Throwable $e) {
        $cleanupError = $e;
    }
    if ($testError === null && $cleanupError === null) {
        $state = &paa_recovery_state();
        $state['conn'] = null;
        mysqli_close($conn);
        return;
    }
    $parts = [];
    if ($testError !== null) {
        $parts[] = $testError->getMessage();
    }
    if ($cleanupError !== null) {
        $parts[] = $cleanupError->getMessage();
    }
    throw new RuntimeException(implode("\n", $parts));
}

/**
 * @param array{process:resource,base:string,port:int}|null $server
 */
function paa_finish_harness(mysqli $conn, ?array $server, ?string $temp): void
{
    $state = &paa_recovery_state();
    if ($state['active'] === true) {
        paa_recover_permission_schema($conn);
    }
    paa_cleanup_fixtures($conn);
    if (is_array($server)) {
        paa_stop_server($server);
    }
    if (is_string($temp)) {
        paa_delete_tree($temp);
    }
}

function paa_group_permission_failure(mysqli $conn, array $env): void
{
    paa_guard($conn, $env);
    if (!paa_column_exists($conn, 'professor_admin_permissions', 'permission_key')) {
        throw new RuntimeException('professor_admin_permissions.permission_key is missing. Re-clone that table before the failure test.');
    }
    paa_clear_synthetic($conn);
    paa_user($conn, PAA_ACTOR_ID, 'professor_admin', 'actor@paa-preonboard.test');
    paa_user($conn, PAA_TARGET_ID, 'professor_admin', 'target@paa-preonboard.test');
    paa_account($conn, PAA_ACTOR_ID, 'full');
    paa_account($conn, PAA_TARGET_ID, 'delegated');
    paa_permission($conn, PAA_TARGET_ID, 'dashboard.view', PAA_ACTOR_ID);
    paa_permission($conn, PAA_TARGET_ID, 'students.view', PAA_TARGET_ID);
    $before = paa_rows(
        $conn,
        'SELECT permission_id, user_id, granted_by FROM professor_admin_permissions WHERE user_id = ? ORDER BY permission_id',
        'i',
        [PAA_TARGET_ID]
    );
    if (count($before) !== 2) {
        throw new RuntimeException('Expected two synthetic permission rows before the failed read.');
    }
    $snapshot = paa_capture_permission_schema($conn);
    $state = &paa_recovery_state();
    $state['snapshot'] = $snapshot;
    $state['conn'] = $conn;
    $testFailure = null;
    $state['active'] = true;
    try {
        try {
            paa_install_dml_log($conn);
            if (!mysqli_query($conn, 'ALTER TABLE `professor_admin_permissions` DROP COLUMN `permission_key`')) {
                throw new RuntimeException('ALTER TABLE DROP COLUMN permission_key failed: ' . mysqli_error($conn));
            }
            if (paa_column_exists($conn, 'professor_admin_permissions', 'permission_key')) {
                throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: permission_key is still present after DROP COLUMN.');
            }
            require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';
            professor_admin_state_cache_clear();
            $result = professor_admin_save_delegated_permissions($conn, PAA_ACTOR_ID, PAA_TARGET_ID, ['uploads.view'], null, null, null, null);
            try {
                mysqli_rollback($conn);
            } catch (Throwable $ignored) {
                // No open transaction is the expected path.
            }
            mysqli_autocommit($conn, true);
            if (!is_array($result) || ($result['ok'] ?? true) !== false) {
                throw new RuntimeException('Permission save returned success after the permission_key read failed.');
            }
            if (($result['error'] ?? '') !== 'Permissions could not be loaded. Nothing was changed.') {
                throw new RuntimeException('Unexpected permission-save error: ' . (string) ($result['error'] ?? ''));
            }
            $log = paa_rows($conn, 'SELECT action FROM paa_dml_log');
            if ($log !== []) {
                throw new RuntimeException('A DELETE or INSERT reached professor_admin_permissions after the failed read.');
            }
            $after = paa_rows(
                $conn,
                'SELECT permission_id, user_id, granted_by FROM professor_admin_permissions WHERE user_id = ? ORDER BY permission_id',
                'i',
                [PAA_TARGET_ID]
            );
            if ($after !== $before) {
                throw new RuntimeException('user_id or granted_by changed after the failed permission read.');
            }
            paa_guard($conn, $env);
            echo 'PASS permission-read failure leaves existing rows unchanged.' . PHP_EOL;
        } catch (Throwable $e) {
            $testFailure = $e;
        }
    } finally {
        try {
            paa_recover_permission_schema($conn);
        } catch (Throwable $restoreError) {
            $prefix = $testFailure !== null ? $testFailure->getMessage() . "\n" : '';
            throw new RuntimeException($prefix . $restoreError->getMessage(), 0, $restoreError);
        }
    }
    if ($testFailure !== null) {
        throw $testFailure;
    }
}

function paa_install_dml_log(mysqli $conn): void
{
    paa_guard_connection_only($conn);
    paa_remove_dml_log($conn);
    if (!mysqli_query($conn, 'CREATE TABLE paa_dml_log (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, action VARCHAR(16) NOT NULL, logged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=MyISAM')) {
        throw new RuntimeException('Could not create the disposable MyISAM trigger log: ' . mysqli_error($conn));
    }
    $delete = 'CREATE TRIGGER paa_perm_before_delete BEFORE DELETE ON professor_admin_permissions FOR EACH ROW INSERT INTO paa_dml_log (action) VALUES (\'DELETE\')';
    $insert = 'CREATE TRIGGER paa_perm_before_insert BEFORE INSERT ON professor_admin_permissions FOR EACH ROW INSERT INTO paa_dml_log (action) VALUES (\'INSERT\')';
    if (!mysqli_query($conn, $delete)) {
        throw new RuntimeException('Could not create the disposable DELETE trigger: ' . mysqli_error($conn));
    }
    if (!mysqli_query($conn, $insert)) {
        throw new RuntimeException('Could not create the disposable INSERT trigger: ' . mysqli_error($conn));
    }
}

function paa_remove_dml_log(mysqli $conn): void
{
    paa_guard_connection_only($conn);
    foreach ([
        'DROP TRIGGER IF EXISTS paa_perm_before_delete',
        'DROP TRIGGER IF EXISTS paa_perm_before_insert',
        'DROP TABLE IF EXISTS paa_dml_log',
    ] as $sql) {
        if (!mysqli_query($conn, $sql)) {
            throw new RuntimeException('DISPOSABLE SCHEMA DAMAGED: ' . $sql . ' failed: ' . mysqli_error($conn));
        }
    }
}

function paa_group_downloads(mysqli $conn, array $env, string $temp, string $base): void
{
    paa_guard($conn, $env);
    if (!paa_column_exists($conn, 'users', 'college_school_id')) {
        throw new RuntimeException('users.college_school_id is missing from the disposable clone.');
    }
    paa_clear_synthetic($conn);
    paa_enable_uploads($conn);
    $schoolId = paa_school($conn);
    paa_user($conn, PAA_STUDENT_ID, 'college_student', 'student@paa-preonboard.test', [
        'college_school_id' => $schoolId,
        'college_examination_access' => 'active',
    ]);
    paa_user($conn, PAA_OWNER_ID, 'professor_admin', 'owner@paa-preonboard.test');
    paa_user($conn, PAA_OUTSIDER_ID, 'professor_admin', 'outsider@paa-preonboard.test');
    paa_account($conn, PAA_OWNER_ID, 'delegated');
    paa_account($conn, PAA_OUTSIDER_ID, 'delegated');
    paa_permission($conn, PAA_OWNER_ID, 'uploads.view', PAA_OWNER_ID);
    paa_permission($conn, PAA_OUTSIDER_ID, 'uploads.view', PAA_OWNER_ID);
    $assignmentId = paa_insert($conn, 'professor_admin_student_assignments', [
        'user_id' => PAA_OWNER_ID,
        'student_user_id' => PAA_STUDENT_ID,
        'school_id' => $schoolId,
        'granted_by' => PAA_OWNER_ID,
    ]);
    paa_track('student_assignment_ids', $assignmentId);
    $taskId = paa_insert($conn, 'college_upload_tasks', [
        'title' => 'PAA Preonboard synthetic task',
        'deadline' => date('Y-m-d H:i:s', time() + 86400),
        'created_by' => PAA_OWNER_ID,
        'is_open' => 1,
    ]);
    paa_track('task_ids', $taskId);
    $relative = 'uploads/college/' . $taskId . '/' . PAA_FILE_NAME;
    $absolute = $temp . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $directory = dirname($absolute);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the synthetic upload directory.');
    }
    $fileBytes = "%PDF-1.4\n" . PAA_SECRET . "\n";
    if (file_put_contents($absolute, $fileBytes) === false) {
        throw new RuntimeException('Could not write the synthetic submission file.');
    }
    $submissionId = paa_insert($conn, 'college_submissions', [
        'task_id' => $taskId,
        'user_id' => PAA_STUDENT_ID,
        'file_path' => $relative,
        'file_name' => PAA_FILE_NAME,
        'file_size' => filesize($absolute),
        'status' => 'submitted',
    ]);
    paa_track('submission_ids', $submissionId);
    $url = $base . '/college_upload_file.php?s=' . $submissionId;
    paa_assert_download('no session', paa_http($url, null), 403, false, $fileBytes, $relative, $absolute);
    $outsider = $temp . DIRECTORY_SEPARATOR . 'cookies-outsider.txt';
    paa_open_session($base, $temp, PAA_OUTSIDER_ID, 'professor_admin', $outsider);
    paa_assert_download('out-of-scope professor', paa_http($url, $outsider), 403, false, $fileBytes, $relative, $absolute);
    $student = $temp . DIRECTORY_SEPARATOR . 'cookies-student.txt';
    paa_open_session($base, $temp, PAA_STUDENT_ID, 'college_student', $student);
    paa_assert_download('owning student', paa_http($url, $student), 200, true, $fileBytes, $relative, $absolute);
    $owner = $temp . DIRECTORY_SEPARATOR . 'cookies-owner.txt';
    paa_open_session($base, $temp, PAA_OWNER_ID, 'professor_admin', $owner);
    paa_assert_download('owning in-scope professor', paa_http($url, $owner), 200, true, $fileBytes, $relative, $absolute);
    paa_guard($conn, $env);
    echo 'PASS synthetic submission downloads.' . PHP_EOL;
}

/**
 * @param array{code:int,body:string} $response
 */
function paa_assert_download(string $label, array $response, int $expect, bool $allowBytes, string $fileBytes, string $relativePath, string $absolutePath): void
{
    $body = $response['body'];
    $lower = strtolower($body);
    $absolute = strtolower(str_replace('\\', '/', $absolutePath));
    $leaks = str_contains($body, $fileBytes)
        || str_contains($body, PAA_SECRET)
        || str_contains($lower, strtolower($relativePath))
        || str_contains($lower, 'uploads/college')
        || str_contains($lower, strtolower(PAA_FILE_NAME))
        || ($absolute !== '' && str_contains(strtolower(str_replace('\\', '/', $body)), $absolute));
    if (!$allowBytes && $leaks) {
        throw new RuntimeException($label . ' response exposed the synthetic file bytes, storage path, or filename.');
    }
    if ($response['code'] !== $expect) {
        throw new RuntimeException($label . ' returned HTTP ' . $response['code'] . ' instead of ' . $expect . '.');
    }
    if ($allowBytes && $body !== $fileBytes) {
        throw new RuntimeException($label . ' response body did not equal the synthetic file bytes.');
    }
}

function paa_group_monitor(mysqli $conn, array $env, string $temp, string $base): void
{
    paa_guard($conn, $env);
    if (!paa_column_exists($conn, 'users', 'college_school_id')) {
        throw new RuntimeException('users.college_school_id is missing from the disposable clone.');
    }
    foreach (['last_seen_at', 'expires_at', 'exam_session_lock', 'status'] as $column) {
        if (!paa_column_exists($conn, 'college_exam_attempts', $column)) {
            throw new RuntimeException('college_exam_attempts.' . $column . ' is missing from the disposable clone.');
        }
    }
    paa_clear_synthetic($conn);
    $schoolId = paa_school($conn);
    paa_user($conn, PAA_DELEGATED_ID, 'professor_admin', 'delegated@paa-preonboard.test');
    paa_user($conn, PAA_FULL_ID, 'professor_admin', 'full@paa-preonboard.test');
    paa_user($conn, PAA_LEGACY_ID, 'professor_admin', 'legacy@paa-preonboard.test');
    paa_user($conn, PAA_IN_SCOPE_STUDENT, 'college_student', 'inscope@paa-preonboard.test', [
        'college_school_id' => $schoolId,
        'college_examination_access' => 'active',
    ]);
    paa_user($conn, PAA_OUT_SCOPE_STUDENT, 'college_student', 'outofscope@paa-preonboard.test', [
        'college_school_id' => $schoolId,
        'college_examination_access' => 'active',
    ]);
    paa_account($conn, PAA_DELEGATED_ID, 'delegated');
    paa_account($conn, PAA_FULL_ID, 'full');
    paa_permission($conn, PAA_DELEGATED_ID, 'monitoring.view', PAA_DELEGATED_ID);
    paa_permission($conn, PAA_DELEGATED_ID, 'monitoring.export', PAA_DELEGATED_ID);
    $monitorAssignmentId = paa_insert($conn, 'professor_admin_student_assignments', [
        'user_id' => PAA_DELEGATED_ID,
        'student_user_id' => PAA_IN_SCOPE_STUDENT,
        'school_id' => $schoolId,
        'granted_by' => PAA_DELEGATED_ID,
    ]);
    paa_track('student_assignment_ids', $monitorAssignmentId);
    $cookies = [
        'delegated' => $temp . DIRECTORY_SEPARATOR . 'paa_cookie_delegated.txt',
        'full' => $temp . DIRECTORY_SEPARATOR . 'paa_cookie_full.txt',
        'legacy_full' => $temp . DIRECTORY_SEPARATOR . 'paa_cookie_legacy.txt',
    ];
    paa_open_session($base, $temp, PAA_DELEGATED_ID, 'professor_admin', $cookies['delegated']);
    paa_open_session($base, $temp, PAA_FULL_ID, 'professor_admin', $cookies['full']);
    paa_open_session($base, $temp, PAA_LEGACY_ID, 'professor_admin', $cookies['legacy_full']);
    $endpoints = [
        'monitor' => '/professor_examination_monitor.php?exam_type=regular&exam_id=',
        'live' => '/professor_examination_monitor_live.php?exam_type=regular&exam_id=',
        'pdf' => '/professor_examination_monitor_pdf.php?exam_type=regular&exam_id=',
        'xlsx' => '/professor_examination_monitor_xlsx.php?exam_type=regular&exam_id=',
    ];
    foreach (['delegated', 'full', 'legacy_full'] as $mode) {
        foreach ($endpoints as $name => $path) {
            $createdBy = $mode === 'delegated' ? PAA_DELEGATED_ID : ($mode === 'full' ? PAA_FULL_ID : PAA_LEGACY_ID);
            $examId = paa_exam_with_attempts($conn, $createdBy, $mode . ' ' . $name, $mode === 'delegated');
            $response = paa_http($base . $path . $examId, $cookies[$mode]);
            paa_assert_attempt_statuses($conn, $examId, $mode, $name, $response['code']);
        }
    }
    $followExam = paa_exam_with_attempts($conn, PAA_FULL_ID, 'follow-up', true);
    $first = paa_http($base . $endpoints['monitor'] . $followExam, $cookies['delegated']);
    paa_assert_attempt_statuses($conn, $followExam, 'delegated', 'follow-up after delegated', $first['code']);
    $second = paa_http($base . $endpoints['monitor'] . $followExam, $cookies['full']);
    paa_assert_attempt_statuses($conn, $followExam, 'full', 'follow-up after full', $second['code']);
    foreach ($cookies as $cookie) {
        if (is_file($cookie)) {
            unlink($cookie);
        }
    }
    paa_guard($conn, $env);
    echo 'PASS delegated, full, and legacy-full monitor finalization.' . PHP_EOL;
}

function paa_exam_with_attempts(mysqli $conn, int $createdBy, string $label, bool $assignDelegated): int
{
    $exam = [
        'title' => 'PAA Preonboard ' . $label,
        'created_by' => $createdBy,
        'is_published' => 0,
        'time_limit_seconds' => 3600,
        'question_breakdown_mode' => 'overall',
        'total_questions_required' => 0,
    ];
    if (paa_column_exists($conn, 'college_exams', 'deadline')) {
        $columns = paa_columns($conn, 'college_exams');
        foreach ($columns as $column) {
            if ((string) ($column['Field'] ?? '') === 'deadline' && strtoupper((string) ($column['Null'] ?? '')) === 'YES') {
                $exam['deadline'] = null;
            }
        }
        if (!array_key_exists('deadline', $exam)) {
            $exam['deadline'] = date('Y-m-d H:i:s', time() + 86400 * 30);
        }
    }
    $examId = paa_insert($conn, 'college_exams', $exam);
    paa_track('exam_ids', $examId);
    if ($assignDelegated) {
        $examinationAssignmentId = paa_insert($conn, 'professor_admin_examination_assignments', [
            'user_id' => PAA_DELEGATED_ID,
            'exam_type' => 'regular',
            'source_id' => $examId,
            'granted_by' => PAA_DELEGATED_ID,
        ]);
        paa_track('examination_assignment_ids', $examinationAssignmentId);
    }
    $questionId = paa_insert($conn, 'college_exam_questions', [
        'exam_id' => $examId,
        'question_text' => 'PAA synthetic question',
        'question_type' => 'mcq',
        'correct_answer' => 'A',
        'sort_order' => 0,
    ]);
    paa_track('question_ids', $questionId);
    $past = date('Y-m-d H:i:s', time() - 600);
    foreach ([PAA_IN_SCOPE_STUDENT, PAA_OUT_SCOPE_STUDENT] as $studentId) {
        $attemptId = paa_insert($conn, 'college_exam_attempts', [
            'exam_id' => $examId,
            'user_id' => $studentId,
            'status' => 'in_progress',
            'started_at' => date('Y-m-d H:i:s', time() - 4200),
            'expires_at' => $past,
            'last_seen_at' => $past,
        ]);
        paa_track('attempt_ids', $attemptId);
    }

    return $examId;
}

function paa_assert_attempt_statuses(mysqli $conn, int $examId, string $mode, string $label, int $httpCode): void
{
    $rows = paa_rows(
        $conn,
        'SELECT user_id, status FROM college_exam_attempts WHERE exam_id = ? ORDER BY user_id',
        'i',
        [$examId]
    );
    $status = [];
    foreach ($rows as $row) {
        $status[(int) $row['user_id']] = (string) $row['status'];
    }
    $inScope = $status[PAA_IN_SCOPE_STUDENT] ?? '';
    $outScope = $status[PAA_OUT_SCOPE_STUDENT] ?? '';
    $bothSubmitted = $inScope === 'submitted' && $outScope === 'submitted';
    $delegatedOk = $inScope === 'submitted' && $outScope === 'in_progress';
    $ok = $mode === 'delegated' ? $delegatedOk : $bothSubmitted;
    if (!$ok) {
        throw new RuntimeException(
            $label . ' (' . $mode . ', HTTP ' . $httpCode . ') left in-scope=' . $inScope . ' out-of-scope=' . $outScope . '.'
        );
    }
    echo 'PASS ' . $mode . ' ' . $label . ' HTTP ' . $httpCode . PHP_EOL;
}

function paa_school(mysqli $conn): int
{
    $schoolId = paa_insert($conn, 'college_schools', [
        'school_name' => 'PAA Preonboard School ' . bin2hex(random_bytes(3)),
        'status' => 'active',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    paa_track('school_ids', $schoolId);

    return $schoolId;
}

function paa_enable_uploads(mysqli $conn): void
{
    paa_guard_connection_only($conn);
    $existed = paa_table_exists($conn, 'ereview_app_settings');
    $hadKey = false;
    $previous = null;
    if ($existed) {
        $rows = paa_rows($conn, "SELECT setting_value FROM ereview_app_settings WHERE setting_key = 'college_student_uploads_enabled' LIMIT 1");
        if ($rows !== []) {
            $hadKey = true;
            $previous = (string) ($rows[0]['setting_value'] ?? '');
        }
    }
    $sql = "CREATE TABLE IF NOT EXISTS `ereview_app_settings` (
        `setting_key` VARCHAR(64) NOT NULL,
        `setting_value` TEXT NOT NULL,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`setting_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";
    if (!mysqli_query($conn, $sql)) {
        throw new RuntimeException('Could not prepare ereview_app_settings in the disposable database: ' . mysqli_error($conn));
    }
    $state = &paa_recovery_state();
    $state['fixtures_cleaned'] = false;
    $state['settings'] = [
        'applied' => true,
        'table_existed' => $existed,
        'had_key' => $hadKey,
        'previous' => $previous,
    ];
    $stmt = paa_execute(
        $conn,
        "INSERT INTO ereview_app_settings (setting_key, setting_value) VALUES ('college_student_uploads_enabled', '1')
         ON DUPLICATE KEY UPDATE setting_value = '1'",
        '',
        []
    );
    mysqli_stmt_close($stmt);
}

/**
 * @return list<string>
 */
function paa_collect_required_files(string $project): array
{
    $pending = [
        'college_upload_file.php',
        'professor_examination_monitor.php',
        'professor_examination_monitor_live.php',
        'professor_examination_monitor_pdf.php',
        'professor_examination_monitor_xlsx.php',
    ];
    $seen = [];
    while ($pending !== []) {
        $relative = array_shift($pending);
        $relative = str_replace('\\', '/', $relative);
        if (isset($seen[$relative]) || paa_skip_relative($relative)) {
            continue;
        }
        $absolute = $project . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (!is_file($absolute)) {
            continue;
        }
        $real = realpath($absolute);
        $root = realpath($project);
        if ($real === false || $root === false || !str_starts_with(strtolower($real), strtolower($root . DIRECTORY_SEPARATOR)) && strcasecmp($real, $root) !== 0) {
            throw new RuntimeException('Refusing to copy a file outside the project: ' . $relative);
        }
        $seen[$relative] = true;
        $contents = file_get_contents($absolute);
        if ($contents === false) {
            throw new RuntimeException('Could not read ' . $relative);
        }
        foreach (paa_required_paths($contents, dirname($real), $root) as $next) {
            if (!isset($seen[$next])) {
                $pending[] = $next;
            }
        }
    }
    $files = array_keys($seen);
    sort($files);

    return $files;
}

function paa_skip_relative(string $relative): bool
{
    $relative = strtolower(str_replace('\\', '/', $relative));
    if ($relative === 'db.local.php') {
        return true;
    }
    foreach (['uploads/', 'backups/', 'node_modules/', '.git/'] as $prefix) {
        if (str_starts_with($relative, $prefix) || str_contains($relative, '/' . $prefix)) {
            return true;
        }
    }

    return false;
}

/**
 * @return list<string>
 */
function paa_required_paths(string $contents, string $fileDir, string $projectRoot): array
{
    $found = [];
    $pattern = '/\b(?:require|include)(?:_once)?\s*\(?\s*(dirname\s*\(\s*__DIR__\s*(?:,\s*(\d+)\s*)?\s*\)|__DIR__)\s*\.\s*([\'"])([^\'"]+)\3/';
    if (preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $levels = ($match[2] ?? '') === '' ? 1 : (int) $match[2];
            if (!str_starts_with($match[1], 'dirname')) {
                $base = $fileDir;
            } else {
                $base = $fileDir;
                for ($i = 0; $i < $levels; $i++) {
                    $base = dirname($base);
                }
            }
            $candidate = $base . str_replace('/', DIRECTORY_SEPARATOR, $match[4]);
            $relative = paa_relative_if_inside($candidate, $projectRoot);
            if ($relative !== null) {
                $found[] = $relative;
            }
        }
    }
    $simple = '/\b(?:require|include)(?:_once)?\s*\(?\s*([\'"])([^\'"]+\.php)\1/';
    if (preg_match_all($simple, $contents, $simpleMatches, PREG_SET_ORDER)) {
        foreach ($simpleMatches as $match) {
            $name = str_replace('\\', '/', $match[2]);
            if (str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name) === 1) {
                continue;
            }
            $beside = $fileDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name);
            $relative = paa_relative_if_inside($beside, $projectRoot);
            if ($relative === null) {
                $relative = paa_relative_if_inside($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name), $projectRoot);
            }
            if ($relative !== null) {
                $found[] = $relative;
            }
        }
    }

    return $found;
}

function paa_relative_if_inside(string $candidate, string $projectRoot): ?string
{
    $real = realpath($candidate);
    $root = realpath($projectRoot);
    if ($real === false || $root === false || !is_file($real)) {
        return null;
    }
    $realNorm = strtolower(str_replace('\\', '/', $real));
    $rootNorm = strtolower(rtrim(str_replace('\\', '/', $root), '/'));
    if ($realNorm !== $rootNorm && !str_starts_with($realNorm, $rootNorm . '/')) {
        return null;
    }
    $relative = substr(str_replace('\\', '/', $real), strlen(rtrim(str_replace('\\', '/', $root), '/')));
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    if ($relative === '' || paa_skip_relative($relative)) {
        return null;
    }

    return $relative;
}

function paa_prepare_copy(string $project, array $env): string
{
    $originalDb = file_get_contents($project . DIRECTORY_SEPARATOR . 'db.php');
    if ($originalDb === false || !str_contains($originalDb, 'mysqli_connect($host, $user, $pass, $db);') || str_contains($originalDb, 'Disposable database guard')) {
        throw new RuntimeException('The project db.php is not the expected unmodified bootstrap.');
    }
    $temp = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR . 'paa_preonboard_' . bin2hex(random_bytes(4));
    $projectReal = realpath($project);
    if ($projectReal !== false && str_starts_with(strtolower($temp), strtolower($projectReal))) {
        throw new RuntimeException('Refusing to create the temporary copy inside the project.');
    }
    if (!mkdir($temp, 0777, true) && !is_dir($temp)) {
        throw new RuntimeException('Could not create the temporary application copy.');
    }
    $files = paa_collect_required_files($project);
    foreach ($files as $relative) {
        $from = $project . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $to = $temp . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $dir = dirname($to);
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create a directory in the temporary copy.');
        }
        if (!copy($from, $to)) {
            throw new RuntimeException('Could not copy ' . $relative . '.');
        }
    }
    paa_write_db_local($temp, $env);
    paa_patch_copied_db($temp);
    paa_write_probe($temp);
    paa_write_session_gate($temp);
    if (is_file($temp . DIRECTORY_SEPARATOR . 'db.local.php') && is_file($project . DIRECTORY_SEPARATOR . 'db.local.php')) {
        $generated = file_get_contents($temp . DIRECTORY_SEPARATOR . 'db.local.php');
        $original = file_get_contents($project . DIRECTORY_SEPARATOR . 'db.local.php');
        if ($generated === false || $original === false || $generated === $original) {
            throw new RuntimeException('The temporary db.local.php must be generated, not copied.');
        }
    }
    $patched = file_get_contents($project . DIRECTORY_SEPARATOR . 'db.php');
    if ($patched !== $originalDb) {
        throw new RuntimeException('The project db.php changed while preparing the temporary copy.');
    }

    return $temp;
}

function paa_write_db_local(string $temp, array $env): void
{
    $pass = str_replace(['\\', '\''], ['\\\\', '\\\''], $env['pass']);
    $contents = "<?php\n"
        . "\$host = '127.0.0.1';\n"
        . "\$user = 'paa_preonboard';\n"
        . "\$pass = '" . $pass . "';\n"
        . "\$db = 'ereview_paa_preonboard_test';\n"
        . "\$port = " . (int) $env['port'] . ";\n"
        . "if (\$host !== '127.0.0.1' || \$user !== 'paa_preonboard' || \$db !== 'ereview_paa_preonboard_test' || \$pass === '' || (int) \$port === 3307) {\n"
        . "    http_response_code(500);\n"
        . "    exit('Disposable database guard refused the connection.');\n"
        . "}\n";
    if (file_put_contents($temp . DIRECTORY_SEPARATOR . 'db.local.php', $contents) === false) {
        throw new RuntimeException('Could not write the temporary db.local.php.');
    }
}

function paa_patch_copied_db(string $temp): void
{
    $path = $temp . DIRECTORY_SEPARATOR . 'db.php';
    $real = realpath($path);
    $root = realpath($temp);
    if ($real === false || $root === false || !str_starts_with(strtolower($real), strtolower($root . DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('Refusing to patch a db.php outside the temporary copy.');
    }
    $contents = file_get_contents($path);
    $needle = '$conn = mysqli_connect($host, $user, $pass, $db);';
    $guard = "\$port = isset(\$port) ? (int) \$port : 3306;\n"
        . "if (\$port <= 0 || \$port === 3307 || (\$host ?? '') !== '127.0.0.1' || (\$user ?? '') !== 'paa_preonboard' || (\$db ?? '') !== 'ereview_paa_preonboard_test' || (\$pass ?? '') === '') {\n"
        . "    http_response_code(500);\n"
        . "    die('Disposable database guard refused the connection.');\n"
        . "}\n"
        . "\$conn = mysqli_connect(\$host, \$user, \$pass, \$db, \$port);";
    if ($contents === false || !str_contains($contents, $needle)) {
        throw new RuntimeException('The copied db.php did not contain the expected connect call.');
    }
    $updated = str_replace($needle, $guard, $contents);
    if (file_put_contents($path, $updated) === false) {
        throw new RuntimeException('Could not patch the temporary db.php.');
    }
}

function paa_write_probe(string $temp): void
{
    $contents = <<<'PHP'
<?php
require __DIR__ . '/db.php';
$result = mysqli_query($conn, 'SELECT DATABASE() AS d, CURRENT_USER() AS u');
$row = $result ? mysqli_fetch_assoc($result) : null;
$database = (string) ($row['d'] ?? '');
$currentUser = str_replace('`', '', (string) ($row['u'] ?? ''));
header('Content-Type: text/plain; charset=UTF-8');
if ($database !== 'ereview_paa_preonboard_test' || strcasecmp($currentUser, 'paa_preonboard@127.0.0.1') !== 0) {
    http_response_code(500);
    echo "REFUSED\n" . $database . "\n" . $currentUser . "\n";
    exit;
}
echo $database . "\n" . $currentUser . "\n";
PHP;
    file_put_contents($temp . DIRECTORY_SEPARATOR . 'paa_db_probe.php', $contents);
}

function paa_write_session_gate(string $temp): void
{
    $token = bin2hex(random_bytes(16));
    file_put_contents($temp . DIRECTORY_SEPARATOR . 'paa_session_token.txt', $token);
    $contents = <<<'PHP'
<?php
require __DIR__ . '/db.php';
$result = mysqli_query($conn, 'SELECT DATABASE() AS d, CURRENT_USER() AS u');
$row = $result ? mysqli_fetch_assoc($result) : null;
$database = (string) ($row['d'] ?? '');
$currentUser = str_replace('`', '', (string) ($row['u'] ?? ''));
if ($database !== 'ereview_paa_preonboard_test' || strcasecmp($currentUser, 'paa_preonboard@127.0.0.1') !== 0) {
    http_response_code(500);
    exit('REFUSED');
}
$expected = is_file(__DIR__ . '/paa_session_token.txt') ? trim((string) file_get_contents(__DIR__ . '/paa_session_token.txt')) : '';
$given = (string) ($_POST['token'] ?? '');
if ($expected === '' || !hash_equals($expected, $given)) {
    http_response_code(403);
    exit('Forbidden');
}
$userId = (int) ($_POST['user_id'] ?? 0);
$role = (string) ($_POST['role'] ?? '');
if ($userId < 910000100 || $userId > 910000999 || ($role !== 'college_student' && $role !== 'professor_admin')) {
    http_response_code(400);
    exit('Bad request');
}
$stmt = mysqli_prepare($conn, 'SELECT role FROM users WHERE user_id = ? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$found = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!is_array($found) || (string) ($found['role'] ?? '') !== $role) {
    http_response_code(403);
    exit('Forbidden');
}
$_SESSION['user_id'] = $userId;
$_SESSION['role'] = $role;
$_SESSION['full_name'] = 'PAA Preonboard';
$_SESSION['email'] = 'synthetic@paa-preonboard.test';
header('Content-Type: text/plain; charset=UTF-8');
echo 'ok';
PHP;
    file_put_contents($temp . DIRECTORY_SEPARATOR . 'paa_session.php', $contents);
}

/**
 * @return array{process:resource,base:string,port:int}
 */
function paa_start_server(string $temp): array
{
    $port = paa_free_port();
    $php = PHP_BINARY;
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $temp . DIRECTORY_SEPARATOR . 'php-server.log', 'w'],
        2 => ['file', $temp . DIRECTORY_SEPARATOR . 'php-server.log', 'a'],
    ];
    $process = proc_open(
        [$php, '-S', '127.0.0.1:' . $port, '-t', $temp],
        $descriptors,
        $pipes,
        $temp
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the temporary PHP server.');
    }
    if (isset($pipes[0]) && is_resource($pipes[0])) {
        fclose($pipes[0]);
    }

    return ['process' => $process, 'base' => 'http://127.0.0.1:' . $port, 'port' => $port];
}

function paa_free_port(): int
{
    for ($port = 18991; $port <= 19020; $port++) {
        $socket = @stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $error);
        if (is_resource($socket)) {
            fclose($socket);
            return $port;
        }
    }
    throw new RuntimeException('Could not find a free local port for the temporary PHP server.');
}

/**
 * @param array{process:resource,base:string,port:int} $server
 */
function paa_stop_server(array $server): void
{
    $process = $server['process'] ?? null;
    if (!is_resource($process)) {
        throw new RuntimeException('Temporary PHP server process is not available to stop.');
    }
    $status = proc_get_status($process);
    if (!empty($status['running'])) {
        if (!proc_terminate($process)) {
            throw new RuntimeException('Could not stop the temporary PHP server. The temporary copy was not deleted.');
        }
        $stopped = false;
        for ($i = 0; $i < 50; $i++) {
            usleep(100000);
            $status = proc_get_status($process);
            if (empty($status['running'])) {
                $stopped = true;
                break;
            }
        }
        if (!$stopped) {
            throw new RuntimeException('Temporary PHP server did not stop. The temporary copy was not deleted.');
        }
    }
    proc_close($process);
}

function paa_assert_probe(string $base): void
{
    $response = null;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $response = paa_http($base . '/paa_db_probe.php', null);
        if ($response['code'] !== 0) {
            break;
        }
        usleep(200000);
    }
    $body = str_replace('`', '', (string) ($response['body'] ?? ''));
    $expected = PAA_DB_NAME . "\n" . PAA_DB_USER_AT_HOST . "\n";
    if (($response['code'] ?? 0) !== 200 || trim($body) . "\n" !== $expected) {
        throw new RuntimeException('The temporary probe did not report ' . PAA_DB_NAME . ' as ' . PAA_DB_USER_AT_HOST . '.');
    }
}

function paa_open_session(string $base, string $temp, int $userId, string $role, string $cookieJar): void
{
    $tokenPath = rtrim($temp, '\\/') . DIRECTORY_SEPARATOR . 'paa_session_token.txt';
    if (!is_file($tokenPath)) {
        throw new RuntimeException('The temporary session token is missing.');
    }
    $token = trim((string) file_get_contents($tokenPath));
    $response = paa_http($base . '/paa_session.php', $cookieJar, [
        'token' => $token,
        'user_id' => (string) $userId,
        'role' => $role,
    ]);
    if ($response['code'] !== 200 || trim($response['body']) !== 'ok') {
        throw new RuntimeException('Could not open a disposable session for ' . $role . ' ' . $userId . '.');
    }
}

/**
 * @param array<string,string>|null $post
 * @return array{code:int,body:string}
 */
function paa_http(string $url, ?string $cookieJar, ?array $post = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('The curl extension is required for the HTTP checks.');
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return ['code' => 0, 'body' => ''];
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($cookieJar !== null) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieJar);
        if (is_file($cookieJar)) {
            curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieJar);
        }
    } else {
        curl_setopt($ch, CURLOPT_COOKIE, '');
    }
    if ($post !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    }
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    if (!is_string($raw)) {
        $raw = '';
    }
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    if (stripos($headers, 'ereview_rm') !== false) {
        throw new RuntimeException('A response tried to set an ereview_rm cookie.');
    }

    return ['code' => $code, 'body' => $body];
}

function paa_delete_tree(string $root): void
{
    $real = paa_assert_deletable_temp($root);
    $dbLocal = $real . DIRECTORY_SEPARATOR . 'db.local.php';
    if (is_file($dbLocal) && !unlink($dbLocal)) {
        throw new RuntimeException('Could not delete the generated db.local.php.');
    }
    if (is_dir($real)) {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $path = $item->getPathname();
            $itemReal = realpath($path);
            if ($itemReal === false || !paa_path_is_inside($itemReal, $real)) {
                throw new RuntimeException('Refusing to delete a path outside the temporary copy.');
            }
            if ($item->isDir()) {
                if (!rmdir($path)) {
                    throw new RuntimeException('Could not delete temporary directory ' . $path);
                }
            } elseif (!unlink($path)) {
                throw new RuntimeException('Could not delete temporary file ' . $path);
            }
        }
        if (!rmdir($real)) {
            throw new RuntimeException('Could not delete the temporary copy directory.');
        }
    }
    if (is_file($dbLocal) || is_dir($real)) {
        throw new RuntimeException('Temporary copy cleanup left db.local.php or the temporary directory in place.');
    }
}

function paa_assert_deletable_temp(string $root): string
{
    $real = realpath($root);
    $temp = realpath(sys_get_temp_dir());
    if ($real === false || $temp === false) {
        throw new RuntimeException('Temporary copy path cannot be resolved for deletion.');
    }
    if (!paa_path_is_inside($real, $temp) || !str_contains(strtolower(str_replace('\\', '/', $real)), 'paa_preonboard_')) {
        throw new RuntimeException('Refusing to delete a path that is not the temporary copy.');
    }
    $project = realpath(dirname(__DIR__));
    if ($project !== false && paa_path_is_inside($real, $project)) {
        throw new RuntimeException('Refusing to delete a path inside the project.');
    }

    return $real;
}

function paa_path_is_inside(string $path, string $root): bool
{
    $path = strtolower(rtrim(str_replace('\\', '/', $path), '/'));
    $root = strtolower(rtrim(str_replace('\\', '/', $root), '/'));

    return $path === $root || str_starts_with($path, $root . '/');
}

function paa_static_check(string $project): void
{
    $source = file_get_contents(__FILE__);
    if ($source === false) {
        throw new RuntimeException('Could not read the harness.');
    }
    $tokens = token_get_all($source);
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (!is_array($token)) {
            continue;
        }
        if ($token[0] === T_STRING && strcasecmp($token[1], 'mysqli_select_db') === 0) {
            throw new RuntimeException('Static check found mysqli_select_db.');
        }
        if ($token[0] !== T_REQUIRE && $token[0] !== T_REQUIRE_ONCE && $token[0] !== T_INCLUDE && $token[0] !== T_INCLUDE_ONCE) {
            continue;
        }
        $next = paa_next_code_token($tokens, $i + 1);
        if ($next !== null && is_array($next) && $next[0] === T_CONSTANT_ENCAPSED_STRING) {
            $name = strtolower(trim($next[1], "'\""));
            if ($name === 'db.php' || $name === 'db.local.php' || str_ends_with($name, '/db.php') || str_ends_with($name, '/db.local.php')) {
                throw new RuntimeException('Static check found a harness include of ' . $name . '.');
            }
        }
    }
    foreach ([
        'register_shutdown_function',
        'DISPOSABLE SCHEMA DAMAGED',
        'Forced process termination and power loss do not run this handler',
        '$body !== $fileBytes',
    ] as $requiredText) {
        if (!str_contains($source, $requiredText)) {
            throw new RuntimeException('Static check did not find required recovery text: ' . $requiredText);
        }
    }
    if (str_contains($source, '@' . 'unlink') || str_contains($source, '@' . 'rmdir')) {
        throw new RuntimeException('Static check found a silenced temporary-file deletion.');
    }
    if (str_contains($source, 'DELETE FROM professor_admin_permissions WHERE permission_key = ' . "''")) {
        throw new RuntimeException('Static check found a permission delete that is not limited to synthetic ids.');
    }
    if (preg_match('/DROP\s+(DATABASE|USER)\b/i', $source) === 1) {
        throw new RuntimeException('Static check found a database or user drop.');
    }
    $files = paa_collect_required_files($project);
    if (in_array('db.local.php', $files, true)) {
        throw new RuntimeException('Static check included db.local.php in the copy set.');
    }
    $required = [
        'db.php',
        'auth.php',
        'session_config.php',
        'college_upload_file.php',
        'examination/examinee/college_upload_file.php',
        'examination/includes/college_upload_helpers.php',
        'examination/includes/professor_admin_permissions.php',
        'examination/includes/examination_monitor_helpers.php',
        'examination/includes/college_exam_helpers.php',
        'examination/includes/college_exam_attempt_paper.php',
        'examination/includes/college_exam_subject_topic_helpers.php',
        'examination/includes/exam_progress_report_pdf.php',
        'examination/includes/exam_progress_report_xlsx.php',
        'professor_examination_monitor.php',
        'professor_examination_monitor_live.php',
        'professor_examination_monitor_pdf.php',
        'professor_examination_monitor_xlsx.php',
        'includes/college_student_uploads.php',
        'includes/ereview_app_settings.php',
        'includes/platform_access.php',
    ];
    $missing = array_values(array_diff($required, $files));
    if ($missing !== []) {
        throw new RuntimeException('Static dependency walk missed: ' . implode(', ', $missing));
    }
    echo 'Static check passed. Required application files: ' . count($files) . PHP_EOL;
}

/**
 * @param array<int,mixed> $tokens
 */
function paa_next_code_token(array $tokens, int $start): mixed
{
    $count = count($tokens);
    for ($i = $start; $i < $count; $i++) {
        $token = $tokens[$i];
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        return $token;
    }

    return null;
}
