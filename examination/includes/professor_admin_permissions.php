<?php
/**
 * Professor Admin delegated permissions.
 *
 * Separate from includes/admin_acl.php. Empty rows do NOT mean full access.
 * Missing tables, or a professor_admin user with no account row, stay full-access
 * so existing accounts are not locked out before or without the migration.
 * A failed account or permission-key read does not become full access.
 * An active delegated Teacher uses the standard seven keys even when stored
 * permission rows are missing or include extra keys. A failed permission-key
 * read does not grant those keys.
 * A disabled row cannot sign in and cannot pass requireRole('professor_admin').
 * A non-null professor_admin_accounts.deleted_at is a tombstone: access stays
 * disabled with no permission keys, even when is_enabled is 1 or access_mode
 * is full. It is not legacy full access.
 */
declare(strict_types=1);

/**
 * @return list<array{id:string,label:string,keys:array<string,string>}>
 */
function professor_admin_catalog(): array
{
    return [
        [
            'id' => 'dashboard',
            'label' => 'Dashboard',
            'keys' => [
                'dashboard.view' => 'View dashboard',
            ],
        ],
        [
            'id' => 'examinations',
            'label' => 'Examinations',
            'keys' => [
                'examinations.view' => 'View examinations',
                'examinations.create' => 'Create and duplicate examinations',
                'examinations.edit' => 'Edit examinations and questions',
                'examinations.delete' => 'Archive and delete examinations',
                'examinations.publish' => 'Publish examinations',
            ],
        ],
        [
            'id' => 'monitoring',
            'label' => 'Monitoring',
            'keys' => [
                'monitoring.view' => 'View monitoring',
                'monitoring.export' => 'Export monitoring reports',
            ],
        ],
        [
            'id' => 'students',
            'label' => 'Students',
            'keys' => [
                'students.view' => 'View students and schools',
                'students.manage' => 'Create and update students and schools',
            ],
        ],
        [
            'id' => 'sections',
            'label' => 'Sections',
            'keys' => [
                'sections.view' => 'View sections',
                'sections.manage' => 'Create and update sections',
            ],
        ],
        [
            'id' => 'uploads',
            'label' => 'Upload tasks',
            'keys' => [
                'uploads.view' => 'View upload tasks',
                'uploads.manage' => 'Create and update upload tasks',
            ],
        ],
        [
            'id' => 'results',
            'label' => 'Results',
            'keys' => [
                'results.view' => 'View result review sheets',
                'results.export' => 'Export result analytics',
            ],
        ],
        [
            'id' => 'professor_admins',
            'label' => 'Professor admins',
            'keys' => [
                'professor_admins.view' => 'View Professor Admin accounts',
                'professor_admins.create' => 'Create delegated Professor Admin accounts',
                'professor_admins.manage' => 'Edit and enable or disable delegated accounts',
            ],
        ],
    ];
}

/**
 * @return list<string>
 */
function professor_admin_all_keys(): array
{
    $keys = [];
    foreach (professor_admin_catalog() as $group) {
        foreach ($group['keys'] as $key => $_label) {
            $keys[] = $key;
        }
    }
    return $keys;
}

/**
 * Fixed module set for a delegated Teacher.
 * The creator does not choose these keys. Examination management, section
 * catalog access, student edits, uploads, and Professor Admin management
 * are absent. sections.view stays absent until that page shows only
 * assigned sections.
 *
 * @return list<string>
 */
function professor_admin_standard_teacher_keys(): array
{
    return professor_admin_sanitize_keys([
        'dashboard.view',
        'students.view',
        'examinations.view',
        'monitoring.view',
        'monitoring.export',
        'results.view',
        'results.export',
    ]);
}

function professor_admin_key_label(string $key): string
{
    foreach (professor_admin_catalog() as $group) {
        if (isset($group['keys'][$key])) {
            return $group['keys'][$key];
        }
    }
    return $key;
}

/**
 * @param list<mixed> $raw
 * @return list<string>
 */
function professor_admin_sanitize_keys(array $raw): array
{
    $allowed = array_flip(professor_admin_all_keys());
    $out = [];
    foreach ($raw as $key) {
        $key = trim((string) $key);
        if ($key !== '' && isset($allowed[$key])) {
            $out[$key] = true;
        }
    }
    return array_keys($out);
}

/**
 * Keys an account may use after its mode and enabled flag are known.
 * Stored permission rows are not an argument. An active delegated Teacher
 * receives the standard seven keys. Full and legacy-full receive the catalog.
 * Disabled, deleted, and every other mode receive none.
 *
 * @return list<string>
 */
function professor_admin_effective_permission_keys(string $mode, bool $enabled): array
{
    if (!$enabled) {
        return [];
    }
    if ($mode === 'full' || $mode === 'legacy_full') {
        return professor_admin_all_keys();
    }
    if ($mode === 'delegated') {
        return professor_admin_standard_teacher_keys();
    }

    return [];
}

/**
 * Pure access decision. Used by request checks and by tests without a database.
 * $keys is the stored list kept for existing callers. It does not add or remove
 * a permission for an active delegated Teacher.
 *
 * @param list<string> $keys
 */
function professor_admin_access_allows(string $mode, bool $enabled, array $keys, string $required): bool
{
    if (!$enabled || $required === '') {
        return false;
    }
    if ($mode === 'full' || $mode === 'legacy_full') {
        return true;
    }
    if ($mode !== 'delegated') {
        return false;
    }
    if (professor_admin_exam_management_key($required)) {
        return false;
    }

    return in_array($required, professor_admin_effective_permission_keys($mode, true), true);
}

/**
 * Examination management is not available to a delegated Teacher.
 * Viewing, monitoring, and exports stay in the catalog.
 *
 * @return list<string>
 */
function professor_admin_exam_management_keys(): array
{
    return ['examinations.create', 'examinations.edit', 'examinations.delete', 'examinations.publish'];
}

function professor_admin_exam_management_key(string $key): bool
{
    return in_array($key, professor_admin_exam_management_keys(), true);
}

/**
 * @param list<string> $keys
 * @return list<string>
 */
function professor_admin_without_exam_management_keys(array $keys): array
{
    $blocked = array_flip(professor_admin_exam_management_keys());
    $out = [];
    foreach (professor_admin_sanitize_keys($keys) as $key) {
        if (!isset($blocked[$key])) {
            $out[] = $key;
        }
    }

    return $out;
}

/**
 * Full and legacy-full may manage examinations they created.
 * A delegated account is view-only, including when created_by matches or a grant row exists.
 */
function professor_admin_exam_management_allowed(mysqli $conn, int $userId): bool
{
    return professor_admin_exam_access_kind($conn, $userId) === 'creator';
}

/**
 * Final key set after an edit.
 * A full actor replaces the set.
 * A delegated actor cannot add keys outside $grantable and cannot remove keys they cannot grant.
 *
 * @param list<string> $existing
 * @param list<string> $submitted
 * @param list<string> $grantable
 * @return list<string>
 */
function professor_admin_resolve_saved_keys(array $existing, array $submitted, array $grantable, bool $actorFull): array
{
    $submitted = professor_admin_sanitize_keys($submitted);
    if ($actorFull) {
        return $submitted;
    }
    $grantable = array_flip(professor_admin_sanitize_keys($grantable));
    $kept = [];
    foreach (professor_admin_sanitize_keys($existing) as $key) {
        if (!isset($grantable[$key])) {
            $kept[$key] = true;
        }
    }
    foreach ($submitted as $key) {
        if (isset($grantable[$key])) {
            $kept[$key] = true;
        }
    }
    return array_keys($kept);
}

/**
 * Reject a new grant the actor does not possess.
 * Keys the target already has are not a new grant; the save path preserves them.
 *
 * @param list<string> $submitted
 * @param list<string> $grantable
 * @param list<string> $existing
 */
function professor_admin_submitted_keys_allowed(array $submitted, array $grantable, bool $actorFull, array $existing = []): ?string
{
    if ($actorFull) {
        return null;
    }
    $grantable = array_flip(professor_admin_sanitize_keys($grantable));
    $existing = array_flip(professor_admin_sanitize_keys($existing));
    foreach (professor_admin_sanitize_keys($submitted) as $key) {
        if (!isset($grantable[$key]) && !isset($existing[$key])) {
            return 'You can only assign permissions you have.';
        }
    }
    return null;
}

function professor_admin_target_manage_block(?string $mode, bool $hasRow, int $targetId, int $actorId, bool $actorMayManage): ?string
{
    if (!$actorMayManage) {
        return 'You cannot manage Professor Admin accounts.';
    }
    if ($targetId <= 0 || $actorId <= 0 || $targetId === $actorId) {
        return 'You cannot change your own Professor Admin account.';
    }
    if (!$hasRow || $mode !== 'delegated') {
        return 'Full-access Professor Admin accounts cannot be changed here.';
    }
    return null;
}

/**
 * @return array<int,array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool}>
 */
function &professor_admin_state_cache_store(): array
{
    static $cache = [];
    return $cache;
}

function professor_admin_state_cache_clear(): void
{
    $cache = &professor_admin_state_cache_store();
    $cache = [];
}

function professor_admin_tables_ready(mysqli $conn, bool $reset = false): bool
{
    static $ready = null;
    if ($reset) {
        $ready = null;
        return false;
    }
    if ($ready !== null) {
        return $ready;
    }
    $accounts = false;
    $perms = false;
    $q1 = @mysqli_query($conn, "SHOW TABLES LIKE 'professor_admin_accounts'");
    if ($q1) {
        $accounts = (bool) mysqli_fetch_row($q1);
        mysqli_free_result($q1);
    }
    $q2 = @mysqli_query($conn, "SHOW TABLES LIKE 'professor_admin_permissions'");
    if ($q2) {
        $perms = (bool) mysqli_fetch_row($q2);
        mysqli_free_result($q2);
    }
    $ready = $accounts && $perms;
    return $ready;
}

/**
 * Null means the column check failed. False means the migration is not applied.
 * True means tombstones can be read and written.
 */
function professor_admin_deleted_column_ready(mysqli $conn): ?bool
{
    static $known = false;
    static $ready = false;
    if ($known) {
        return $ready;
    }
    try {
        $q = mysqli_query($conn, "SHOW COLUMNS FROM professor_admin_accounts LIKE 'deleted_at'");
    } catch (Throwable $e) {
        $q = false;
    }
    if (!$q) {
        return null;
    }
    $ready = (bool) mysqli_fetch_row($q);
    mysqli_free_result($q);
    $known = true;

    return $ready;
}

/**
 * Account state when the account row could not be read.
 * This is not legacy_full and not a full account.
 *
 * @return array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool}
 */
function professor_admin_unresolved_account_state(): array
{
    return [
        'mode' => 'unresolved',
        'enabled' => false,
        'keys' => [],
        'ready' => true,
        'row' => false,
        'resolved' => false,
    ];
}

/**
 * Turn one account-row read into a state.
 * An empty $failure with a null row is a successful lookup that found nobody.
 * prepare, execute, and result failures never become legacy_full or full.
 *
 * @param array{access_mode?:string,is_enabled?:mixed}|null $row
 * @return array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool}
 */
function professor_admin_row_is_tombstoned(?array $row): bool
{
    if ($row === null || !array_key_exists('deleted_at', $row)) {
        return false;
    }
    $deletedAt = $row['deleted_at'];

    return $deletedAt !== null && $deletedAt !== '';
}

/**
 * @return array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool}
 */
function professor_admin_tombstoned_account_state(): array
{
    return [
        'mode' => 'deleted',
        'enabled' => false,
        'keys' => [],
        'ready' => true,
        'row' => true,
        'resolved' => true,
    ];
}

function professor_admin_interpret_account_read(string $failure, ?array $row): array
{
    if ($failure !== '') {
        return professor_admin_unresolved_account_state();
    }
    if ($row === null) {
        return [
            'mode' => 'legacy_full',
            'enabled' => true,
            'keys' => professor_admin_all_keys(),
            'ready' => true,
            'row' => false,
            'resolved' => true,
        ];
    }
    if (professor_admin_row_is_tombstoned($row)) {
        return professor_admin_tombstoned_account_state();
    }
    $full = (string) ($row['access_mode'] ?? '') === 'full';
    $enabled = (int) ($row['is_enabled'] ?? 0) === 1;
    return [
        'mode' => $full ? 'full' : 'delegated',
        'enabled' => $enabled,
        'keys' => ($full && $enabled) ? professor_admin_all_keys() : [],
        'ready' => true,
        'row' => true,
        'resolved' => true,
    ];
}

/**
 * Apply a delegated permission-key read.
 * A successful read, including zero rows or extra rows, uses the standard
 * Teacher keys. Stored rows do not add or remove those keys.
 * A failed read does not grant keys.
 *
 * @param array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool} $state
 * @param list<string> $keys
 * @return array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool}
 */
function professor_admin_apply_permission_read(array $state, bool $readOk, array $keys): array
{
    if (($state['mode'] ?? '') !== 'delegated' || empty($state['enabled']) || ($state['resolved'] ?? false) !== true) {
        return $state;
    }
    if (!$readOk) {
        return professor_admin_unresolved_account_state();
    }
    $state['keys'] = professor_admin_effective_permission_keys((string) ($state['mode'] ?? ''), true);

    return $state;
}

/**
 * Access decision for one loaded state. An unresolved read is denied.
 *
 * @param array{mode?:string,enabled?:bool,keys?:list<string>,resolved?:bool} $state
 */
function professor_admin_state_allows(array $state, string $key): bool
{
    if (($state['resolved'] ?? false) !== true) {
        return false;
    }
    $keys = $state['keys'] ?? [];
    return professor_admin_access_allows(
        (string) ($state['mode'] ?? ''),
        (bool) ($state['enabled'] ?? false),
        is_array($keys) ? $keys : [],
        $key
    );
}

/**
 * Read one professor_admin_accounts row.
 * errno is the MySQL error when the read fails. 1054 means deleted_at is not a column.
 *
 * @return array{failure:string,row:?array,errno:int}
 */
function professor_admin_query_account_row(mysqli $conn, int $userId, bool $withDeletedAt): array
{
    $failure = '';
    $row = null;
    $errno = 0;
    $stmt = false;
    $accountSql = $withDeletedAt
        ? 'SELECT access_mode, is_enabled, deleted_at FROM professor_admin_accounts WHERE user_id = ? LIMIT 1'
        : 'SELECT access_mode, is_enabled FROM professor_admin_accounts WHERE user_id = ? LIMIT 1';
    try {
        $stmt = mysqli_prepare($conn, $accountSql);
    } catch (mysqli_sql_exception $e) {
        $stmt = false;
        $errno = (int) $e->getCode();
    }
    if (!$stmt) {
        $failure = 'prepare';
        if ($errno === 0) {
            $errno = (int) mysqli_errno($conn);
        }
    } else {
        $executed = false;
        try {
            mysqli_stmt_bind_param($stmt, 'i', $userId);
            $executed = mysqli_stmt_execute($stmt);
        } catch (mysqli_sql_exception $e) {
            $executed = false;
            $errno = (int) $e->getCode();
        }
        if (!$executed) {
            $failure = 'execute';
            if ($errno === 0) {
                $errno = (int) mysqli_errno($conn);
            }
        } else {
            $res = false;
            try {
                $res = mysqli_stmt_get_result($stmt);
            } catch (mysqli_sql_exception $e) {
                $res = false;
                $errno = (int) $e->getCode();
            }
            if (!$res) {
                $failure = 'result';
                if ($errno === 0) {
                    $errno = (int) mysqli_errno($conn);
                }
            } else {
                try {
                    $fetched = mysqli_fetch_assoc($res);
                } catch (mysqli_sql_exception $e) {
                    $fetched = false;
                    $errno = (int) $e->getCode();
                }
                if ($fetched === false) {
                    $failure = 'result';
                    if ($errno === 0) {
                        $errno = (int) mysqli_errno($conn);
                    }
                } else {
                    $row = is_array($fetched) ? $fetched : null;
                }
            }
        }
        mysqli_stmt_close($stmt);
    }

    return [
        'failure' => $failure,
        'row' => $failure === '' ? $row : null,
        'errno' => $failure === '' ? 0 : $errno,
    ];
}

/**
 * Pick the account read after the deleted_at probe.
 * A null probe uses the deleted_at read. Only MySQL error 1054 may use the fallback.
 * Any other failure stays a failure and must not become legacy-full.
 *
 * @param array{failure?:string,row?:?array,errno?:int} $primary
 * @param array{failure?:string,row?:?array,errno?:int}|null $fallback
 * @return array{failure:string,row:?array}
 */
function professor_admin_finish_account_probe(?bool $probe, array $primary, ?array $fallback): array
{
    $chosen = $primary;
    $primaryFailure = (string) ($primary['failure'] ?? 'prepare');
    if ($probe === null && $primaryFailure !== '' && (int) ($primary['errno'] ?? 0) === 1054) {
        $chosen = $fallback ?? $primary;
    }
    $failure = (string) ($chosen['failure'] ?? 'prepare');
    if ($failure !== '') {
        return ['failure' => $failure, 'row' => null];
    }
    $row = $chosen['row'] ?? null;

    return ['failure' => '', 'row' => is_array($row) ? $row : null];
}

/**
 * @return array{mode:string,enabled:bool,keys:list<string>,ready:bool,row:bool,resolved:bool}
 */
function professor_admin_load_state(mysqli $conn, int $userId): array
{
    $cache = &professor_admin_state_cache_store();
    if ($userId <= 0) {
        return [
            'mode' => 'delegated',
            'enabled' => false,
            'keys' => [],
            'ready' => false,
            'row' => false,
            'resolved' => true,
        ];
    }
    if (isset($cache[$userId])) {
        return $cache[$userId];
    }
    if (!professor_admin_tables_ready($conn)) {
        $cache[$userId] = [
            'mode' => 'legacy_full',
            'enabled' => true,
            'keys' => professor_admin_all_keys(),
            'ready' => false,
            'row' => false,
            'resolved' => true,
        ];
        return $cache[$userId];
    }
    $deletedColumn = professor_admin_deleted_column_ready($conn);
    $primary = professor_admin_query_account_row($conn, $userId, $deletedColumn !== false);
    $fallback = null;
    if ($deletedColumn === null && $primary['failure'] !== '' && (int) $primary['errno'] === 1054) {
        $fallback = professor_admin_query_account_row($conn, $userId, false);
    }
    $chosen = professor_admin_finish_account_probe($deletedColumn, $primary, $fallback);
    $failure = $chosen['failure'];
    $row = $chosen['row'];

    $state = professor_admin_interpret_account_read($failure, $failure === '' ? $row : null);
    if ($failure === '' && $state['mode'] === 'delegated' && $state['enabled']) {
        $keyRead = professor_admin_read_permission_keys($conn, $userId);
        $state = professor_admin_apply_permission_read($state, $keyRead['ok'], $keyRead['keys']);
    }
    $cache[$userId] = $state;
    return $cache[$userId];
}

