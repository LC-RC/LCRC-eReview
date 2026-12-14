<?php
require_once dirname(__DIR__, 2) . '/auth.php';
requireRole('professor_admin');
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';

$pageTitle = 'Professor admins';
$actorId = (int) getCurrentUserId();
$csrf = generateCSRFToken();
$error = null;
$tablesReady = professor_admin_tables_ready($conn);
$canView = professor_admin_can($conn, $actorId, 'professor_admins.view');
$canCreate = professor_admin_can($conn, $actorId, 'professor_admins.create');
$canManage = professor_admin_can($conn, $actorId, 'professor_admins.manage');
if (!$canView && !$canCreate && !$canManage) {
    professor_admin_require($conn, 'professor_admins.view');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_GET['scope_students'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$canCreate && !$canManage) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'You cannot assign students.']);
        exit;
    }
    $studentPage = professor_admin_scope_picker_student_page(
        $conn,
        $actorId,
        (string) ($_GET['q'] ?? ''),
        (int) ($_GET['page'] ?? 1)
    );
    echo json_encode([
        'ok' => true,
        'students' => $studentPage['students'],
        'total' => $studentPage['total'],
        'page' => $studentPage['page'],
        'pages' => $studentPage['pages'],
        'per_page' => $studentPage['per_page'],
    ]);
    exit;
}

