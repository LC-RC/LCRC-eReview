<?php
/**
 * Phase 3B batch 1: account-state resolution.
 * Decisions run without a database. MySQL prepare/execute/result calls are not issued.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function paa_state_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function paa_state_denied(array $state): bool
{
    return ($state['mode'] ?? '') !== 'legacy_full'
        && ($state['mode'] ?? '') !== 'full'
        && ($state['resolved'] ?? true) === false
        && empty($state['enabled'])
        && ($state['keys'] ?? ['sentinel']) === []
        && !professor_admin_state_allows($state, 'dashboard.view')
        && !professor_admin_state_allows($state, 'examinations.edit');
}

$missing = professor_admin_interpret_account_read('', null);
paa_state_check(
    $fails,
    $passes,
    'successful account lookup with no row stays legacy_full',
    ($missing['mode'] ?? '') === 'legacy_full'
    && !empty($missing['enabled'])
    && !empty($missing['resolved'])
    && empty($missing['row'])
    && professor_admin_state_allows($missing, 'examinations.delete')
    && professor_admin_state_allows($missing, 'dashboard.view')
);

$full = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1]);
$fullKeys = professor_admin_all_keys();
$fullAllows = true;
foreach ($fullKeys as $key) {
    if (!professor_admin_state_allows($full, $key)) {
        $fullAllows = false;
        break;
    }
}
paa_state_check(
    $fails,
    $passes,
    'successful full account lookup keeps full access',
    ($full['mode'] ?? '') === 'full'
    && !empty($full['enabled'])
    && !empty($full['resolved'])
    && !empty($full['row'])
    && ($full['keys'] ?? []) === $fullKeys
    && $fullAllows
    && !professor_admin_state_allows(
        professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 0]),
        'dashboard.view'
    )
);

$standardKeys = professor_admin_standard_teacher_keys();
$delegatedEmpty = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    true,
    []
);
$emptyAllowsStandard = true;
foreach ($standardKeys as $key) {
    if (!professor_admin_state_allows($delegatedEmpty, $key)) {
        $emptyAllowsStandard = false;
        break;
    }
}
paa_state_check(
    $fails,
    $passes,
    'delegated account with no permission rows uses the standard teacher keys',
    ($delegatedEmpty['mode'] ?? '') === 'delegated'
    && !empty($delegatedEmpty['enabled'])
    && !empty($delegatedEmpty['resolved'])
    && ($delegatedEmpty['keys'] ?? []) === $standardKeys
    && $emptyAllowsStandard
    && !professor_admin_state_allows($delegatedEmpty, 'students.manage')
    && !professor_admin_state_allows($delegatedEmpty, 'examinations.edit')
);

$delegatedKeys = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    true,
    ['students.view', 'students.manage', 'not.a.real.key']
);
paa_state_check(
    $fails,
    $passes,
    'delegated account uses the standard keys instead of the stored rows',
    ($delegatedKeys['mode'] ?? '') === 'delegated'
    && !empty($delegatedKeys['resolved'])
    && ($delegatedKeys['keys'] ?? []) === $standardKeys
    && professor_admin_state_allows($delegatedKeys, 'students.view')
    && professor_admin_state_allows($delegatedKeys, 'examinations.view')
    && !professor_admin_state_allows($delegatedKeys, 'students.manage')
);

foreach (['prepare', 'execute', 'result'] as $failure) {
    $denied = professor_admin_interpret_account_read($failure, ['access_mode' => 'full', 'is_enabled' => 1]);
    paa_state_check(
        $fails,
        $passes,
        'account query ' . $failure . ' failure is denied',
        paa_state_denied($denied)
    );
}

$keyFailure = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    false,
    ['students.view']
);
paa_state_check(
    $fails,
    $passes,
    'delegated permission-key query failure is denied',
    paa_state_denied($keyFailure)
    && ($keyFailure['mode'] ?? '') === 'unresolved'
);

$unresolved = professor_admin_unresolved_account_state();
$source = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$requireStart = strpos($source, 'function professor_admin_require(');
$requireEnd = strpos($source, 'function professor_admin_grantable_keys(');
$requireBody = $requireStart !== false && $requireEnd !== false
    ? substr($source, $requireStart, $requireEnd - $requireStart)
    : '';
$canStart = strpos($source, 'function professor_admin_can(');
$canEnd = strpos($source, 'function professor_admin_login_allowed(');
$canBody = $canStart !== false && $canEnd !== false
    ? substr($source, $canStart, $canEnd - $canStart)
    : '';
$queryStart = strpos($source, 'function professor_admin_query_account_row(');
$queryEnd = strpos($source, 'function professor_admin_finish_account_probe(');
$queryBody = $queryStart !== false && $queryEnd !== false
    ? substr($source, $queryStart, $queryEnd - $queryStart)
    : '';
$loadStart = strpos($source, 'function professor_admin_load_state(');
$loadEnd = strpos($source, 'function professor_admin_read_permission_keys(');
$loadBody = $loadStart !== false && $loadEnd !== false
    ? substr($source, $loadStart, $loadEnd - $loadStart)
    : '';
$prepareAt = strpos($queryBody, "\$failure = 'prepare';");
$executeAt = strpos($queryBody, "\$failure = 'execute';");
$resultAt = strpos($queryBody, "\$failure = 'result';");
$interpretAt = strpos($loadBody, 'professor_admin_interpret_account_read(');
$queryCallAt = strpos($loadBody, 'professor_admin_query_account_row(');
paa_state_check(
    $fails,
    $passes,
    'professor_admin_require() denies an unresolved account state',
    paa_state_denied($unresolved)
    && strpos($requireBody, 'professor_admin_can(') !== false
    && strpos($requireBody, 'professor_admin_deny(') !== false
    && strpos($requireBody, 'professor_admin_can(') < strpos($requireBody, 'professor_admin_deny(')
    && strpos($canBody, 'professor_admin_state_allows(') !== false
    && $prepareAt !== false
    && $executeAt !== false
    && $resultAt !== false
    && $queryCallAt !== false
    && $interpretAt !== false
    && $queryCallAt < $interpretAt
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