/**
 * @return array{ok:bool,failure:string,keys:list<string>}
 */
function professor_admin_read_permission_keys(mysqli $conn, int $userId): array
{
    $failed = static function (string $failure): array {
        return ['ok' => false, 'failure' => $failure, 'keys' => []];
    };
    $stmt = false;
    try {
        $stmt = mysqli_prepare(
            $conn,
            'SELECT permission_key FROM professor_admin_permissions WHERE user_id = ? ORDER BY permission_key ASC'
        );
    } catch (mysqli_sql_exception $e) {
        $stmt = false;
    }
    if (!$stmt) {
        return $failed('prepare');
    }
    $executed = false;
    try {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        $executed = mysqli_stmt_execute($stmt);
    } catch (mysqli_sql_exception $e) {
        $executed = false;
    }
    if (!$executed) {
        mysqli_stmt_close($stmt);
        return $failed('execute');
    }
    $res = false;
    try {
        $res = mysqli_stmt_get_result($stmt);
    } catch (mysqli_sql_exception $e) {
        $res = false;
    }
    if (!$res) {
        mysqli_stmt_close($stmt);
        return $failed('result');
    }
    $keys = [];
    try {
        while (true) {
            $row = mysqli_fetch_assoc($res);
            if ($row === null) {
                break;
            }
            if (!is_array($row)) {
                mysqli_stmt_close($stmt);
                return $failed('result');
            }
            $key = (string) ($row['permission_key'] ?? '');
            if ($key !== '') {
                $keys[] = $key;
            }
        }
    } catch (mysqli_sql_exception $e) {
        mysqli_stmt_close($stmt);
        return $failed('result');
    }
    mysqli_stmt_close($stmt);
    return ['ok' => true, 'failure' => '', 'keys' => professor_admin_sanitize_keys($keys)];
}

/**
 * Successful reads stay a list, including an empty list when the account has no rows.
 * A failed prepare, execute, or result read is null and must not be saved as an empty set.
 *
 * @param list<string> $keys
 * @return list<string>|null
 */
function professor_admin_keys_from_permission_read(bool $readOk, array $keys): ?array
{
    if (!$readOk) {
        return null;
    }

    return professor_admin_sanitize_keys($keys);
}

/**
 * @return list<string>|null
 */
function professor_admin_fetch_keys(mysqli $conn, int $userId): ?array
{
    $read = professor_admin_read_permission_keys($conn, $userId);
    $keys = is_array($read['keys'] ?? null) ? $read['keys'] : [];

    return professor_admin_keys_from_permission_read(!empty($read['ok']), $keys);
}

function professor_admin_can(mysqli $conn, int $userId, string $key): bool
{
    return professor_admin_state_allows(professor_admin_load_state($conn, $userId), $key);
}

/**
 * Legacy-full is not proven by a missing account row.
 * The users lookup must succeed and the role must be exactly professor_admin.
 */
function professor_admin_legacy_identity_verified(bool $lookupOk, ?string $role): bool
{
    return $lookupOk && $role === 'professor_admin';
}

/**
 * Parameterized users read used only for a legacy-full login decision.
 * ok false means the lookup failed. A successful read with role null means no row.
 *
 * @return array{ok:bool,role:?string}
 */
function professor_admin_read_legacy_user_role(mysqli $conn, int $userId): array
{
    if ($userId <= 0) {
        return ['ok' => false, 'role' => null];
    }
    $stmt = false;
    try {
        $stmt = mysqli_prepare($conn, 'SELECT role FROM users WHERE user_id = ? LIMIT 1');
    } catch (Throwable $e) {
        $stmt = false;
    }
    if (!$stmt) {
        return ['ok' => false, 'role' => null];
    }
    try {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        $executed = mysqli_stmt_execute($stmt);
    } catch (Throwable $e) {
        mysqli_stmt_close($stmt);

        return ['ok' => false, 'role' => null];
    }
    if (!$executed) {
        mysqli_stmt_close($stmt);

        return ['ok' => false, 'role' => null];
    }
    $res = mysqli_stmt_get_result($stmt);
    if (!$res) {
        mysqli_stmt_close($stmt);

        return ['ok' => false, 'role' => null];
    }
    $fetched = mysqli_fetch_assoc($res);
    mysqli_free_result($res);
    mysqli_stmt_close($stmt);
    if ($fetched === false) {
        return ['ok' => false, 'role' => null];
    }
    if (!is_array($fetched)) {
        return ['ok' => true, 'role' => null];
    }

    return ['ok' => true, 'role' => (string) ($fetched['role'] ?? '')];
}

/**
 * Enabled full and enabled delegated accounts stay allowed.
 * Enabled legacy-full is allowed only after a verified professor_admin users row.
 *
 * @param array{mode?:string,enabled?:bool,resolved?:bool} $state
 */
function professor_admin_login_allowed_decision(
    int $userId,
    array $state,
    bool $identityLookupOk = false,
    ?string $identityRole = null
): bool {
    if ($userId <= 0 || ($state['enabled'] ?? false) !== true) {
        return false;
    }
    if ((string) ($state['mode'] ?? '') !== 'legacy_full') {
        return true;
    }

    return professor_admin_legacy_identity_verified($identityLookupOk, $identityRole);
}

function professor_admin_login_allowed(mysqli $conn, int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $state = professor_admin_load_state($conn, $userId);
    $identityLookupOk = false;
    $identityRole = null;
    if (($state['enabled'] ?? false) === true && (string) ($state['mode'] ?? '') === 'legacy_full') {
        $identity = professor_admin_read_legacy_user_role($conn, $userId);
        $identityLookupOk = $identity['ok'] === true;
        $identityRole = $identity['role'];
    }

    return professor_admin_login_allowed_decision($userId, $state, $identityLookupOk, $identityRole);
}

function professor_admin_assert_enabled(): void
{
    global $conn;
    if (!($conn instanceof mysqli)) {
        return;
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid > 0 && professor_admin_login_allowed($conn, $uid)) {
        return;
    }
    unset(
        $_SESSION['user_id'],
        $_SESSION['full_name'],
        $_SESSION['email'],
        $_SESSION['role'],
        $_SESSION['created'],
        $_SESSION['last_activity'],
        $_SESSION['auth_via'],
        $_SESSION['auth_identity'],
        $_SESSION['auth_matched_stores']
    );
    $_SESSION['error'] = 'This Professor Admin account is disabled.';
    $_SESSION['error_type'] = 'account_disabled';
    if (!function_exists('ereview_redirect')) {
        require_once dirname(__DIR__, 2) . '/includes/url_helpers.php';
    }
    ereview_redirect('login');
    exit;
}

function professor_admin_landing_href(mysqli $conn, int $userId): ?string
{
    $map = [
        'dashboard.view' => 'professor_admin_dashboard',
        'examinations.view' => 'professor_examinations',
        'monitoring.view' => 'professor_examination_monitor',
        'students.view' => 'professor_college_students',
        'sections.view' => 'professor_college_sections',
        'uploads.view' => 'professor_upload_tasks',
        'results.view' => 'professor_examination_monitor',
        'professor_admins.view' => 'professor_admin_accounts',
        'professor_admins.create' => 'professor_admin_accounts',
        'professor_admins.manage' => 'professor_admin_accounts',
    ];
    foreach ($map as $key => $href) {
        if (professor_admin_can($conn, $userId, $key)) {
            return $href;
        }
    }
    return null;
}

function professor_admin_deny(mysqli $conn, string $mode, string $message): void
{
    if ($mode === 'json') {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $message]);
        exit;
    }
    $_SESSION['error'] = $message;
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $href = professor_admin_landing_href($conn, $uid);
    $current = function_exists('ereview_page_basename') ? ereview_page_basename() : '';
    if (!function_exists('ereview_redirect')) {
        require_once dirname(__DIR__, 2) . '/includes/url_helpers.php';
    }
    if ($href === null || $href === '' || $href === $current) {
        ereview_redirect('staff_profile');
        exit;
    }
    ereview_redirect($href);
    exit;
}

function professor_admin_require(mysqli $conn, string $key, string $mode = 'redirect'): void
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if (professor_admin_can($conn, $uid, $key)) {
        return;
    }
    professor_admin_deny($conn, $mode, 'You do not have permission to do that.');
}

/**
 * Keys required before a legacy examination save writes anything.
 * Question replacement always requires edit. A new row also requires create.
 * Publishing or unpublishing also requires publish. These are not alternatives.
 *
 * @return list<string>
 */
function professor_admin_legacy_exam_post_keys(bool $isNew, bool $requestPublished, bool $currentlyPublished): array
{
    $keys = ['examinations.edit'];
    if ($isNew) {
        $keys[] = 'examinations.create';
    }
    if ($requestPublished !== $currentlyPublished) {
        $keys[] = 'examinations.publish';
    }
    return $keys;
}

/**
 * @return list<string>
 */
function professor_admin_grantable_keys(mysqli $conn, int $actorId): array
{
    $state = professor_admin_load_state($conn, $actorId);
    if (!$state['enabled']) {
        return [];
    }
    if ($state['mode'] === 'full' || $state['mode'] === 'legacy_full') {
        return professor_admin_all_keys();
    }
    return array_values(array_intersect(professor_admin_all_keys(), $state['keys']));
}

function professor_admin_actor_is_full(mysqli $conn, int $actorId): bool
{
    $state = professor_admin_load_state($conn, $actorId);
    return $state['enabled'] && ($state['mode'] === 'full' || $state['mode'] === 'legacy_full');
}

/**
 * The College-wide student uploads switch is not a task-level uploads.manage action.
 */
function professor_admin_global_uploads_switch_allowed(string $mode, bool $enabled, bool $resolved): bool
{
    return $resolved && $enabled && ($mode === 'full' || $mode === 'legacy_full');
}

function professor_admin_may_change_global_uploads(mysqli $conn, int $actorId): bool
{
    if ($actorId <= 0) {
        return false;
    }
    $state = professor_admin_load_state($conn, $actorId);

    return professor_admin_global_uploads_switch_allowed(
        (string) ($state['mode'] ?? ''),
        !empty($state['enabled']),
        ($state['resolved'] ?? false) === true
    );
}

/**
 * @return array<string,list<string>>
 */
function professor_admin_nav_keys(): array
{
    return [
        'professor_admin_dashboard' => ['dashboard.view'],
        'professor_college_students' => ['students.view', 'students.manage'],
        'professor_college_sections' => ['sections.view', 'sections.manage'],
        'professor_college_schools' => ['students.manage'],
        'professor_examinations' => ['examinations.view', 'examinations.create', 'examinations.edit', 'examinations.delete', 'examinations.publish'],
        'professor_examination_monitor' => ['monitoring.view'],
        'professor_upload_tasks' => ['uploads.view', 'uploads.manage'],
        'professor_admin_accounts' => ['professor_admins.view', 'professor_admins.create', 'professor_admins.manage'],
    ];
}

/**
 * @param list<array<string,mixed>> $groups
 * @return list<array<string,mixed>>
 */
function professor_admin_filter_nav(mysqli $conn, array $groups): array
{
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $map = professor_admin_nav_keys();
    $out = [];
    foreach ($groups as $group) {
        $items = [];
        $rawItems = $group['items'] ?? [];
        if (!is_array($rawItems)) {
            continue;
        }
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $href = (string) ($item['href'] ?? '');
            $keys = $map[$href] ?? [];
            $ok = false;
            foreach ($keys as $key) {
                if (professor_admin_can($conn, $uid, $key)) {
                    $ok = true;
                    break;
                }
            }
            if ($ok && $href === 'professor_examinations'
                && !professor_admin_can($conn, $uid, 'examinations.view')
                && professor_admin_can($conn, $uid, 'examinations.create')
            ) {
                $item['href'] = 'professor_examination_edit';
            }
            if ($ok) {
                $items[] = $item;
            }
        }
        if ($items !== []) {
            $group['items'] = $items;
            $out[] = $group;
        }
    }
    return $out;
}

/**
 * @param array<string,mixed> $meta
 */
function professor_admin_audit(mysqli $conn, string $action, array $meta, int $targetUserId): void
{
    $acl = dirname(__DIR__, 2) . '/includes/admin_acl.php';
    if (!is_file($acl)) {
        return;
    }
    require_once $acl;
    if (!function_exists('users_activity_log')) {
        return;
    }
    users_activity_log($conn, $action, $meta, null, null, 'professor_admin', $targetUserId);
}

/**
 * @param list<string> $keys
 */
function professor_admin_replace_permission_rows(mysqli $conn, int $userId, array $keys, int $grantedBy): bool
{
    $keys = professor_admin_sanitize_keys($keys);
    $del = mysqli_prepare($conn, 'DELETE FROM professor_admin_permissions WHERE user_id = ?');
    if (!$del) {
        return false;
    }
    mysqli_stmt_bind_param($del, 'i', $userId);
    $ok = mysqli_stmt_execute($del);
    mysqli_stmt_close($del);
    if (!$ok) {
        return false;
    }
    if ($keys === []) {
        return true;
    }
    $ins = mysqli_prepare(
        $conn,
        'INSERT INTO professor_admin_permissions (user_id, permission_key, granted_by) VALUES (?, ?, ?)'
    );
    if (!$ins) {
        return false;
    }
    foreach ($keys as $key) {
        mysqli_stmt_bind_param($ins, 'isi', $userId, $key, $grantedBy);
        if (!mysqli_stmt_execute($ins)) {
            mysqli_stmt_close($ins);
            return false;
        }
    }
    mysqli_stmt_close($ins);
    return true;
}

function professor_admin_users_have_email_verified(mysqli $conn): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }
    $q = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'email_verified'");
    $has = $q && (bool) mysqli_fetch_assoc($q);
    if ($q) {
        mysqli_free_result($q);
    }
    return $has;
}

/**
 * Requested permission keys are ignored. The account receives
 * professor_admin_standard_teacher_keys(). Examination grant rows are not created.
 *
 * @param list<string> $requestedKeys
 * @param list<string> $examKeys
 * @return array{ok:bool,error:string,user_id:int}
 */
function professor_admin_create_delegated(
    mysqli $conn,
    int $actorId,
    string $fullName,
    string $email,
    string $password,
    array $requestedKeys,
    bool $passwordAlreadyHashed = false,
    array $sectionIds = [],
    array $studentIds = [],
    array $sectionGrants = [],
    array $examKeys = []
): array {
    $examKeys = [];
    $fail = static function (string $error): array {
        return ['ok' => false, 'error' => $error, 'user_id' => 0];
    };
    if (!professor_admin_tables_ready($conn)) {
        return $fail('Professor Admin permissions are not installed yet.');
    }
    if (!professor_admin_can($conn, $actorId, 'professor_admins.create')) {
        return $fail('You cannot create Professor Admin accounts.');
    }
    $fullName = trim($fullName);
    $email = strtolower(trim($email));
    if ($fullName === '' || $email === '' || $password === '') {
        return $fail('Name, email, and password are required.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $fail('Enter a valid email address.');
    }
    if ($passwordAlreadyHashed) {
        $hashInfo = password_get_info($password);
        if ((int) ($hashInfo['algo'] ?? 0) === 0) {
            return $fail('Could not create the account.');
        }
        $hash = $password;
    } else {
        if (strlen($password) < 8) {
            return $fail('Password must be at least 8 characters.');
        }
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($hash) || $hash === '') {
            return $fail('Could not create the account.');
        }
    }
    $requestedKeys = professor_admin_standard_teacher_keys();
    $keys = professor_admin_without_exam_management_keys($requestedKeys);
    $grantError = professor_admin_submitted_keys_allowed(
        $keys,
        professor_admin_grantable_keys($conn, $actorId),
        professor_admin_actor_is_full($conn, $actorId)
    );
    if ($grantError !== null) {
        return $fail($grantError);
    }
    $sectionIds = professor_admin_normalize_id_list($sectionIds);
    $studentIds = professor_admin_normalize_id_list($studentIds);
    $scopeError = professor_admin_validate_scope_submission($conn, $actorId, $sectionIds, $studentIds, $sectionGrants);
    if ($scopeError !== null) {
        return $fail($scopeError);
    }
    if (professor_admin_student_scope_restricted($conn, $actorId)) {
        $actorScope = professor_admin_fetch_scope_ids($conn, $actorId);
        if ($actorScope === null) {
            return $fail('Student visibility could not be loaded.');
        }
    }

    $chk = mysqli_prepare($conn, 'SELECT user_id FROM users WHERE email = ? LIMIT 1');
    if (!$chk) {
        return $fail('Could not create the account.');
    }
    mysqli_stmt_bind_param($chk, 's', $email);
    mysqli_stmt_execute($chk);
    $exists = mysqli_stmt_get_result($chk);
    $dup = $exists ? mysqli_fetch_assoc($exists) : null;
    mysqli_stmt_close($chk);
    if ($dup) {
        return $fail('That email is already registered.');
    }

    mysqli_begin_transaction($conn);
    $hasEv = professor_admin_users_have_email_verified($conn);
    if ($hasEv) {
        $ins = mysqli_prepare(
            $conn,
            "INSERT INTO users (full_name, review_type, school, email, password, role, status, email_verified)
             VALUES (?, 'reviewee', 'Professor', ?, ?, 'professor_admin', 'approved', 1)"
        );
    } else {
        $ins = mysqli_prepare(
            $conn,
            "INSERT INTO users (full_name, review_type, school, email, password, role, status)
             VALUES (?, 'reviewee', 'Professor', ?, ?, 'professor_admin', 'approved')"
        );
    }
    if (!$ins) {
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }
    mysqli_stmt_bind_param($ins, 'sss', $fullName, $email, $hash);
    if (!mysqli_stmt_execute($ins)) {
        mysqli_stmt_close($ins);
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }
    $newId = (int) mysqli_insert_id($conn);
    mysqli_stmt_close($ins);
    if ($newId <= 0) {
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }

    $acc = mysqli_prepare(
        $conn,
        "INSERT INTO professor_admin_accounts (user_id, access_mode, is_enabled, created_by)
         VALUES (?, 'delegated', 1, ?)"
    );
    if (!$acc) {
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }
    mysqli_stmt_bind_param($acc, 'ii', $newId, $actorId);
    if (!mysqli_stmt_execute($acc)) {
        mysqli_stmt_close($acc);
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }
    mysqli_stmt_close($acc);

    if (!professor_admin_replace_permission_rows($conn, $newId, $keys, $actorId)) {
        mysqli_rollback($conn);
        return $fail('Could not save permissions for the new account.');
    }
    if (!professor_admin_replace_scope_rows($conn, $newId, $sectionIds, $studentIds, $actorId, $sectionGrants)) {
        mysqli_rollback($conn);
        return $fail('Could not save the student visibility assignments.');
    }
    if (!mysqli_commit($conn)) {
        mysqli_rollback($conn);
        return $fail('Could not create the account.');
    }

    professor_admin_state_cache_clear();
    professor_admin_audit($conn, 'professor_admin_created', [
        'email' => $email,
        'keys' => $keys,
    ], $newId);

    return ['ok' => true, 'error' => '', 'user_id' => $newId];
}