$grantable = professor_admin_grantable_keys($conn, $actorId);
$actorFull = professor_admin_actor_is_full($conn, $actorId);
$showAdd = isset($_GET['add']);
$editId = (int) ($_GET['edit'] ?? 0);
$formName = '';
$formEmail = '';
$formKeys = [];
$formSchoolId = 0;
$formSectionIds = [];
$formStudentIds = [];
$formSectionGrants = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!verifyCSRFToken((string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Invalid request. Please try again.';
        if ($action === 'review_delete' || $action === 'delete' || $action === 'cancel_delete') {
            unset($_SESSION['professor_admin_delete_pending']);
        }
    } else {
        $postedSectionIds = isset($_POST['section_ids']) && is_array($_POST['section_ids'])
            ? professor_admin_normalize_id_list($_POST['section_ids'])
            : [];
        $postedSchoolId = (int) ($_POST['school_id'] ?? 0);
        $postedSectionGrants = professor_admin_grants_for_school($postedSchoolId, $postedSectionIds);
        $standardKeys = professor_admin_standard_teacher_keys();

        if ($action === 'create') {
            $formName = trim((string) ($_POST['full_name'] ?? ''));
            $formEmail = strtolower(trim((string) ($_POST['email'] ?? '')));
            $formKeys = $standardKeys;
            $formSchoolId = $postedSchoolId;
            $formSectionIds = $postedSectionIds;
            $formStudentIds = [];
            $formSectionGrants = $postedSectionGrants;
            $password = (string) ($_POST['password'] ?? '');
            $showAdd = true;
            if (!$canCreate) {
                $error = 'You cannot create Professor Admin accounts.';
            } elseif (!$tablesReady) {
                $error = 'Professor Admin permissions are not installed yet.';
            } elseif ($formName === '' || $formEmail === '' || $password === '') {
                $error = 'Name, email, and password are required.';
            } elseif (!filter_var($formEmail, FILTER_VALIDATE_EMAIL)) {
                $error = 'Enter a valid email address.';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters.';
            } elseif ($postedSchoolId <= 0) {
                $error = 'Select a school.';
            } elseif ($postedSectionIds === []) {
                $error = 'Select at least one section at that school.';
            } else {
                $scopeError = professor_admin_validate_scope_submission($conn, $actorId, $postedSectionIds, [], $postedSectionGrants);
                if ($scopeError !== null) {
                    $error = $scopeError;
                } else {
                    $result = professor_admin_create_delegated(
                        $conn,
                        $actorId,
                        $formName,
                        $formEmail,
                        $password,
                        [],
                        false,
                        $postedSectionIds,
                        [],
                        $postedSectionGrants,
                        []
                    );
                    unset($password);
                    if (empty($result['ok'])) {
                        $error = (string) ($result['error'] ?? 'Could not create the account.');
                    } else {
                        $_SESSION['message'] = 'Teacher created. Examinations that apply to the assigned students are visible. Visibility does not allow editing those examinations.';
                        header('Location: professor_admin_accounts');
                        exit;
                    }
                }
            }
        } elseif ($action === 'save_permissions') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $formSchoolId = $postedSchoolId;
            $formSectionIds = $postedSectionIds;
            $formSectionGrants = $postedSectionGrants;
            $formKeys = $standardKeys;
            if (!$canManage) {
                $error = 'You cannot manage Professor Admin accounts.';
                $editId = $targetId;
            } elseif ($postedSchoolId <= 0) {
                $error = 'Select a school.';
                $editId = $targetId;
            } elseif ($postedSectionIds === []) {
                $error = 'Select at least one section at that school.';
                $editId = $targetId;
            } else {
                $scopeError = professor_admin_validate_scope_submission($conn, $actorId, $postedSectionIds, [], $postedSectionGrants);
                $preservedStudentIds = [];
                if ($scopeError !== null) {
                    $error = $scopeError;
                    $editId = $targetId;
                } else {
                    $existingScope = professor_admin_fetch_scope_ids($conn, $targetId);
                    if ($existingScope === null) {
                        $error = 'Student visibility could not be loaded. Nothing was changed.';
                        $editId = $targetId;
                    } else {
                        $preservedStudentIds = $existingScope['student_ids'];
                        $formStudentIds = $preservedStudentIds;
                        $result = professor_admin_save_delegated_permissions(
                            $conn,
                            $actorId,
                            $targetId,
                            [],
                            $postedSectionIds,
                            $preservedStudentIds,
                            $postedSectionGrants,
                            null
                        );
                        if (empty($result['ok'])) {
                            $error = (string) ($result['error'] ?? 'Could not update permissions.');
                            $editId = $targetId;
                        } else {
                            $_SESSION['message'] = 'Teacher access updated. The standard teacher permissions stay in place, and individual student assignments were kept.';
                            header('Location: professor_admin_accounts');
                            exit;
                        }
                    }
                }
            }
            if ($error !== null) {
                $editId = $targetId;
            }
        } elseif ($action === 'set_enabled') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $enabled = (string) ($_POST['enabled'] ?? '') === '1';
            $target = professor_admin_load_account_row($conn, $targetId);
            if (!empty($target['deleted'])) {
                $error = 'That Professor Admin account was deleted.';
            } else {
                $result = professor_admin_set_enabled($conn, $actorId, $targetId, $enabled);
                if (empty($result['ok'])) {
                    $error = (string) ($result['error'] ?? 'Could not update the account.');
                } else {
                    $_SESSION['message'] = $enabled
                        ? 'Delegated account enabled.'
                        : 'Delegated account disabled. It cannot sign in or use the panel.';
                    header('Location: professor_admin_accounts');
                    exit;
                }
            }
        } elseif ($action === 'review_delete') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            unset($_SESSION['professor_admin_delete_pending']);
            if (professor_admin_deleted_column_ready($conn) !== true) {
                $error = 'Professor Admin deletion is not installed yet.';
            } else {
                $target = professor_admin_load_account_row($conn, $targetId);
                $block = professor_admin_delete_target_block(
                    $target['mode'],
                    $target['row'],
                    !empty($target['deleted']),
                    $targetId,
                    $actorId,
                    professor_admin_can($conn, $actorId, 'professor_admins.manage')
                );
                if ($block !== null || (string) ($target['role'] ?? '') !== 'professor_admin') {
                    $error = $block ?? 'That account cannot be deleted.';
                } elseif (trim((string) ($target['full_name'] ?? '')) === '' || trim((string) ($target['email'] ?? '')) === '') {
                    $error = 'That account cannot be deleted.';
                } else {
                    $_SESSION['professor_admin_delete_pending'] = [
                        'user_id' => $targetId,
                        'full_name' => (string) ($target['full_name'] ?? ''),
                        'email' => (string) ($target['email'] ?? ''),
                        'actor_id' => $actorId,
                        'expires_at' => time() + 900,
                    ];
                }
            }
        } elseif ($action === 'cancel_delete') {
            unset($_SESSION['professor_admin_delete_pending']);
        } elseif ($action === 'delete') {
            $targetId = (int) ($_POST['user_id'] ?? 0);
            $pending = $_SESSION['professor_admin_delete_pending'] ?? null;
            unset($_SESSION['professor_admin_delete_pending']);
            $confirmError = professor_admin_delete_confirmation_error(
                is_array($pending) ? $pending : null,
                $actorId,
                $targetId,
                time()
            );
            if ($confirmError !== null) {
                $error = $confirmError;
            } else {
                $result = professor_admin_delete_delegated($conn, $actorId, $targetId);
                if (empty($result['ok'])) {
                    $error = (string) ($result['error'] ?? 'Could not delete the account.');
                } else {
                    $_SESSION['message'] = 'Delegated Professor Admin deleted. The account can no longer sign in. Examinations, students, submissions, attempts, and results were kept.';
                    header('Location: professor_admin_accounts');
                    exit;
                }
            }
        } else {
            $error = 'Unknown action.';
        }
    }
}

