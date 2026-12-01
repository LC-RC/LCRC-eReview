<?php
/**
 * Authentication Helper Functions
 * Provides consistent authentication and authorization checks
 */

require_once 'db.php';
require_once __DIR__ . '/includes/url_helpers.php';

// Restore session from Remember Me cookie if not logged in
if (!isset($_SESSION['user_id']) && isset($_COOKIE['ereview_rm'])) {
    require_once __DIR__ . '/remember_me.php';
    loginFromRememberMe();
}

if (isset($_SESSION['user_id'])) {
    touchUserPresence((int)$_SESSION['user_id']);
}

// Central LMS student session gate: status / grant / access_end / archived.
// Runs for every auth.php include (pages + AJAX/messaging APIs), not only requireRole().
if (isset($_SESSION['user_id'], $_SESSION['role']) && $_SESSION['role'] === 'student') {
    require_once __DIR__ . '/includes/platform_access.php';
    if (function_exists('ereview_enforce_lms_student_session')) {
        ereview_enforce_lms_student_session();
    }
}
// Native college students are not covered by the LMS gate. Re-check archive/login eligibility.
if (isset($_SESSION['user_id'], $_SESSION['role']) && $_SESSION['role'] === 'college_student') {
    require_once __DIR__ . '/includes/platform_access.php';
    if (function_exists('ereview_enforce_college_student_session')) {
        ereview_enforce_college_student_session();
    }
}
// Professor Admin sessions are re-checked on every include, including login and APIs.
// A disabled, deleted, or unresolved account is signed out before the page runs.
if (isset($_SESSION['user_id'], $_SESSION['role']) && $_SESSION['role'] === 'professor_admin') {
    require_once __DIR__ . '/examination/includes/professor_admin_permissions.php';
    professor_admin_assert_enabled();
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

/**
 * Staff roles: full back-office access (skip student-style access window rules where applied).
 * @param string|null $role
 * @return bool
 */
function isStaffRole($role) {
    return $role === 'admin' || $role === 'professor_admin';
}

/**
 * Dashboard URL for a given role (used after login).
 * @param string|null $role
 * @return string
 */
function dashboardUrlForRole($role) {
    switch ($role) {
        case 'admin':
            return ereview_url('admin_dashboard');
        case 'professor_admin':
            return ereview_url('professor_admin_dashboard');
        case 'college_student':
            return ereview_url('college_student_dashboard');
        case 'student':
        default:
            return ereview_url('student_dashboard');
    }
}

/**
 * Check if user has a specific role
 * @param string $role Role to check (admin, student, college_student, professor_admin)
 * @return bool
 */
function hasRole($role) {
    return isLoggedIn() && $_SESSION['role'] === $role;
}

/**
 * Require login - redirect to index if not logged in
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['error'] = 'Please login to access this page.';
        ereview_redirect('index');
    }
    if ((string) ($_SESSION['role'] ?? '') === 'professor_admin') {
        require_once __DIR__ . '/examination/includes/professor_admin_permissions.php';
        professor_admin_assert_enabled();
    }
}

/**
 * Require specific role - redirect if user doesn't have the role
 * @param string $role Required role
 */
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        $_SESSION['error'] = 'You do not have permission to access this page.';
        ereview_redirect('index');
        exit;
    }
    // LMS students: re-check status / access window / grants on every gated page
    // (including AJAX). Prevents archived/expired sessions from lingering.
    if ($role === 'student') {
        require_once __DIR__ . '/includes/platform_access.php';
        if (function_exists('ereview_enforce_lms_student_session')) {
            ereview_enforce_lms_student_session();
        }
    }
    if ($role === 'college_student') {
        require_once __DIR__ . '/includes/platform_access.php';
        if (function_exists('ereview_enforce_college_student_session')) {
            ereview_enforce_college_student_session();
        }
    }
    if ($role === 'professor_admin') {
        require_once __DIR__ . '/examination/includes/professor_admin_permissions.php';
        professor_admin_assert_enabled();
    }
}

/**
 * Require admin role + optional page ACL key (see includes/admin_acl.php).
 * @param string|null $pageKey Null = auto-detect from current script basename
 */
function requireAdminPage($pageKey = null) {
    require_once __DIR__ . '/includes/admin_acl.php';
    admin_acl_require_page($pageKey);
}

/**
 * Get current user ID
 * @return int|null
 */
function getCurrentUserId() {
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
}

