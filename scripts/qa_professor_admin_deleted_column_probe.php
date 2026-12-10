<?php
/**
 * deleted_at probe fallback decisions.
 * The MySQL driver is not invoked. Error 1054 is supplied to the pure chooser.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function probe_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

/** @param array{failure:string,row:?array} $chosen */
function probe_state(array $chosen): array
{
    return professor_admin_interpret_account_read(
        $chosen['failure'],
        $chosen['failure'] === '' ? $chosen['row'] : null
    );
}

$fullRow = ['access_mode' => 'full', 'is_enabled' => 1, 'deleted_at' => null];
$withDeleted = ['failure' => '', 'row' => $fullRow, 'errno' => 0];
$chosen = professor_admin_finish_account_probe(null, $withDeleted, null);
$state = probe_state($chosen);
probe_check(
    $fails,
    $passes,
    'a successful deleted_at query keeps an enabled full admin',
    $chosen['failure'] === ''
    && ($state['mode'] ?? '') === 'full'
    && !empty($state['enabled'])
    && ($state['resolved'] ?? false) === true
);

$unknownColumn = ['failure' => 'prepare', 'row' => null, 'errno' => 1054];
$noRow = ['failure' => '', 'row' => null, 'errno' => 0];
$fallbackFull = ['failure' => '', 'row' => ['access_mode' => 'full', 'is_enabled' => 1], 'errno' => 0];
$chosen = professor_admin_finish_account_probe(null, $unknownColumn, $noRow);
$legacy = probe_state($chosen);
$chosenFull = professor_admin_finish_account_probe(null, $unknownColumn, $fallbackFull);
$full = probe_state($chosenFull);
probe_check(
    $fails,
    $passes,
    'error 1054 uses the successful query without deleted_at',
    ($legacy['mode'] ?? '') === 'legacy_full'
    && !empty($legacy['enabled'])
    && ($full['mode'] ?? '') === 'full'
    && !empty($full['enabled'])
);

$fallbackFailed = ['failure' => 'execute', 'row' => null, 'errno' => 2002];
$chosen = professor_admin_finish_account_probe(null, $unknownColumn, $fallbackFailed);
$state = probe_state($chosen);
probe_check(
    $fails,
    $passes,
    'error 1054 followed by a failed fallback stays unresolved',
    $chosen['failure'] === 'execute'
    && ($state['mode'] ?? '') === 'unresolved'
    && empty($state['enabled'])
    && ($state['resolved'] ?? true) === false
    && ($state['mode'] ?? '') !== 'legacy_full'
);

$otherError = ['failure' => 'prepare', 'row' => null, 'errno' => 1045];
$chosen = professor_admin_finish_account_probe(null, $otherError, $fallbackFull);
$state = probe_state($chosen);
probe_check(
    $fails,
    $passes,
    'a non-1054 query error does not use the fallback',
    $chosen['failure'] === 'prepare'
    && ($state['mode'] ?? '') === 'unresolved'
    && ($state['mode'] ?? '') !== 'full'
);

$readFailed = professor_admin_finish_account_probe(true, ['failure' => 'result', 'row' => null, 'errno' => 0], $fallbackFull);
$state = probe_state($readFailed);
probe_check(
    $fails,
    $passes,
    'a failed account read stays unresolved',
    ($state['mode'] ?? '') === 'unresolved'
    && empty($state['enabled'])
    && ($state['mode'] ?? '') !== 'legacy_full'
);

$disabled = professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 0, 'deleted_at' => null]);
probe_check(
    $fails,
    $passes,
    'a disabled delegated account stays denied',
    ($disabled['mode'] ?? '') === 'delegated'
    && empty($disabled['enabled'])
    && ($disabled['resolved'] ?? false) === true
);

$tombstone = professor_admin_interpret_account_read('', [
    'access_mode' => 'delegated',
    'is_enabled' => 1,
    'deleted_at' => '2026-12-01 10:00:00',
]);
probe_check(
    $fails,
    $passes,
    'a tombstoned delegated account stays denied',
    ($tombstone['mode'] ?? '') === 'deleted'
    && empty($tombstone['enabled'])
    && professor_admin_row_is_tombstoned([
        'access_mode' => 'delegated',
        'is_enabled' => 1,
        'deleted_at' => '2026-12-01 10:00:00',
    ]) === true
);

$permissionFailed = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1, 'deleted_at' => null]),
    false,
    ['dashboard.view']
);
probe_check(
    $fails,
    $passes,
    'a failed delegated permission read stays unresolved',
    ($permissionFailed['mode'] ?? '') === 'unresolved'
    && empty($permissionFailed['enabled'])
    && ($permissionFailed['resolved'] ?? true) === false
);

$enabledFull = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1, 'deleted_at' => null]);
$legacyRow = professor_admin_interpret_account_read('', null);
probe_check(
    $fails,
    $passes,
    'an enabled full admin and a missing account row stay allowed',
    ($enabledFull['mode'] ?? '') === 'full'
    && !empty($enabledFull['enabled'])
    && ($legacyRow['mode'] ?? '') === 'legacy_full'
    && !empty($legacyRow['enabled'])
    && ($legacyRow['row'] ?? true) === false
);

$source = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$loadStart = strpos($source, 'function professor_admin_load_state(');
$loadEnd = strpos($source, 'function professor_admin_read_permission_keys(');
$loadBody = ($loadStart !== false && $loadEnd !== false) ? substr($source, $loadStart, $loadEnd - $loadStart) : '';
$probeStart = strpos($source, 'function professor_admin_deleted_column_ready(');
$probeEnd = strpos($source, 'function professor_admin_unresolved_account_state(');
$probeBody = ($probeStart !== false && $probeEnd !== false) ? substr($source, $probeStart, $probeEnd - $probeStart) : '';
probe_check(
    $fails,
    $passes,
    'load_state retries only after error 1054 and does not cache a failed column probe',
    str_contains($loadBody, 'professor_admin_query_account_row(')
    && str_contains($loadBody, 'professor_admin_finish_account_probe(')
    && str_contains($loadBody, '=== 1054')
    && strpos($loadBody, 'professor_admin_query_account_row(') < strpos($loadBody, '=== 1054')
    && strpos($loadBody, '=== 1054') < strpos($loadBody, 'professor_admin_finish_account_probe(')
    && !str_contains($loadBody, "if (\$deletedColumn === null) {\n        \$cache[\$userId] = professor_admin_unresolved_account_state();")
    && str_contains($probeBody, 'return null;')
    && strpos($probeBody, 'return null;') < strpos($probeBody, '$known = true;')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
echo "SQL error delivery was not executed against MySQL. The chooser received the error numbers directly.\n";
exit($fails === [] ? 0 : 1);