/**
 * Submitted permission keys are ignored. The saved set is
 * professor_admin_standard_teacher_keys(). Examination grant rows are not changed.
 *
 * @param list<string> $submittedKeys
 * @param list<string>|null $examKeys
 * @return array{ok:bool,error:string}
 */
function professor_admin_save_delegated_permissions(
    mysqli $conn,
    int $actorId,
    int $targetId,
    array $submittedKeys,
    ?array $sectionIds = null,
    ?array $studentIds = null,
    ?array $sectionGrants = null,
    ?array $examKeys = null
): array {
    $examKeys = null;
    $fail = static function (string $error): array {
        return ['ok' => false, 'error' => $error];
    };
    if (!professor_admin_tables_ready($conn)) {
        return $fail('Professor Admin permissions are not installed yet.');
    }
    $actorMay = professor_admin_can($conn, $actorId, 'professor_admins.manage');
    $target = professor_admin_load_account_row($conn, $targetId);
    $block = professor_admin_target_manage_block(
        $target['mode'],
        $target['row'],
        $targetId,
        $actorId,
        $actorMay
    );
    if ($block !== null) {
        return $fail($block);
    }
    if ((string) ($target['role'] ?? '') !== 'professor_admin') {
        return $fail('That account is not a Professor Admin.');
    }
    if (!empty($target['deleted'])) {
        return $fail('That Professor Admin account was deleted.');
    }

    $actorFull = professor_admin_actor_is_full($conn, $actorId);
    $grantable = professor_admin_grantable_keys($conn, $actorId);
    $existing = professor_admin_fetch_keys($conn, $targetId);
    if ($existing === null) {
        return $fail('Permissions could not be loaded. Nothing was changed.');
    }
    $submittedKeys = professor_admin_standard_teacher_keys();
    $grantError = professor_admin_submitted_keys_allowed($submittedKeys, $grantable, $actorFull, []);
    if ($grantError !== null) {
        return $fail($grantError);
    }
    $resolved = professor_admin_without_exam_management_keys($submittedKeys);
    $replaceScope = $sectionIds !== null || $studentIds !== null;
    if ($replaceScope) {
        $sectionIds = professor_admin_normalize_id_list($sectionIds ?? []);
        $studentIds = professor_admin_normalize_id_list($studentIds ?? []);
        $existingScope = professor_admin_fetch_scope_ids($conn, $targetId);
        if ($existingScope === null) {
            return $fail('Student visibility could not be loaded.');
        }
        if (professor_admin_student_scope_restricted($conn, $actorId)) {
            $actorScope = professor_admin_fetch_scope_ids($conn, $actorId);
            if ($actorScope === null) {
                return $fail('Student visibility could not be loaded.');
            }
        }
        $scopeError = professor_admin_validate_scope_submission(
            $conn,
            $actorId,
            $sectionIds,
            $studentIds,
            $sectionGrants ?? [],
            $existingScope['student_ids'],
            $existingScope['section_grants']
        );
        if ($scopeError !== null) {
            return $fail($scopeError);
        }
    }

    mysqli_begin_transaction($conn);
    if (!professor_admin_replace_permission_rows($conn, $targetId, $resolved, $actorId)) {
        mysqli_rollback($conn);
        return $fail('Could not update permissions.');
    }
    if ($replaceScope && !professor_admin_replace_scope_rows($conn, $targetId, $sectionIds ?? [], $studentIds ?? [], $actorId, $sectionGrants ?? [])) {
        mysqli_rollback($conn);
        return $fail('Could not update student visibility.');
    }
    if (!mysqli_commit($conn)) {
        mysqli_rollback($conn);
        return $fail('Could not update permissions.');
    }
    professor_admin_state_cache_clear();
    professor_admin_audit($conn, 'professor_permissions_updated', [
        'keys' => $resolved,
    ], $targetId);
    return ['ok' => true, 'error' => ''];
}

/**
 * @return array{ok:bool,error:string}
 */
function professor_admin_set_enabled(mysqli $conn, int $actorId, int $targetId, bool $enabled): array
{
    $fail = static function (string $error): array {
        return ['ok' => false, 'error' => $error];
    };
    if (!professor_admin_tables_ready($conn)) {
        return $fail('Professor Admin permissions are not installed yet.');
    }
    $target = professor_admin_load_account_row($conn, $targetId);
    $block = professor_admin_target_manage_block(
        $target['mode'],
        $target['row'],
        $targetId,
        $actorId,
        professor_admin_can($conn, $actorId, 'professor_admins.manage')
    );
    if ($block !== null) {
        return $fail($block);
    }
    if ((string) ($target['role'] ?? '') !== 'professor_admin') {
        return $fail('That account is not a Professor Admin.');
    }
    $flag = $enabled ? 1 : 0;
    $stmt = mysqli_prepare(
        $conn,
        'UPDATE professor_admin_accounts SET is_enabled = ? WHERE user_id = ? AND access_mode = \'delegated\' LIMIT 1'
    );
    if (!$stmt) {
        return $fail('Could not update the account.');
    }
    mysqli_stmt_bind_param($stmt, 'ii', $flag, $targetId);
    $ok = mysqli_stmt_execute($stmt);
    $changed = $ok ? mysqli_stmt_affected_rows($stmt) : -1;
    mysqli_stmt_close($stmt);
    if (!$ok || $changed < 0) {
        return $fail('Could not update the account.');
    }
    professor_admin_state_cache_clear();
    professor_admin_audit(
        $conn,
        $enabled ? 'professor_admin_enabled' : 'professor_admin_revoked',
        ['is_enabled' => $flag],
        $targetId
    );
    return ['ok' => true, 'error' => ''];
}

function professor_admin_delete_target_block(
    ?string $mode,
    bool $hasRow,
    bool $deleted,
    int $targetId,
    int $actorId,
    bool $actorMayManage
): ?string {
    $block = professor_admin_target_manage_block($mode, $hasRow, $targetId, $actorId, $actorMayManage);
    if ($block !== null) {
        return $block;
    }
    if ($deleted) {
        return 'That Professor Admin account was already deleted.';
    }

    return null;
}

/**
 * @param array<string,mixed>|null $pending
 */
function professor_admin_delete_confirmation_error(?array $pending, int $actorId, int $targetId, int $now): ?string
{
    if ($pending === null || $actorId <= 0 || $targetId <= 0) {
        return 'Confirm this deletion before it can be completed.';
    }
    if ((int) ($pending['expires_at'] ?? 0) < $now) {
        return 'The deletion confirmation expired. Start again.';
    }
    if ((int) ($pending['actor_id'] ?? 0) !== $actorId || (int) ($pending['user_id'] ?? 0) !== $targetId) {
        return 'Confirm this deletion before it can be completed.';
    }
    if (trim((string) ($pending['full_name'] ?? '')) === '' || trim((string) ($pending['email'] ?? '')) === '') {
        return 'Confirm this deletion before it can be completed.';
    }

    return null;
}

/**
 * Rows owned by the delegated account. Historical created_by and granted_by
 * values on other rows are not in this list.
 *
 * @return list<string>
 */
function professor_admin_delete_owned_tables(): array
{
    return [
        'professor_admin_permissions',
        'professor_admin_section_assignments',
        'professor_admin_student_assignments',
        'professor_admin_examination_assignments',
        'remember_tokens',
        'magic_link_tokens',
        'password_reset_tokens',
        'college_password_reset_tokens',
        'college_auth_credentials',
    ];
}

/**
 * A failed probe or a null selected database is an error.
 * No row means the table is absent. Only a base table is present.
 */
function professor_admin_delete_table_presence_result(bool $probeOk, ?string $databaseName, ?string $tableType): string
{
    if (!$probeOk || $databaseName === null || trim($databaseName) === '') {
        return 'error';
    }
    if ($tableType === null) {
        return 'absent';
    }
    if (strtoupper(trim($tableType)) !== 'BASE TABLE') {
        return 'error';
    }

    return 'present';
}

/**
 * Skip only a confirmed absence, or errno 1146 after a present table disappears.
 * Every other failure rolls back.
 *
 * @return 'skip'|'deleted'|'rollback'
 */
function professor_admin_delete_owned_row_decision(string $presence, bool $deleteExecuted, int $deleteErrno): string
{
    if ($presence === 'absent') {
        return 'skip';
    }
    if ($presence !== 'present') {
        return 'rollback';
    }
    if ($deleteExecuted) {
        return 'deleted';
    }

    return $deleteErrno === 1146 ? 'skip' : 'rollback';
}

function professor_admin_delete_owned_rows(mysqli $conn, string $table, int $userId): bool
{
    $allowed = array_fill_keys(professor_admin_delete_owned_tables(), true);
    if ($userId <= 0 || !isset($allowed[$table])) {
        return false;
    }

    $probeOk = false;
    $databaseName = null;
    $tableType = null;
    $probe = false;
    try {
        $schema = mysqli_query($conn, 'SELECT DATABASE() AS schema_name');
        if ($schema instanceof mysqli_result) {
            $schemaRow = mysqli_fetch_assoc($schema);
            mysqli_free_result($schema);
            $probeOk = true;
            if (is_array($schemaRow) && array_key_exists('schema_name', $schemaRow) && $schemaRow['schema_name'] !== null) {
                $databaseName = (string) $schemaRow['schema_name'];
            }
        }
    } catch (Throwable $e) {
        $probeOk = false;
    }

    if ($probeOk && $databaseName !== null && trim($databaseName) !== '') {
        try {
            $probe = mysqli_prepare(
                $conn,
                'SELECT TABLE_TYPE AS table_type FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
            );
            if (!$probe) {
                $probeOk = false;
            } else {
                mysqli_stmt_bind_param($probe, 's', $table);
                $executed = mysqli_stmt_execute($probe);
                $found = $executed ? mysqli_stmt_get_result($probe) : false;
                if (!$executed || !$found instanceof mysqli_result) {
                    $probeOk = false;
                } else {
                    $row = mysqli_fetch_assoc($found);
                    mysqli_free_result($found);
                    if ($row === null) {
                        $tableType = null;
                    } elseif (!is_array($row) || !array_key_exists('table_type', $row) || $row['table_type'] === null) {
                        $probeOk = false;
                    } else {
                        $tableType = (string) $row['table_type'];
                    }
                }
            }
        } catch (Throwable $e) {
            $probeOk = false;
        }
        if ($probe instanceof mysqli_stmt) {
            mysqli_stmt_close($probe);
        }
    }

    $presence = professor_admin_delete_table_presence_result($probeOk, $databaseName, $tableType);
    if ($presence !== 'present') {
        return professor_admin_delete_owned_row_decision($presence, false, 0) === 'skip';
    }

    $deleteExecuted = false;
    $deleteErrno = 0;
    $delete = false;
    try {
        $delete = mysqli_prepare($conn, 'DELETE FROM `' . $table . '` WHERE `user_id` = ?');
    } catch (Throwable $e) {
        $deleteErrno = (int) $e->getCode();
        $delete = false;
    }
    if (!$delete && $deleteErrno === 0) {
        $deleteErrno = (int) mysqli_errno($conn);
    }
    if ($delete instanceof mysqli_stmt) {
        try {
            mysqli_stmt_bind_param($delete, 'i', $userId);
            $deleteExecuted = mysqli_stmt_execute($delete) === true;
            if (!$deleteExecuted) {
                $deleteErrno = (int) mysqli_stmt_errno($delete);
                if ($deleteErrno === 0) {
                    $deleteErrno = (int) mysqli_errno($conn);
                }
            }
        } catch (Throwable $e) {
            $deleteExecuted = false;
            $deleteErrno = (int) $e->getCode();
            if ($deleteErrno === 0) {
                $deleteErrno = (int) mysqli_errno($conn);
            }
        }
        mysqli_stmt_close($delete);
    }

    $decision = professor_admin_delete_owned_row_decision('present', $deleteExecuted, $deleteErrno);

    return $decision === 'skip' || $decision === 'deleted';
}

/**
 * Tombstone one delegated account and remove only that account's grants and
 * login tokens. The users row, the account row, and historical records stay.
 *
 * @return array{ok:bool,error:string}
 */
function professor_admin_delete_delegated(mysqli $conn, int $actorId, int $targetId): array
{
    $fail = static function (string $error): array {
        return ['ok' => false, 'error' => $error];
    };
    if (!professor_admin_tables_ready($conn)) {
        return $fail('Professor Admin permissions are not installed yet.');
    }
    if ($actorId <= 0 || $targetId <= 0) {
        return $fail('That account cannot be deleted.');
    }
    if (professor_admin_deleted_column_ready($conn) !== true) {
        return $fail('Professor Admin deletion is not installed yet.');
    }

    $began = false;
    try {
        $began = mysqli_begin_transaction($conn);
    } catch (Throwable $e) {
        $began = false;
    }
    if ($began !== true) {
        return $fail('Could not delete the account.');
    }

    $rollback = static function (string $error) use ($conn, $fail): array {
        try {
            mysqli_rollback($conn);
        } catch (Throwable $e) {
        }

        return $fail($error);
    };

    try {
        $stmt = mysqli_prepare(
            $conn,
            'SELECT u.role, a.access_mode, a.deleted_at
             FROM users u
             INNER JOIN professor_admin_accounts a ON a.user_id = u.user_id
             WHERE u.user_id = ?
             LIMIT 1
             FOR UPDATE'
        );
        if (!$stmt) {
            return $rollback('Could not delete the account.');
        }
        mysqli_stmt_bind_param($stmt, 'i', $targetId);
        $executed = mysqli_stmt_execute($stmt);
        $res = $executed ? mysqli_stmt_get_result($stmt) : false;
        $locked = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$executed) {
            return $rollback('Could not delete the account.');
        }

        $hasRow = is_array($locked);
        $mode = $hasRow ? (string) ($locked['access_mode'] ?? '') : null;
        $role = $hasRow ? (string) ($locked['role'] ?? '') : '';
        $block = professor_admin_delete_target_block(
            $mode,
            $hasRow,
            $hasRow && professor_admin_row_is_tombstoned($locked),
            $targetId,
            $actorId,
            professor_admin_can($conn, $actorId, 'professor_admins.manage')
        );
        if ($block !== null) {
            return $rollback($block);
        }
        if ($role !== 'professor_admin') {
            return $rollback('That account is not a Professor Admin.');
        }

        $update = mysqli_prepare(
            $conn,
            'UPDATE professor_admin_accounts
             SET is_enabled = 0, deleted_at = CURRENT_TIMESTAMP
             WHERE user_id = ? AND access_mode = \'delegated\' AND deleted_at IS NULL
             LIMIT 1'
        );
        if (!$update) {
            return $rollback('Could not delete the account.');
        }
        mysqli_stmt_bind_param($update, 'i', $targetId);
        $updated = mysqli_stmt_execute($update);
        $changed = $updated ? mysqli_stmt_affected_rows($update) : -1;
        mysqli_stmt_close($update);
        if (!$updated || $changed !== 1) {
            return $rollback('Could not delete the account.');
        }

        foreach (professor_admin_delete_owned_tables() as $table) {
            if (!professor_admin_delete_owned_rows($conn, $table, $targetId)) {
                return $rollback('Could not delete the account.');
            }
        }
        if (!mysqli_commit($conn)) {
            return $rollback('Could not delete the account.');
        }
    } catch (Throwable $e) {
        return $rollback('Could not delete the account.');
    }

    professor_admin_state_cache_clear();
    try {
        professor_admin_audit($conn, 'professor_admin_deleted', [
            'deleted' => true,
        ], $targetId);
    } catch (Throwable $e) {
    }

    return ['ok' => true, 'error' => ''];
}

/**
 * @return array{row:bool,mode:?string,enabled:bool,deleted:bool,role:string,full_name:string,email:string}
 */
