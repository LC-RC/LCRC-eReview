<?php
require_once dirname(__DIR__, 2) . '/auth.php';
requireRole('professor_admin');
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';
professor_admin_require(
    $conn,
    (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') ? 'students.manage' : 'students.view'
);
require_once dirname(__DIR__) . '/includes/college_schema.php';
require_once dirname(__DIR__) . '/includes/college_schools.php';

$pageTitle = 'Schools';
$csrf = generateCSRFToken();
$actorId = (int) (getCurrentUserId() ?? 0);
$canManageSchools = professor_admin_can($conn, $actorId, 'students.manage');
$error = null;

if (!college_school_catalog_ready($conn)) {
    $error = 'School directory is not installed. Apply migration 055_college_schools_directory.sql.';
}

if ($error === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken((string) ($_POST['csrf_token'] ?? ''))) {
        $error = 'Invalid request. Please try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'create') {
            $res = college_schools_create($conn, (string) ($_POST['school_name'] ?? ''), $actorId, (string) ($_POST['status'] ?? 'active'));
            if (!empty($res['ok'])) {
                $_SESSION['message'] = 'School created.';
                header('Location: professor_college_schools');
                exit;
            }
            $error = (string) ($res['error'] ?? 'Could not create school.');
        } elseif ($action === 'update') {
            $res = college_schools_update(
                $conn,
                (int) ($_POST['school_id'] ?? 0),
                (string) ($_POST['school_name'] ?? ''),
                (string) ($_POST['status'] ?? 'active'),
                $actorId
            );
            if (!empty($res['ok'])) {
                $_SESSION['message'] = 'School updated.';
                header('Location: professor_college_schools');
                exit;
            }
            $error = (string) ($res['error'] ?? 'Could not update school.');
        } elseif ($action === 'set_status') {
            $res = college_schools_set_status(
                $conn,
                (int) ($_POST['school_id'] ?? 0),
                (string) ($_POST['status'] ?? 'active'),
                $actorId
            );
            if (!empty($res['ok'])) {
                $_SESSION['message'] = 'School status updated.';
                header('Location: professor_college_schools');
                exit;
            }
            $error = (string) ($res['error'] ?? 'Could not update status.');
        }
    }
}

$schools = $error === 'School directory is not installed. Apply migration 055_college_schools_directory.sql.'
    ? []
    : college_schools_list($conn, false, 'directory');
$studentCounts = [];
foreach ($schools as $schoolRow) {
    $studentCounts[(int) ($schoolRow['school_id'] ?? 0)] = 0;
}
if ($studentCounts !== [] && college_schools_user_id_column_ready($conn)) {
    $countQuery = mysqli_query(
        $conn,
        'SELECT college_school_id, COUNT(*) AS c
         FROM users
         WHERE college_school_id > 0
         GROUP BY college_school_id'
    );
    if ($countQuery) {
        while ($countRow = mysqli_fetch_assoc($countQuery)) {
            $countId = (int) ($countRow['college_school_id'] ?? 0);
            if (isset($studentCounts[$countId])) {
                $studentCounts[$countId] = (int) ($countRow['c'] ?? 0);
            }
        }
        mysqli_free_result($countQuery);
    }
}

$flashMessage = $_SESSION['message'] ?? null;
unset($_SESSION['message']);

$adminLoadStudentsCss = true;
$professorFeatureHero = true;
$adminHeroIcon = 'building';
$adminHeroEyebrow = 'Examination management';
$adminHeroTitle = 'Schools';
$adminHeroSubtitle = 'Create and rename directory schools. Existing students stay unassigned until you save a school on their profile.';
$adminBreadcrumbs = [['Dashboard', 'professor_admin_dashboard'], ['Schools']];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once dirname(__DIR__) . '/includes/examination_head_admin.php'; ?>
</head>
<body class="font-sans antialiased admin-app admin-students-page examination-admin-page professor-admin">
  <?php include __DIR__ . '/professor_admin_sidebar.php'; ?>
  <?php include dirname(__DIR__, 2) . '/includes/components/admin_page_hero.php'; ?>

  <?php if ($flashMessage): ?>
    <div class="admin-flash admin-flash--success mb-3 p-3 rounded-xl flex items-center gap-2" role="status">
      <i class="bi bi-check-circle-fill"></i><span><?php echo h((string) $flashMessage); ?></span>
    </div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="admin-flash admin-flash--error mb-3 p-3 rounded-xl flex items-center gap-2" role="alert">
      <i class="bi bi-exclamation-triangle-fill"></i><span><?php echo h($error); ?></span>
    </div>
  <?php endif; ?>

  <div class="students-page-shell">
    <?php if ($canManageSchools): ?>
    <section class="prof-workspace mb-4">
      <h2 class="examination-section-title">Add school</h2>
      <form method="post" class="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="create">
        <div>
          <label class="block text-xs font-semibold uppercase tracking-wide opacity-70 mb-1" for="newSchoolName">School name</label>
          <input id="newSchoolName" type="text" name="school_name" required maxlength="150" class="w-full">
        </div>
        <div>
          <label class="block text-xs font-semibold uppercase tracking-wide opacity-70 mb-1" for="newSchoolStatus">Status</label>
          <select id="newSchoolStatus" name="status" class="w-full">
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
        <button type="submit" class="admin-btn admin-btn--primary admin-btn--sm">Create school</button>
      </form>
    </section>
    <?php endif; ?>

    <section class="prof-workspace">
      <h2 class="examination-section-title">Directory</h2>
      <?php if ($schools === []): ?>
        <p class="text-sm opacity-80">No directory schools yet.</p>
      <?php else: ?>
        <div class="students-table-scroll">
          <table class="w-full text-left">
            <thead>
              <tr>
                <th>School</th>
                <th>Status</th>
                <th>Assigned students</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($schools as $school): ?>
                <?php
                  $schoolId = (int) ($school['school_id'] ?? 0);
                  $schoolStatus = (string) ($school['status'] ?? 'active');
                  $nextStatus = $schoolStatus === 'active' ? 'inactive' : 'active';
                ?>
                <tr>
                  <td>
                    <?php if ($canManageSchools): ?>
                    <form method="post" class="flex gap-2 items-center">
                      <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="school_id" value="<?php echo $schoolId; ?>">
                      <input type="hidden" name="status" value="<?php echo h($schoolStatus); ?>">
                      <input type="text" name="school_name" required maxlength="150" class="w-full" value="<?php echo h((string) ($school['school_name'] ?? '')); ?>">
                      <button type="submit" class="admin-btn admin-btn--secondary admin-btn--sm">Rename</button>
                    </form>
                    <?php else: ?>
                      <?php echo h((string) ($school['school_name'] ?? '')); ?>
                    <?php endif; ?>
                  </td>
                  <td><?php echo h(ucfirst($schoolStatus)); ?></td>
                  <td><?php echo (int) ($studentCounts[$schoolId] ?? 0); ?></td>
                  <td>
                    <?php if ($canManageSchools): ?>
                    <form method="post">
                      <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                      <input type="hidden" name="action" value="set_status">
                      <input type="hidden" name="school_id" value="<?php echo $schoolId; ?>">
                      <input type="hidden" name="status" value="<?php echo h($nextStatus); ?>">
                      <button type="submit" class="admin-btn admin-btn--ghost admin-btn--sm"><?php echo $nextStatus === 'active' ? 'Activate' : 'Deactivate'; ?></button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
</body>
</html>