$editAccount = null;
$editKeys = [];
if ($editId > 0 && !$showAdd) {
    $loadedAccount = professor_admin_load_account_row($conn, $editId);
    $block = professor_admin_target_manage_block(
        $loadedAccount['mode'],
        $loadedAccount['row'],
        $editId,
        $actorId,
        $canManage
    );
    if (!empty($loadedAccount['deleted'])) {
        if ($error === null) {
            $error = 'That Professor Admin account was deleted.';
        }
        $editId = 0;
    } elseif ($block !== null || (string) ($loadedAccount['role'] ?? '') !== 'professor_admin') {
        if ($error === null) {
            $error = $block ?? 'That account cannot be edited.';
        }
        $editId = 0;
    } else {
        $editAccount = $loadedAccount;
        $loadedKeys = professor_admin_fetch_keys($conn, $editId);
        if ($loadedKeys === null) {
            $error = 'Permissions could not be loaded. Nothing was changed.';
            $editAccount = null;
            $editId = 0;
            $editKeys = [];
        } else {
            $editKeys = ($error !== null && $formKeys !== [])
                ? $formKeys
                : $loadedKeys;
            if ($error === null || ($formSectionIds === [] && $formStudentIds === [])) {
                $savedScope = professor_admin_fetch_scope_ids($conn, $editId);
                if ($savedScope === null) {
                    $error = 'Student visibility could not be loaded. Nothing was changed.';
                    $editAccount = null;
                    $editId = 0;
                } elseif ($error === null) {
                    $formSectionIds = $savedScope['section_ids'];
                    $formStudentIds = $savedScope['student_ids'];
                    $formSectionGrants = $savedScope['section_grants'];
                }
            }
        }
    }
}

$deleteConfirm = null;
$storedDelete = $_SESSION['professor_admin_delete_pending'] ?? null;
if (is_array($storedDelete)) {
    $storedTargetId = (int) ($storedDelete['user_id'] ?? 0);
    if (professor_admin_delete_confirmation_error($storedDelete, $actorId, $storedTargetId, time()) !== null) {
        unset($_SESSION['professor_admin_delete_pending']);
    } else {
        $deleteConfirm = $storedDelete;
    }
}

$listError = null;
$accounts = professor_admin_list_accounts($conn, $listError);
if ($error === null && is_string($listError) && $listError !== '') {
    $error = $listError;
}
$flashMessage = $_SESSION['message'] ?? null;
unset($_SESSION['message']);
$flashError = $_SESSION['error'] ?? null;
unset($_SESSION['error']);
if ($error === null && is_string($flashError) && $flashError !== '') {
    $error = $flashError;
}

$checkedKeys = $editAccount ? $editKeys : $formKeys;
$checkedFlip = array_flip($checkedKeys);
$paaScopeCatalog = ['sections' => [], 'students' => []];
if (($canCreate && $tablesReady) || $editAccount) {
    $choiceGrants = $formSectionGrants;
    if ($editId > 0) {
        $persistedScope = professor_admin_fetch_scope_ids($conn, $editId);
        if (is_array($persistedScope)) {
            foreach ($persistedScope['section_grants'] as $persistedGrant) {
                $choiceGrants[] = $persistedGrant;
            }
        }
    }
    $paaScopeCatalog = professor_admin_scope_picker_catalog($conn, $actorId, '', 1, $choiceGrants);
}
$paaScopeSchoolIds = [];
foreach ($formSectionGrants as $grant) {
    if (!is_array($grant)) {
        continue;
    }
    $listedSchoolId = (int) ($grant['school_id'] ?? 0);
    if ($listedSchoolId > 0) {
        $paaScopeSchoolIds[$listedSchoolId] = $listedSchoolId;
    }
}
if ($formSchoolId <= 0 && count($paaScopeSchoolIds) === 1) {
    $formSchoolId = (int) array_values($paaScopeSchoolIds)[0];
}
$paaScopeSchoolCount = count($paaScopeSchoolIds);
$paaScopeSelectedSections = array_fill_keys($formSectionIds, true);
$paaScopeSelectedStudents = array_fill_keys($formStudentIds, true);
$paaScopeSelectedSectionSchools = [];
foreach ($formSectionGrants as $grant) {
    if (!is_array($grant)) {
        continue;
    }
    $grantSectionId = (int) ($grant['section_id'] ?? 0);
    $grantSchoolId = (int) ($grant['school_id'] ?? 0);
    if ($grantSectionId > 0 && $grantSchoolId > 0) {
        $paaScopeSelectedSectionSchools[$grantSectionId][$grantSchoolId] = true;
    }
}
$paaModalOpen = $showAdd && $canCreate && $tablesReady;

