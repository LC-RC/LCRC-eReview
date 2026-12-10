<?php
/**
 * Runtime permission set for an active delegated Teacher.
 * Decisions run without a database. Stored rows are inputs, not the authority.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function effective_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

/** @param list<string> $stored */
function effective_active_state(array $stored): array
{
    return professor_admin_apply_permission_read(
        professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
        true,
        $stored
    );
}

/**
 * @param list<string> $stored
 * @param array{mode?:string,enabled?:bool,keys?:list<string>,resolved?:bool} $state
 */
function effective_same_decision(array $stored, array $state, string $key): bool
{
    $mode = (string) ($state['mode'] ?? '');
    $enabled = !empty($state['enabled']);

    return professor_admin_access_allows($mode, $enabled, $stored, $key)
        === professor_admin_state_allows($state, $key);
}

$standard = professor_admin_standard_teacher_keys();
$extras = [
    'students.manage',
    'sections.view',
    'sections.manage',
    'uploads.view',
    'uploads.manage',
    'professor_admins.view',
    'professor_admins.create',
    'professor_admins.manage',
];
$examManagement = professor_admin_exam_management_keys();
$catalog = professor_admin_all_keys();

$withStandard = effective_active_state($standard);
$standardMatches = ($withStandard['keys'] ?? []) === $standard;
$standardAllowed = true;
foreach ($standard as $key) {
    if (!professor_admin_state_allows($withStandard, $key) || !professor_admin_access_allows('delegated', true, $standard, $key)) {
        $standardAllowed = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'an active teacher with the seven stored keys has exactly those permissions',
    ($withStandard['mode'] ?? '') === 'delegated'
    && !empty($withStandard['enabled'])
    && !empty($withStandard['resolved'])
    && $standardMatches
    && $standardAllowed
);

$withExtras = effective_active_state(array_merge($standard, $extras, $examManagement));
$extrasDenied = true;
foreach (array_merge($extras, $examManagement) as $key) {
    if (professor_admin_state_allows($withExtras, $key) || professor_admin_access_allows('delegated', true, array_merge($standard, $extras, $examManagement), $key)) {
        $extrasDenied = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'stored extra keys and examination-management keys are denied',
    ($withExtras['keys'] ?? []) === $standard
    && $extrasDenied
    && !professor_admin_access_allows('delegated', true, $extras, 'students.manage')
    && !professor_admin_access_allows('delegated', true, $examManagement, 'examinations.create')
    && !professor_admin_access_allows('delegated', true, $examManagement, 'examinations.edit')
    && !professor_admin_access_allows('delegated', true, $examManagement, 'examinations.delete')
    && !professor_admin_access_allows('delegated', true, $examManagement, 'examinations.publish')
);

$missingStored = ['dashboard.view'];
$withMissing = effective_active_state($missingStored);
$missingStillAllowed = true;
foreach ($standard as $key) {
    if (!professor_admin_state_allows($withMissing, $key) || !professor_admin_access_allows('delegated', true, $missingStored, $key)) {
        $missingStillAllowed = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'missing stored standard keys still resolve to the seven permissions',
    ($withMissing['keys'] ?? []) === $standard
    && $missingStillAllowed
    && professor_admin_access_allows('delegated', true, [], 'results.export')
);

$disabled = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 0]),
    true,
    array_merge($standard, $extras)
);
$disabledDenied = ($disabled['keys'] ?? ['sentinel']) === [];
foreach ($catalog as $key) {
    if (professor_admin_state_allows($disabled, $key) || professor_admin_access_allows('delegated', false, array_merge($standard, $extras), $key)) {
        $disabledDenied = false;
        break;
    }
}
effective_check($fails, $passes, 'a disabled teacher is denied every catalog permission', $disabledDenied && empty($disabled['enabled']));

$deleted = professor_admin_apply_permission_read(
    professor_admin_tombstoned_account_state(),
    true,
    array_merge($standard, $extras)
);
$deletedDenied = ($deleted['mode'] ?? '') === 'deleted' && ($deleted['keys'] ?? ['sentinel']) === [] && empty($deleted['enabled']);
foreach ($catalog as $key) {
    if (professor_admin_state_allows($deleted, $key) || professor_admin_access_allows('deleted', true, $standard, $key)) {
        $deletedDenied = false;
        break;
    }
}
effective_check($fails, $passes, 'a deleted teacher is denied every catalog permission', $deletedDenied);

