<?php
/**
 * Dashboard upload links and direct college-upload denial.
 * Source checks only. No database connection and no writes.
 */
declare(strict_types=1);

$fails = [];
$passes = 0;

function upload_surface_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function upload_surface_src(string $relative): string
{
    $src = file_get_contents(dirname(__DIR__) . '/' . $relative);

    return is_string($src) ? $src : '';
}

$dashboard = upload_surface_src('examination/professor/professor_admin_dashboard.php');
$activity = upload_surface_src('examination/professor/professor_monitor.php');
$endpoint = upload_surface_src('examination/examinee/college_upload_file.php');
$tasks = upload_surface_src('examination/professor/professor_upload_tasks.php');
$htaccess = upload_surface_src('.htaccess');
$link = 'college_upload_file?s=<?php echo (int) $s[\'submission_id\']; ?>';
$denyRule = 'RewriteRule ^uploads/college(?:/|$) - [F,L]';
$serveRule = 'RewriteRule ^ - [L]';
$denyAt = strpos($htaccess, $denyRule);
$serveAt = strpos($htaccess, $serveRule);

upload_surface_check(
    $fails,
    $passes,
    'dashboard file links use the authorized submission route',
    str_contains($dashboard, $link)
    && str_contains($activity, $link)
    && !str_contains($dashboard, 'file_path')
    && !str_contains($dashboard, "h(\$s['file_path'])")
);
upload_surface_check(
    $fails,
    $passes,
    'a dashboard row without a submission id does not fall back to a raw path',
    str_contains($dashboard, '(int) ($s[\'submission_id\'] ?? 0) > 0')
    && !str_contains($dashboard, 'href="<?php echo h($s[\'file_path\'])')
);
upload_surface_check(
    $fails,
    $passes,
    'root htaccess denies uploads/college before real files are served',
    $denyAt !== false && $serveAt !== false && $denyAt < $serveAt
);
upload_surface_check(
    $fails,
    $passes,
    'the college deny rule does not cover other upload directories or the PHP route',
    preg_match('#^uploads/college(?:/|$)#', 'uploads/college/12/paper.pdf') === 1
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/college') === 1
    && preg_match('#^uploads/college(?:/|$)#', 'uploads/other/file.pdf') !== 1
    && preg_match('#^uploads/college(?:/|$)#', 'college_upload_file') !== 1
    && preg_match('#^uploads/college(?:/|$)#', 'examination/examinee/college_upload_file.php') !== 1
);
$requireAt = strpos($endpoint, "professor_admin_require(\$conn, 'uploads.view')");
$ownerAt = strpos($endpoint, 'college_upload_user_can_read_submission');
$visibleAt = strpos($endpoint, 'professor_admin_student_visible');
$sendAt = strpos($endpoint, 'readfile($full)');
upload_surface_check(
    $fails,
    $passes,
    'authorized PHP downloads still require upload permission and ownership before sending',
    $requireAt !== false
    && $ownerAt !== false
    && $visibleAt !== false
    && $sendAt !== false
    && $requireAt < $sendAt
    && $ownerAt < $sendAt
    && $visibleAt < $sendAt
    && str_contains($endpoint, "\$_GET['s']")
);
upload_surface_check(
    $fails,
    $passes,
    'upload task page permissions are unchanged',
    str_contains($tasks, "professor_admin_require(\$conn, 'uploads.manage')")
    && str_contains($tasks, "professor_admin_require(\$conn, 'uploads.view')")
    && strpos($tasks, "professor_admin_require(\$conn, 'uploads.manage')") < strpos($tasks, "if (\$action === 'save_uploads_module')")
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