function professor_admin_load_account_row(mysqli $conn, int $userId): array
{
    $empty = [
        'row' => false,
        'mode' => null,
        'enabled' => false,
        'deleted' => false,
        'role' => '',
        'full_name' => '',
        'email' => '',
    ];
    if ($userId <= 0 || !professor_admin_tables_ready($conn)) {
        return $empty;
    }
    $deletedColumn = professor_admin_deleted_column_ready($conn);
    if ($deletedColumn === null) {
        return $empty;
    }
    $accountSql = $deletedColumn
        ? 'SELECT u.full_name, u.email, u.role, a.access_mode, a.is_enabled, a.deleted_at
           FROM users u
           LEFT JOIN professor_admin_accounts a ON a.user_id = u.user_id
           WHERE u.user_id = ? LIMIT 1'
        : 'SELECT u.full_name, u.email, u.role, a.access_mode, a.is_enabled
           FROM users u
           LEFT JOIN professor_admin_accounts a ON a.user_id = u.user_id
           WHERE u.user_id = ? LIMIT 1';
    $stmt = mysqli_prepare($conn, $accountSql);
    if (!$stmt) {
        return $empty;
    }
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);
    if (!$row) {
        return $empty;
    }
    $has = array_key_exists('access_mode', $row) && $row['access_mode'] !== null && (string) $row['access_mode'] !== '';
    return [
        'row' => $has,
        'mode' => $has ? (string) $row['access_mode'] : null,
        'enabled' => $has && (int) ($row['is_enabled'] ?? 0) === 1,
        'deleted' => $has && professor_admin_row_is_tombstoned($row),
        'role' => (string) ($row['role'] ?? ''),
        'full_name' => (string) ($row['full_name'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
    ];
}

/**
 * @return list<array{user_id:int,full_name:string,email:string,access_mode:string,is_enabled:bool,legacy:bool,keys:list<string>}>
 */
function professor_admin_list_accounts(mysqli $conn, ?string &$listError = null): array
{
    $listError = null;
    $ready = professor_admin_tables_ready($conn);
    $deletedColumn = false;
    if ($ready) {
        $deletedColumn = professor_admin_deleted_column_ready($conn);
        if ($deletedColumn === null) {
            $listError = 'Professor Admin accounts could not be loaded.';
            return [];
        }
    }
    if ($ready && $deletedColumn) {
        $sql = "SELECT u.user_id, u.full_name, u.email,
                       a.access_mode, a.is_enabled
                FROM users u
                LEFT JOIN professor_admin_accounts a ON a.user_id = u.user_id
                WHERE u.role = 'professor_admin'
                  AND a.deleted_at IS NULL
                ORDER BY CASE WHEN a.access_mode = 'delegated' THEN 1 ELSE 0 END ASC,
                         u.full_name ASC, u.user_id ASC";
    } elseif ($ready) {
        $sql = "SELECT u.user_id, u.full_name, u.email,
                       a.access_mode, a.is_enabled
                FROM users u
                LEFT JOIN professor_admin_accounts a ON a.user_id = u.user_id
                WHERE u.role = 'professor_admin'
                ORDER BY CASE WHEN a.access_mode = 'delegated' THEN 1 ELSE 0 END ASC,
                         u.full_name ASC, u.user_id ASC";
    } else {
        $sql = "SELECT user_id, full_name, email, NULL AS access_mode, 1 AS is_enabled
                FROM users
                WHERE role = 'professor_admin'
                ORDER BY full_name ASC, user_id ASC";
    }
    $q = false;
    try {
        $q = mysqli_query($conn, $sql);
    } catch (Throwable $e) {
        $q = false;
    }
    if (!$q) {
        $listError = 'Professor Admin accounts could not be loaded.';
        return [];
    }
    $rows = [];
    $ids = [];
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $id = (int) ($row['user_id'] ?? 0);
            $modeRaw = $row['access_mode'] ?? null;
            $legacy = $modeRaw === null || $modeRaw === '';
            $mode = $legacy ? 'full' : (string) $modeRaw;
            if ($mode !== 'full' && $mode !== 'delegated') {
                $mode = 'full';
            }
            $rows[] = [
                'user_id' => $id,
                'full_name' => (string) ($row['full_name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'access_mode' => $mode,
                'is_enabled' => $legacy ? true : ((int) ($row['is_enabled'] ?? 0) === 1),
                'legacy' => $legacy,
                'keys' => [],
            ];
            if ($mode === 'delegated') {
                $ids[] = $id;
            }
        }
        mysqli_free_result($q);
    }
    if ($ids !== [] && $ready) {
        $idSql = implode(',', array_map('intval', $ids));
        $pq = @mysqli_query(
            $conn,
            "SELECT user_id, permission_key FROM professor_admin_permissions WHERE user_id IN ($idSql) ORDER BY permission_key ASC"
        );
        $byUser = [];
        if ($pq) {
            while ($prow = mysqli_fetch_assoc($pq)) {
                $pid = (int) ($prow['user_id'] ?? 0);
                $key = (string) ($prow['permission_key'] ?? '');
                if ($pid > 0 && $key !== '') {
                    $byUser[$pid][] = $key;
                }
            }
            mysqli_free_result($pq);
        }
        foreach ($rows as $i => $row) {
            if ($row['access_mode'] === 'delegated') {
                $rows[$i]['keys'] = professor_admin_sanitize_keys($byUser[$row['user_id']] ?? []);
            }
        }
    }
    return $rows;
}

/**
 * @param list<int|string> $ids
 * @return list<int>
 */
function professor_admin_normalize_id_list(array $ids): array
{
    $out = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $out[$id] = $id;
        }
    }
    return array_values($out);
}

/**
 * Pure visibility rule. A delegated student is visible only when the current
 * college_school_id equals the stored assignment school and that school exists.
 * Section name alone is not enough. Full access does not consult the school.
 *
 * @param list<string> $sectionNames
 * @param list<int> $studentIds
 */
function professor_admin_student_scope_allows(
    bool $unrestricted,
    array $sectionNames,
    array $studentIds,
    int $studentId,
    string $studentSection,
    int $studentSchoolId = 0,
    int $grantSchoolId = 0,
    bool $directorySchoolExists = false
): bool {
    if ($unrestricted) {
        return $studentId > 0;
    }
    if ($studentId <= 0 || $studentSchoolId <= 0 || $grantSchoolId <= 0 || !$directorySchoolExists || $studentSchoolId !== $grantSchoolId) {
        return false;
    }
    foreach ($studentIds as $id) {
        if ((int) $id === $studentId) {
            return true;
        }
    }
    $section = trim($studentSection);
    if ($section === '') {
        return false;
    }
    foreach ($sectionNames as $name) {
        if (trim((string) $name) === $section) {
            return true;
        }
    }
    return false;
}

/**
 * Full-access managers may grant any existing directory school.
 * Delegated managers may grant only schools already on their own assignments.
 *
 * @param list<int> $actorSchoolIds
 * @param list<int> $submittedSchoolIds
 * @param list<int> $validDirectorySchoolIds
 */
function professor_admin_scope_school_grant_decision(
    bool $actorFull,
    array $actorSchoolIds,
    array $submittedSchoolIds,
    array $validDirectorySchoolIds
): ?string {
    $submitted = professor_admin_normalize_id_list($submittedSchoolIds);
    if ($submitted === []) {
        return null;
    }
    $valid = array_fill_keys(professor_admin_normalize_id_list($validDirectorySchoolIds), true);
    foreach ($submitted as $schoolId) {
        if (!isset($valid[$schoolId])) {
            return 'Choose a school from the directory. Missing or unknown schools cannot be assigned.';
        }
    }
    if ($actorFull) {
        return null;
    }
    $allowed = array_fill_keys(professor_admin_normalize_id_list($actorSchoolIds), true);
    foreach ($submitted as $schoolId) {
        if (!isset($allowed[$schoolId])) {
            return 'You can only assign schools already in your own scope.';
        }
    }
    return null;
}

/**
 * @param list<int> $rosterIds
 * @param list<int> $visibleIds
 * @return list<int>
 */
function professor_admin_filter_ids_to_scope(array $rosterIds, array $visibleIds, bool $unrestricted): array
{
    $roster = professor_admin_normalize_id_list($rosterIds);
    if ($unrestricted) {
        return $roster;
    }
    $visible = array_fill_keys(professor_admin_normalize_id_list($visibleIds), true);
    $out = [];
    foreach ($roster as $id) {
        if (isset($visible[$id])) {
            $out[] = $id;
        }
    }
    return $out;
}

/**
 * @param list<int> $actorSectionIds
 * @param list<int> $actorStudentIds
 * @param list<int> $submittedSectionIds
 * @param list<int> $submittedStudentIds
 */
function professor_admin_scope_grant_decision(
    bool $actorFull,
    array $actorSectionIds,
    array $actorStudentIds,
    array $submittedSectionIds,
    array $submittedStudentIds,
    array $existingStudentIds = []
): ?string {
    if ($actorFull) {
        return null;
    }
    $allowedSections = array_fill_keys(professor_admin_normalize_id_list($actorSectionIds), true);
    foreach (professor_admin_normalize_id_list($submittedSectionIds) as $sectionId) {
        if (!isset($allowedSections[$sectionId])) {
            return 'You can only assign sections already in your own scope.';
        }
    }
    $allowedStudents = array_fill_keys(professor_admin_normalize_id_list($actorStudentIds), true);
    $existingStudents = array_fill_keys(professor_admin_normalize_id_list($existingStudentIds), true);
    foreach (professor_admin_normalize_id_list($submittedStudentIds) as $studentId) {
        if (!isset($allowedStudents[$studentId]) && !isset($existingStudents[$studentId])) {
            return 'You can only assign students already in your own scope.';
        }
    }
    return null;
}

function professor_admin_scope_tables_ready(mysqli $conn, bool $refresh = false): bool
{
    static $ready = null;
    if ($refresh) {
        $ready = null;
    }
    if ($ready !== null) {
        return $ready;
    }
    $ready = false;
    $sections = null;
    $students = null;
    $sectionSchool = null;
    $studentSchool = null;
    try {
        $sections = mysqli_query($conn, "SHOW TABLES LIKE 'professor_admin_section_assignments'");
        $students = mysqli_query($conn, "SHOW TABLES LIKE 'professor_admin_student_assignments'");
        $sectionExists = $sections instanceof mysqli_result && (bool) mysqli_fetch_row($sections);
        $studentExists = $students instanceof mysqli_result && (bool) mysqli_fetch_row($students);
        if ($sectionExists && $studentExists) {
            $sectionSchool = mysqli_query($conn, "SHOW COLUMNS FROM `professor_admin_section_assignments` LIKE 'school_id'");
            $studentSchool = mysqli_query($conn, "SHOW COLUMNS FROM `professor_admin_student_assignments` LIKE 'school_id'");
            $ready = $sectionSchool instanceof mysqli_result && (bool) mysqli_fetch_row($sectionSchool)
                && $studentSchool instanceof mysqli_result && (bool) mysqli_fetch_row($studentSchool);
        }
    } catch (mysqli_sql_exception $e) {
        $ready = false;
    }
    foreach ([$sectionSchool, $studentSchool, $sections, $students] as $result) {
        if ($result instanceof mysqli_result) {
            mysqli_free_result($result);
        }
    }
    return $ready;
}

function professor_admin_student_scope_restricted(mysqli $conn, int $actorId): bool
{
    if ($actorId <= 0) {
        return false;
    }
    $state = professor_admin_load_state($conn, $actorId);
    return ($state['mode'] ?? '') === 'delegated';
}

function professor_admin_normalize_assignment_exam_type(string $examType): string
{
    $type = strtolower(trim($examType));
    if ($type === 'college_exam' || $type === 'regular') {
        return 'regular';
    }
    return $type === 'diagnostic' ? 'diagnostic' : '';
}

function professor_admin_exam_key(string $examType, int $sourceId): string
{
    $type = professor_admin_normalize_assignment_exam_type($examType);
    return $type !== '' && $sourceId > 0 ? $type . ':' . $sourceId : '';
}

/**
 * Older pure check kept for existing callers of this helper.
 * Live reads use professor_admin_exam_view_sql().
 * Live writes use professor_admin_exam_owner_sql_for_kind().
 */
function professor_admin_exam_visible(bool $unrestricted, bool $createdByActor, bool $assigned, bool $assignmentTableReady): bool
{
    if ($unrestricted) {
        return $createdByActor;
    }
    return $assignmentTableReady && $assigned;
}

/**
 * @param list<string> $allowedKeys
 * @param list<string> $submittedKeys
 */
function professor_admin_exam_grant_decision(array $allowedKeys, array $submittedKeys): ?string
{
    $allowed = array_fill_keys(professor_admin_parse_exam_keys($allowedKeys), true);
    foreach (professor_admin_parse_exam_keys($submittedKeys) as $key) {
        if (!isset($allowed[$key])) {
            return 'You can only assign examinations already available to your account.';
        }
    }
    return null;
}

/**
 * @param list<mixed> $raw
 * @return list<string>
 */
function professor_admin_parse_exam_keys(array $raw): array
{
    $out = [];
    foreach ($raw as $item) {
        if (is_array($item)) {
            $key = professor_admin_exam_key((string) ($item['exam_type'] ?? ''), (int) ($item['source_id'] ?? 0));
        } else {
            $parts = explode(':', (string) $item, 2);
            $key = count($parts) === 2 ? professor_admin_exam_key($parts[0], (int) $parts[1]) : '';
        }
        if ($key !== '') {
            $out[$key] = $key;
        }
    }
    return array_values($out);
}

function professor_admin_examination_tables_ready(mysqli $conn, bool $refresh = false): bool
{
    static $ready = null;
    if ($refresh) {
        $ready = null;
    }
    if ($ready !== null) {
        return $ready;
    }
    $ready = false;
    $tables = null;
    $typeColumn = null;
    $sourceColumn = null;
    try {
        $tables = mysqli_query($conn, "SHOW TABLES LIKE 'professor_admin_examination_assignments'");
        $exists = $tables instanceof mysqli_result && (bool) mysqli_fetch_row($tables);
        if ($exists) {
            $typeColumn = mysqli_query($conn, "SHOW COLUMNS FROM `professor_admin_examination_assignments` LIKE 'exam_type'");
            $sourceColumn = mysqli_query($conn, "SHOW COLUMNS FROM `professor_admin_examination_assignments` LIKE 'source_id'");
            $ready = $typeColumn instanceof mysqli_result && (bool) mysqli_fetch_row($typeColumn)
                && $sourceColumn instanceof mysqli_result && (bool) mysqli_fetch_row($sourceColumn);
        }
    } catch (mysqli_sql_exception $e) {
        $ready = false;
    }
    foreach ([$typeColumn, $sourceColumn, $tables] as $result) {
        if ($result instanceof mysqli_result) {
            mysqli_free_result($result);
        }
    }
    return $ready;
}

/**
 * creator: full and legacy-full keep created_by.
 * assignment: delegated accounts need an assignment row.
 * deny: unresolved, disabled-unknown, or a non-positive user. Never creator access.
 *
 * @param array{mode?:string,resolved?:bool} $state
 */
function professor_admin_exam_access_kind_from_state(int $userId, array $state): string
{
    if ($userId <= 0 || ($state['resolved'] ?? false) !== true) {
        return 'deny';
    }
    $mode = (string) ($state['mode'] ?? '');
    if ($mode === 'full' || $mode === 'legacy_full') {
        return 'creator';
    }
    if ($mode === 'delegated') {
        return 'assignment';
    }
    return 'deny';
}

function professor_admin_exam_access_kind(mysqli $conn, int $userId): string
{
    if ($userId <= 0) {
        return 'deny';
    }
    return professor_admin_exam_access_kind_from_state($userId, professor_admin_load_state($conn, $userId));
}

/**
 * SQL fragment beginning with AND. Column expressions must already be trusted.
 * Full and legacy-full match created_by. A delegated account matches nothing:
 * created_by and professor_admin_examination_assignments do not authorize a write.
 * A denied kind matches nothing.
 * This fragment does not grant examinations.edit, examinations.publish, or examinations.delete.
 */
function professor_admin_exam_owner_sql_for_kind(
    string $kind,
    int $userId,
    string $createdByExpr,
    string $examType,
    string $sourceIdExpr,
    bool $assignmentTableReady
): string {
    $userId = (int) $userId;
    if ($userId <= 0 || !preg_match('/^[A-Za-z0-9_.]+$/', $createdByExpr) || !preg_match('/^[A-Za-z0-9_.]+$/', $sourceIdExpr)) {
        return ' AND 0=1';
    }
    if ($kind === 'creator') {
        return ' AND ' . $createdByExpr . ' = ' . $userId;
    }

    return ' AND 0=1';
}

/**
 * SQL fragment beginning with AND.
 * Full and legacy-full keep the created_by predicate. Delegated accounts match
 * nothing. $sourceIdExpr is a trusted column name or integer literal.
 */
function professor_admin_exam_owner_sql(mysqli $conn, int $userId, string $createdByExpr, string $examType, string $sourceIdExpr): string
{
    $kind = professor_admin_exam_access_kind($conn, $userId);
    $ready = $kind === 'assignment' && professor_admin_examination_tables_ready($conn);
    return professor_admin_exam_owner_sql_for_kind($kind, $userId, $createdByExpr, $examType, $sourceIdExpr, $ready);
}

/**
 * Read visibility. Creator access stays created_by. Delegated access requires
 * one in-scope student who passes examination_user_is_assigned(). Created_by
 * and a stored grant do not open a delegated examination by themselves.
 * Lifecycle filtering is applied by professor_admin_exam_view_sql().
 * Callers must not use this result to authorize a write.
 */
function professor_admin_exam_view_decision(string $kind, bool $createdByActor, bool $explicitGrant, bool $anyInScopeEligible): bool
{
    if ($kind === 'creator') {
        return $createdByActor;
    }
    if ($kind === 'assignment') {
        return $anyInScopeEligible;
    }

    return false;
}

/**
 * Same audience cases as examination_user_passes_assignment(), after examinee scope.
 * A positive result is confirmed with examination_user_is_assigned() before an exam is shown.
 */
function professor_admin_exam_audience_student_match(
    string $assignmentMode,
    bool $examineeScopeMatches,
    bool $sectionMatches,
    bool $explicitUser,
    bool $hasSectionTargets
): bool {
    if (!$examineeScopeMatches) {
        return false;
    }
    $mode = strtolower(trim($assignmentMode));
    if (!in_array($mode, ['all', 'sections', 'users', 'sections_and_users'], true)) {
        $mode = 'sections';
    }
    if ($mode === 'all') {
        return true;
    }
    if ($mode === 'sections') {
        return $hasSectionTargets && $sectionMatches;
    }
    if ($mode === 'users') {
        return $explicitUser;
    }

    return ($hasSectionTargets && $sectionMatches) || $explicitUser;
}

/**
 * Empty for full and legacy-full. Delegated callers receive their student scope.
 */
function professor_admin_restricted_user_scope_sql(mysqli $conn, string $userIdExpr): string
{
    if (!preg_match('/^[A-Za-z0-9_.]+$/', $userIdExpr)) {
        return ' AND 0=1';
    }
    $actorId = function_exists('getCurrentUserId') ? (int) getCurrentUserId() : 0;
    if ($actorId <= 0 || !professor_admin_student_scope_restricted($conn, $actorId)) {
        return '';
    }

    return professor_admin_and_user_scope($conn, $actorId, $userIdExpr);
}

/**
 * Boolean form of the write predicate. Never the derived view predicate.
 */
function professor_admin_exam_can_write_sql(mysqli $conn, int $userId, string $createdByExpr, string $examType, string $sourceIdExpr): string
{
    $kind = professor_admin_exam_access_kind($conn, $userId);
    $ready = $kind === 'assignment' && professor_admin_examination_tables_ready($conn);
    $fragment = professor_admin_exam_owner_sql_for_kind($kind, $userId, $createdByExpr, $examType, $sourceIdExpr, $ready);
    if (!str_starts_with($fragment, ' AND ') || $fragment === ' AND 0=1') {
        return '0';
    }

    return '(' . substr($fragment, 5) . ')';
}

/**
 * Delegated Teachers see a live published examination, or an archived examination
 * that was published. Drafts and archived drafts stay hidden. Full and legacy-full
 * do not use this predicate.
 */
function professor_admin_delegated_exam_row_visible(array $row): bool
{
    $archivedAt = trim((string) ($row['archived_at'] ?? ''));
    $archived = !empty($row['is_archived'])
        || ($archivedAt !== '' && !str_starts_with($archivedAt, '0000-00-00'));
    if ($archived) {
        return !empty($row['archived_was_published']);
    }

    return !empty($row['is_published']);
}