$full = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1]);
$fullSame = true;
foreach ($catalog as $key) {
    if (!professor_admin_state_allows($full, $key) || !professor_admin_access_allows('full', true, [], $key)) {
        $fullSame = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'a full admin still has every catalog permission',
    ($full['mode'] ?? '') === 'full'
    && ($full['keys'] ?? []) === $catalog
    && professor_admin_effective_permission_keys('full', true) === $catalog
    && $fullSame
);

$legacy = professor_admin_interpret_account_read('', null);
$legacySame = true;
foreach ($catalog as $key) {
    if (!professor_admin_state_allows($legacy, $key) || !professor_admin_access_allows('legacy_full', true, [], $key)) {
        $legacySame = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'a legacy-full account still has every catalog permission',
    ($legacy['mode'] ?? '') === 'legacy_full'
    && ($legacy['keys'] ?? []) === $catalog
    && professor_admin_effective_permission_keys('legacy_full', true) === $catalog
    && $legacySame
    && ($legacy['mode'] ?? '') !== 'delegated'
);

$failedRead = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    false,
    $standard
);
$unresolved = professor_admin_unresolved_account_state();
$failedAccount = professor_admin_interpret_account_read('prepare', ['access_mode' => 'delegated', 'is_enabled' => 1]);
$unknownDenied = true;
foreach ($catalog as $key) {
    if (
        professor_admin_state_allows($failedRead, $key)
        || professor_admin_state_allows($unresolved, $key)
        || professor_admin_state_allows($failedAccount, $key)
        || professor_admin_access_allows('unknown', true, $catalog, $key)
        || professor_admin_access_allows('delegated', true, $catalog, '')
    ) {
        $unknownDenied = false;
        break;
    }
}
effective_check(
    $fails,
    $passes,
    'an unknown or unresolved account fails closed',
    $unknownDenied
    && ($failedRead['mode'] ?? '') === 'unresolved'
    && ($failedRead['resolved'] ?? true) === false
    && ($failedAccount['mode'] ?? '') === 'unresolved'
    && ($failedAccount['mode'] ?? '') !== 'legacy_full'
    && ($unresolved['mode'] ?? '') !== 'legacy_full'
    && professor_admin_effective_permission_keys('unknown', true) === []
    && professor_admin_effective_permission_keys('deleted', true) === []
    && professor_admin_effective_permission_keys('delegated', false) === []
);

$sameDecision = true;
foreach ([$withStandard, $withExtras, $withMissing, $disabled, $deleted, $full, $legacy, $failedRead, $unresolved] as $state) {
    $storedForState = is_array($state['keys'] ?? null) ? $state['keys'] : [];
    foreach ($catalog as $key) {
        if (!effective_same_decision($storedForState, $state, $key)) {
            $sameDecision = false;
            break 2;
        }
    }
}
$navAgrees = true;
foreach (professor_admin_nav_keys() as $href => $navKeys) {
    $routeVisible = false;
    $stateVisible = false;
    foreach ($navKeys as $key) {
        if (professor_admin_access_allows('delegated', true, array_merge($standard, $extras), $key)) {
            $routeVisible = true;
        }
        if (professor_admin_state_allows($withExtras, $key)) {
            $stateVisible = true;
        }
    }
    if ($routeVisible !== $stateVisible) {
        $navAgrees = false;
        break;
    }
    $expectVisible = in_array($href, ['professor_admin_dashboard', 'professor_college_students', 'professor_examinations', 'professor_examination_monitor'], true);
    if ($routeVisible !== $expectVisible) {
        $navAgrees = false;
        break;
    }
}
$source = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$requireBody = substr($source, (int) strpos($source, 'function professor_admin_require('), 500);
$canBody = substr($source, (int) strpos($source, 'function professor_admin_can('), 250);
$stateBody = substr($source, (int) strpos($source, 'function professor_admin_state_allows('), 500);
$navBody = substr($source, (int) strpos($source, 'function professor_admin_filter_nav('), 1200);
$accessBody = substr($source, (int) strpos($source, 'function professor_admin_access_allows('), 700);
effective_check(
    $fails,
    $passes,
    'direct route checks and navigation use the same effective permission decision',
    $sameDecision
    && $navAgrees
    && str_contains($requireBody, 'professor_admin_can(')
    && str_contains($canBody, 'professor_admin_state_allows(')
    && str_contains($stateBody, 'professor_admin_access_allows(')
    && str_contains($navBody, 'professor_admin_can(')
    && str_contains($accessBody, 'professor_admin_effective_permission_keys(')
    && !str_contains($accessBody, 'in_array($required, $keys, true)')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