/**
 * Get current user role
 * @return string|null
 */
function getCurrentUserRole() {
    return $_SESSION['role'] ?? null;
}

/**
 * Verify user session is still valid in database
 * @return bool
 */
function verifySession() {
    global $conn;
    
    if (!isLoggedIn()) {
        return false;
    }
    
    $userId = getCurrentUserId();
    require_once __DIR__ . '/includes/platform_access.php';
    $user = ereview_user_load_platform_row($conn, (int) $userId);
    
    if (!$user || $user['role'] !== $_SESSION['role']) {
        return false;
    }
    
    if (!isStaffRole($user['role'])) {
        $gate = ereview_user_can_authenticate($conn, $user);
        if (empty($gate['ok'])) {
            return false;
        }
    }

    if ((string) ($user['role'] ?? '') === 'professor_admin') {
        require_once __DIR__ . '/examination/includes/professor_admin_permissions.php';
        if (!professor_admin_login_allowed($conn, (int) $userId)) {
            return false;
        }
    }

    return true;
}

/**
 * Post-login URL for learners (portal-aware). Staff use dashboardUrlForRole().
 */
function ereview_resolve_post_login_url(mysqli $conn, array $user): string {
    require_once __DIR__ . '/includes/platform_access.php';
    $role = (string) ($user['role'] ?? '');
    if (isStaffRole($role)) {
        return dashboardUrlForRole($role);
    }
    return ereview_user_post_login_url($conn, (int) ($user['user_id'] ?? 0), $user);
}

/**
 * Generate CSRF token
 * @return string
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 * @param string $token Token to verify
 * @return bool
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sanitize output for HTML
 * @param string $string String to sanitize
 * @return string
 */
function h($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitize integer input
 * @param mixed $value Value to sanitize
 * @param int $default Default value if invalid
 * @return int
 */
function sanitizeInt($value, $default = 0) {
    $int = filter_var($value, FILTER_VALIDATE_INT);
    return $int !== false ? $int : $default;
}

// (presence helper functions for admin dashboard are defined in admin-specific files)

/**
 * Detect optional presence columns in users table.
 * @return array{is_online:bool,last_seen_at:bool,last_logout_at:bool}
 */
function getUserPresenceColumns() {
    static $cols = null;
    if ($cols !== null) {
        return $cols;
    }
    global $conn;
    require_once __DIR__ . '/includes/schema_introspection.php';
    $cols = [
        'is_online' => ereview_schema_column_exists($conn, 'users', 'is_online'),
        'last_seen_at' => ereview_schema_column_exists($conn, 'users', 'last_seen_at'),
        'last_logout_at' => ereview_schema_column_exists($conn, 'users', 'last_logout_at'),
    ];
    return $cols;
}

/**
 * Set explicit online/offline state for a user when supported.
 * Safe no-op if presence columns do not exist.
 * @param int $userId
 * @param bool $isOnline
 */
function setUserPresenceStatus($userId, $isOnline) {
    global $conn;
    $uid = (int)$userId;
    if ($uid <= 0) return;

    $cols = getUserPresenceColumns();
    $sets = [];
    if ($cols['is_online']) $sets[] = "is_online=" . ($isOnline ? "1" : "0");
    if ($cols['last_seen_at'] && $isOnline) $sets[] = "last_seen_at=NOW()";
    if ($cols['last_logout_at'] && !$isOnline) $sets[] = "last_logout_at=NOW()";
    if (!$sets) return;

    @mysqli_query($conn, "UPDATE users SET " . implode(', ', $sets) . " WHERE user_id=" . $uid . " LIMIT 1");
}

/**
 * Touch current user presence with throttling.
 * @param int $userId
 */
function touchUserPresence($userId) {
    $uid = (int)$userId;
    if ($uid <= 0) return;

    $lastTouch = (int)($_SESSION['presence_last_touch'] ?? 0);
    if ($lastTouch > 0 && (time() - $lastTouch) < 60) {
        return; // Avoid writing on every request.
    }
    setUserPresenceStatus($uid, true);
    $_SESSION['presence_last_touch'] = time();
}

/**
 * Release the PHP session write lock after session mutations for this request are done.
 * $_SESSION remains readable in-memory; later writes will not persist unless session is restarted.
 * Safe on read-heavy LMS/admin GET paths and JSON poll endpoints.
 */
function ereview_release_session_lock(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}