/**
 * Drop draft and archived-draft ids. A failed read hides the ids instead of
 * leaving unpublished examinations visible.
 *
 * @param list<int> $ids
 * @return list<int>
 */
function professor_admin_delegated_filter_visible_source_ids(mysqli $conn, string $examType, array $ids): array
{
    $clean = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $clean[$id] = $id;
        }
    }
    if ($clean === []) {
        return [];
    }
    $type = professor_admin_normalize_assignment_exam_type($examType);
    $table = $type === 'diagnostic' ? 'diagnostic_batches' : 'college_exams';
    $idColumn = $type === 'diagnostic' ? 'batch_id' : 'exam_id';
    $kept = [];
    try {
        $query = mysqli_query(
            $conn,
            'SELECT ' . $idColumn . ' AS source_id, is_published, archived_at, archived_was_published FROM ' . $table
            . ' WHERE ' . $idColumn . ' IN (' . implode(',', $clean) . ')'
        );
    } catch (Throwable $e) {
        return [];
    }
    if ($query instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($query)) {
            $sourceId = (int) ($row['source_id'] ?? 0);
            if ($sourceId > 0 && professor_admin_delegated_exam_row_visible($row)) {
                $kept[$sourceId] = $sourceId;
            }
        }
        mysqli_free_result($query);
    }
    $out = array_values($kept);
    sort($out);

    return $out;
}

/**
 * Published or archived-published examinations that match at least one
 * authorized student. Stored examination grants do not add a draft or an
 * examination with no authorized student.
 *
 * @return list<int>
 */
function professor_admin_delegated_visible_source_ids(mysqli $conn, int $actorId, string $examType): array
{
    static $cache = [];
    $type = professor_admin_normalize_assignment_exam_type($examType);
    if ($actorId <= 0 || $type === '' || professor_admin_exam_access_kind($conn, $actorId) !== 'assignment') {
        return [];
    }
    $cacheKey = $actorId . ':' . $type;
    if (isset($cache[$cacheKey])) {
        return $cache[$cacheKey];
    }

    $ids = [];
    $predicate = professor_admin_student_scope_predicate($conn, $actorId, 'u');
    $studentIds = [];
    if (is_string($predicate) && $predicate !== '' && $predicate !== '0=1') {
        try {
            $studentQuery = mysqli_query($conn, 'SELECT u.user_id FROM users u WHERE ' . $predicate);
            if ($studentQuery instanceof mysqli_result) {
                while ($row = mysqli_fetch_assoc($studentQuery)) {
                    $studentId = (int) ($row['user_id'] ?? 0);
                    if ($studentId > 0) {
                        $studentIds[] = $studentId;
                    }
                }
                mysqli_free_result($studentQuery);
            }
        } catch (Throwable $e) {
            $studentIds = [];
        }
    }

    if ($studentIds !== []) {
        require_once __DIR__ . '/examination_eligibility.php';
        $table = $type === 'diagnostic' ? 'diagnostic_batches' : 'college_exams';
        $idColumn = $type === 'diagnostic' ? 'batch_id' : 'exam_id';
        try {
            $examQuery = mysqli_query(
                $conn,
                'SELECT ' . $idColumn . ' AS source_id, assignment_mode, examinee_scope FROM ' . $table
            );
        } catch (Throwable $e) {
            $examQuery = false;
        }
        if ($examQuery instanceof mysqli_result) {
            $users = [];
            foreach ($studentIds as $studentId) {
                $loaded = diagnostic_exam_load_examinee_user($conn, $studentId);
                if (is_array($loaded)) {
                    $users[] = $loaded;
                }
            }
            $scopeCache = [];
            while ($exam = mysqli_fetch_assoc($examQuery)) {
                $sourceId = (int) ($exam['source_id'] ?? 0);
                if ($sourceId <= 0 || isset($ids[$sourceId])) {
                    continue;
                }
                $mode = examination_normalize_assignment_mode((string) ($exam['assignment_mode'] ?? 'sections'));
                $examineeScope = examination_normalize_examinee_scope((string) ($exam['examinee_scope'] ?? 'college_student'));
                $sections = ($mode === 'sections' || $mode === 'sections_and_users')
                    ? examination_load_assigned_sections($conn, $type, $sourceId)
                    : [];
                $assignedUsers = ($mode === 'users' || $mode === 'sections_and_users')
                    ? array_fill_keys(examination_load_assigned_user_ids($conn, $type, $sourceId), true)
                    : [];
                $record = [
                    'exam_id' => $sourceId,
                    'batch_id' => $sourceId,
                    'assignment_mode' => $mode,
                    'examinee_scope' => $examineeScope,
                ];
                foreach ($users as $user) {
                    $studentId = (int) ($user['user_id'] ?? 0);
                    if ($studentId <= 0) {
                        continue;
                    }
                    $scopeKey = $studentId . ':' . $examineeScope;
                    if (!isset($scopeCache[$scopeKey])) {
                        $scopeCache[$scopeKey] = diagnostic_exam_user_matches_examinee_scope($user, $examineeScope);
                    }
                    $sectionMatches = $sections !== []
                        && examination_section_is_in_list((string) ($user['section'] ?? ''), $sections);
                    if (!professor_admin_exam_audience_student_match(
                        $mode,
                        $scopeCache[$scopeKey],
                        $sectionMatches,
                        isset($assignedUsers[$studentId]),
                        $sections !== []
                    )) {
                        continue;
                    }
                    if (examination_user_is_assigned($conn, $studentId, $record, $type)) {
                        $ids[$sourceId] = $sourceId;
                        break;
                    }
                }
            }
            mysqli_free_result($examQuery);
        }
    }

    $out = professor_admin_delegated_filter_visible_source_ids($conn, $type, array_values($ids));
    $cache[$cacheKey] = $out;

    return $out;
}

/**
 * SQL fragment beginning with AND. Full and legacy-full stay on created_by.
 * Delegated readers see only the lifecycle-filtered examinations that apply
 * to an authorized student. Student rows, attempts, and exports stay on the
 * student-scope predicate.
 */
function professor_admin_exam_view_sql(mysqli $conn, int $userId, string $createdByExpr, string $examType, string $sourceIdExpr): string
{
    $kind = professor_admin_exam_access_kind($conn, $userId);
    if ($kind !== 'assignment') {
        $ready = false;

        return professor_admin_exam_owner_sql_for_kind($kind, $userId, $createdByExpr, $examType, $sourceIdExpr, $ready);
    }
    $userId = (int) $userId;
    if ($userId <= 0 || !preg_match('/^[A-Za-z0-9_.]+$/', $createdByExpr) || !preg_match('/^[A-Za-z0-9_.]+$/', $sourceIdExpr)) {
        return ' AND 0=1';
    }
    $ids = professor_admin_delegated_visible_source_ids($conn, $userId, $examType);
    $safeIds = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $safeIds[$id] = $id;
        }
    }
    if ($safeIds === []) {
        return ' AND 0=1';
    }
    $safeIds = array_values($safeIds);
    sort($safeIds);

    return ' AND ' . $sourceIdExpr . ' IN (' . implode(',', $safeIds) . ')';
}

/**
 * Retained helper. Create and duplicate paths no longer call it.
 * A direct call still inserts one assignment row for a delegated account.
 * Full and legacy-full return true without inserting.
 */
function professor_admin_examination_grant_creator(mysqli $conn, int $userId, string $examType, int $sourceId): bool
{
    $kind = professor_admin_exam_access_kind($conn, $userId);
    if ($kind === 'creator') {
        return true;
    }
    if ($kind !== 'assignment') {
        return false;
    }
    $type = professor_admin_normalize_assignment_exam_type($examType);
    if ($userId <= 0 || $sourceId <= 0 || $type === '' || !professor_admin_examination_tables_ready($conn)) {
        return false;
    }
    try {
        $ins = mysqli_prepare(
            $conn,
            'INSERT INTO professor_admin_examination_assignments (user_id, exam_type, source_id, granted_by) VALUES (?, ?, ?, ?)'
        );
        if (!$ins) {
            return false;
        }
        mysqli_stmt_bind_param($ins, 'isii', $userId, $type, $sourceId, $userId);
        $ok = mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
        return $ok;
    } catch (mysqli_sql_exception $e) {
        return false;
    }
}

/**
 * Every submitted item must be regular:{id} or diagnostic:{id}. An empty list is valid.
 *
 * @param list<mixed> $raw
 */
function professor_admin_examination_keys_valid(array $raw): bool
{
    foreach ($raw as $item) {
        if (is_array($item)) {
            $type = professor_admin_normalize_assignment_exam_type((string) ($item['exam_type'] ?? ''));
            $source = $item['source_id'] ?? null;
            if (is_int($source)) {
                $id = $source;
            } elseif (is_string($source) && preg_match('/^[1-9][0-9]*$/', $source)) {
                $id = (int) $source;
            } else {
                return false;
            }
            if ($type === '' || $id <= 0) {
                return false;
            }
            continue;
        }
        if (!preg_match('/^(regular|diagnostic|college_exam):([1-9][0-9]*)$/', trim((string) $item))) {
            return false;
        }
    }
    return true;
}

/**
 * Assigned examination keys.
 * Null means the read failed, including a missing assignment table.
 * An empty list is a successful read with no rows.
 *
 * @return list<string>|null
 */
function professor_admin_fetch_examination_keys(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0) {
        return [];
    }
    if (!professor_admin_examination_tables_ready($conn)) {
        return null;
    }
    try {
        $st = mysqli_prepare($conn, 'SELECT exam_type, source_id FROM professor_admin_examination_assignments WHERE user_id = ? ORDER BY exam_type ASC, source_id ASC');
        if (!$st) {
            return null;
        }
        mysqli_stmt_bind_param($st, 'i', $userId);
        if (!mysqli_stmt_execute($st)) {
            mysqli_stmt_close($st);
            return null;
        }
        $res = mysqli_stmt_get_result($st);
        if (!$res) {
            mysqli_stmt_close($st);
            return null;
        }
        $keys = [];
        while (true) {
            $row = mysqli_fetch_assoc($res);
            if ($row === null) {
                break;
            }
            if (!is_array($row)) {
                mysqli_stmt_close($st);
                return null;
            }
            $key = professor_admin_exam_key((string) ($row['exam_type'] ?? ''), (int) ($row['source_id'] ?? 0));
            if ($key !== '') {
                $keys[] = $key;
            }
        }
        mysqli_stmt_close($st);
        return $keys;
    } catch (mysqli_sql_exception $e) {
        return null;
    }
}

/**
 * Examinations this account may grant. Full access: examinations it created.
 * Delegated: examinations already assigned to it.
 * Null means the grant list could not be read and must not be treated as empty.
 *
 * @return list<array{key:string,exam_type:string,source_id:int,title:string}>|null
 */
function professor_admin_grantable_examinations(mysqli $conn, int $actorId): ?array
{
    if ($actorId <= 0) {
        return [];
    }
    $kind = professor_admin_exam_access_kind($conn, $actorId);
    if ($kind === 'deny') {
        return null;
    }
    $out = [];
    if ($kind === 'creator') {
        try {
            $regular = mysqli_prepare($conn, 'SELECT exam_id, title FROM college_exams WHERE created_by = ? ORDER BY title ASC, exam_id ASC');
            if (!$regular) {
                return null;
            }
            mysqli_stmt_bind_param($regular, 'i', $actorId);
            if (!mysqli_stmt_execute($regular)) {
                mysqli_stmt_close($regular);
                return null;
            }
            $res = mysqli_stmt_get_result($regular);
            if (!$res) {
                mysqli_stmt_close($regular);
                return null;
            }
            while (true) {
                $row = mysqli_fetch_assoc($res);
                if ($row === null) {
                    break;
                }
                if (!is_array($row)) {
                    mysqli_stmt_close($regular);
                    return null;
                }
                $id = (int) ($row['exam_id'] ?? 0);
                $key = professor_admin_exam_key('regular', $id);
                if ($key !== '') {
                    $out[] = ['key' => $key, 'exam_type' => 'regular', 'source_id' => $id, 'title' => (string) ($row['title'] ?? '')];
                }
            }
            mysqli_stmt_close($regular);
            $diagnostic = mysqli_prepare($conn, 'SELECT batch_id, title FROM diagnostic_batches WHERE created_by = ? ORDER BY title ASC, batch_id ASC');
            if (!$diagnostic) {
                return null;
            }
            mysqli_stmt_bind_param($diagnostic, 'i', $actorId);
            if (!mysqli_stmt_execute($diagnostic)) {
                mysqli_stmt_close($diagnostic);
                return null;
            }
            $res = mysqli_stmt_get_result($diagnostic);
            if (!$res) {
                mysqli_stmt_close($diagnostic);
                return null;
            }
            while (true) {
                $row = mysqli_fetch_assoc($res);
                if ($row === null) {
                    break;
                }
                if (!is_array($row)) {
                    mysqli_stmt_close($diagnostic);
                    return null;
                }
                $id = (int) ($row['batch_id'] ?? 0);
                $key = professor_admin_exam_key('diagnostic', $id);
                if ($key !== '') {
                    $out[] = ['key' => $key, 'exam_type' => 'diagnostic', 'source_id' => $id, 'title' => (string) ($row['title'] ?? '')];
                }
            }
            mysqli_stmt_close($diagnostic);
        } catch (mysqli_sql_exception $e) {
            return null;
        }
        return $out;
    }
    $assigned = professor_admin_fetch_examination_keys($conn, $actorId);
    if ($assigned === null) {
        return null;
    }
    foreach ($assigned as $key) {
        $parts = explode(':', $key, 2);
        $type = $parts[0];
        $id = (int) ($parts[1] ?? 0);
        $title = '';
        if ($type === 'regular') {
            $st = mysqli_prepare($conn, 'SELECT title FROM college_exams WHERE exam_id = ? LIMIT 1');
        } else {
            $st = mysqli_prepare($conn, 'SELECT title FROM diagnostic_batches WHERE batch_id = ? LIMIT 1');
        }
        if (!$st) {
            return null;
        }
        try {
            mysqli_stmt_bind_param($st, 'i', $id);
            if (!mysqli_stmt_execute($st)) {
                mysqli_stmt_close($st);
                return null;
            }
            $titleRes = mysqli_stmt_get_result($st);
            $row = $titleRes ? mysqli_fetch_assoc($titleRes) : null;
            mysqli_stmt_close($st);
        } catch (mysqli_sql_exception $e) {
            return null;
        }
        if (!$row) {
            continue;
        }
        $title = (string) ($row['title'] ?? '');
        $out[] = ['key' => $key, 'exam_type' => $type, 'source_id' => $id, 'title' => $title];
    }
    return $out;
}

/**
 * @param list<string> $submittedKeys
 */
function professor_admin_validate_examination_submission(mysqli $conn, int $actorId, array $submittedKeys): ?string
{
    if (!professor_admin_examination_keys_valid($submittedKeys)) {
        return 'That examination assignment is not supported.';
    }
    $submitted = professor_admin_parse_exam_keys($submittedKeys);
    if ($submitted === []) {
        return null;
    }
    if (!professor_admin_examination_tables_ready($conn)) {
        return 'Examination assignments are not installed yet. Apply migration 064 before assigning examinations.';
    }
    $grantable = professor_admin_grantable_examinations($conn, $actorId);
    if ($grantable === null) {
        return 'Examination assignments could not be loaded.';
    }
    $allowed = [];
    foreach ($grantable as $row) {
        $allowed[] = (string) $row['key'];
    }
    return professor_admin_exam_grant_decision($allowed, $submitted);
}

/**
 * @param list<string> $submittedKeys
 */
function professor_admin_replace_examination_rows(mysqli $conn, int $targetId, array $submittedKeys, int $actorId): bool
{
    if (!professor_admin_examination_keys_valid($submittedKeys) || $targetId <= 0 || $actorId <= 0) {
        return false;
    }
    $keys = professor_admin_parse_exam_keys($submittedKeys);
    if (!professor_admin_examination_tables_ready($conn)) {
        return $keys === [];
    }
    $existingKeys = professor_admin_fetch_examination_keys($conn, $targetId);
    $grantable = professor_admin_grantable_examinations($conn, $actorId);
    if ($existingKeys === null || $grantable === null) {
        return false;
    }
    $allowed = [];
    foreach ($grantable as $row) {
        $allowed[(string) ($row['key'] ?? '')] = true;
    }
    $final = [];
    foreach ($existingKeys as $existingKey) {
        if (!isset($allowed[$existingKey])) {
            $final[$existingKey] = $existingKey;
        }
    }
    foreach ($keys as $key) {
        $final[$key] = $key;
    }
    $keys = array_values($final);
    $del = mysqli_prepare($conn, 'DELETE FROM professor_admin_examination_assignments WHERE user_id = ?');
    if (!$del) {
        return false;
    }
    mysqli_stmt_bind_param($del, 'i', $targetId);
    $ok = mysqli_stmt_execute($del);
    mysqli_stmt_close($del);
    if (!$ok) {
        return false;
    }
    if ($keys === []) {
        return true;
    }
    $ins = mysqli_prepare($conn, 'INSERT INTO professor_admin_examination_assignments (user_id, exam_type, source_id, granted_by) VALUES (?, ?, ?, ?)');
    if (!$ins) {
        return false;
    }
    foreach ($keys as $key) {
        $parts = explode(':', $key, 2);
        $type = $parts[0];
        $sourceId = (int) ($parts[1] ?? 0);
        mysqli_stmt_bind_param($ins, 'isii', $targetId, $type, $sourceId, $actorId);
        if (!mysqli_stmt_execute($ins)) {
            mysqli_stmt_close($ins);
            return false;
        }
    }
    mysqli_stmt_close($ins);
    return true;
}

