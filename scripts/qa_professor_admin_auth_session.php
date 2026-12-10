<?php
/**
 * Include-time Professor Admin session gate.
 * Source order and pure account decisions. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function auth_session_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function auth_session_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

$auth = auth_session_src('auth.php');
$login = auth_session_src('login.php');
$loginProcess = auth_session_src('login_process.php');
$remember = auth_session_src('remember_me.php');
$google = auth_session_src('google_callback.php');
$permissions = auth_session_src('examination/includes/professor_admin_permissions.php');
$redirects = auth_session_src('includes/url_helpers.php');

$preambleEnd = strpos($auth, 'function isLoggedIn()');
$preamble = $preambleEnd === false ? '' : substr($auth, 0, $preambleEnd);
$studentAt = strpos($preamble, "\$_SESSION['role'] === 'student'");
$collegeAt = strpos($preamble, "\$_SESSION['role'] === 'college_student'");
$professorAt = strpos($preamble, "\$_SESSION['role'] === 'professor_admin'");
$assertAt = strpos($preamble, 'professor_admin_assert_enabled()');
$dbAt = strpos($preamble, "require_once 'db.php'");
$rememberAt = strpos($preamble, 'loginFromRememberMe()');

auth_session_check(
    $fails,
    $passes,
    'auth.php re-checks an existing professor admin session before any page function',
    $dbAt !== false
    && $rememberAt !== false
    && $studentAt !== false
    && $collegeAt !== false
    && $professorAt !== false
    && $assertAt !== false
    && $dbAt < $professorAt
    && $rememberAt < $professorAt
    && $studentAt < $professorAt
    && $collegeAt < $professorAt
    && $professorAt < $assertAt
    && substr_count($preamble, 'professor_admin_assert_enabled()') === 1
);

$assertStart = strpos($permissions, 'function professor_admin_assert_enabled()');
$assertEnd = strpos($permissions, 'function professor_admin_landing_href(', $assertStart === false ? 0 : $assertStart);
$assertBody = ($assertStart !== false && $assertEnd !== false)
    ? substr($permissions, $assertStart, $assertEnd - $assertStart)
    : '';
$unsetAt = strpos($assertBody, "unset(");
$redirectAt = strpos($assertBody, "ereview_redirect('login')");
$exitAt = strpos($redirects, "exit;");
$redirectFn = strpos($redirects, 'function ereview_redirect(');

auth_session_check(
    $fails,
    $passes,
    'a denied professor admin session is cleared and the redirect exits',
    str_contains($assertBody, "\$_SESSION['user_id']")
    && str_contains($assertBody, "\$_SESSION['role']")
    && $unsetAt !== false
    && $redirectAt !== false
    && $unsetAt < $redirectAt
    && str_contains($assertBody, 'professor_admin_login_allowed(')
    && $redirectFn !== false
    && $exitAt !== false
    && $redirectFn < $exitAt
    && strpos($login, "require_once 'auth.php'") !== false
    && strpos($login, "require_once 'auth.php'") < strpos($login, 'if (isLoggedIn() && verifySession())')
);

$allowedEarly = strpos($assertBody, 'professor_admin_login_allowed(');
auth_session_check(
    $fails,
    $passes,
    'an allowed professor admin session returns before the session is cleared',
    $allowedEarly !== false
    && $unsetAt !== false
    && $allowedEarly < $unsetAt
    && str_contains($assertBody, 'return;')
);

$standard = professor_admin_standard_teacher_keys();
$enabledTeacher = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    true,
    []
);
$disabledTeacher = professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 0]);
$unresolvedTeacher = professor_admin_apply_permission_read(
    professor_admin_interpret_account_read('', ['access_mode' => 'delegated', 'is_enabled' => 1]),
    false,
    $standard
);
$failedAccount = professor_admin_interpret_account_read('prepare', ['access_mode' => 'full', 'is_enabled' => 1]);
$tombstone = professor_admin_tombstoned_account_state();
$full = professor_admin_interpret_account_read('', ['access_mode' => 'full', 'is_enabled' => 1]);
$legacy = professor_admin_interpret_account_read('', null);

auth_session_check(
    $fails,
    $passes,
    'a disabled or unresolved teacher is not login-allowed',
    empty($disabledTeacher['enabled'])
    && ($unresolvedTeacher['mode'] ?? '') === 'unresolved'
    && ($unresolvedTeacher['resolved'] ?? true) === false
    && empty($unresolvedTeacher['enabled'])
    && ($failedAccount['mode'] ?? '') === 'unresolved'
    && empty($failedAccount['enabled'])
    && ($failedAccount['mode'] ?? '') !== 'legacy_full'
    && empty($tombstone['enabled'])
    && ($tombstone['mode'] ?? '') === 'deleted'
);

auth_session_check(
    $fails,
    $passes,
    'an enabled teacher, full admin, and legacy-full account stay login-allowed',
    !empty($enabledTeacher['enabled'])
    && ($enabledTeacher['mode'] ?? '') === 'delegated'
    && ($enabledTeacher['keys'] ?? []) === $standard
    && !empty($full['enabled'])
    && ($full['mode'] ?? '') === 'full'
    && ($full['keys'] ?? []) === professor_admin_all_keys()
    && !empty($legacy['enabled'])
    && ($legacy['mode'] ?? '') === 'legacy_full'
    && ($legacy['keys'] ?? []) === professor_admin_all_keys()
);

auth_session_check(
    $fails,
    $passes,
    'student, college student, and plain admin sessions are outside the professor admin gate',
    !str_contains(substr($preamble, $professorAt, $assertAt - $professorAt), "=== 'student'")
    && !str_contains(substr($preamble, $professorAt, $assertAt - $professorAt), "=== 'college_student'")
    && !str_contains(substr($preamble, $professorAt, $assertAt - $professorAt), "=== 'admin'")
    && $studentAt !== false
    && $collegeAt !== false
);

$sessionAssign = "\$_SESSION['user_id'] = \$user['user_id']";
$beforePassword = substr($loginProcess, 0, (int) strpos($loginProcess, $sessionAssign));
$beforeMagic = substr($login, 0, (int) strpos($login, $sessionAssign));
$beforeRemember = substr($remember, 0, (int) strpos($remember, $sessionAssign));
$beforeGoogle = substr($google, 0, (int) strpos($google, $sessionAssign));
auth_session_check(
    $fails,
    $passes,
    'password, magic-link, remember-me, and Google sign-in still check before creating a session',
    str_contains($beforePassword, 'professor_admin_login_allowed')
    && str_contains($beforeMagic, 'professor_admin_login_allowed')
    && str_contains($beforeRemember, 'professor_admin_login_allowed')
    && str_contains($beforeGoogle, 'professor_admin_login_allowed')
    && str_contains($beforeRemember, 'clearRememberMeCookie()')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