$professorFeatureHero = true;
$lmsHeroVariant = 'navy';
$adminHeroIcon = 'person-gear';
$adminHeroEyebrow = 'Examination management';
$adminHeroTitle = 'Professor admins';
$adminHeroSubtitle = 'Full-access accounts keep every module. A new teacher receives the standard view and report permissions for one school and the sections you select.';
$delegatedCount = 0;
$enabledCount = 0;
foreach ($accounts as $accountRow) {
    if (($accountRow['access_mode'] ?? '') === 'delegated') {
        $delegatedCount++;
    }
    if (!empty($accountRow['is_enabled'])) {
        $enabledCount++;
    }
}
$totalAccountsCount = count($accounts);
$fullAccessCount = max(0, $totalAccountsCount - $delegatedCount);
$adminHeroMeta = '<span class="lms-status lms-status--info">' . $totalAccountsCount . ' account' . ($totalAccountsCount === 1 ? '' : 's') . '</span>'
    . '<span class="lms-status lms-status--neutral">' . $delegatedCount . ' delegated</span>';
$adminBreadcrumbs = [['Dashboard', 'professor_admin_dashboard'], ['Professor admins']];
$adminHeroActions = ($canCreate && $tablesReady)
    ? '<button type="button" class="admin-btn admin-btn--primary admin-btn--sm" data-paa-open-add><i class="bi bi-plus-lg" aria-hidden="true"></i> Add Teacher</button>'
    : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once dirname(__DIR__) . '/includes/examination_head_admin.php'; ?>
  <?php $paaCssFile = dirname(__DIR__, 2) . '/assets/css/professor-admin-accounts.css'; ?>
  <link rel="stylesheet" href="<?php echo h((string) ($cssBase ?? '')); ?>/assets/css/professor-admin-accounts.css?v=<?php echo is_file($paaCssFile) ? (int) filemtime($paaCssFile) : 1; ?>">