function professor_admin_student_scope_predicate(mysqli $conn, int $actorId, string $alias = ''): ?string
{
    if ($actorId <= 0) {
        return '0=1';
    }
    $state = professor_admin_load_state($conn, $actorId);
    if (($state['resolved'] ?? false) !== true) {
        return '0=1';
    }
    $mode = (string) ($state['mode'] ?? '');
    if ($mode === 'full' || $mode === 'legacy_full') {
        return null;
    }
    if ($mode !== 'delegated' || !professor_admin_student_scope_restricted($conn, $actorId)) {
        return '0=1';
    }
    if (!professor_admin_scope_tables_ready($conn) || !professor_admin_user_school_column_ready($conn)) {
        return '0=1';
    }
    $prefix = $alias !== '' ? $alias . '.' : '';
    $actorId = (int) $actorId;
    $studentSchool = $prefix . 'college_school_id';
    return '(EXISTS ('
        . 'SELECT 1 FROM professor_admin_section_assignments paa_sa '
        . 'INNER JOIN college_sections paa_cs ON paa_cs.section_id = paa_sa.section_id '
        . 'INNER JOIN college_schools paa_sch ON paa_sch.school_id = paa_sa.school_id '
        . 'WHERE paa_sa.user_id = ' . $actorId
        . ' AND paa_sa.school_id > 0'
        . ' AND ' . $studentSchool . ' = paa_sa.school_id'
        . ' AND ' . $studentSchool . ' > 0'
        . ' AND TRIM(' . $prefix . 'section) COLLATE utf8mb4_unicode_ci = paa_cs.section_name'
        . ') OR EXISTS ('
        . 'SELECT 1 FROM professor_admin_student_assignments paa_ia '
        . 'INNER JOIN college_schools paa_sch2 ON paa_sch2.school_id = paa_ia.school_id '
        . 'WHERE paa_ia.user_id = ' . $actorId
        . ' AND paa_ia.school_id > 0'
        . ' AND paa_ia.student_user_id = ' . $prefix . 'user_id'
        . ' AND ' . $studentSchool . ' = paa_ia.school_id'
        . ' AND ' . $studentSchool . ' > 0'
        . '))';
}

function professor_admin_user_school_column_ready(mysqli $conn): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $column = @mysqli_query($conn, "SHOW COLUMNS FROM `users` LIKE 'college_school_id'");
    $ready = $column instanceof mysqli_result && (bool) mysqli_fetch_row($column);
    if ($column instanceof mysqli_result) {
        mysqli_free_result($column);
    }
    return $ready;
}

function professor_admin_and_user_scope(mysqli $conn, int $actorId, string $userIdExpr): string
{
    $predicate = professor_admin_student_scope_predicate($conn, $actorId, 'paa_u');
    if ($predicate === null) {
        return '';
    }
    if ($predicate === '0=1') {
        return ' AND 0=1';
    }
    return ' AND ' . $userIdExpr . ' IN (SELECT paa_u.user_id FROM users paa_u WHERE ' . $predicate . ')';
}

/**
 * @param list<int> $userIds
 * @return list<int>
 */
function professor_admin_filter_student_ids(mysqli $conn, int $actorId, array $userIds): array
{
    $visible = professor_admin_visible_student_ids($conn, $actorId, $userIds);
    return $visible ?? [];
}

/**
 * Authorization result for a student-id list.
 * Null denies. An empty list is a successful scope with no visible students.
 * Full and legacy-full return the candidate ids. A failed lookup does not.
 *
 * @param list<int> $candidateIds
 * @param list<int> $matchedIds
 * @return list<int>|null
 */
function professor_admin_student_visibility_result(int $actorId, bool $resolved, string $mode, bool $lookupFailed, array $candidateIds, array $matchedIds): ?array
{
    $candidateIds = professor_admin_normalize_id_list($candidateIds);
    if ($actorId <= 0 || !$resolved) {
        return null;
    }
    if ($mode === 'full' || $mode === 'legacy_full') {
        return $candidateIds;
    }
    if ($mode !== 'delegated' || $lookupFailed) {
        return null;
    }
    $allowed = array_fill_keys(professor_admin_normalize_id_list($matchedIds), true);
    $out = [];
    foreach ($candidateIds as $id) {
        if (isset($allowed[$id])) {
            $out[] = $id;
        }
    }

    return $out;
}

/**
 * Visible student ids for a scope decision.
 * Null means the actor or visibility query could not be trusted. An empty list is a resolved result.
 *
 * @param list<int> $userIds
 * @return list<int>|null
 */
function professor_admin_visible_student_ids(mysqli $conn, int $actorId, array $userIds): ?array
{
    $userIds = professor_admin_normalize_id_list($userIds);
    if ($actorId <= 0) {
        return professor_admin_student_visibility_result($actorId, false, '', true, $userIds, []);
    }
    $state = professor_admin_load_state($conn, $actorId);
    $resolved = ($state['resolved'] ?? false) === true;
    $mode = (string) ($state['mode'] ?? '');
    if (!$resolved || ($mode !== 'full' && $mode !== 'legacy_full' && $mode !== 'delegated')) {
        return professor_admin_student_visibility_result($actorId, $resolved, $mode, true, $userIds, []);
    }
    if ($mode === 'full' || $mode === 'legacy_full') {
        return professor_admin_student_visibility_result($actorId, true, $mode, false, $userIds, $userIds);
    }
    if ($userIds === []) {
        return professor_admin_student_visibility_result($actorId, true, 'delegated', false, [], []);
    }
    if (!professor_admin_scope_tables_ready($conn) || !professor_admin_user_school_column_ready($conn)) {
        return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
    }
    $predicate = professor_admin_student_scope_predicate($conn, $actorId, 'u');
    if (!is_string($predicate) || $predicate === '' || $predicate === '0=1') {
        return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
    }
    $in = implode(',', $userIds);
    try {
        $q = mysqli_query($conn, "SELECT u.user_id FROM users u WHERE u.user_id IN ({$in}) AND {$predicate}");
    } catch (Throwable $e) {
        return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
    }
    if (!$q instanceof mysqli_result) {
        return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
    }
    $found = [];
    try {
        while (($row = mysqli_fetch_assoc($q)) !== null) {
            if (!is_array($row)) {
                mysqli_free_result($q);

                return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
            }
            $id = (int) ($row['user_id'] ?? 0);
            if ($id > 0) {
                $found[$id] = true;
            }
        }
    } catch (Throwable $e) {
        mysqli_free_result($q);

        return professor_admin_student_visibility_result($actorId, true, 'delegated', true, $userIds, []);
    }
    mysqli_free_result($q);
    $matched = [];
    foreach ($userIds as $id) {
        if (isset($found[$id])) {
            $matched[] = $id;
        }
    }

    return professor_admin_student_visibility_result($actorId, true, 'delegated', false, $userIds, $matched);
}

/**
 * A delegated replacement may proceed only when every scope read succeeded.
 * Empty arrays are a resolved empty scope. Null is a failed read.
 *
 * @param array<string,mixed>|null $actorScope
 * @param array<string,mixed>|null $storedRows
 * @param list<int>|null $visibleStudentIds
 */
function professor_admin_delegated_scope_resolved(?array $actorScope, ?array $storedRows, ?array $visibleStudentIds): bool
{
    return is_array($actorScope) && is_array($storedRows) && is_array($visibleStudentIds);
}

function professor_admin_student_visible(mysqli $conn, int $actorId, int $studentId): bool
{
    if ($studentId <= 0 || $actorId <= 0) {
        return false;
    }
    $visible = professor_admin_visible_student_ids($conn, $actorId, [$studentId]);

    return $visible === [$studentId];
}

/**
 * @param list<int> $studentIds
 */
function professor_admin_students_in_scope(mysqli $conn, int $actorId, array $studentIds): bool
{
    $studentIds = professor_admin_normalize_id_list($studentIds);
    if ($studentIds === []) {
        return true;
    }
    $visible = professor_admin_visible_student_ids($conn, $actorId, $studentIds);
    if ($visible === null) {
        return false;
    }

    return $visible === $studentIds;
}

/**
 * Review sheet access requires the exam roster and a trusted visible-id result.
 * Null visibility denies, including a failed scope read.
 *
 * @param list<int>|null $visibleIds
 */
function professor_admin_review_sheet_student_allowed(bool $onRoster, ?array $visibleIds, int $studentId): bool
{
    return $onRoster
        && $studentId > 0
        && is_array($visibleIds)
        && in_array($studentId, $visibleIds, true);
}

/**
 * Export rows and their totals come from the same authorized id set.
 * Null visibility yields no rows.
 *
 * @param list<array<string,mixed>> $rows
 * @param list<int>|null $visibleIds
 * @return list<array<string,mixed>>
 */
function professor_admin_scoped_export_rows(array $rows, ?array $visibleIds): array
{
    if ($visibleIds === null) {
        return [];
    }
    $allowed = array_fill_keys(professor_admin_normalize_id_list($visibleIds), true);
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['user_id'] ?? 0);
        if ($id > 0 && isset($allowed[$id])) {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * @param array<int|string,mixed> $postedSchools keyed by section id
 * @return list<array{section_id:int,school_id:int}>
 */
/**
 * Pair every selected section with one directory school.
 * Client-submitted per-section school lists are not used.
 *
 * @param list<int> $sectionIds
 * @return list<array{section_id:int,school_id:int}>
 */
/**
 * Student totals for a delegated teacher's assigned schools and sections.
 * Full and legacy callers should keep college_sections_student_counts().
 *
 * @return array<string,int>
 */
function professor_admin_scoped_section_student_counts(mysqli $conn, int $actorId): array
{
    $predicate = professor_admin_student_scope_predicate($conn, $actorId, 'u');
    if (!is_string($predicate) || $predicate === '' || $predicate === '0=1') {
        return [];
    }
    $where = function_exists('ereview_sql_college_examinee_where')
        ? ereview_sql_college_examinee_where('u')
        : "((u.role='college_student') OR (u.role='student' AND u.college_examination_access='active')) AND u.status='approved'";
    $counts = [];
    try {
        $q = mysqli_query(
            $conn,
            "SELECT TRIM(u.section) AS sec, COUNT(*) AS c
             FROM users u
             WHERE {$where} AND ({$predicate}) AND u.section IS NOT NULL AND TRIM(u.section) <> ''
             GROUP BY TRIM(u.section)"
        );
    } catch (Throwable $e) {
        return [];
    }
    if (!$q instanceof mysqli_result) {
        return [];
    }
    while ($row = mysqli_fetch_assoc($q)) {
        $sec = trim((string) ($row['sec'] ?? ''));
        if ($sec !== '') {
            $counts[$sec] = (int) ($row['c'] ?? 0);
        }
    }
    mysqli_free_result($q);

    return $counts;
}

function professor_admin_grants_for_school(int $schoolId, array $sectionIds): array
{
    if ($schoolId <= 0) {
        return [];
    }
    $postedSchools = [];
    foreach (professor_admin_normalize_id_list($sectionIds) as $sectionId) {
        $postedSchools[$sectionId] = [$schoolId];
    }

    return professor_admin_posted_section_grants(array_keys($postedSchools), $postedSchools);
}

function professor_admin_posted_section_grants(array $sectionIds, array $postedSchools): array
{
    $grants = [];
    foreach (professor_admin_normalize_id_list($sectionIds) as $sectionId) {
        $schools = $postedSchools[$sectionId] ?? $postedSchools[(string) $sectionId] ?? [];
        if (!is_array($schools)) {
            $schools = [$schools];
        }
        foreach (professor_admin_normalize_id_list($schools) as $schoolId) {
            $grants[$sectionId . ':' . $schoolId] = ['section_id' => $sectionId, 'school_id' => $schoolId];
        }
    }
    return array_values($grants);
}

/**
 * @return list<array{school_id:int,school_name:string}>
 */
function professor_admin_directory_schools(mysqli $conn): array
{
    $tables = mysqli_query($conn, "SHOW TABLES LIKE 'college_schools'");
    $ready = $tables instanceof mysqli_result && mysqli_fetch_row($tables);
    if ($tables instanceof mysqli_result) {
        mysqli_free_result($tables);
    }
    if (!$ready) {
        return [];
    }
    $out = [];
    $q = mysqli_query($conn, 'SELECT school_id, school_name FROM college_schools WHERE school_id > 0 ORDER BY school_name ASC');
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $id = (int) ($row['school_id'] ?? 0);
            $name = trim((string) ($row['school_name'] ?? ''));
            if ($id > 0 && $name !== '') {
                $out[] = ['school_id' => $id, 'school_name' => $name];
            }
        }
        mysqli_free_result($q);
    }
    return $out;
}

/**
 * Current directory school for each student. Missing and invalid ids are omitted.
 *
 * @param list<int> $studentIds
 * @return array<int,int>
 */
function professor_admin_student_directory_school_map(mysqli $conn, array $studentIds): array
{
    $studentIds = professor_admin_normalize_id_list($studentIds);
    if ($studentIds === [] || !professor_admin_user_school_column_ready($conn)) {
        return [];
    }
    $in = implode(',', $studentIds);
    $map = [];
    $q = mysqli_query(
        $conn,
        'SELECT u.user_id, u.college_school_id
         FROM users u
         INNER JOIN college_schools s ON s.school_id = u.college_school_id
         WHERE u.user_id IN (' . $in . ') AND u.college_school_id > 0'
    );
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $map[(int) ($row['user_id'] ?? 0)] = (int) ($row['college_school_id'] ?? 0);
        }
        mysqli_free_result($q);
    }
    return $map;
}

/**
 * Actor or target scope rows.
 * Null means the read failed or the actor cannot be resolved.
 * An array with empty lists is a successfully resolved empty scope.
 *
 * @return array{section_ids:list<int>,student_ids:list<int>,section_grants:list<array{section_id:int,school_id:int}>,school_ids:list<int>}|null
 */
function professor_admin_fetch_scope_ids(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0 || !professor_admin_scope_tables_ready($conn)) {
        return null;
    }
    $out = ['section_ids' => [], 'student_ids' => [], 'section_grants' => [], 'school_ids' => []];
    $schools = [];
    $sq = mysqli_prepare($conn, 'SELECT section_id, school_id FROM professor_admin_section_assignments WHERE user_id = ? ORDER BY section_id ASC, school_id ASC');
    if (!$sq) {
        return null;
    }
    mysqli_stmt_bind_param($sq, 'i', $userId);
    if (!mysqli_stmt_execute($sq)) {
        mysqli_stmt_close($sq);
        return null;
    }
    $res = mysqli_stmt_get_result($sq);
    if (!$res) {
        mysqli_stmt_close($sq);
        return null;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $sectionId = (int) ($row['section_id'] ?? 0);
        $schoolId = (int) ($row['school_id'] ?? 0);
        if ($sectionId > 0) {
            $out['section_ids'][$sectionId] = $sectionId;
        }
        if ($sectionId > 0 && $schoolId > 0) {
            $out['section_grants'][] = ['section_id' => $sectionId, 'school_id' => $schoolId];
            $schools[$schoolId] = $schoolId;
        }
    }
    mysqli_stmt_close($sq);
    $st = mysqli_prepare($conn, 'SELECT student_user_id, school_id FROM professor_admin_student_assignments WHERE user_id = ? ORDER BY student_user_id ASC');
    if (!$st) {
        return null;
    }
    mysqli_stmt_bind_param($st, 'i', $userId);
    if (!mysqli_stmt_execute($st)) {
        mysqli_stmt_close($st);
        return null;
    }
    $res = mysqli_stmt_get_result($st);
    if (!$res) {
        mysqli_stmt_close($st);
        return null;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $studentId = (int) ($row['student_user_id'] ?? 0);
        $schoolId = (int) ($row['school_id'] ?? 0);
        if ($studentId > 0) {
            $out['student_ids'][$studentId] = $studentId;
        }
        if ($schoolId > 0) {
            $schools[$schoolId] = $schoolId;
        }
    }
    mysqli_stmt_close($st);
    $out['section_ids'] = array_values($out['section_ids']);
    $out['student_ids'] = array_values($out['student_ids']);
    $out['school_ids'] = array_values($schools);
    return $out;
}

/**
 * @param list<int> $sectionIds
 * @param list<int> $studentIds
 * @param list<array{section_id:int,school_id:int}> $sectionGrants
 */
function professor_admin_validate_scope_submission(mysqli $conn, int $actorId, array $sectionIds, array $studentIds, array $sectionGrants = [], array $existingStudentIds = [], array $existingSectionGrants = []): ?string
{
    $sectionIds = professor_admin_normalize_id_list($sectionIds);
    $studentIds = professor_admin_normalize_id_list($studentIds);
    $grants = professor_admin_posted_section_grants($sectionIds, professor_admin_section_grant_post_map($sectionGrants));
    if ($sectionIds === [] && $studentIds === []) {
        return null;
    }
    if (!professor_admin_scope_tables_ready($conn) || !professor_admin_user_school_column_ready($conn)) {
        return 'Student visibility is not installed yet. Apply migration 063 before assigning students.';
    }
    $submittedSchools = [];
    foreach ($grants as $grant) {
        $submittedSchools[] = (int) $grant['school_id'];
    }
    $sectionNames = [];
    if ($sectionIds !== []) {
        $in = implode(',', $sectionIds);
        $found = [];
        $q = mysqli_query($conn, "SELECT section_id, section_name FROM college_sections WHERE section_id IN ({$in})");
        if ($q) {
            while ($row = mysqli_fetch_assoc($q)) {
                $sectionId = (int) ($row['section_id'] ?? 0);
                $found[$sectionId] = true;
                $sectionNames[$sectionId] = trim((string) ($row['section_name'] ?? ''));
            }
            mysqli_free_result($q);
        }
        if (count($found) !== count($sectionIds)) {
            return 'One or more sections are no longer available.';
        }
    }
    $studentSchools = [];
    $studentsToAuthorize = $studentIds;
    if (professor_admin_student_scope_restricted($conn, $actorId) && $existingStudentIds !== []) {
        $existingFlip = array_fill_keys(professor_admin_normalize_id_list($existingStudentIds), true);
        $visibleFlip = array_fill_keys(professor_admin_filter_student_ids($conn, $actorId, $studentIds), true);
        $studentsToAuthorize = [];
        foreach ($studentIds as $studentId) {
            if (isset($existingFlip[$studentId]) && !isset($visibleFlip[$studentId])) {
                continue;
            }
            $studentsToAuthorize[] = $studentId;
        }
    }
    if ($studentsToAuthorize !== []) {
        $in = implode(',', $studentsToAuthorize);
        $foundStudents = [];
        $q = mysqli_query(
            $conn,
            "SELECT user_id FROM users WHERE user_id IN ({$in}) AND (role='college_student' OR (role='student' AND college_examination_access IN ('active','suspended')))"
        );
        if ($q) {
            while ($row = mysqli_fetch_assoc($q)) {
                $foundStudents[(int) ($row['user_id'] ?? 0)] = true;
            }
            mysqli_free_result($q);
        }
        if (count($foundStudents) !== count($studentsToAuthorize)) {
            return 'One or more selected people are not College Examination students.';
        }
        $studentSchools = professor_admin_student_directory_school_map($conn, $studentsToAuthorize);
        if (count($studentSchools) !== count($studentsToAuthorize)) {
            return 'One or more selected students do not have a valid directory school.';
        }
        foreach ($studentSchools as $schoolId) {
            $submittedSchools[] = $schoolId;
        }
    }
    $directory = professor_admin_directory_schools($conn);
    $directoryIds = array_map(static fn (array $row): int => (int) $row['school_id'], $directory);
    $actorFull = !professor_admin_student_scope_restricted($conn, $actorId);
    $actorSchools = [];
    if (!$actorFull) {
        $own = professor_admin_fetch_scope_ids($conn, $actorId);
        if ($own === null) {
            return 'Student visibility could not be loaded.';
        }
        $actorSchools = $own['school_ids'];
        $visible = professor_admin_visible_student_ids($conn, $actorId, $studentIds);
        $actorVisible = professor_admin_visible_student_ids($conn, $actorId, $own['student_ids']);
        if ($visible === null || $actorVisible === null) {
            return 'Student visibility could not be loaded.';
        }
        $actorStudents = array_values(array_unique(array_merge($actorVisible, $visible)));
        $decision = professor_admin_scope_grant_decision(false, $own['section_ids'], $actorStudents, $sectionIds, $studentIds, $existingStudentIds);
        if ($decision !== null) {
            return $decision;
        }
    }
    if ($sectionIds !== []) {
        $grantableSchools = $directory;
        if (!$actorFull) {
            $allowedSchools = array_fill_keys(professor_admin_normalize_id_list($actorSchools), true);
            $grantableSchools = array_values(array_filter(
                $directory,
                static fn (array $row): bool => isset($allowedSchools[(int) ($row['school_id'] ?? 0)])
            ));
        }
        $studentsBySection = professor_admin_section_name_school_ids($conn);
        $savedBySection = professor_admin_saved_section_school_ids($existingSectionGrants);
        $postedBySection = professor_admin_section_grant_post_map($grants);
        $choiceErrors = [];
        foreach ($sectionIds as $sectionId) {
            $sectionName = $sectionNames[$sectionId] ?? ('Section ' . $sectionId);
            $choices = professor_admin_merge_section_school_choices(
                $grantableSchools,
                array_values($studentsBySection[$sectionName] ?? []),
                array_values($savedBySection[$sectionId] ?? [])
            );
            $choiceIds = array_map(static fn (array $choice): int => (int) $choice['school_id'], $choices);
            foreach (professor_admin_section_school_choice_errors($sectionName, $postedBySection[$sectionId] ?? [], $choiceIds) as $choiceError) {
                $choiceErrors[] = $choiceError;
            }
        }
        if ($choiceErrors !== []) {
            return implode(' ', $choiceErrors);
        }
    }
    return professor_admin_scope_school_grant_decision($actorFull, $actorSchools, $submittedSchools, $directoryIds);
}

