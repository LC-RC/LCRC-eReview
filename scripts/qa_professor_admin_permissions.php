<?php
/**
 * Professor Admin permission checks.
 * Pure decisions run without a database.
 * Optional isolated integration: set PROFACL_TEST_HOST, PROFACL_TEST_USER,
 * PROFACL_TEST_PASS, and PROFACL_TEST_DB. PROFACL_TEST_DB must not be ereview.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function paa_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

paa_check($fails, $passes, 'full allows every catalog key', (function (): bool {
    foreach (professor_admin_all_keys() as $key) {
        if (!professor_admin_access_allows('full', true, [], $key)) {
            return false;
        }
    }
    return true;
})());

paa_check(
    $fails,
    $passes,
    'missing account row decision stays full',
    professor_admin_access_allows('legacy_full', true, [], 'examinations.delete')
);

paa_check(
    $fails,
    $passes,
    'delegated monitoring.view allows monitoring.view',
    professor_admin_access_allows('delegated', true, ['monitoring.view'], 'monitoring.view')
);

paa_check(
    $fails,
    $passes,
    'monitoring.view cannot edit examinations',
    !professor_admin_access_allows('delegated', true, ['monitoring.view'], 'examinations.edit')
);

paa_check(
    $fails,
    $passes,
    'monitoring.view cannot publish',
    !professor_admin_access_allows('delegated', true, ['monitoring.view'], 'examinations.publish')
);

paa_check(
    $fails,
    $passes,
    'a missing monitoring.export row still allows the standard export permission',
    professor_admin_access_allows('delegated', true, ['monitoring.view'], 'monitoring.export')
    && professor_admin_access_allows('delegated', true, [], 'monitoring.export')
);

paa_check(
    $fails,
    $passes,
    'an active delegated teacher with no stored keys still has the standard permissions',
    professor_admin_access_allows('delegated', true, [], 'dashboard.view')
    && professor_admin_access_allows('delegated', true, [], 'monitoring.view')
    && !professor_admin_access_allows('delegated', true, [], 'students.manage')
    && !professor_admin_access_allows('delegated', true, [], 'examinations.edit')
);

paa_check(
    $fails,
    $passes,
    'disabled full account is denied',
    !professor_admin_access_allows('full', false, professor_admin_all_keys(), 'dashboard.view')
);

paa_check(
    $fails,
    $passes,
    'revoked permission is denied on the next decision',
    !professor_admin_access_allows('delegated', false, ['monitoring.view'], 'monitoring.view')
);

paa_check(
    $fails,
    $passes,
    'delegated actor cannot grant a key they lack',
    professor_admin_submitted_keys_allowed(
        ['monitoring.view', 'examinations.edit'],
        ['monitoring.view'],
        false
    ) !== null
);

paa_check(
    $fails,
    $passes,
    'delegated actor can grant a key they have',
    professor_admin_submitted_keys_allowed(['monitoring.view'], ['monitoring.view'], false) === null
);

paa_check(
    $fails,
    $passes,
    'existing higher key is preserved rather than treated as a new grant',
    professor_admin_submitted_keys_allowed(
        ['examinations.edit'],
        ['monitoring.view'],
        false,
        ['examinations.edit']
    ) === null
);

$preserved = professor_admin_resolve_saved_keys(
    ['examinations.edit', 'monitoring.view'],
    ['monitoring.view'],
    ['monitoring.view'],
    false
);
sort($preserved);
paa_check(
    $fails,
    $passes,
    'delegated save keeps keys the actor cannot grant',
    $preserved === ['examinations.edit', 'monitoring.view']
);

$stripped = professor_admin_resolve_saved_keys(
    ['examinations.edit', 'monitoring.view'],
    [],
    ['monitoring.view'],
    false
);
paa_check(
    $fails,
    $passes,
    'delegated actor cannot remove a key they cannot grant',
    $stripped === ['examinations.edit']
);

paa_check(
    $fails,
    $passes,
    'full actor replaces the permission set',
    professor_admin_resolve_saved_keys(['monitoring.view', 'examinations.edit'], ['dashboard.view'], [], true) === ['dashboard.view']
);

paa_check(
    $fails,
    $passes,
    'delegated actor cannot change their own account',
    professor_admin_target_manage_block('delegated', true, 9, 9, true) !== null
);

paa_check(
    $fails,
    $passes,
    'delegated actor cannot modify a full-access account',
    professor_admin_target_manage_block('full', true, 2, 9, true) !== null
);

paa_check(
    $fails,
    $passes,
    'missing account row cannot be edited into a restriction',
    professor_admin_target_manage_block(null, false, 2, 9, true) !== null
);

paa_check(
    $fails,
    $passes,
    'delegated actor without manage cannot disable an account',
    professor_admin_target_manage_block('delegated', true, 2, 9, false) !== null
);

paa_check(
    $fails,
    $passes,
    'another delegated account can be managed',
    professor_admin_target_manage_block('delegated', true, 2, 9, true) === null
);

$helper = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
paa_check($fails, $passes, 'passwords use password_hash()', str_contains($helper, 'password_hash($password, PASSWORD_DEFAULT)'));
paa_check($fails, $passes, 'create stores the hash variable', str_contains($helper, "mysqli_stmt_bind_param(\$ins, 'sss', \$fullName, \$email, \$hash)"));

$monitor = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_examination_monitor.php');
$editPos = strpos($monitor, "professor_admin_require(\$conn, 'examinations.edit')");
$updatePos = strpos($monitor, 'UPDATE college_exams SET review_sheet_available_from');
paa_check(
    $fails,
    $passes,
    'save_review_access is denied before the review update',
    $editPos !== false && $updatePos !== false && $editPos < $updatePos
);

$live = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_examination_monitor_live.php');
$liveRequire = strpos($live, "professor_admin_require(\$conn, 'monitoring.view', 'json')");
$liveLoad = strpos($live, 'examination_monitor_load_context(');
$liveRelease = strpos($live, 'ereview_release_session_lock()');
paa_check(
    $fails,
    $passes,
    'live poll checks monitoring.view after the session unlock and before the monitor query',
    $liveRelease !== false && $liveRequire !== false && $liveLoad !== false
    && $liveRelease < $liveRequire && $liveRequire < $liveLoad
);

$migration = (string) file_get_contents(dirname(__DIR__) . '/migrations/062_professor_admin_permissions.sql');
paa_check(
    $fails,
    $passes,
    'migration backfills existing professor_admin accounts as full',
    str_contains($migration, "u.`role` = 'professor_admin'")
    && str_contains($migration, "'full', 1, NULL")
    && str_contains($migration, 'NOT EXISTS')
);
$down = (string) file_get_contents(dirname(__DIR__) . '/migrations/062_professor_admin_permissions_DOWN.sql');
paa_check(
    $fails,
    $passes,
    'rollback drops only the new permission tables',
    str_contains($down, 'DROP TABLE IF EXISTS `professor_admin_permissions`')
    && str_contains($down, 'DROP TABLE IF EXISTS `professor_admin_accounts`')
    && !str_contains($down, 'DROP TABLE IF EXISTS `admin_page_permissions`')
    && !str_contains($down, 'DROP TABLE IF EXISTS `users`')
    && !str_contains($migration, 'DROP TABLE')
    && !str_contains($migration, 'admin_acl')
);
$collegeAuthMigration = (string) file_get_contents(dirname(__DIR__) . '/migrations/060_college_auth_credentials.sql');
paa_check(
    $fails,
    $passes,
    '060 remains the college auth credentials migration',
    str_contains($collegeAuthMigration, 'college_auth_credentials')
    && !is_file(dirname(__DIR__) . '/migrations/060_professor_admin_permissions.sql')
    && !is_file(dirname(__DIR__) . '/migrations/060_professor_admin_permissions_DOWN.sql')
);

$loginSource = (string) file_get_contents(dirname(__DIR__) . '/login.php');
$magicCheck = strpos($loginSource, 'professor_admin_login_allowed');
$magicSession = strpos($loginSource, "\$_SESSION['user_id'] = \$user['user_id']");
paa_check(
    $fails,
    $passes,
    'magic link checks a disabled professor admin before creating a session',
    $magicCheck !== false && $magicSession !== false && $magicCheck < $magicSession
);

$authSource = (string) file_get_contents(dirname(__DIR__) . '/auth.php');
$requireStart = strpos($authSource, 'function requireLogin()');
$requireEnd = $requireStart === false ? false : strpos($authSource, 'function requireRole(', $requireStart);
$requireLoginBody = ($requireStart !== false && $requireEnd !== false)
    ? substr($authSource, $requireStart, $requireEnd - $requireStart)
    : '';
$verifyStart = strpos($authSource, 'function verifySession()');
$verifyEnd = $verifyStart === false ? false : strpos($authSource, 'function ereview_resolve_post_login_url', $verifyStart);
$verifyBody = ($verifyStart !== false && $verifyEnd !== false)
    ? substr($authSource, $verifyStart, $verifyEnd - $verifyStart)
    : '';
paa_check(
    $fails,
    $passes,
    'requireLogin stops a disabled professor admin',
    str_contains($requireLoginBody, 'professor_admin_assert_enabled')
);
paa_check(
    $fails,
    $passes,
    'verifySession rejects a disabled professor admin',
    str_contains($verifyBody, 'professor_admin_login_allowed')
);

$accountsSource = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts.php');
$manageBlockPos = strpos($accountsSource, 'professor_admin_target_manage_block');
$fetchKeysPos = strpos($accountsSource, 'professor_admin_fetch_keys');
paa_check(
    $fails,
    $passes,
    'edit form loads permission keys only after the manage check',
    $manageBlockPos !== false && $fetchKeysPos !== false && $manageBlockPos < $fetchKeysPos
);
paa_check(
    $fails,
    $passes,
    'direct creation hashes the password in the account function and does not store it in the session',
    str_contains($helper, 'password_hash($password, PASSWORD_DEFAULT)')
    && str_contains($helper, 'password_get_info($password)')
    && !str_contains($accountsSource, 'professor_admin_create_pending')
    && !str_contains($accountsSource, "'password' => \$password")
    && !str_contains($accountsSource, "'password_hash'")
);

$legacyMonitor = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_monitor.php');
paa_check(
    $fails,
    $passes,
    'full activity stays on created_by and delegated activity uses read visibility',
    str_contains($legacyMonitor, 'professor_admin_actor_is_full')
    && str_contains($legacyMonitor, 'professor_admin_exam_view_sql')
    && str_contains($legacyMonitor, 'WHERE t.created_by=?')
    && str_contains($legacyMonitor, 'ORDER BY a.submitted_at DESC')
    && !str_contains($legacyMonitor, 'professor_admin_exam_owner_sql')
);

$acl = (string) file_get_contents(dirname(__DIR__) . '/includes/admin_acl.php');
paa_check($fails, $passes, 'system administrator empty-row rule is unchanged', str_contains($acl, 'zero rows in admin_page_permissions => full access'));

paa_check(
    $fails,
    $passes,
    'full-access student visibility is not filtered',
    professor_admin_student_scope_allows(true, [], [], 4, 'Section C')
    && professor_admin_filter_ids_to_scope([1, 2, 3], [], true) === [1, 2, 3]
);
paa_check(
    $fails,
    $passes,
    'delegated account with no assignments sees zero students',
    !professor_admin_student_scope_allows(false, [], [], 4, 'Section A')
    && professor_admin_filter_ids_to_scope([1, 2, 3], [], false) === []
);
paa_check(
    $fails,
    $passes,
    'section assignment returns only students from those sections',
    professor_admin_student_scope_allows(false, ['Section A', 'Section B'], [], 1, 'Section A', 4, 4, true)
    && professor_admin_student_scope_allows(false, ['Section A', 'Section B'], [], 2, 'Section B', 4, 4, true)
    && !professor_admin_student_scope_allows(false, ['Section A', 'Section B'], [], 3, 'Section C', 4, 4, true)
);
paa_check(
    $fails,
    $passes,
    'individual assignment returns only the assigned student',
    professor_admin_student_scope_allows(false, [], [9], 9, 'Section C', 4, 4, true)
    && !professor_admin_student_scope_allows(false, [], [9], 8, 'Section C', 4, 4, true)
);
paa_check(
    $fails,
    $passes,
    'section and individual assignments combine',
    professor_admin_student_scope_allows(false, ['Section A'], [9], 9, 'Section C', 4, 4, true)
    && professor_admin_student_scope_allows(false, ['Section A'], [9], 2, 'Section A', 4, 4, true)
    && !professor_admin_student_scope_allows(false, ['Section A'], [9], 3, 'Section B', 4, 4, true)
);
paa_check(
    $fails,
    $passes,
    'same section name at another school stays outside delegated scope',
    !professor_admin_student_scope_allows(false, ['Section A'], [], 1, 'Section A', 8, 4, true)
    && professor_admin_student_scope_allows(false, ['Section A'], [], 1, 'Section A', 4, 4, true)
);
paa_check(
    $fails,
    $passes,
    'null zero and missing directory schools fail closed',
    !professor_admin_student_scope_allows(false, ['Section A'], [9], 9, 'Section A', 0, 4, true)
    && !professor_admin_student_scope_allows(false, ['Section A'], [9], 9, 'Section A', 4, 0, true)
    && !professor_admin_student_scope_allows(false, ['Section A'], [9], 9, 'Section A', 4, 4, false)
);
paa_check(
    $fails,
    $passes,
    'an individual assignment stops matching after a school transfer',
    professor_admin_student_scope_allows(false, [], [9], 9, 'Section A', 4, 4, true)
    && !professor_admin_student_scope_allows(false, [], [9], 9, 'Section A', 8, 4, true)
);
paa_check(
    $fails,
    $passes,
    'delegated managers cannot grant a school outside their own scope',
    professor_admin_scope_school_grant_decision(false, [4], [8], [4, 8]) !== null
    && professor_admin_scope_school_grant_decision(false, [4], [4], [4, 8]) === null
    && professor_admin_scope_school_grant_decision(false, [], [4], [4]) !== null
    && professor_admin_scope_school_grant_decision(true, [], [8], [4, 8]) === null
    && professor_admin_scope_school_grant_decision(true, [], [9], [4, 8]) !== null
    && professor_admin_scope_school_grant_decision(true, [], [], [4]) === null
);
paa_check(
    $fails,
    $passes,
    'all-students roster cannot bypass delegated scope',
    professor_admin_filter_ids_to_scope([1, 2, 3, 4], [1, 2], false) === [1, 2]
);
paa_check(
    $fails,
    $passes,
    'delegated actor cannot grant student scope beyond their own',
    professor_admin_scope_grant_decision(false, [10], [1, 2], [11], []) !== null
    && professor_admin_scope_grant_decision(false, [10], [1, 2], [], [8]) !== null
    && professor_admin_scope_grant_decision(false, [10], [1, 2], [10], [2]) === null
    && professor_admin_scope_grant_decision(true, [], [], [99], [88]) === null
);

paa_check(
    $fails,
    $passes,
    'full-access examination visibility stays on created_by and delegated visibility stays on an assignment',
    professor_admin_exam_visible(true, true, false, false)
    && !professor_admin_exam_visible(true, false, true, true)
    && professor_admin_exam_visible(false, false, true, true)
    && !professor_admin_exam_visible(false, true, false, true)
    && !professor_admin_exam_visible(false, true, true, false)
    && professor_admin_exam_grant_decision(['regular:12', 'diagnostic:4'], ['regular:12']) === null
    && professor_admin_exam_grant_decision(['regular:12'], ['diagnostic:12']) !== null
    && professor_admin_exam_grant_decision(['regular:12'], []) === null
);
$examMigration = (string) file_get_contents(dirname(__DIR__) . '/migrations/064_professor_admin_examination_assignments.sql');
$examDown = (string) file_get_contents(dirname(__DIR__) . '/migrations/064_professor_admin_examination_assignments_DOWN.sql');
paa_check(
    $fails,
    $passes,
    '064 stores exam type and source id without changing examinations or users',
    str_contains($examMigration, 'professor_admin_examination_assignments')
    && str_contains($examMigration, '`exam_type` varchar(32) NOT NULL')
    && str_contains($examMigration, '`source_id` int(11) NOT NULL')
    && str_contains($examMigration, 'uq_paea_user_type_source')
    && !str_contains($examMigration, 'UPDATE `users`')
    && !str_contains($examMigration, 'DROP TABLE')
    && !str_contains($examMigration, 'INSERT INTO `college_exams`')
    && !str_contains($examMigration, 'INSERT INTO `diagnostic_batches`')
    && str_contains($examDown, 'DROP TABLE IF EXISTS `professor_admin_examination_assignments`')
    && !str_contains($examDown, 'DROP TABLE IF EXISTS `college_exams`')
    && !str_contains($examDown, 'DROP TABLE IF EXISTS `users`')
);
$scopeReady = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$readyStart = strpos($scopeReady, 'function professor_admin_scope_tables_ready');
$readyEnd = strpos($scopeReady, 'function professor_admin_student_scope_restricted');
$readySource = ($readyStart !== false && $readyEnd !== false && $readyEnd > $readyStart)
    ? substr($scopeReady, $readyStart, $readyEnd - $readyStart)
    : '';
paa_check(
    $fails,
    $passes,
    'missing assignment tables return false without disabling strict mysqli',
    str_contains($readySource, 'catch (mysqli_sql_exception $e)')
    && str_contains($readySource, '$ready = false')
    && !str_contains($readySource, 'mysqli_report')
    && !str_contains($readySource, 'CREATE TABLE')
);

$scopeMigration = (string) file_get_contents(dirname(__DIR__) . '/migrations/063_professor_admin_student_scope.sql');
$scopeDown = (string) file_get_contents(dirname(__DIR__) . '/migrations/063_professor_admin_student_scope_DOWN.sql');
paa_check(
    $fails,
    $passes,
    '063 adds scope tables without changing users or system administrator ACL',
    str_contains($scopeMigration, 'professor_admin_section_assignments')
    && str_contains($scopeMigration, 'professor_admin_student_assignments')
    && str_contains($scopeMigration, '`school_id` int(11) NOT NULL')
    && str_contains($scopeMigration, 'uq_pasa_user_section_school')
    && str_contains($scopeMigration, 'uq_past_user_student_school')
    && !str_contains($scopeMigration, 'UPDATE `users`')
    && !str_contains($scopeMigration, 'DROP TABLE')
    && !str_contains($scopeMigration, 'INSERT INTO `users`')
    && !str_contains($scopeMigration, 'INSERT INTO `professor_admin_')
    && str_contains($scopeDown, 'DROP TABLE IF EXISTS `professor_admin_student_assignments`')
    && str_contains($scopeDown, 'DROP TABLE IF EXISTS `professor_admin_section_assignments`')
    && !str_contains($scopeDown, 'DROP TABLE IF EXISTS `users`')
    && !str_contains($scopeDown, 'ALTER TABLE `users`')
    && is_file(dirname(__DIR__) . '/migrations/062_professor_admin_permissions.sql')
);

$studentView = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_college_student_view.php');
$reviewSheet = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_exam_review_sheet.php');
$uploadMonitor = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_upload_task_monitor.php');
$monitorHelpers = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php');
$accountsPage = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts.php');
paa_check($fails, $passes, 'student profile denies an out-of-scope id before rendering', str_contains($studentView, 'professor_admin_student_visible'));
paa_check($fails, $passes, 'review sheet denies an out-of-scope student', str_contains($reviewSheet, 'professor_admin_student_visible'));
paa_check($fails, $passes, 'upload monitoring query is student-scoped', str_contains($uploadMonitor, 'professor_admin_and_user_scope'));
paa_check(
    $fails,
    $passes,
    'college monitoring roster applies delegated student scope',
    str_contains($monitorHelpers, 'examination_monitor_apply_professor_student_scope')
    && str_contains($monitorHelpers, 'professor_admin_and_user_scope')
);
paa_check(
    $fails,
    $passes,
    'add teacher is a direct create form with a password toggle',
    str_contains($accountsPage, 'id="paaAddDialog"')
    && str_contains($accountsPage, 'data-paa-password-toggle')
    && str_contains($accountsPage, 'name="action" value="create"')
    && str_contains($accountsPage, 'Create Teacher')
    && !str_contains($accountsPage, 'name="action" value="review_create"')
    && str_contains($accountsPage, 'name="section_ids[]"') === false
    && str_contains((string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts_scope.php'), 'name="section_ids[]"')
);

$alerts = [
    ['user_id' => 1, 'full_name' => 'In scope'],
    ['user_id' => 2, 'full_name' => 'Out of scope'],
];
$visibleAlerts = professor_admin_filter_alert_rows($alerts, [1], false);
paa_check(
    $fails,
    $passes,
    'concurrent alerts drop examinees outside delegated scope',
    count($visibleAlerts) === 1
    && (int) ($visibleAlerts[0]['user_id'] ?? 0) === 1
    && !str_contains(json_encode($visibleAlerts), 'Out of scope')
    && professor_admin_filter_alert_rows($alerts, [], true) === $alerts
);
paa_check(
    $fails,
    $passes,
    'attempt timeline requires the exam row and a visible student',
    professor_admin_attempt_timeline_allowed(true, 9, true)
    && !professor_admin_attempt_timeline_allowed(true, 9, false)
    && !professor_admin_attempt_timeline_allowed(false, 9, true)
    && !professor_admin_attempt_timeline_allowed(true, 0, true)
);
paa_check(
    $fails,
    $passes,
    'owning an upload task does not open an out-of-scope file',
    college_upload_professor_may_read_submission(true, true)
    && !college_upload_professor_may_read_submission(true, false)
    && !college_upload_professor_may_read_submission(false, true)
);
paa_check(
    $fails,
    $passes,
    'a forged user id cannot authorize another student request',
    !college_upload_resubmission_actor_authorized(9, 1, false, true)
    && college_upload_resubmission_actor_authorized(9, 1, true, true)
    && !college_upload_resubmission_actor_authorized(9, 9, true, false)
);
$rollbackDenial = professor_admin_school_rollback_denial(44, false);
$missingLog = professor_admin_school_rollback_denial(0, false);
paa_check(
    $fails,
    $passes,
    'school rollback denial does not reveal the student id',
    $rollbackDenial === 'That student is outside your assigned scope.'
    && !str_contains((string) $rollbackDenial, '44')
    && $missingLog === 'That school assignment log was not found.'
    && professor_admin_school_rollback_denial(44, true) === null
);
paa_check(
    $fails,
    $passes,
    'delegated roster counts use the visible intersection',
    professor_admin_visible_roster_count(100, [1, 2, 3], [2], false) === 1
    && professor_admin_visible_roster_count(100, [1, 2, 3], [2], true) === 100
);
paa_check(
    $fails,
    $passes,
    'picker pages keep selections that are not displayed',
    professor_admin_merge_picker_selection([9, 10], [1, 2, 9], [9]) === [10, 9]
    && professor_admin_merge_picker_selection([5], [5], []) === []
    && professor_admin_merge_picker_selection([5, 6], [1], [1]) === [5, 6, 1]
);
paa_check(
    $fails,
    $passes,
    'same section name does not match a different school',
    professor_admin_section_school_match(true, 4, 4)
    && !professor_admin_section_school_match(true, 4, 8)
    && !professor_admin_section_school_match(true, 0, 0)
    && !professor_admin_section_school_match(false, 4, 4)
);
$permissionSource = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$predicateStart = strpos($permissionSource, 'function professor_admin_student_scope_predicate');
$predicateEnd = strpos($permissionSource, 'function professor_admin_user_school_column_ready');
$predicateSource = ($predicateStart !== false && $predicateEnd !== false && $predicateEnd > $predicateStart)
    ? substr($permissionSource, $predicateStart, $predicateEnd - $predicateStart)
    : '';
paa_check(
    $fails,
    $passes,
    'delegated scope sql matches the assignment school and the directory row',
    str_contains($predicateSource, 'college_school_id')
    && str_contains($predicateSource, '= paa_sa.school_id')
    && str_contains($predicateSource, '= paa_ia.school_id')
    && str_contains($predicateSource, 'college_schools paa_sch')
    && str_contains($predicateSource, 'college_schools paa_sch2')
    && str_contains($predicateSource, 'school_id > 0')
    && !str_contains($predicateSource, 'users.school')
    && !str_contains($predicateSource, 'school_other')
    && str_contains($permissionSource, 'INSERT INTO professor_admin_section_assignments (user_id, section_id, school_id, granted_by)')
    && str_contains($permissionSource, 'INSERT INTO professor_admin_student_assignments (user_id, student_user_id, school_id, granted_by)')
    && str_contains($permissionSource, 'function professor_admin_scope_school_grant_decision')
);

$uploadFile = (string) file_get_contents(dirname(__DIR__) . '/examination/examinee/college_upload_file.php');
$uploadHelpers = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/college_upload_helpers.php');
$studentApi = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_college_students_api.php');
$examHelpers = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/college_exam_helpers.php');
$scopePartial = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts_scope.php');
$permissionsSource = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php');
$diagnosticAjax = (string) file_get_contents(dirname(__DIR__) . '/examination/examinee/college_diagnostic_ajax.php');
$collegeAjax = (string) file_get_contents(dirname(__DIR__) . '/examination/examinee/college_exam_ajax.php');
paa_check(
    $fails,
    $passes,
    'live attempt lookup checks the student before loading events',
    (bool) preg_match('/professor_admin_attempt_timeline_allowed[\s\S]{0,500}college_exam_attempt_events_list/', $monitorHelpers)
);
paa_check($fails, $passes, 'concurrent alert query is student-scoped', str_contains($monitorHelpers, 'professor_admin_filter_alert_rows') && str_contains($monitorHelpers, "professor_admin_and_user_scope(\$conn, \$actorId, 'a.user_id')"));
paa_check($fails, $passes, 'upload download checks delegated student scope before the file is sent', str_contains($uploadFile, 'professor_admin_student_visible') && strpos($uploadFile, 'professor_admin_student_visible') < strpos($uploadFile, 'readfile('));
paa_check($fails, $passes, 'resubmission approval resolves the request student', str_contains($uploadMonitor, 'college_upload_resubmission_request_owner') && str_contains($uploadHelpers, 'college_upload_resubmission_actor_authorized'));
paa_check($fails, $passes, 'school rollback checks scope before restoring', str_contains($studentApi, 'professor_admin_school_rollback_denial') && strpos($studentApi, 'professor_admin_school_rollback_denial') < strpos($studentApi, 'college_school_rollback_log('));
paa_check($fails, $passes, 'full-access roster count stays on the existing counter', str_contains($examHelpers, 'examination_count_assigned_examinees') && str_contains($examHelpers, 'professor_admin_student_scope_restricted'));
paa_check($fails, $passes, 'upload eligible and latest counts append student scope', substr_count($uploadHelpers, 'professor_admin_and_user_scope') >= 2);
paa_check(
    $fails,
    $passes,
    'add teacher form submits one school and section checkboxes, not students or module permissions',
    str_contains($scopePartial, 'name="school_id"')
    && str_contains($scopePartial, 'name="section_ids[]"')
    && str_contains($scopePartial, 'data-paa-schools')
    && !str_contains($scopePartial, 'name="student_ids[]"')
    && !str_contains($scopePartial, 'name="permission_keys[]"')
    && !str_contains($scopePartial, 'name="section_school[')
    && !str_contains($accountsPage, 'name="permission_keys[]"')
    && !str_contains($accountsPage, 'name="student_ids[]"')
    && str_contains($accountsPage, 'professor_admin_grants_for_school')
    && str_contains($accountsPage, 'professor_admin_validate_scope_submission')
    && !str_contains($permissionsSource, 'LIMIT 500')
);
paa_check(
    $fails,
    $passes,
    'a section cannot be stored for a school outside its directory choices',
    professor_admin_grants_for_school(4, [10, 12]) === [
        ['section_id' => 10, 'school_id' => 4],
        ['section_id' => 12, 'school_id' => 4],
    ]
    && professor_admin_grants_for_school(0, [10]) === []
    && professor_admin_section_school_choice_errors('BSN 1A', [9], [4]) === ['BSN 1A cannot be assigned to that directory school.']
    && professor_admin_section_school_choice_errors('BSN 1A', [4], [4, 8]) === []
);
paa_check($fails, $passes, 'diagnostic and answer saving do not use delegated student scope', !str_contains($diagnosticAjax, 'professor_admin_student') && !str_contains($collegeAjax, 'professor_admin_student'));
$regularType = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/types/examination_type_regular.php');
$diagnosticType = (string) file_get_contents(dirname(__DIR__) . '/examination/includes/types/examination_type_diagnostic.php');
paa_check(
    $fails,
    $passes,
    'examination lists use read visibility and creates record created_by without a creator grant',
    str_contains($regularType, 'professor_admin_exam_view_sql')
    && str_contains($diagnosticType, 'professor_admin_exam_view_sql')
    && str_contains($regularType, 'professor_admin_exam_owner_sql')
    && str_contains($diagnosticType, 'professor_admin_exam_owner_sql')
    && str_contains($regularType, 'created_by')
    && str_contains($diagnosticType, 'created_by')
    && !str_contains($regularType, 'professor_admin_examination_grant_creator')
    && !str_contains($diagnosticType, 'professor_admin_examination_grant_creator')
    && str_contains($monitorHelpers, 'professor_admin_exam_view_sql')
    && !str_contains($monitorHelpers, 'professor_admin_exam_owner_sql')
    && str_contains($permissionsSource, 'function professor_admin_examination_grant_creator')
);
$diagMetricStart = strpos($monitorHelpers, 'function examination_monitor_metrics_for_diagnostic');
$diagMetricEnd = strpos($monitorHelpers, 'function examination_monitor_diagnostic_roster_user_ids');
$diagMetricSource = ($diagMetricStart !== false && $diagMetricEnd !== false && $diagMetricEnd > $diagMetricStart)
    ? substr($monitorHelpers, $diagMetricStart, $diagMetricEnd - $diagMetricStart)
    : '';
$diagProgressStart = strpos($monitorHelpers, 'function examination_monitor_diagnostic_progress_rows');
$diagProgressEnd = strpos($monitorHelpers, 'function examination_monitor_exam_access_summary');
$diagProgressSource = ($diagProgressStart !== false && $diagProgressEnd !== false && $diagProgressEnd > $diagProgressStart)
    ? substr($monitorHelpers, $diagProgressStart, $diagProgressEnd - $diagProgressStart)
    : '';
paa_check(
    $fails,
    $passes,
    'diagnostic monitoring metrics and progress use delegated student scope',
    str_contains($diagMetricSource, 'professor_admin_and_user_scope')
    && str_contains($diagProgressSource, 'examination_monitor_apply_professor_student_scope')
);

$grantableSchools = [
    ['school_id' => 4, 'school_name' => 'Alpha College'],
    ['school_id' => 8, 'school_name' => 'Beta College'],
    ['school_id' => 9, 'school_name' => 'Gamma College'],
];
$oneSchool = professor_admin_merge_section_school_choices($grantableSchools, [4], []);
$oneState = professor_admin_section_school_picker_state($oneSchool, []);
paa_check(
    $fails,
    $passes,
    'one available section school is submitted without a manual choice',
    $oneSchool === [['school_id' => 4, 'school_name' => 'Alpha College']]
    && $oneState['mode'] === 'single'
    && $oneState['selected_ids'] === [4]
    && professor_admin_section_school_choice_errors('BSN 1A', [4], [4]) === []
    && professor_admin_posted_section_grants([10], [10 => [4]]) === [['section_id' => 10, 'school_id' => 4]]
);
$manySchools = professor_admin_merge_section_school_choices($grantableSchools, [8, 4], []);
$manyState = professor_admin_section_school_picker_state($manySchools, []);
paa_check(
    $fails,
    $passes,
    'multiple available section schools stay unselected',
    array_column($manySchools, 'school_id') === [4, 8]
    && $manyState['mode'] === 'multiple'
    && $manyState['selected_ids'] === []
    && professor_admin_section_school_choice_errors('BSN 1A', [4, 8], [4, 8]) === []
);
$noSchool = professor_admin_merge_section_school_choices($grantableSchools, [], []);
$noState = professor_admin_section_school_picker_state($noSchool, [4]);
paa_check(
    $fails,
    $passes,
    'a section with no valid school cannot be granted',
    $noSchool === []
    && $noState['mode'] === 'none'
    && $noState['selected_ids'] === []
    && professor_admin_section_school_choice_errors('BSN 1A', [], []) === ['BSN 1A has no student with a valid directory school.']
    && professor_admin_section_school_choice_errors('BSN 1A', [4], []) === ['BSN 1A has no student with a valid directory school.']
);
$savedOnly = professor_admin_merge_section_school_choices($grantableSchools, [], [9]);
paa_check(
    $fails,
    $passes,
    'a saved school remains available when no current student matches it',
    $savedOnly === [['school_id' => 9, 'school_name' => 'Gamma College']]
    && professor_admin_section_school_picker_state($savedOnly, [9])['mode'] === 'single'
);
paa_check(
    $fails,
    $passes,
    'a forged section school is rejected',
    professor_admin_section_school_choice_errors('BSN 1A', [99], [4]) === ['BSN 1A cannot be assigned to that directory school.']
    && professor_admin_merge_section_school_choices($grantableSchools, [99], [99]) === []
);
$editChoices = professor_admin_merge_section_school_choices($grantableSchools, [4], [4, 8]);
$editState = professor_admin_section_school_picker_state($editChoices, [4, 8]);
$editGrants = professor_admin_posted_section_grants([10], [10 => $editState['selected_ids']]);
$editPairs = [];
foreach ($editGrants as $editGrant) {
    $editPairs[] = $editGrant['section_id'] . ':' . $editGrant['school_id'];
}
sort($editPairs);
paa_check(
    $fails,
    $passes,
    'editing preserves every saved school and does not add the unselected school',
    $editState['mode'] === 'multiple'
    && $editPairs === ['10:4', '10:8']
    && !in_array('10:9', $editPairs, true)
);
$scopeTemplate = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts_scope.php');
$accountsPage = (string) file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_accounts.php');
paa_check(
    $fails,
    $passes,
    'section picker shows one school selector and only the sections that belong to it',
    str_contains($scopeTemplate, 'name="school_id"')
    && str_contains($scopeTemplate, 'name="section_ids[]"')
    && str_contains($scopeTemplate, 'The same section name at another school is not included.')
    && str_contains($scopeTemplate, 'data-paa-schools')
    && str_contains($scopeTemplate, 'hidden')
    && str_contains($scopeTemplate, 'disabled')
    && !str_contains($scopeTemplate, 'name="section_school[')
    && str_contains($accountsPage, 'Select a school.')
    && str_contains($accountsPage, 'Select at least one section at that school.')
);

$dbName = (string) getenv('PROFACL_TEST_DB');
if ($dbName === '') {
    echo "SKIP  isolated database integration (PROFACL_TEST_DB not set)\n";
} elseif (strtolower($dbName) === 'ereview') {
    $fails[] = 'refused to use the ereview database';
    echo "FAIL  refused to use the ereview database\n";
} else {
    $host = (string) (getenv('PROFACL_TEST_HOST') ?: '127.0.0.1');
    $user = (string) (getenv('PROFACL_TEST_USER') ?: 'root');
    $pass = (string) getenv('PROFACL_TEST_PASS');
    $port = (int) (getenv('PROFACL_TEST_PORT') ?: 3306);
    $conn = @mysqli_connect($host, $user, $pass, $dbName, $port);
    if (!$conn) {
        $fails[] = 'isolated database connection';
        echo "FAIL  isolated database connection\n";
    } else {
        mysqli_set_charset($conn, 'utf8mb4');
        professor_admin_tables_ready($conn, true);
        professor_admin_state_cache_clear();

        $fullId = 0;
        $q = mysqli_query($conn, "SELECT user_id FROM users WHERE email = 'paa-full@example.test' LIMIT 1");
        if ($q && ($row = mysqli_fetch_assoc($q))) {
            $fullId = (int) $row['user_id'];
        }
        paa_check($fails, $passes, 'backfilled professor exists in the scratch database', $fullId > 0);

        $fullState = professor_admin_load_state($conn, $fullId);
        paa_check(
            $fails,
            $passes,
            'existing professor_admin backfills as full and enabled',
            ($fullState['mode'] ?? '') === 'full' && !empty($fullState['enabled']) && !empty($fullState['row'])
        );
        paa_check(
            $fails,
            $passes,
            'full account can still edit examinations',
            professor_admin_can($conn, $fullId, 'examinations.edit')
            && professor_admin_can($conn, $fullId, 'monitoring.view')
        );

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['user_id'] = $fullId;
        $_SESSION['role'] = 'professor_admin';
        $_SESSION['email'] = 'paa-full@example.test';
        $created = professor_admin_create_delegated(
            $conn,
            $fullId,
            'Monitoring Viewer',
            'paa-viewer@example.test',
            'Testpass1',
            ['monitoring.view']
        );
        paa_check($fails, $passes, 'creates a delegated monitoring viewer', !empty($created['ok']) && (int) ($created['user_id'] ?? 0) > 0);
        $viewerId = (int) ($created['user_id'] ?? 0);

        $hashQ = mysqli_prepare($conn, 'SELECT password, role FROM users WHERE user_id = ? LIMIT 1');
        $storedHash = '';
        $storedRole = '';
        if ($hashQ) {
            mysqli_stmt_bind_param($hashQ, 'i', $viewerId);
            mysqli_stmt_execute($hashQ);
            $hashRes = mysqli_stmt_get_result($hashQ);
            $hashRow = $hashRes ? mysqli_fetch_assoc($hashRes) : null;
            mysqli_stmt_close($hashQ);
            $storedHash = (string) ($hashRow['password'] ?? '');
            $storedRole = (string) ($hashRow['role'] ?? '');
        }
        paa_check($fails, $passes, 'new account role is professor_admin', $storedRole === 'professor_admin');
        paa_check(
            $fails,
            $passes,
            'stored password verifies with password_verify and is not plaintext',
            $storedHash !== 'Testpass1' && password_verify('Testpass1', $storedHash)
        );

        professor_admin_state_cache_clear();
        paa_check($fails, $passes, 'viewer can open monitoring', professor_admin_can($conn, $viewerId, 'monitoring.view'));
        paa_check($fails, $passes, 'viewer cannot edit examinations', !professor_admin_can($conn, $viewerId, 'examinations.edit'));
        paa_check($fails, $passes, 'viewer cannot publish', !professor_admin_can($conn, $viewerId, 'examinations.publish'));
        paa_check($fails, $passes, 'viewer can export monitoring through the standard teacher set', professor_admin_can($conn, $viewerId, 'monitoring.export') && !professor_admin_can($conn, $viewerId, 'students.manage'));

        $escalation = professor_admin_save_delegated_permissions(
            $conn,
            $viewerId,
            $viewerId,
            ['monitoring.view', 'examinations.edit', 'professor_admins.manage']
        );
        paa_check($fails, $passes, 'viewer cannot grant itself more permissions', empty($escalation['ok']));

        $disableFull = professor_admin_set_enabled($conn, $viewerId, $fullId, false);
        paa_check($fails, $passes, 'viewer cannot disable a full-access account', empty($disableFull['ok']));
        professor_admin_state_cache_clear();
        paa_check($fails, $passes, 'full account remains enabled after that request', professor_admin_login_allowed($conn, $fullId));

        $zero = professor_admin_create_delegated($conn, $fullId, 'No Modules', 'paa-none@example.test', 'Testpass1', []);
        $zeroId = (int) ($zero['user_id'] ?? 0);
        professor_admin_state_cache_clear();
        paa_check($fails, $passes, 'an active delegated account keeps the standard teacher permissions', $zeroId > 0 && professor_admin_can($conn, $zeroId, 'dashboard.view') && professor_admin_can($conn, $zeroId, 'monitoring.view') && !professor_admin_can($conn, $zeroId, 'students.manage') && !professor_admin_can($conn, $zeroId, 'examinations.create'));

        $revoked = professor_admin_set_enabled($conn, $fullId, $viewerId, false);
        professor_admin_state_cache_clear();
        paa_check($fails, $passes, 'disabling a delegated account succeeds', !empty($revoked['ok']));
        paa_check($fails, $passes, 'disabled account cannot sign in', !professor_admin_login_allowed($conn, $viewerId));
        paa_check($fails, $passes, 'disabled account loses monitoring.view on the next read', !professor_admin_can($conn, $viewerId, 'monitoring.view'));

        $restored = professor_admin_set_enabled($conn, $fullId, $viewerId, true);
        professor_admin_state_cache_clear();
        paa_check($fails, $passes, 'enabling restores the previous grant', !empty($restored['ok']) && professor_admin_can($conn, $viewerId, 'monitoring.view') && !professor_admin_can($conn, $viewerId, 'examinations.edit'));

        mysqli_close($conn);
    }
}

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
