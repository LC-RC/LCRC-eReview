<?php
/**
 * Phase 2 scope-replacement and Accounts navigation checks.
 * Pure decisions do not use a database.
 * Navigation checks insert fixture rows in a transaction on local ereview and roll them back.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function paa_scope_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function paa_scope_by($value): string
{
    return $value === null ? 'null' : (string) (int) $value;
}

function paa_scope_pairs(array $grants): array
{
    $out = [];
    foreach ($grants as $grant) {
        $out[] = (int) $grant['section_id'] . ':' . (int) $grant['school_id'] . ':' . paa_scope_by($grant['granted_by'] ?? null);
    }
    sort($out);
    return $out;
}

function paa_scope_students(array $grants): array
{
    $out = [];
    foreach ($grants as $grant) {
        $out[] = (int) $grant['student_user_id'] . ':' . (int) $grant['school_id'] . ':' . paa_scope_by($grant['granted_by'] ?? null);
    }
    sort($out);
    return $out;
}

$existingSections = [
    ['section_id' => 10, 'school_id' => 1, 'granted_by' => 3],
    ['section_id' => 99, 'school_id' => 5, 'granted_by' => 7],
];
$existingStudents = [
    ['student_user_id' => 4, 'school_id' => 1, 'granted_by' => 3],
    ['student_user_id' => 8, 'school_id' => 5, 'granted_by' => 7],
];

$preserved = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1],
    [4],
    $existingSections,
    $existingStudents,
    [],
    [],
    [],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'delegated manager keeps section and student grants outside their scope',
    is_array($preserved)
    && paa_scope_pairs($preserved['section_grants']) === ['99:5:7']
    && paa_scope_students($preserved['student_grants']) === ['8:5:7']
);

$changed = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1, 2],
    [4, 6],
    $existingSections,
    $existingStudents,
    [['section_id' => 10, 'school_id' => 2]],
    [6],
    [6 => 2],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'delegated manager can change and add grants inside their scope',
    is_array($changed)
    && paa_scope_pairs($changed['section_grants']) === ['10:2:20', '99:5:7']
    && paa_scope_students($changed['student_grants']) === ['6:2:20', '8:5:7']
);

$repeated = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1],
    [4],
    $existingSections,
    $existingStudents,
    [['section_id' => 10, 'school_id' => 1], ['section_id' => 99, 'school_id' => 5]],
    [8, 4],
    [4 => 1, 8 => 9],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'reposting an outside grant does not authorize or rewrite it',
    is_array($repeated)
    && paa_scope_pairs($repeated['section_grants']) === ['10:1:20', '99:5:7']
    && paa_scope_students($repeated['student_grants']) === ['4:1:20', '8:5:7']
);

$forgedSection = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1],
    [4],
    $existingSections,
    $existingStudents,
    [['section_id' => 11, 'school_id' => 1]],
    [],
    [],
    20
);
$forgedSchool = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1],
    [4],
    $existingSections,
    $existingStudents,
    [['section_id' => 10, 'school_id' => 99]],
    [],
    [],
    20
);
$forgedStudent = professor_admin_merge_scope_replacement(
    false,
    true,
    [10],
    [1],
    [4],
    $existingSections,
    $existingStudents,
    [],
    [12],
    [12 => 1],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'forged section, school mapping, and student are rejected',
    $forgedSection === null && $forgedSchool === null && $forgedStudent === null
);

$unresolved = professor_admin_merge_scope_replacement(
    false,
    false,
    [],
    [],
    [],
    $existingSections,
    $existingStudents,
    [],
    [],
    [],
    20
);
paa_scope_check($fails, $passes, 'unresolved delegated scope fails closed', $unresolved === null);

$emptyActorScope = [
    'section_ids' => [],
    'student_ids' => [],
    'section_grants' => [],
    'school_ids' => [],
];
$nullableSections = [
    ['section_id' => 99, 'school_id' => 5, 'granted_by' => null],
    ['section_id' => 10, 'school_id' => 1, 'granted_by' => 7],
];
$nullableStudents = [
    ['student_user_id' => 8, 'school_id' => 5, 'granted_by' => null],
    ['student_user_id' => 4, 'school_id' => 1, 'granted_by' => 7],
];
$emptyResolved = professor_admin_merge_scope_replacement(
    false,
    true,
    [],
    [],
    [],
    $nullableSections,
    $nullableStudents,
    [],
    [],
    [],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'successful empty actor scope keeps existing grants',
    professor_admin_delegated_scope_resolved($emptyActorScope, ['section_grants' => [], 'student_grants' => []], [])
    && is_array($emptyResolved)
    && paa_scope_pairs($emptyResolved['section_grants']) === ['10:1:7', '99:5:null']
    && paa_scope_students($emptyResolved['student_grants']) === ['4:1:7', '8:5:null']
);

$failedEmpty = professor_admin_merge_scope_replacement(
    false,
    false,
    [],
    [],
    [],
    $nullableSections,
    $nullableStudents,
    [],
    [],
    [],
    20
);
$failedNonempty = professor_admin_merge_scope_replacement(
    false,
    false,
    [],
    [],
    [],
    $nullableSections,
    $nullableStudents,
    [['section_id' => 10, 'school_id' => 1]],
    [4],
    [4 => 1],
    20
);
paa_scope_check(
    $fails,
    $passes,
    'failed actor scope lookup rejects an empty submission',
    $failedEmpty === null
    && !professor_admin_delegated_scope_resolved(null, ['section_grants' => [], 'student_grants' => []], [])
);
paa_scope_check(
    $fails,
    $passes,
    'failed actor scope lookup rejects a nonempty submission',
    $failedNonempty === null
    && !professor_admin_delegated_scope_resolved($emptyActorScope, null, [])
    && !professor_admin_delegated_scope_resolved($emptyActorScope, ['section_grants' => [], 'student_grants' => []], null)
);

paa_scope_check(
    $fails,
    $passes,
    'null granted_by stays null and a non-null value stays unchanged',
    professor_admin_preserved_granted_by(['granted_by' => null]) === null
    && professor_admin_preserved_granted_by(['granted_by' => 7]) === 7
    && professor_admin_preserved_granted_by([]) === null
);

$permissionSource = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$replaceStart = strpos($permissionSource, 'function professor_admin_replace_scope_rows');
$replaceEnd = strpos($permissionSource, 'function professor_admin_section_labels');
$replaceBody = $replaceStart !== false && $replaceEnd !== false
    ? substr($permissionSource, $replaceStart, $replaceEnd - $replaceStart)
    : '';
$guardAt = strpos($replaceBody, 'if (!professor_admin_delegated_scope_resolved');
$guardReturn = $guardAt === false ? false : strpos($replaceBody, 'return false;', $guardAt);
$deleteAt = strpos($replaceBody, 'DELETE FROM professor_admin_section_assignments');
$insertAt = strpos($replaceBody, 'INSERT INTO professor_admin_section_assignments');
paa_scope_check(
    $fails,
    $passes,
    'failed scope resolution returns before any scope DELETE or INSERT',
    $guardReturn !== false
    && $deleteAt !== false
    && $insertAt !== false
    && $guardReturn < $deleteAt
    && $deleteAt < $insertAt
    && strpos($replaceBody, "\$grantedBy = \$grant['granted_by'] === null ? null : (int) \$grant['granted_by'];") !== false
);

$createStart = strpos($permissionSource, 'function professor_admin_create_delegated');
$saveStart = strpos($permissionSource, 'function professor_admin_save_delegated_permissions');
$createBody = $createStart !== false && $saveStart !== false
    ? substr($permissionSource, $createStart, $saveStart - $createStart)
    : '';
$saveEnd = strpos($permissionSource, 'function professor_admin_set_enabled');
$saveBody = $saveStart !== false && $saveEnd !== false
    ? substr($permissionSource, $saveStart, $saveEnd - $saveStart)
    : '';
paa_scope_check(
    $fails,
    $passes,
    'create and save abort a failed scope lookup before the transaction',
    strpos($createBody, 'if ($actorScope === null)') !== false
    && strpos($createBody, 'mysqli_begin_transaction') !== false
    && strpos($createBody, 'if ($actorScope === null)') < strpos($createBody, 'mysqli_begin_transaction')
    && strpos($saveBody, 'if ($existingScope === null)') !== false
    && strpos($saveBody, 'if ($actorScope === null)') !== false
    && strpos($saveBody, 'mysqli_begin_transaction') !== false
    && strpos($saveBody, 'if ($actorScope === null)') < strpos($saveBody, 'mysqli_begin_transaction')
);

$fullCleared = professor_admin_merge_scope_replacement(
    true,
    false,
    [],
    [],
    [],
    $existingSections,
    $existingStudents,
    [['section_id' => 10, 'school_id' => 1]],
    [4],
    [4 => 1],
    3
);
paa_scope_check(
    $fails,
    $passes,
    'full account replaces the whole scope set',
    is_array($fullCleared)
    && paa_scope_pairs($fullCleared['section_grants']) === ['10:1:3']
    && paa_scope_students($fullCleared['student_grants']) === ['4:1:3']
);

paa_scope_check(
    $fails,
    $passes,
    'full account can clear every scope grant',
    professor_admin_merge_scope_replacement(true, false, [], [], [], $existingSections, $existingStudents, [], [], [], 3)
        === ['section_grants' => [], 'student_grants' => []]
);

paa_scope_check(
    $fails,
    $passes,
    'reposted outside student is not a new grant',
    professor_admin_scope_grant_decision(false, [10], [4], [], [8, 4], [8]) === null
    && professor_admin_scope_grant_decision(false, [10], [4], [], [12], [8]) !== null
    && professor_admin_scope_grant_decision(false, [10], [4], [11], [], []) !== null
    && professor_admin_scope_grant_decision(true, [], [], [99], [88]) === null
);

$navSample = [
    [
        'label' => 'Overview',
        'items' => [
            ['label' => 'Dashboard', 'href' => 'professor_admin_dashboard'],
            ['label' => 'Accounts', 'href' => 'professor_admin_accounts'],
        ],
    ],
    [
        'label' => 'Examination',
        'items' => [
            ['label' => 'Students', 'href' => 'professor_college_students'],
        ],
    ],
];

function paa_scope_hrefs(array $groups): array
{
    $hrefs = [];
    foreach ($groups as $group) {
        foreach ($group['items'] as $item) {
            $hrefs[] = (string) $item['href'];
        }
    }
    sort($hrefs);
    return $hrefs;
}

$dbFile = dirname(__DIR__) . '/db.local.php';
if (!is_file($dbFile)) {
    echo "SKIP  nullable granted_by bind (local connection file missing)\n";
} else {
    require_once $dbFile;
    mysqli_report(MYSQLI_REPORT_OFF);
    $probe = @mysqli_connect($host ?? '', $user ?? '', $pass ?? '', $db ?? '', 3306);
    if (!$probe instanceof mysqli || ($db ?? '') !== 'ereview' || ($host ?? '') !== '127.0.0.1') {
        echo "SKIP  nullable granted_by bind (local ereview connection unavailable)\n";
    } else {
        mysqli_set_charset($probe, 'utf8mb4');
        $bind = mysqli_prepare($probe, 'SELECT ? IS NULL AS is_null, ? AS kept');
        $boundNull = null;
        $boundSeven = 7;
        $bound = $bind
            && mysqli_stmt_bind_param($bind, 'ii', $boundNull, $boundSeven)
            && mysqli_stmt_execute($bind);
        $boundRow = $bound ? mysqli_fetch_assoc(mysqli_stmt_get_result($bind)) : null;
        if ($bind) {
            mysqli_stmt_close($bind);
        }
        paa_scope_check(
            $fails,
            $passes,
            'integer bind sends NULL and preserves 7',
            is_array($boundRow)
            && (int) ($boundRow['is_null'] ?? 0) === 1
            && (int) ($boundRow['kept'] ?? 0) === 7
        );
        mysqli_close($probe);
    }
}
if (getenv('PAA_SCOPE_NAV_DB') !== '1') {
    echo "SKIP  navigation visibility (database fixture disabled)\n";
} elseif (!is_file($dbFile)) {
    echo "SKIP  navigation visibility (local connection file missing)\n";
} else {
    require_once $dbFile;
    mysqli_report(MYSQLI_REPORT_OFF);
    $navConn = @mysqli_connect($host ?? '', $user ?? '', $pass ?? '', $db ?? '', 3306);
    if (!$navConn instanceof mysqli || ($db ?? '') !== 'ereview' || ($host ?? '') !== '127.0.0.1') {
        echo "SKIP  navigation visibility (local ereview connection unavailable)\n";
    } else {
        mysqli_set_charset($navConn, 'utf8mb4');
        $before = mysqli_query($navConn, 'SELECT user_id, access_mode, is_enabled, created_by, created_at, updated_at FROM professor_admin_accounts ORDER BY user_id');
        $beforeRows = [];
        while ($before && ($row = mysqli_fetch_assoc($before))) {
            $beforeRows[] = $row;
        }
        if (!mysqli_begin_transaction($navConn)) {
            echo "SKIP  navigation visibility (transaction was not started)\n";
        } else {
            $inserted = mysqli_query($navConn, "INSERT INTO professor_admin_accounts (user_id, access_mode, is_enabled, created_by) VALUES (910001, 'full', 1, NULL), (910002, 'delegated', 1, 910001), (910003, 'delegated', 1, 910001), (910004, 'delegated', 1, 910001)");
            $permsInserted = mysqli_query($navConn, "INSERT INTO professor_admin_permissions (user_id, permission_key, granted_by) VALUES (910002, 'professor_admins.view', 910001), (910003, 'students.view', 910001)");
            if (!$inserted || !$permsInserted) {
                echo "SKIP  navigation visibility (fixture rows were not inserted)\n";
            } else {
                professor_admin_tables_ready($navConn, true);
                professor_admin_state_cache_clear();
                $_SESSION['user_id'] = 910001;
                $fullNav = paa_scope_hrefs(professor_admin_filter_nav($navConn, $navSample));
                professor_admin_state_cache_clear();
                $_SESSION['user_id'] = 910002;
                $accountsNav = paa_scope_hrefs(professor_admin_filter_nav($navConn, $navSample));
                professor_admin_state_cache_clear();
                $_SESSION['user_id'] = 910003;
                $studentsNav = paa_scope_hrefs(professor_admin_filter_nav($navConn, $navSample));
                professor_admin_state_cache_clear();
                $_SESSION['user_id'] = 910004;
                $noneNav = paa_scope_hrefs(professor_admin_filter_nav($navConn, $navSample));
                paa_scope_check($fails, $passes, 'full account sees Accounts', $fullNav === ['professor_admin_accounts', 'professor_admin_dashboard', 'professor_college_students']);
                paa_scope_check($fails, $passes, 'Accounts permission shows Accounts only', $accountsNav === ['professor_admin_accounts']);
                paa_scope_check($fails, $passes, 'missing Accounts permission hides Accounts', $studentsNav === ['professor_college_students']);
                paa_scope_check($fails, $passes, 'delegated account with no keys sees no Accounts item', $noneNav === []);
            }
            mysqli_rollback($navConn);
        }
        mysqli_select_db($navConn, 'ereview');
        $after = mysqli_query($navConn, 'SELECT user_id, access_mode, is_enabled, created_by, created_at, updated_at FROM professor_admin_accounts ORDER BY user_id');
        $afterRows = [];
        while ($after && ($row = mysqli_fetch_assoc($after))) {
            $afterRows[] = $row;
        }
        $permAfter = mysqli_query($navConn, 'SELECT COUNT(*) AS c FROM professor_admin_permissions');
        $permRow = $permAfter ? mysqli_fetch_assoc($permAfter) : null;
        $scopeAfter = mysqli_query($navConn, 'SELECT (SELECT COUNT(*) FROM professor_admin_section_assignments) + (SELECT COUNT(*) FROM professor_admin_student_assignments) + (SELECT COUNT(*) FROM professor_admin_examination_assignments) AS c');
        $scopeRow = $scopeAfter ? mysqli_fetch_assoc($scopeAfter) : null;
        paa_scope_check(
            $fails,
            $passes,
            'real Professor Admin account row stayed unchanged',
            $beforeRows === $afterRows
            && count($afterRows) === 1
            && ($afterRows[0]['access_mode'] ?? '') === 'full'
            && (int) ($permRow['c'] ?? -1) === 0
            && (int) ($scopeRow['c'] ?? -1) === 0
        );
        mysqli_close($navConn);
    }
}

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
