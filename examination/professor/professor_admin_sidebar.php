<?php
/**
 * Professor admin shell - uses admin styling; brand links to professor dashboard.
 */
require_once dirname(__DIR__, 2) . '/includes/url_helpers.php';
require_once dirname(__DIR__) . '/includes/professor_admin_permissions.php';
$appShellCurrentScript = ereview_page_basename();
$appShellTheme = 'admin';
$appShellSidebarHeader = 'brand';
$appShellBrandHref = 'professor_admin_dashboard';
$appShellHideEmpowerPromo = true;
$appShellDrawerClose = true;

$appShellNavConfig = [
    [
        'label' => 'Overview',
        'items' => [
            ['label' => 'Dashboard', 'href' => 'professor_admin_dashboard', 'icon' => 'bi-speedometer2', 'title' => 'Overview', 'active' => ['professor_admin_dashboard']],
            ['label' => 'Accounts', 'href' => 'professor_admin_accounts', 'icon' => 'bi-person-gear', 'title' => 'Professor Admin accounts', 'active' => ['professor_admin_accounts']],
        ],
    ],
    [
        'label' => 'Examination',
        'items' => [
            ['label' => 'Students', 'href' => 'professor_college_students', 'icon' => 'bi-people', 'title' => 'College Examination students', 'active' => ['professor_college_students', 'student_registration', 'professor_create_college_student', 'professor_create_reviewee', 'professor_college_student_view', 'professor_college_schools']],
            ['label' => 'Sections', 'href' => 'professor_college_sections', 'icon' => 'bi-collection', 'title' => 'Centralized College Examination sections', 'active' => ['professor_college_sections']],
            ['label' => 'Schools', 'href' => 'professor_college_schools', 'icon' => 'bi-building', 'title' => 'School directory', 'active' => ['professor_college_schools']],
            ['label' => 'Examinations', 'href' => 'professor_examinations', 'icon' => 'bi-journal-text', 'title' => 'All examinations', 'active' => ['professor_examinations', 'professor_examination_edit', 'professor_exams', 'professor_exam_edit', 'professor_diagnostic_batches', 'professor_diagnostic_batch_edit']],
            ['label' => 'Monitoring', 'href' => 'professor_examination_monitor', 'icon' => 'bi-graph-up', 'title' => 'Examination monitoring', 'active' => ['professor_examination_monitor', 'professor_exam_monitor', 'professor_diagnostic_monitor']],
            ['label' => 'Upload tasks', 'href' => 'professor_upload_tasks', 'icon' => 'bi-folder-plus', 'title' => 'Assignment uploads', 'active' => ['professor_upload_tasks', 'professor_upload_task_monitor']],
        ],
    ],
];

if (isset($conn) && $conn instanceof mysqli) {
    $appShellNavConfig = professor_admin_filter_nav($conn, $appShellNavConfig);
}

$professorAdminShellCss = dirname(__DIR__, 2) . '/assets/css/professor-admin-shell.css';
if (is_file($professorAdminShellCss)) {
    echo '<link rel="stylesheet" href="' . h(ereview_url('assets/css/professor-admin-shell.css')) . '?v=' . filemtime($professorAdminShellCss) . '" data-professor-admin-shell="1">' . "\n";
}

$professorAdminPagesCss = dirname(__DIR__, 2) . '/assets/css/professor-admin-pages.css';
if (is_file($professorAdminPagesCss)) {
    echo '<link rel="stylesheet" href="' . h(ereview_url('assets/css/professor-admin-pages.css')) . '?v=' . filemtime($professorAdminPagesCss) . '" data-professor-admin-pages="1">' . "\n";
}

require dirname(__DIR__, 2) . '/includes/components/app_shell_sidebar.php';

$professorAdminShellJs = dirname(__DIR__, 2) . '/assets/js/professor-admin-shell.js';
if (is_file($professorAdminShellJs)) {
    echo '<script src="' . h(ereview_url('assets/js/professor-admin-shell.js')) . '?v=' . filemtime($professorAdminShellJs) . '" defer></script>' . "\n";
}