/**
 * @param list<array{section_id:int,school_id:int}> $sectionGrants
 * @return array<int,list<int>>
 */
function professor_admin_section_grant_post_map(array $sectionGrants): array
{
    $map = [];
    foreach ($sectionGrants as $grant) {
        if (!is_array($grant)) {
            continue;
        }
        $sectionId = (int) ($grant['section_id'] ?? 0);
        $schoolId = (int) ($grant['school_id'] ?? 0);
        if ($sectionId > 0 && $schoolId > 0) {
            $map[$sectionId][] = $schoolId;
        }
    }
    return $map;
}

/**
 * Section pairs and student rows currently stored for one account.
 * Null means the assignment tables could not be read.
 *
 * @return array{section_grants:list<array{section_id:int,school_id:int,granted_by:?int}>,student_grants:list<array{student_user_id:int,school_id:int,granted_by:?int}>}|null
 */
function professor_admin_fetch_scope_grant_rows(mysqli $conn, int $userId): ?array
{
    if ($userId <= 0 || !professor_admin_scope_tables_ready($conn)) {
        return null;
    }
    $sections = [];
    $students = [];
    $sq = mysqli_prepare(
        $conn,
        'SELECT section_id, school_id, granted_by FROM professor_admin_section_assignments WHERE user_id = ? ORDER BY section_id ASC, school_id ASC'
    );
    if (!$sq) {
        return null;
    }
    mysqli_stmt_bind_param($sq, 'i', $userId);
    if (!mysqli_stmt_execute($sq)) {
        mysqli_stmt_close($sq);
        return null;
    }
    $res = mysqli_stmt_get_result($sq);
    if (!$res) {
        mysqli_stmt_close($sq);
        return null;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $sectionId = (int) ($row['section_id'] ?? 0);
        $schoolId = (int) ($row['school_id'] ?? 0);
        if ($sectionId > 0 && $schoolId > 0) {
            $sections[] = [
                'section_id' => $sectionId,
                'school_id' => $schoolId,
                'granted_by' => professor_admin_preserved_granted_by($row),
            ];
        }
    }
    mysqli_stmt_close($sq);
    $st = mysqli_prepare(
        $conn,
        'SELECT student_user_id, school_id, granted_by FROM professor_admin_student_assignments WHERE user_id = ? ORDER BY student_user_id ASC'
    );
    if (!$st) {
        return null;
    }
    mysqli_stmt_bind_param($st, 'i', $userId);
    if (!mysqli_stmt_execute($st)) {
        mysqli_stmt_close($st);
        return null;
    }
    $res = mysqli_stmt_get_result($st);
    if (!$res) {
        mysqli_stmt_close($st);
        return null;
    }
    while ($row = mysqli_fetch_assoc($res)) {
        $studentId = (int) ($row['student_user_id'] ?? 0);
        $schoolId = (int) ($row['school_id'] ?? 0);
        if ($studentId > 0 && $schoolId > 0) {
            $students[] = [
                'student_user_id' => $studentId,
                'school_id' => $schoolId,
                'granted_by' => professor_admin_preserved_granted_by($row),
            ];
        }
    }
    mysqli_stmt_close($st);
    return ['section_grants' => $sections, 'student_grants' => $students];
}

/**
 * Keep a stored granted_by value. SQL NULL stays null. A missing value stays null.
 */
function professor_admin_preserved_granted_by(array $row): ?int
{
    if (!array_key_exists('granted_by', $row) || $row['granted_by'] === null) {
        return null;
    }
    return (int) $row['granted_by'];
}

/**
 * Build the scope rows to store.
 * A full actor replaces the target set with the submission.
 * A delegated actor can add, change, and remove only pairs and students inside
 * the actor's grantable scope. Rows outside that scope stay, including when
 * the form repeats them. A new section pair or student outside that scope is
 * rejected. Null means the write must not start.
 *
 * @param list<int> $actorSectionIds
 * @param list<int> $actorSchoolIds
 * @param list<int> $actorStudentIds
 * @param list<array{section_id:int,school_id:int,granted_by?:?int}> $existingSectionGrants
 * @param list<array{student_user_id:int,school_id:int,granted_by?:?int}> $existingStudentGrants
 * @param list<array{section_id:int,school_id:int}> $submittedSectionGrants
 * @param list<int> $submittedStudentIds
 * @param array<int,int> $submittedStudentSchools
 * @return array{section_grants:list<array{section_id:int,school_id:int,granted_by:?int}>,student_grants:list<array{student_user_id:int,school_id:int,granted_by:?int}>}|null
 */
function professor_admin_merge_scope_replacement(
    bool $actorFull,
    bool $scopeResolved,
    array $actorSectionIds,
    array $actorSchoolIds,
    array $actorStudentIds,
    array $existingSectionGrants,
    array $existingStudentGrants,
    array $submittedSectionGrants,
    array $submittedStudentIds,
    array $submittedStudentSchools,
    int $actorId
): ?array {
    if (!$actorFull && !$scopeResolved) {
        return null;
    }
    $submittedSections = [];
    foreach ($submittedSectionGrants as $grant) {
        if (!is_array($grant)) {
            continue;
        }
        $sectionId = (int) ($grant['section_id'] ?? 0);
        $schoolId = (int) ($grant['school_id'] ?? 0);
        if ($sectionId <= 0 || $schoolId <= 0) {
            continue;
        }
        $submittedSections[$sectionId . ':' . $schoolId] = [
            'section_id' => $sectionId,
            'school_id' => $schoolId,
            'granted_by' => $actorId,
        ];
    }
    $submittedStudentIds = professor_admin_normalize_id_list($submittedStudentIds);
    if ($actorFull) {
        $students = [];
        foreach ($submittedStudentIds as $studentId) {
            $schoolId = (int) ($submittedStudentSchools[$studentId] ?? 0);
            if ($schoolId <= 0) {
                return null;
            }
            $students[] = [
                'student_user_id' => $studentId,
                'school_id' => $schoolId,
                'granted_by' => $actorId,
            ];
        }
        return [
            'section_grants' => array_values($submittedSections),
            'student_grants' => $students,
        ];
    }

    $allowedSections = array_fill_keys(professor_admin_normalize_id_list($actorSectionIds), true);
    $allowedSchools = array_fill_keys(professor_admin_normalize_id_list($actorSchoolIds), true);
    $allowedStudents = array_fill_keys(professor_admin_normalize_id_list($actorStudentIds), true);
    $existingPairs = [];
    foreach ($existingSectionGrants as $grant) {
        if (!is_array($grant)) {
            continue;
        }
        $sectionId = (int) ($grant['section_id'] ?? 0);
        $schoolId = (int) ($grant['school_id'] ?? 0);
        if ($sectionId > 0 && $schoolId > 0) {
            $existingPairs[$sectionId . ':' . $schoolId] = $grant;
        }
    }
    $existingStudents = [];
    foreach ($existingStudentGrants as $grant) {
        if (!is_array($grant)) {
            continue;
        }
        $studentId = (int) ($grant['student_user_id'] ?? 0);
        $schoolId = (int) ($grant['school_id'] ?? 0);
        if ($studentId > 0 && $schoolId > 0) {
            $existingStudents[$studentId] = $grant;
        }
    }
    foreach ($submittedSections as $key => $grant) {
        $grantable = isset($allowedSections[$grant['section_id']]) && isset($allowedSchools[$grant['school_id']]);
        if (!$grantable && !isset($existingPairs[$key])) {
            return null;
        }
    }
    foreach ($submittedStudentIds as $studentId) {
        if (!isset($allowedStudents[$studentId]) && !isset($existingStudents[$studentId])) {
            return null;
        }
        if (isset($allowedStudents[$studentId]) && (int) ($submittedStudentSchools[$studentId] ?? 0) <= 0) {
            return null;
        }
    }

    $finalSections = [];
    foreach ($existingPairs as $key => $grant) {
        $sectionId = (int) $grant['section_id'];
        $schoolId = (int) $grant['school_id'];
        $grantable = isset($allowedSections[$sectionId]) && isset($allowedSchools[$schoolId]);
        if ($grantable) {
            continue;
        }
        $finalSections[$key] = [
            'section_id' => $sectionId,
            'school_id' => $schoolId,
            'granted_by' => professor_admin_preserved_granted_by($grant),
        ];
    }
    foreach ($submittedSections as $key => $grant) {
        $grantable = isset($allowedSections[$grant['section_id']]) && isset($allowedSchools[$grant['school_id']]);
        if ($grantable) {
            $finalSections[$key] = $grant;
        }
    }
    $finalStudents = [];
    foreach ($existingStudents as $studentId => $grant) {
        if (isset($allowedStudents[$studentId])) {
            continue;
        }
        $finalStudents[$studentId] = [
            'student_user_id' => $studentId,
            'school_id' => (int) $grant['school_id'],
            'granted_by' => professor_admin_preserved_granted_by($grant),
        ];
    }
    foreach ($submittedStudentIds as $studentId) {
        if (!isset($allowedStudents[$studentId])) {
            continue;
        }
        $finalStudents[$studentId] = [
            'student_user_id' => $studentId,
            'school_id' => (int) $submittedStudentSchools[$studentId],
            'granted_by' => $actorId,
        ];
    }
    return [
        'section_grants' => array_values($finalSections),
        'student_grants' => array_values($finalStudents),
    ];
}

/**
 * @param list<int> $sectionIds
 * @param list<int> $studentIds
 * @param list<array{section_id:int,school_id:int}> $sectionGrants
 */
function professor_admin_replace_scope_rows(mysqli $conn, int $targetId, array $sectionIds, array $studentIds, int $actorId, array $sectionGrants = []): bool
{
    $sectionIds = professor_admin_normalize_id_list($sectionIds);
    $studentIds = professor_admin_normalize_id_list($studentIds);
    $grants = professor_admin_posted_section_grants($sectionIds, professor_admin_section_grant_post_map($sectionGrants));
    if (!professor_admin_scope_tables_ready($conn)) {
        if (professor_admin_student_scope_restricted($conn, $actorId)) {
            return false;
        }
        return $sectionIds === [] && $studentIds === [];
    }
    $actorFull = !professor_admin_student_scope_restricted($conn, $actorId);
    $scopeResolved = false;
    $actorSectionIds = [];
    $actorSchoolIds = [];
    $actorStudentIds = [];
    $existingSections = [];
    $existingStudents = [];
    if (!$actorFull) {
        $scopeResolved = $actorId > 0
            && professor_admin_user_school_column_ready($conn)
            && professor_admin_scope_tables_ready($conn);
        if (!$scopeResolved) {
            return false;
        }
        $own = professor_admin_fetch_scope_ids($conn, $actorId);
        $stored = professor_admin_fetch_scope_grant_rows($conn, $targetId);
        $visibleStudentIds = null;
        if (is_array($own) && is_array($stored)) {
            $candidateStudents = $studentIds;
            foreach ($stored['student_grants'] as $grant) {
                $candidateStudents[] = (int) ($grant['student_user_id'] ?? 0);
            }
            $visibleStudentIds = professor_admin_visible_student_ids($conn, $actorId, $candidateStudents);
        }
        if (!professor_admin_delegated_scope_resolved($own, $stored, $visibleStudentIds)) {
            return false;
        }
        $actorSectionIds = $own['section_ids'];
        $actorSchoolIds = $own['school_ids'];
        $actorStudentIds = $visibleStudentIds;
        $existingSections = $stored['section_grants'];
        $existingStudents = $stored['student_grants'];
    }
    $studentSchools = professor_admin_student_directory_school_map($conn, $studentIds);
    if ($actorFull && count($studentSchools) !== count($studentIds)) {
        return false;
    }
    $plan = professor_admin_merge_scope_replacement(
        $actorFull,
        $scopeResolved,
        $actorSectionIds,
        $actorSchoolIds,
        $actorStudentIds,
        $existingSections,
        $existingStudents,
        $grants,
        $studentIds,
        $studentSchools,
        $actorId
    );
    if ($plan === null) {
        return false;
    }
    $delS = mysqli_prepare($conn, 'DELETE FROM professor_admin_section_assignments WHERE user_id = ?');
    $delU = mysqli_prepare($conn, 'DELETE FROM professor_admin_student_assignments WHERE user_id = ?');
    if (!$delS || !$delU) {
        if ($delS) {
            mysqli_stmt_close($delS);
        }
        if ($delU) {
            mysqli_stmt_close($delU);
        }
        return false;
    }
    mysqli_stmt_bind_param($delS, 'i', $targetId);
    mysqli_stmt_bind_param($delU, 'i', $targetId);
    $ok = mysqli_stmt_execute($delS) && mysqli_stmt_execute($delU);
    mysqli_stmt_close($delS);
    mysqli_stmt_close($delU);
    if (!$ok) {
        return false;
    }
    if ($plan['section_grants'] !== []) {
        $ins = mysqli_prepare($conn, 'INSERT INTO professor_admin_section_assignments (user_id, section_id, school_id, granted_by) VALUES (?, ?, ?, ?)');
        if (!$ins) {
            return false;
        }
        foreach ($plan['section_grants'] as $grant) {
            $sectionId = (int) $grant['section_id'];
            $schoolId = (int) $grant['school_id'];
            $grantedBy = $grant['granted_by'] === null ? null : (int) $grant['granted_by'];
            mysqli_stmt_bind_param($ins, 'iiii', $targetId, $sectionId, $schoolId, $grantedBy);
            if (!mysqli_stmt_execute($ins)) {
                mysqli_stmt_close($ins);
                return false;
            }
        }
        mysqli_stmt_close($ins);
    }
    if ($plan['student_grants'] !== []) {
        $ins = mysqli_prepare($conn, 'INSERT INTO professor_admin_student_assignments (user_id, student_user_id, school_id, granted_by) VALUES (?, ?, ?, ?)');
        if (!$ins) {
            return false;
        }
        foreach ($plan['student_grants'] as $grant) {
            $studentId = (int) $grant['student_user_id'];
            $schoolId = (int) $grant['school_id'];
            $grantedBy = $grant['granted_by'] === null ? null : (int) $grant['granted_by'];
            mysqli_stmt_bind_param($ins, 'iiii', $targetId, $studentId, $schoolId, $grantedBy);
            if (!mysqli_stmt_execute($ins)) {
                mysqli_stmt_close($ins);
                return false;
            }
        }
        mysqli_stmt_close($ins);
    }
    return true;
}

/**
 * @param list<int> $sectionIds
 * @return list<array{section_id:int,section_name:string,student_count:int}>
 */
function professor_admin_section_labels(mysqli $conn, array $sectionIds): array
{
    $sectionIds = professor_admin_normalize_id_list($sectionIds);
    if ($sectionIds === []) {
        return [];
    }
    $counts = function_exists('college_sections_student_counts') ? college_sections_student_counts($conn) : [];
    $in = implode(',', $sectionIds);
    $out = [];
    $q = mysqli_query($conn, "SELECT section_id, section_name FROM college_sections WHERE section_id IN ({$in}) ORDER BY section_name ASC");
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $name = (string) ($row['section_name'] ?? '');
            $out[] = [
                'section_id' => (int) ($row['section_id'] ?? 0),
                'section_name' => $name,
                'student_count' => (int) ($counts[trim($name)] ?? 0),
            ];
        }
        mysqli_free_result($q);
    }
    return $out;
}

/**
 * @param list<int> $studentIds
 * @return list<array{user_id:int,full_name:string,email:string,section:string}>
 */