</head>
<body class="font-sans antialiased admin-app admin-students-page examination-admin-page professor-admin paa-page<?php echo function_exists('ereview_lms_premium_body_class') ? ereview_lms_premium_body_class() : ''; ?>">
  <?php include __DIR__ . '/professor_admin_sidebar.php'; ?>

  <?php
    $toastSuccess = function_exists('ereview_lms_toast_take')
        ? ereview_lms_toast_take('success', is_string($flashMessage) ? $flashMessage : null)
        : null;
    include dirname(__DIR__, 2) . '/includes/components/admin_page_hero.php';
  ?>

  <?php if ($flashMessage && empty($toastSuccess)): ?>
    <div class="admin-flash admin-flash--success mb-3 p-3 rounded-xl flex items-center gap-2" role="status">
      <i class="bi bi-check-circle-fill"></i><span><?php echo h((string) $flashMessage); ?></span>
    </div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="admin-flash admin-flash--error mb-3 p-3 rounded-xl flex items-center gap-2" role="alert">
      <i class="bi bi-exclamation-triangle-fill"></i><span><?php echo h($error); ?></span>
    </div>
  <?php endif; ?>

  <div class="students-page-shell paa-shell">
    <?php if (!$tablesReady): ?>
      <section class="paa-card" role="status">
        <h2>Permissions are not installed</h2>
        <p>Apply <code>migrations/062_professor_admin_permissions.sql</code> before creating delegated accounts. Existing Professor Admin accounts keep full access until that migration is applied.</p>
      </section>
    <?php elseif (professor_admin_deleted_column_ready($conn) === false): ?>
      <section class="paa-card" role="status">
        <h2>Account deletion is not installed</h2>
        <p>Apply <code>migrations/070_professor_admin_account_tombstone.sql</code> before deleting a delegated account. Existing accounts and Disable/Enable stay as they are until that migration is applied.</p>
      </section>
    <?php endif; ?>

    <?php if ($canCreate && $tablesReady): ?>
      <dialog class="paa-modal" id="paaAddDialog" <?php echo $paaModalOpen ? 'data-open="1"' : ''; ?>>
        <div class="paa-modal__head">
          <h2>Add Teacher</h2>
          <button type="button" class="paa-modal__close" data-paa-close aria-label="Close">×</button>
        </div>
        <?php if ($error): ?>
          <div class="admin-flash admin-flash--error mb-3 p-3 rounded-xl" role="alert"><?php echo h($error); ?></div>
        <?php endif; ?>
          <p>This teacher receives the standard view and report permissions. Access covers the selected school and the sections you check. It does not include every student at that school, and it does not allow examination changes.</p>
          <form method="post" action="professor_admin_accounts?add=1" class="paa-form">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="create">
            <fieldset class="paa-account">
              <legend class="paa-section-title">Account information</legend>
              <div class="paa-account-grid">
                <label class="paa-field">Full name
                  <input type="text" name="full_name" required maxlength="120" value="<?php echo h($formName); ?>">
                </label>
                <label class="paa-field">Email
                  <input type="email" name="email" required maxlength="120" value="<?php echo h($formEmail); ?>" autocomplete="off">
                </label>
                <label class="paa-field paa-field--full">Initial password
                  <span class="paa-password">
                    <input type="password" name="password" required minlength="8" autocomplete="new-password" data-paa-password>
                    <button type="button" class="paa-password-toggle" data-paa-password-toggle aria-label="Show password" aria-pressed="false">
                      <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                  </span>
                </label>
              </div>
            </fieldset>
            <?php require __DIR__ . '/professor_admin_accounts_scope.php'; ?>
            <div class="paa-actions">
              <button type="submit" class="admin-btn admin-btn--primary">Create Teacher</button>
              <button type="button" class="admin-btn admin-btn--ghost" data-paa-close>Cancel</button>
              <p class="paa-workflow">The account is created when you submit. A duplicate email or an invalid school and section selection is rejected.</p>
            </div>
          </form>
      </dialog>
    <?php endif; ?>

    <?php if ($editAccount): ?>
      <section class="paa-card">
        <h2>Edit teacher access</h2>
        <p><?php echo h($editAccount['full_name']); ?> · <?php echo h($editAccount['email']); ?></p>
        <p class="paa-note">Saving keeps the standard teacher permissions. Section assignments follow the school and sections selected here. Individual student assignments already stored for this account are kept.</p>
        <form method="post" action="professor_admin_accounts?edit=<?php echo (int) $editId; ?>" class="paa-form">
          <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
          <input type="hidden" name="action" value="save_permissions">
          <input type="hidden" name="user_id" value="<?php echo (int) $editId; ?>">
          <?php require __DIR__ . '/professor_admin_accounts_scope.php'; ?>
          <div class="paa-actions">
            <button type="submit" class="admin-btn admin-btn--primary">Save permissions</button>
            <a class="admin-btn admin-btn--ghost" href="professor_admin_accounts">Cancel</a>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <?php if (is_array($deleteConfirm)): ?>
      <dialog class="paa-modal paa-modal--confirm" id="paaDeleteDialog" data-open="1">
        <div class="paa-modal__head">
          <div class="paa-modal__head-copy">
            <h2>Delete delegated Professor Admin</h2>
            <p class="paa-modal__sub">This action permanently removes sign-in access for this delegated account.</p>
          </div>
        </div>
        <div class="paa-modal__body">
          <p class="paa-confirm-lead"><strong><?php echo h((string) $deleteConfirm['full_name']); ?></strong> (<?php echo h((string) $deleteConfirm['email']); ?>) will disappear from this list and will not be able to sign in.</p>
          <p class="paa-confirm-note">Examinations, students, submissions, attempts, and results will be kept.</p>
        </div>
        <div class="paa-actions">
          <form method="post" action="professor_admin_accounts">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="user_id" value="<?php echo (int) $deleteConfirm['user_id']; ?>">
            <button type="submit" class="admin-btn admin-btn--danger"><i class="bi bi-trash" aria-hidden="true"></i> Delete permanently</button>
          </form>
          <form method="post" action="professor_admin_accounts">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <input type="hidden" name="action" value="cancel_delete">
            <button type="submit" class="admin-btn admin-btn--secondary">Cancel</button>
          </form>
        </div>
      </dialog>
    <?php endif; ?>

    <section class="lms-kpi-row" aria-label="Account summary">
      <article class="lms-kpi lms-kpi--total">
        <span class="lms-kpi__label"><i class="bi bi-people" aria-hidden="true"></i> Total Accounts</span>
        <span class="lms-kpi__value"><?php echo $totalAccountsCount; ?></span>
        <span class="lms-kpi__hint">Active Professor Admin directory</span>
      </article>
      <article class="lms-kpi lms-kpi--live">
        <span class="lms-kpi__label"><i class="bi bi-shield-check" aria-hidden="true"></i> Full Access</span>
        <span class="lms-kpi__value"><?php echo $fullAccessCount; ?></span>
        <span class="lms-kpi__hint">All examination modules</span>
      </article>
      <article class="lms-kpi lms-kpi--wait">
        <span class="lms-kpi__label"><i class="bi bi-person-badge" aria-hidden="true"></i> Delegated Teachers</span>
        <span class="lms-kpi__value"><?php echo $delegatedCount; ?></span>
        <span class="lms-kpi__hint">Scoped school &amp; section access</span>
      </article>
      <article class="lms-kpi lms-kpi--ok">
        <span class="lms-kpi__label"><i class="bi bi-check2-circle" aria-hidden="true"></i> Enabled</span>
        <span class="lms-kpi__value"><?php echo $enabledCount; ?></span>
        <span class="lms-kpi__hint">Allowed to sign in</span>
      </article>
    </section>

    <section class="prof-workspace lms-workspace paa-workspace">
      <div class="prof-workspace__head lms-workspace__head">
        <div class="lms-workspace__heading">
          <div class="lms-workspace__title-row">
            <h2 class="prof-workspace__title">Accounts</h2>
            <span class="prof-count lms-count-badge" id="paaVisibleCount"><?php echo $totalAccountsCount; ?> account<?php echo $totalAccountsCount === 1 ? '' : 's'; ?></span>
          </div>
          <p class="prof-workspace__sub">Manage full-access Professor Admins and delegated Teacher accounts.</p>
        </div>
      </div>

      <?php if ($accounts !== []): ?>
        <div class="students-toolbar page-filter lms-toolbar paa-toolbar" role="search" aria-label="Filter accounts">
          <div class="students-toolbar__search paa-toolbar__controls">
            <div class="students-search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input type="search" id="paaSearchQ" placeholder="Search name or email..." autocomplete="off" aria-label="Search accounts by name or email">
            </div>
            <select id="paaFilterAccess" aria-label="Filter by access mode" class="admin-btn admin-btn--secondary admin-btn--sm">
              <option value="">All access modes</option>
              <option value="full">Full access</option>
              <option value="delegated">Delegated</option>
            </select>
            <select id="paaFilterStatus" aria-label="Filter by account status" class="admin-btn admin-btn--secondary admin-btn--sm">
              <option value="">All statuses</option>
              <option value="enabled">Enabled</option>
              <option value="disabled">Disabled</option>
            </select>
            <button type="button" id="paaFilterClear" class="students-clear-link" hidden>Clear</button>
          </div>
        </div>
      <?php endif; ?>

      <div class="page-table students-table-shell lms-table-wrap overflow-hidden">
      <?php if ($accounts === []): ?>
        <div class="students-empty-cell lms-empty">
          <div class="lms-empty__title">No Professor Admin accounts found</div>
          <p class="text-sm mt-1 mb-0">Add a delegated Teacher account to grant scoped view and monitoring access.</p>
        </div>
      <?php else: ?>
        <div class="paa-table-wrap students-table-scroll">
          <table class="paa-table admin-students-table lms-table" id="paaAccountsTable">
            <colgroup>
              <col style="width:36%">
              <col style="width:14%">
              <col style="width:13%">
              <col style="width:15%">
              <col style="width:22%">
            </colgroup>
            <thead>
              <tr>
                <th scope="col">Account</th>
                <th scope="col">Access</th>
                <th scope="col">Status</th>
                <th scope="col">Permissions</th>
                <th scope="col" class="student-actions-head">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($accounts as $account): ?>
                <?php
                  $isFull = ($account['access_mode'] ?? '') !== 'delegated';
                  $isSelf = (int) $account['user_id'] === $actorId;
                  $isEnabled = !empty($account['is_enabled']);
                  $accName = (string) $account['full_name'];
                  $accEmail = (string) $account['email'];
                  $accInitial = strtoupper(mb_substr(trim($accName !== '' ? $accName : $accEmail), 0, 1));
                ?>
                <tr data-paa-row
                    data-paa-search="<?php echo h(strtolower($accName . ' ' . $accEmail)); ?>"
                    data-paa-access="<?php echo $isFull ? 'full' : 'delegated'; ?>"
                    data-paa-status="<?php echo $isEnabled ? 'enabled' : 'disabled'; ?>">
                  <td>
                    <div class="student-cell paa-account-cell">
                      <span class="student-avatar-media" aria-hidden="true">
                        <span class="student-avatar-initial"><?php echo h($accInitial !== '' ? $accInitial : 'A'); ?></span>
                      </span>
                      <div class="student-cell__text">
                        <span class="student-name">
                          <?php echo h($accName); ?>
                          <?php if ($isSelf): ?><span class="paa-you">You</span><?php endif; ?>
                        </span>
                        <span class="pcs-account-email"><?php echo h($accEmail); ?></span>
                      </div>
                    </div>
                  </td>
                  <td>
                    <?php if ($isFull): ?>
                      <span class="admin-badge admin-badge--info">Full access</span>
                    <?php else: ?>
                      <span class="admin-badge admin-badge--warning">Delegated</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($isEnabled): ?>
                      <span class="lms-status lms-status--ok">Enabled</span>
                    <?php else: ?>
                      <span class="lms-status lms-status--danger">Disabled</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="paa-perm-meta">
                    <?php if ($isFull): ?>
                      All modules
                    <?php elseif (($account['keys'] ?? []) === []): ?>
                      No module access
                    <?php else: ?>
                      <?php echo (int) count($account['keys']); ?> granted
                    <?php endif; ?>
                    </span>
                  </td>
                  <td class="student-action-cell">
                    <div class="paa-row-actions">
                    <?php if (!$isFull && $canManage && !$isSelf): ?>
                      <a class="admin-btn admin-btn--secondary admin-btn--sm" href="professor_admin_accounts?edit=<?php echo (int) $account['user_id']; ?>"><i class="bi bi-sliders" aria-hidden="true"></i> Edit</a>
                      <form method="post" action="professor_admin_accounts">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                        <input type="hidden" name="action" value="set_enabled">
                        <input type="hidden" name="user_id" value="<?php echo (int) $account['user_id']; ?>">
                        <input type="hidden" name="enabled" value="<?php echo $isEnabled ? '0' : '1'; ?>">
                        <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm"><?php echo $isEnabled ? 'Disable' : 'Enable'; ?></button>
                      </form>
                      <?php if (professor_admin_deleted_column_ready($conn) === true): ?>
                      <form method="post" action="professor_admin_accounts">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                        <input type="hidden" name="action" value="review_delete">
                        <input type="hidden" name="user_id" value="<?php echo (int) $account['user_id']; ?>">
                        <button type="submit" class="admin-btn admin-btn--danger-ghost admin-btn--sm">Delete</button>
                      </form>
                      <?php endif; ?>
                    <?php elseif ($isFull): ?>
                      <span class="paa-muted">Protected (Full admin)</span>
                    <?php endif; ?>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr id="paaFilterEmptyRow" hidden>
                <td colspan="5" class="students-empty-cell lms-empty">
                  <div class="lms-empty__title">No accounts match these filters</div>
                  <p class="text-sm mt-1 mb-0">Try clearing your search or changing the access/status filter.</p>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      </div>
    </section>
  </div>
  <script>
    (function () {
      var dialog = document.getElementById('paaAddDialog');
      function openDialog() {
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) {
          dialog.showModal();
        }
      }
      document.querySelectorAll('[data-paa-open-add]').forEach(function (button) {
        button.addEventListener('click', openDialog);
      });
      document.querySelectorAll('[data-paa-close]').forEach(function (button) {
        button.addEventListener('click', function () {
          if (dialog && dialog.open) {
            dialog.close();
          }
        });
      });
      if (dialog && dialog.getAttribute('data-open') === '1') {
        openDialog();
      }
      var deleteDialog = document.getElementById('paaDeleteDialog');
      if (deleteDialog && deleteDialog.getAttribute('data-open') === '1' && typeof deleteDialog.showModal === 'function' && !deleteDialog.open) {
        deleteDialog.showModal();
      }
      document.querySelectorAll('[data-paa-password-toggle]').forEach(function (button) {
        button.addEventListener('click', function () {
          var input = button.parentElement ? button.parentElement.querySelector('[data-paa-password]') : null;
          if (!input) {
            return;
          }
          var reveal = input.type === 'password';
          input.type = reveal ? 'text' : 'password';
          button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
          button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
          var icon = button.querySelector('i');
          if (icon) {
            icon.className = reveal ? 'bi bi-eye-slash' : 'bi bi-eye';
          }
        });
      });
      function applySchool(root) {
        var schoolSelect = root.querySelector('[data-paa-school]');
        var schoolId = schoolSelect ? schoolSelect.value : '';
        var visible = 0;
        root.querySelectorAll('.paa-section-grant').forEach(function (grant) {
          var schools = (grant.getAttribute('data-paa-schools') || '').split(',');
          var show = schoolId !== '' && schools.indexOf(schoolId) !== -1;
          grant.hidden = !show;
          var box = grant.querySelector('[data-paa-section]');
          if (!box) {
            return;
          }
          if (!show) {
            box.checked = false;
            box.disabled = true;
            return;
          }
          box.disabled = false;
          visible += 1;
        });
        var empty = root.querySelector('[data-paa-section-none]');
        if (empty) {
          empty.hidden = schoolId === '' || visible !== 0;
        }
      }
      document.querySelectorAll('[data-paa-scope]').forEach(function (root) {
        var schoolSelect = root.querySelector('[data-paa-school]');
        if (schoolSelect) {
          schoolSelect.addEventListener('change', function () { applySchool(root); });
        }
        applySchool(root);
      });
      document.querySelectorAll('[data-paa-sections-all]').forEach(function (button) {
        button.addEventListener('click', function () {
          var root = button.closest('fieldset') || document;
          root.querySelectorAll('[data-paa-section]').forEach(function (box) {
            var grant = box.closest('.paa-section-grant');
            if (!box.disabled && grant && !grant.hidden) {
              box.checked = true;
            }
          });
        });
      });
      document.querySelectorAll('[data-paa-sections-none]').forEach(function (button) {
        button.addEventListener('click', function () {
          var root = button.closest('fieldset') || document;
          root.querySelectorAll('[data-paa-section]').forEach(function (box) {
            var grant = box.closest('.paa-section-grant');
            if (!box.disabled && grant && !grant.hidden) {
              box.checked = false;
            }
          });
        });
      });

      var searchEl = document.getElementById('paaSearchQ');
      var accessEl = document.getElementById('paaFilterAccess');
      var statusEl = document.getElementById('paaFilterStatus');
      var clearEl = document.getElementById('paaFilterClear');
      var countEl = document.getElementById('paaVisibleCount');
      var emptyRow = document.getElementById('paaFilterEmptyRow');
      var rows = document.querySelectorAll('#paaAccountsTable tbody tr[data-paa-row]');

      function applyAccountFilters() {
        if (!rows.length) return;
        var q = searchEl ? String(searchEl.value || '').trim().toLowerCase() : '';
        var acc = accessEl ? String(accessEl.value || '') : '';
        var st = statusEl ? String(statusEl.value || '') : '';
        var shown = 0;
        rows.forEach(function (row) {
          var hay = row.getAttribute('data-paa-search') || '';
          var rAcc = row.getAttribute('data-paa-access') || '';
          var rSt = row.getAttribute('data-paa-status') || '';
          var ok = (q === '' || hay.indexOf(q) !== -1)
            && (acc === '' || rAcc === acc)
            && (st === '' || rSt === st);
          row.hidden = !ok;
          if (ok) shown += 1;
        });
        if (emptyRow) {
          emptyRow.hidden = shown > 0;
        }
        if (countEl) {
          countEl.textContent = shown + ' account' + (shown === 1 ? '' : 's');
        }
        if (clearEl) {
          clearEl.hidden = (q === '' && acc === '' && st === '');
        }
      }

      if (searchEl) searchEl.addEventListener('input', applyAccountFilters);
      if (accessEl) accessEl.addEventListener('change', applyAccountFilters);
      if (statusEl) statusEl.addEventListener('change', applyAccountFilters);
      if (clearEl) {
        clearEl.addEventListener('click', function () {
          if (searchEl) searchEl.value = '';
          if (accessEl) accessEl.value = '';
          if (statusEl) statusEl.value = '';
          applyAccountFilters();
        });
      }
    }());
  </script>
</body>
</html>
