<?php
/**
 * Repair corrupted local users table ("doesn't exist in engine").
 * Localhost / XAMPP only.
 */
mysqli_report(MYSQLI_REPORT_OFF);
require __DIR__ . '/db.php';

function step(string $label, $ok, string $extra = ''): void
{
    echo ($ok ? '[ok] ' : '[!!] ') . $label;
    if ($extra !== '') {
        echo ' — ' . $extra;
    }
    echo PHP_EOL;
}

mysqli_query($conn, 'SET FOREIGN_KEY_CHECKS=0');

$drop = mysqli_query($conn, 'DROP TABLE IF EXISTS `users`');
step('DROP TABLE users', (bool) $drop, $drop ? '' : mysqli_error($conn));

if (!$drop) {
    // Orphaned dictionary entry: create a throwaway table, swap files is hard on Windows.
    // Try discarding via a temporary recreate dance on information_schema.
    echo "Trying alternate cleanup...\n";
    $datadirRow = mysqli_fetch_row(mysqli_query($conn, 'SHOW VARIABLES LIKE "datadir"'));
    $datadir = rtrim(str_replace('\\', '/', (string) ($datadirRow[1] ?? '')), '/');
    echo "datadir={$datadir}\n";
    $usersIbd = $datadir . '/ereview/users.ibd';
    $usersFrm = $datadir . '/ereview/users.frm';
    foreach ([$usersIbd, $usersFrm] as $path) {
        if (is_file($path)) {
            $renamed = $path . '.broken_' . time();
            $ok = @rename($path, $renamed);
            step('rename ' . basename($path), $ok, $ok ? $renamed : 'failed');
        } else {
            step('missing file ' . basename($path), true, 'not present');
        }
    }
    $drop2 = mysqli_query($conn, 'DROP TABLE IF EXISTS `users`');
    step('DROP TABLE users (retry)', (bool) $drop2, $drop2 ? '' : mysqli_error($conn));
    if (!$drop2) {
        fwrite(STDERR, "Could not drop corrupted users table. Stop MySQL in XAMPP, delete ereview/users.* under the MySQL data folder, start MySQL, then re-run this script.\n");
        exit(1);
    }
}