function professor_admin_student_labels(mysqli $conn, array $studentIds): array
{
    $studentIds = professor_admin_normalize_id_list($studentIds);
    if ($studentIds === []) {
        return [];
    }
    $in = implode(',', $studentIds);
    $out = [];
    $schoolSelect = professor_admin_user_school_column_ready($conn)
        ? ', (SELECT school_name FROM college_schools paa_nm WHERE paa_nm.school_id = users.college_school_id AND users.college_school_id > 0 LIMIT 1) AS directory_school'
        : ", '' AS directory_school";
    $q = mysqli_query($conn, "SELECT user_id, full_name, email, section{$schoolSelect} FROM users WHERE user_id IN ({$in}) ORDER BY full_name ASC");
    if ($q) {
        while ($row = mysqli_fetch_assoc($q)) {
            $out[] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'full_name' => (string) ($row['full_name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'section' => trim((string) ($row['section'] ?? '')),
                'directory_school' => trim((string) ($row['directory_school'] ?? '')),
            ];
        }
        mysqli_free_result($q);
    }
    return $out;
}

/**
 * @param list<int> $sectionIds
 * @param list<int> $studentIds
 * @param list<array{section_id:int,school_id:int}> $sectionGrants
 */
function professor_admin_count_visible_students(mysqli $conn, array $sectionIds, array $studentIds, array $sectionGrants = []): int
{
    $sectionIds = professor_admin_normalize_id_list($sectionIds);
    $studentIds = professor_admin_normalize_id_list($studentIds);
    $grants = professor_admin_posted_section_grants($sectionIds, professor_admin_section_grant_post_map($sectionGrants));
    if ($grants === [] && $studentIds === []) {
        return 0;
    }
    if (!professor_admin_user_school_column_ready($conn)) {
        return 0;
    }
    $parts = [];
    foreach ($grants as $grant) {
        $sectionId = (int) $grant['section_id'];
        $schoolId = (int) $grant['school_id'];
        $parts[] = '(TRIM(u.section) COLLATE utf8mb4_unicode_ci = (SELECT section_name FROM college_sections WHERE section_id = ' . $sectionId . ' LIMIT 1)'
            . ' AND u.college_school_id = ' . $schoolId
            . ' AND EXISTS (SELECT 1 FROM college_schools paa_cnt WHERE paa_cnt.school_id = ' . $schoolId . '))';
    }
    if ($studentIds !== []) {
        $map = professor_admin_student_directory_school_map($conn, $studentIds);
        foreach ($studentIds as $studentId) {
            $schoolId = (int) ($map[$studentId] ?? 0);
            if ($schoolId <= 0) {
                continue;
            }
            $parts[] = '(u.user_id = ' . $studentId . ' AND u.college_school_id = ' . $schoolId
                . ' AND EXISTS (SELECT 1 FROM college_schools paa_cnt2 WHERE paa_cnt2.school_id = ' . $schoolId . '))';
        }
    }
    if ($parts === []) {
        return 0;
    }
    $sql = "SELECT COUNT(*) AS c FROM users u WHERE (u.role='college_student' OR (u.role='student' AND u.college_examination_access IN ('active','suspended'))) AND u.status<>'archived' AND u.college_school_id > 0 AND (" . implode(' OR ', $parts) . ')';
    $q = mysqli_query($conn, $sql);
    $count = 0;
    if ($q && ($row = mysqli_fetch_assoc($q))) {
        $count = (int) ($row['c'] ?? 0);
    }
    if ($q instanceof mysqli_result) {
        mysqli_free_result($q);
    }
    return $count;
}

/**
 * Alerts outside the allowed student ids are removed.
 * Full access returns every alert, including rows with no student id.
 *
 * @param list<array<string,mixed>> $alerts
 * @param list<int> $allowedUserIds
 * @return list<array<string,mixed>>
 */
function professor_admin_filter_alert_rows(array $alerts, array $allowedUserIds, bool $unrestricted): array
{
    if ($unrestricted) {
        return array_values($alerts);
    }
    $allowed = array_fill_keys(professor_admin_normalize_id_list($allowedUserIds), true);
    $out = [];
    foreach ($alerts as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = (int) ($row['user_id'] ?? 0);
        if ($id > 0 && isset($allowed[$id])) {
            $out[] = $row;
        }
    }
    return $out;
}

function professor_admin_attempt_timeline_allowed(bool $attemptOnExam, int $attemptStudentId, bool $studentVisible): bool
{
    return $attemptOnExam && $attemptStudentId > 0 && $studentVisible;
}

function college_upload_professor_may_read_submission(bool $ownsTask, bool $studentVisible): bool
{
    return $ownsTask && $studentVisible;
}

/**
 * The posted user id is not proof of the request. Authorization uses the
 * student stored on the request and task ownership.
 */
function college_upload_resubmission_actor_authorized(int $requestStudentId, int $postedUserId, bool $studentVisible, bool $taskOwned): bool
{
    if ($postedUserId < 0) {
        return false;
    }
    return $taskOwned && $requestStudentId > 0 && $studentVisible;
}

function professor_admin_school_rollback_denial(int $logStudentId, bool $studentVisible): ?string
{
    if ($logStudentId <= 0) {
        return 'That school assignment log was not found.';
    }
    if (!$studentVisible) {
        return 'That student is outside your assigned scope.';
    }
    return null;
}

/**
 * Full access keeps the existing roster total.
 * A restricted caller receives the intersection only.
 *
 * @param list<int> $rosterIds
 * @param list<int> $visibleIds
 */
function professor_admin_visible_roster_count(int $fullCount, array $rosterIds, array $visibleIds, bool $unrestricted): int
{
    if ($unrestricted) {
        return $fullCount;
    }
    return count(professor_admin_filter_ids_to_scope($rosterIds, $visibleIds, false));
}

/**
 * Off-page selections stay. A displayed student stays only when that row is checked.
 *
 * @param list<int> $preservedIds
 * @param list<int> $visibleIds
 * @param list<int> $checkedVisibleIds
 * @return list<int>
 */
function professor_admin_merge_picker_selection(array $preservedIds, array $visibleIds, array $checkedVisibleIds): array
{
    $visible = array_fill_keys(professor_admin_normalize_id_list($visibleIds), true);
    $checked = array_fill_keys(professor_admin_normalize_id_list($checkedVisibleIds), true);
    $out = [];
    foreach (professor_admin_normalize_id_list($preservedIds) as $id) {
        if (!isset($visible[$id])) {
            $out[] = $id;
        }
    }
    foreach (professor_admin_normalize_id_list($checkedVisibleIds) as $id) {
        if (isset($visible[$id]) && isset($checked[$id])) {
            $out[] = $id;
        }
    }
    return professor_admin_normalize_id_list($out);
}

/**
 * Same section name is not enough. Both school ids must be known and equal.
 * Queries apply the same rule with users.college_school_id and the stored assignment school_id.
 */
function professor_admin_section_school_match(bool $sameSectionName, int $studentSchoolId, int $assignmentSchoolId): bool
{
    return $sameSectionName
        && $studentSchoolId > 0
        && $assignmentSchoolId > 0
        && $studentSchoolId === $assignmentSchoolId;
}

function professor_admin_scope_picker_per_page(): int
{
    return 25;
}

/**
 * @return array{students:list<array<string,mixed>>,total:int,page:int,per_page:int,pages:int}
 */
function professor_admin_scope_picker_student_page(mysqli $conn, int $actorId, string $search, int $page, int $perPage = 0): array
{
    $perPage = $perPage > 0 ? min(50, $perPage) : professor_admin_scope_picker_per_page();
    $page = max(1, $page);
    $search = trim($search);
    if (function_exists('mb_substr')) {
        $search = mb_substr($search, 0, 100);
    } elseif (strlen($search) > 100) {
        $search = substr($search, 0, 100);
    }
    $empty = ['students' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'pages' => 1];
    $where = "(role='college_student' OR (role='student' AND college_examination_access IN ('active','suspended'))) AND status<>'archived'";
    $predicate = professor_admin_student_scope_predicate($conn, $actorId, '');
    if ($predicate !== null) {
        $where .= ' AND ' . $predicate;
    }
    $schoolColumn = professor_admin_user_school_column_ready($conn);
    if ($schoolColumn) {
        $where .= ' AND college_school_id > 0 AND EXISTS (SELECT 1 FROM college_schools paa_pick WHERE paa_pick.school_id = users.college_school_id)';
    } else {
        $where .= ' AND 0=1';
    }
    $types = '';
    $params = [];
    if ($search !== '') {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $like = '%' . $escaped . '%';
        $where .= " AND (full_name LIKE ? OR email LIKE ?) ESCAPE '\\\\'";
        $types = 'ss';
        $params = [$like, $like];
    }
    $countSql = 'SELECT COUNT(*) AS c FROM users WHERE ' . $where;
    $countSt = mysqli_prepare($conn, $countSql);
    $total = 0;
    if (!$countSt) {
        return $empty;
    }
    if ($types !== '') {
        mysqli_stmt_bind_param($countSt, $types, ...$params);
    }
    mysqli_stmt_execute($countSt);
    $countRow = mysqli_fetch_assoc(mysqli_stmt_get_result($countSt));
    $total = (int) ($countRow['c'] ?? 0);
    mysqli_stmt_close($countSt);
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;
    $schoolSelect = $schoolColumn
        ? ', college_school_id, (SELECT school_name FROM college_schools paa_nm WHERE paa_nm.school_id = users.college_school_id LIMIT 1) AS directory_school'
        : ', 0 AS college_school_id, \'\' AS directory_school';
    $listSql = 'SELECT user_id, full_name, email, section, student_number' . $schoolSelect . ' FROM users WHERE ' . $where
        . ' ORDER BY full_name ASC, user_id ASC LIMIT ? OFFSET ?';
    $listSt = mysqli_prepare($conn, $listSql);
    $students = [];
    if ($listSt) {
        $listTypes = $types . 'ii';
        $listParams = array_merge($params, [$perPage, $offset]);
        mysqli_stmt_bind_param($listSt, $listTypes, ...$listParams);
        mysqli_stmt_execute($listSt);
        $res = mysqli_stmt_get_result($listSt);
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $students[] = [
                'user_id' => (int) ($row['user_id'] ?? 0),
                'full_name' => (string) ($row['full_name'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'section' => trim((string) ($row['section'] ?? '')),
                'student_number' => trim((string) ($row['student_number'] ?? '')),
                'college_school_id' => (int) ($row['college_school_id'] ?? 0),
                'directory_school' => trim((string) ($row['directory_school'] ?? '')),
            ];
        }
        mysqli_stmt_close($listSt);
    }
    return [
        'students' => $students,
        'total' => $total,
        'page' => $page,
        'per_page' => $perPage,
        'pages' => $pages,
    ];
}

/**
 * Directory schools that currently have a non-archived college student
 * with this exact trimmed section name. college_sections has no school_id.
 *
 * @return array<string,array<int,int>>
 */
function professor_admin_section_name_school_ids(mysqli $conn): array
{
    if (!professor_admin_user_school_column_ready($conn)) {
        return [];
    }
    $map = [];
    $sql = "SELECT TRIM(u.section) AS section_name, u.college_school_id AS school_id
            FROM users u
            INNER JOIN college_schools s ON s.school_id = u.college_school_id
            WHERE u.college_school_id > 0
              AND u.section IS NOT NULL
              AND TRIM(u.section) <> ''
              AND u.status <> 'archived'
              AND (u.role = 'college_student' OR (u.role = 'student' AND u.college_examination_access IN ('active','suspended')))
            GROUP BY TRIM(u.section), u.college_school_id";
    $result = mysqli_query($conn, $sql);
    if ($result instanceof mysqli_result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $name = trim((string) ($row['section_name'] ?? ''));
            $schoolId = (int) ($row['school_id'] ?? 0);
            if ($name !== '' && $schoolId > 0) {
                $map[$name][$schoolId] = $schoolId;
            }
        }
        mysqli_free_result($result);
    }
    return $map;
}

/**
 * @param list<array{section_id?:int,school_id?:int}> $grants
 * @return array<int,array<int,int>>
 */
function professor_admin_saved_section_school_ids(array $grants): array
{
    $map = [];
    foreach ($grants as $grant) {
        if (!is_array($grant)) {
            continue;
        }
        $sectionId = (int) ($grant['section_id'] ?? 0);
        $schoolId = (int) ($grant['school_id'] ?? 0);
        if ($sectionId > 0 && $schoolId > 0) {
            $map[$sectionId][$schoolId] = $schoolId;
        }
    }
    return $map;
}

/**
 * A choice must be a directory school the actor may grant, and it must either
 * have a current student in the section or already be saved on the account.
 *
 * @param list<array{school_id?:int,school_name?:string}> $grantableSchools
 * @param list<int> $studentSchoolIds
 * @param list<int> $savedSchoolIds
 * @return list<array{school_id:int,school_name:string}>
 */
function professor_admin_merge_section_school_choices(array $grantableSchools, array $studentSchoolIds, array $savedSchoolIds): array
{
    $grantable = [];
    foreach ($grantableSchools as $school) {
        if (!is_array($school)) {
            continue;
        }
        $schoolId = (int) ($school['school_id'] ?? 0);
        $schoolName = trim((string) ($school['school_name'] ?? ''));
        if ($schoolId > 0 && $schoolName !== '') {
            $grantable[$schoolId] = $schoolName;
        }
    }
    $wanted = [];
    foreach (array_merge($studentSchoolIds, $savedSchoolIds) as $schoolId) {
        $schoolId = (int) $schoolId;
        if ($schoolId > 0) {
            $wanted[$schoolId] = $schoolId;
        }
    }
    $choices = [];
    foreach ($wanted as $schoolId) {
        if (!isset($grantable[$schoolId])) {
            continue;
        }
        $choices[] = ['school_id' => $schoolId, 'school_name' => $grantable[$schoolId]];
    }
    usort($choices, static fn (array $left, array $right): int => strcasecmp($left['school_name'], $right['school_name']));
    return $choices;
}

/**
 * @param list<array{school_id?:int,school_name?:string}> $choices
 * @param list<int> $selectedSchoolIds
 * @return array{mode:string,school_ids:list<int>,selected_ids:list<int>}
 */
function professor_admin_section_school_picker_state(array $choices, array $selectedSchoolIds): array
{
    $schoolIds = [];
    foreach ($choices as $choice) {
        if (!is_array($choice)) {
            continue;
        }
        $schoolId = (int) ($choice['school_id'] ?? 0);
        if ($schoolId > 0) {
            $schoolIds[$schoolId] = $schoolId;
        }
    }
    $schoolIds = array_values($schoolIds);
    if ($schoolIds === []) {
        return ['mode' => 'none', 'school_ids' => [], 'selected_ids' => []];
    }
    if (count($schoolIds) === 1) {
        return ['mode' => 'single', 'school_ids' => $schoolIds, 'selected_ids' => $schoolIds];
    }
    $selectedFlip = array_fill_keys(professor_admin_normalize_id_list($selectedSchoolIds), true);
    $selected = [];
    foreach ($schoolIds as $schoolId) {
        if (isset($selectedFlip[$schoolId])) {
            $selected[] = $schoolId;
        }
    }
    return ['mode' => 'multiple', 'school_ids' => $schoolIds, 'selected_ids' => $selected];
}

/**
 * @param list<int> $submittedSchoolIds
 * @param list<int> $choiceIds
 * @return list<string>
 */
function professor_admin_section_school_choice_errors(string $sectionName, array $submittedSchoolIds, array $choiceIds): array
{
    $name = trim($sectionName) !== '' ? trim($sectionName) : 'This section';
    $choices = array_fill_keys(professor_admin_normalize_id_list($choiceIds), true);
    $submitted = professor_admin_normalize_id_list($submittedSchoolIds);
    if ($choices === []) {
        return [$name . ' has no student with a valid directory school.'];
    }
    if ($submitted === []) {
        return ['Choose a directory school for ' . $name . '.'];
    }
    foreach ($submitted as $schoolId) {
        if (!isset($choices[$schoolId])) {
            return [$name . ' cannot be assigned to that directory school.'];
        }
    }
    return [];
}

/**
 * @param list<array{section_id?:int,school_id?:int}> $savedSectionGrants
 * @return array{sections:list<array<string,mixed>>,schools:list<array<string,mixed>>,students:list<array<string,mixed>>,student_total:int,student_page:int,student_pages:int,student_per_page:int}
 */
function professor_admin_scope_picker_catalog(mysqli $conn, int $actorId, string $search = '', int $page = 1, array $savedSectionGrants = []): array
{
    require_once __DIR__ . '/college_sections.php';
    college_sections_ensure_schema($conn);
    $counts = college_sections_student_counts($conn);
    $sections = [];
    $restricted = professor_admin_student_scope_restricted($conn, $actorId);
    $own = ['section_ids' => [], 'school_ids' => []];
    if ($restricted) {
        $loadedScope = professor_admin_fetch_scope_ids($conn, $actorId);
        if (is_array($loadedScope)) {
            $own = $loadedScope;
        }
    }
    $schools = professor_admin_directory_schools($conn);
    if ($restricted) {
        $allowedSchools = array_fill_keys($own['school_ids'], true);
        $schools = array_values(array_filter(
            $schools,
            static fn (array $row): bool => isset($allowedSchools[(int) ($row['school_id'] ?? 0)])
        ));
    }
    if ($restricted) {
        if ($own['section_ids'] !== []) {
            $in = implode(',', $own['section_ids']);
            $q = mysqli_query($conn, "SELECT section_id, section_name, status FROM college_sections WHERE section_id IN ({$in}) ORDER BY section_name ASC");
            if ($q) {
                while ($row = mysqli_fetch_assoc($q)) {
                    $name = (string) ($row['section_name'] ?? '');
                    $sections[] = [
                        'section_id' => (int) ($row['section_id'] ?? 0),
                        'section_name' => $name,
                        'status' => (string) ($row['status'] ?? ''),
                        'student_count' => (int) ($counts[trim($name)] ?? 0),
                    ];
                }
                mysqli_free_result($q);
            }
        }
    } else {
        foreach (college_sections_list($conn, false) as $row) {
            $name = (string) ($row['section_name'] ?? '');
            $sections[] = [
                'section_id' => (int) ($row['section_id'] ?? 0),
                'section_name' => $name,
                'status' => (string) ($row['status'] ?? ''),
                'student_count' => (int) ($counts[trim($name)] ?? 0),
            ];
        }
    }
    $savedBySection = professor_admin_saved_section_school_ids($savedSectionGrants);
    $studentsBySection = professor_admin_section_name_school_ids($conn);
    foreach ($sections as $index => $section) {
        $sectionName = trim((string) ($section['section_name'] ?? ''));
        $sectionId = (int) ($section['section_id'] ?? 0);
        $sections[$index]['school_choices'] = professor_admin_merge_section_school_choices(
            $schools,
            array_values($studentsBySection[$sectionName] ?? []),
            array_values($savedBySection[$sectionId] ?? [])
        );
    }
    $studentPage = professor_admin_scope_picker_student_page($conn, $actorId, $search, $page);
    return [
        'sections' => $sections,
        'schools' => $schools,
        'students' => $studentPage['students'],
        'student_total' => $studentPage['total'],
        'student_page' => $studentPage['page'],
        'student_pages' => $studentPage['pages'],
        'student_per_page' => $studentPage['per_page'],
    ];
}
