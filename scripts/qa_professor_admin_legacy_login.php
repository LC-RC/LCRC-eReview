<?php
/**
 * Legacy-full Professor Admin login requires a verified users.role.
 * Account states come from the real readers. Identity results are injected.
 * No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function legacy_login_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function legacy_login_src(string $relative): string
{
    $src = file_get_contents(dirname(__DIR__) . '/' . $relative);

    return is_string($src) ? $src : '';
}

function legacy_login_between(string $src, string $start, string $end): string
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
$delegated = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    true,
    []
);
$disabled = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 0]);
$deleted = professor_admin_interpret_account_read('', [
    'access_mode' => 'full',
    'is_enabled' => 1,
    'deleted_at' => '2026-12-10 09:00:00',
]);
$unresolved = professor_admin_interpret_account_read('execute', ['access_mode' => 'full', 'is_enabled' => 1]);

legacy_login_check(
    $fails,
    $passes,
    'a legacy Professor Admin with a verified users role may sign in',
    $legacy['mode'] === 'legacy_full'
    && $legacy['enabled'] === true
    && professor_admin_legacy_identity_verified(true, 'professor_admin') === true
    && professor_admin_login_allowed_decision(8, $legacy, true, 'professor_admin') === true
);
legacy_login_check(
    $fails,
    $passes,
    'legacy-full with an ordinary student role is denied',
    professor_admin_login_allowed_decision(8, $legacy, true, 'student') === false
    && professor_admin_login_allowed_decision(8, $legacy, true, 'college_student') === false
);
legacy_login_check(
    $fails,
    $passes,
    'legacy-full with a missing user is denied',
    professor_admin_login_allowed_decision(8, $legacy, true, null) === false
    && professor_admin_login_allowed_decision(8, $legacy, true, '') === false
);
legacy_login_check(
    $fails,
    $passes,
    'legacy-full with a failed identity query is denied',
    professor_admin_login_allowed_decision(8, $legacy, false, 'professor_admin') === false
    && professor_admin_login_allowed_decision(8, $legacy) === false
);
legacy_login_check(
    $fails,
    $passes,
    'a non-positive user id is denied even with a verified professor role',
    professor_admin_login_allowed_decision(0, $legacy, true, 'professor_admin') === false
    && professor_admin_login_allowed_decision(-3, $full, true, 'professor_admin') === false
);
legacy_login_check(
    $fails,
    $passes,
    'enabled full and delegated accounts stay allowed without an identity lookup',
    $full['mode'] === 'full'
    && professor_admin_login_allowed_decision(8, $full, false, null) === true
    && $delegated['mode'] === 'delegated'
    && $delegated['enabled'] === true
    && professor_admin_login_allowed_decision(8, $delegated, false, 'student') === true
);
legacy_login_check(
    $fails,
    $passes,
    'unresolved, disabled, and deleted accounts stay denied',
    $unresolved['mode'] === 'unresolved'
    && $unresolved['enabled'] === false
    && professor_admin_login_allowed_decision(8, $unresolved, true, 'professor_admin') === false
    && $disabled['enabled'] === false
    && professor_admin_login_allowed_decision(8, $disabled, true, 'professor_admin') === false
    && $deleted['mode'] === 'deleted'
    && professor_admin_login_allowed_decision(8, $deleted, true, 'professor_admin') === false
);

$permissions = legacy_login_src('examination/includes/professor_admin_permissions.php');
$loginBody = legacy_login_between(
    $permissions,
    'function professor_admin_login_allowed(',
    'function professor_admin_assert_enabled('
);
$readerBody = legacy_login_between(
    $permissions,
    'function professor_admin_read_legacy_user_role(',
    'function professor_admin_login_allowed_decision('
);
$assertBody = legacy_login_between(
    $permissions,
    'function professor_admin_assert_enabled(',
    'function professor_admin_landing_href('
);
$identityCall = strpos($loginBody, 'professor_admin_read_legacy_user_role($conn, $userId)');
$decisionCall = strpos($loginBody, 'professor_admin_login_allowed_decision($userId, $state, $identityLookupOk, $identityRole)');
legacy_login_check(
    $fails,
    $passes,
    'login uses the legacy identity read before allowing the session',
    str_contains($loginBody, "=== 'legacy_full'")
    && $identityCall !== false
    && $decisionCall !== false
    && $identityCall < $decisionCall
    && str_contains($readerBody, 'SELECT role FROM users WHERE user_id = ? LIMIT 1')
    && str_contains($readerBody, "mysqli_stmt_bind_param(\$stmt, 'i', \$userId)")
    && str_contains($assertBody, 'if ($uid > 0 && professor_admin_login_allowed($conn, $uid))')
    && str_contains($assertBody, 'unset(')
    && strpos($assertBody, 'professor_admin_login_allowed(') < strpos($assertBody, 'unset(')
);

$login = legacy_login_src('login.php');
$loginProcess = legacy_login_src('login_process.php');
$google = legacy_login_src('google_callback.php');
$remember = legacy_login_src('remember_me.php');
$auth = legacy_login_src('auth.php');
$sessionAssign = "\$_SESSION['user_id'] = \$user['user_id']";
legacy_login_check(
    $fails,
    $passes,
    'password, magic-link, Google, remember-me, and verifySession check before a Professor Admin session is used',
    str_contains(substr($loginProcess, 0, (int) strpos($loginProcess, $sessionAssign)), 'professor_admin_login_allowed')
    && str_contains(substr($login, 0, (int) strpos($login, $sessionAssign)), 'professor_admin_login_allowed')
    && str_contains(substr($google, 0, (int) strpos($google, $sessionAssign)), 'professor_admin_login_allowed')
    && str_contains(substr($remember, 0, (int) strpos($remember, $sessionAssign)), 'professor_admin_login_allowed')
    && str_contains($remember, 'clearRememberMeCookie()')
    && str_contains($auth, 'professor_admin_assert_enabled()')
    && str_contains($auth, 'if (!professor_admin_login_allowed($conn, (int) $userId))')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