$sql = "CREATE TABLE `users` (
  `user_id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(150) NOT NULL,
  `review_type` enum('reviewee','undergrad') NOT NULL DEFAULT 'reviewee',
  `school` varchar(150) DEFAULT NULL,
  `school_other` varchar(150) DEFAULT NULL,
  `payment_proof` varchar(255) DEFAULT NULL,
  `email` varchar(120) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','student','college_student','professor_admin') DEFAULT 'student',
  `status` enum('pending','approved','rejected','archived') DEFAULT 'pending',
  `section` varchar(64) DEFAULT NULL,
  `student_number` varchar(64) DEFAULT NULL,
  `college_examination_access` varchar(32) NOT NULL DEFAULT 'none',
  `access_start` datetime DEFAULT NULL,
  `access_end` datetime DEFAULT NULL,
  `access_months` int DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `last_login_ip` varchar(64) DEFAULT NULL,
  `last_login_user_agent` varchar(500) DEFAULT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `use_default_avatar` tinyint(1) NOT NULL DEFAULT 1,
  `weekly_activity_goal` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci";

$create = mysqli_query($conn, $sql);
step('CREATE TABLE users', (bool) $create, $create ? '' : mysqli_error($conn));
if (!$create) {
    exit(1);
}

$adminHash = password_hash('AdminLocal1!', PASSWORD_DEFAULT);
$studentHash = password_hash('LocalStudent1!', PASSWORD_DEFAULT);
$accessEnd = date('Y-m-d H:i:s', strtotime('+1 year'));

$insAdmin = mysqli_prepare(
    $conn,
    "INSERT INTO users (full_name, email, password, role, status, access_end)
     VALUES ('Local Admin', 'admin@ereview.ph', ?, 'admin', 'approved', NULL)"
);
mysqli_stmt_bind_param($insAdmin, 's', $adminHash);
$okA = mysqli_stmt_execute($insAdmin);
step('seed admin', $okA, $okA ? 'admin@ereview.ph / AdminLocal1!' : mysqli_error($conn));
mysqli_stmt_close($insAdmin);

$insStudent = mysqli_prepare(
    $conn,
    "INSERT INTO users (full_name, email, password, role, status, access_end)
     VALUES ('Local Student', 'local.student@ereview.test', ?, 'student', 'approved', ?)"
);
mysqli_stmt_bind_param($insStudent, 'ss', $studentHash, $accessEnd);
$okS = mysqli_stmt_execute($insStudent);
$studentId = (int) mysqli_insert_id($conn);
step('seed student', $okS, $okS ? "local.student@ereview.test / LocalStudent1! (user_id={$studentId})" : mysqli_error($conn));
mysqli_stmt_close($insStudent);

// Ensure grant tables exist + grant for student
mysqli_query(
    $conn,
    "CREATE TABLE IF NOT EXISTS `access_grants` (
      `grant_id` BIGINT NOT NULL AUTO_INCREMENT,
      `user_id` INT NOT NULL,
      `source` ENUM('purchase','free_access','admin_manual','complimentary','extension') NOT NULL,
      `payment_id` BIGINT NULL,
      `payment_item_id` BIGINT NULL,
      `free_access_request_id` BIGINT NULL,
      `content_type` VARCHAR(32) NOT NULL,
      `content_id` INT NOT NULL DEFAULT 0,
      `content_label` VARCHAR(200) NULL,
      `starts_at` DATETIME NOT NULL,
      `ends_at` DATETIME NOT NULL,
      `status` ENUM('active','expired','revoked') NOT NULL DEFAULT 'active',
      `granted_by` INT NULL,
      `revoked_at` DATETIME NULL,
      `revoke_reason` VARCHAR(255) NULL,
      `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`grant_id`),
      KEY `idx_grants_user_active` (`user_id`, `status`, `ends_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

mysqli_query(
    $conn,
    "CREATE TABLE IF NOT EXISTS `student_content_permissions` (
      `permission_id` bigint(20) NOT NULL AUTO_INCREMENT,
      `user_id` int(11) NOT NULL,
      `content_type` varchar(32) NOT NULL,
      `content_id` int(11) NOT NULL DEFAULT 0,
      `access_level` varchar(32) NOT NULL DEFAULT 'view',
      `granted_by` int(11) DEFAULT NULL,
      `granted_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`permission_id`),
      UNIQUE KEY `uq_student_content_perm` (`user_id`, `content_type`, `content_id`),
      KEY `idx_scp_user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

if ($studentId > 0) {
    mysqli_query($conn, "DELETE FROM access_grants WHERE user_id = {$studentId}");
    mysqli_query(
        $conn,
        "INSERT INTO access_grants
          (user_id, source, content_type, content_id, content_label, starts_at, ends_at, status, granted_by)
         VALUES ({$studentId}, 'admin_manual', 'full_lms', 0, 'Local LMS UI access', NOW(), DATE_ADD(NOW(), INTERVAL 12 MONTH), 'active', 1)"
    );
    mysqli_query(
        $conn,
        "INSERT INTO student_content_permissions (user_id, content_type, content_id, access_level, granted_by)
         VALUES ({$studentId}, 'full_lms', 0, 'view', 1)
         ON DUPLICATE KEY UPDATE access_level = VALUES(access_level), updated_at = NOW()"
    );
    step('student grant + SCA', true);
}

mysqli_query($conn, 'SET FOREIGN_KEY_CHECKS=1');

$chk = mysqli_query($conn, 'SELECT user_id, email, role, status FROM users');
echo "---users---\n";
while ($chk && ($row = mysqli_fetch_assoc($chk))) {
    echo implode(' | ', $row) . PHP_EOL;
}
echo "Done. Use local_login or the credentials above.\n";
