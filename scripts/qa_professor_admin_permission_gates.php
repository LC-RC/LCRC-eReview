<?php
/**
 * Phase 3B batch 2: server-side permission gates.
 * Source checks and pure access decisions. No database writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_permissions.php';

$fails = [];
$passes = 0;

function paa_gate_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function paa_gate_src(string $relative): string
{
    return (string) file_get_contents(dirname(__DIR__) . '/' . $relative);
}

function paa_gate_has(string $relative, string $needle): bool
{
    return str_contains(paa_gate_src($relative), $needle);
}

$gates = [
    'dashboard.view' => ['examination/professor/professor_admin_dashboard.php', "professor_admin_require(\$conn, 'dashboard.view')"],
    'students.manage create' => ['examination/professor/professor_create_college_student.php', "professor_admin_require(\$conn, 'students.manage')"],
    'students.manage reviewee' => ['examination/professor/professor_create_reviewee.php', "professor_admin_require(\$conn, 'students.manage')"],
    'sections.view' => ['examination/professor/professor_college_sections.php', "'sections.view'"],
    'sections.manage' => ['examination/professor/professor_college_sections.php', "'sections.manage'"],
    'students.view schools' => ['examination/professor/professor_college_schools.php', "'students.view'"],
    'students.manage schools' => ['examination/professor/professor_college_schools.php', "'students.manage'"],
    'examinations.view list' => ['examination/professor/professor_examinations.php', "professor_admin_require(\$conn, 'examinations.view')"],
    'examinations.create duplicate' => ['examination/professor/professor_examinations.php', "professor_admin_require(\$conn, 'examinations.create')"],
    'examinations.delete list' => ['examination/professor/professor_examinations.php', "professor_admin_require(\$conn, 'examinations.delete')"],
    'examinations.publish editor' => ['examination/professor/professor_examination_edit.php', "professor_admin_require(\$conn, 'examinations.publish')"],
    'examinations.edit editor' => ['examination/professor/professor_examination_edit.php', "professor_admin_require(\$conn, 'examinations.edit')"],
    'examinations.view question list' => ['examination/professor/professor_examination_questions_ajax.php', "professor_admin_require(\$conn, 'examinations.view', 'json')"],
    'examinations.edit question ajax' => ['examination/professor/professor_examination_questions_ajax.php', "professor_admin_require(\$conn, 'examinations.edit', 'json')"],
    'examinations.edit ai' => ['examination/professor/professor_exam_ai.php', "professor_admin_require(\$conn, 'examinations.edit', 'json')"],
    'examinations.edit legacy regular' => ['examination/professor/professor_exam_edit_legacy.php', "professor_admin_require(\$conn, 'examinations.edit')"],
    'examinations.publish legacy regular' => ['examination/professor/professor_exam_edit_legacy.php', "professor_admin_require(\$conn, 'examinations.publish')"],
    'examinations.edit legacy diagnostic' => ['examination/professor/professor_diagnostic_batch_edit_legacy.php', "professor_admin_require(\$conn, 'examinations.edit')"],
    'monitoring.view page' => ['examination/professor/professor_examination_monitor.php', "professor_admin_require(\$conn, 'monitoring.view')"],
    'examinations.edit review schedule' => ['examination/professor/professor_examination_monitor.php', "professor_admin_require(\$conn, 'examinations.edit')"],
    'monitoring.view live' => ['examination/professor/professor_examination_monitor_live.php', "professor_admin_require(\$conn, 'monitoring.view', 'json')"],
    'monitoring.view activity' => ['examination/professor/professor_monitor.php', "professor_admin_require(\$conn, 'monitoring.view')"],
    'monitoring.export pdf' => ['examination/professor/professor_examination_monitor_pdf.php', "professor_admin_require(\$conn, 'monitoring.export')"],
    'monitoring.export xlsx' => ['examination/professor/professor_examination_monitor_xlsx.php', "professor_admin_require(\$conn, 'monitoring.export')"],
    'results.export pdf' => ['examination/professor/professor_examination_monitor_analytics_pdf.php', "professor_admin_require(\$conn, 'results.export')"],
    'results.export xlsx' => ['examination/professor/professor_examination_monitor_analytics_xlsx.php', "professor_admin_require(\$conn, 'results.export')"],
    'results.view review sheet' => ['examination/professor/professor_exam_review_sheet.php', "professor_admin_require(\$conn, 'results.view')"],
    'uploads.view tasks' => ['examination/professor/professor_upload_tasks.php', "professor_admin_require(\$conn, 'uploads.view')"],
    'uploads.manage tasks' => ['examination/professor/professor_upload_tasks.php', "professor_admin_require(\$conn, 'uploads.manage')"],
    'uploads.view submissions' => ['examination/professor/professor_upload_task_monitor.php', "professor_admin_require(\$conn, 'uploads.view')"],
    'uploads.manage submissions' => ['examination/professor/professor_upload_task_monitor.php', "professor_admin_require(\$conn, 'uploads.manage')"],
    'uploads.view file' => ['examination/examinee/college_upload_file.php', "professor_admin_require(\$conn, 'uploads.view')"],
];
foreach ($gates as $name => $spec) {
    paa_gate_check($fails, $passes, $name . ' gate is present', paa_gate_has($spec[0], $spec[1]));
}

$monitor = paa_gate_src('examination/professor/professor_examination_monitor.php');
$editPos = strpos($monitor, "professor_admin_require(\$conn, 'examinations.edit')");
$updatePos = strpos($monitor, 'UPDATE college_exams SET review_sheet_available_from');
paa_gate_check(
    $fails,
    $passes,
    'review schedule permission is checked before the exam update',
    $editPos !== false && $updatePos !== false && $editPos < $updatePos
);

$live = paa_gate_src('examination/professor/professor_examination_monitor_live.php');
$liveRequire = strpos($live, "professor_admin_require(\$conn, 'monitoring.view', 'json')");
$liveLoad = strpos($live, 'examination_monitor_load_context(');
$liveRelease = strpos($live, 'ereview_release_session_lock()');
paa_gate_check(
    $fails,
    $passes,
    'live poll permission is checked after session unlock and before the monitor query',
    $liveRelease !== false && $liveRequire !== false && $liveLoad !== false
    && $liveRelease < $liveRequire && $liveRequire < $liveLoad
);

$empty = ['mode' => 'delegated', 'enabled' => true, 'keys' => [], 'resolved' => true];
$full = ['mode' => 'full', 'enabled' => true, 'keys' => [], 'resolved' => true];
$legacy = ['mode' => 'legacy_full', 'enabled' => true, 'keys' => [], 'resolved' => true];
$unresolved = professor_admin_unresolved_account_state();
$keys = [
    'dashboard.view',
    'students.manage',
    'sections.view',
    'sections.manage',
    'examinations.view',
    'examinations.create',
    'examinations.edit',
    'examinations.delete',
    'examinations.publish',
    'monitoring.view',
    'monitoring.export',
    'results.view',
    'results.export',
    'uploads.view',
    'uploads.manage',
];
$emptyDenied = true;
$fullAllowed = true;
$legacyAllowed = true;
$unresolvedDenied = true;
foreach ($keys as $key) {
    if (professor_admin_state_allows($empty, $key)) {
        $emptyDenied = false;
    }
    if (!professor_admin_state_allows($full, $key)) {
        $fullAllowed = false;
    }
    if (!professor_admin_state_allows($legacy, $key)) {
        $legacyAllowed = false;
    }
    if (professor_admin_state_allows($unresolved, $key)) {
        $unresolvedDenied = false;
    }
}
$onlyView = ['mode' => 'delegated', 'enabled' => true, 'keys' => ['monitoring.view'], 'resolved' => true];
paa_gate_check($fails, $passes, 'empty delegated set cannot pass a gated key', $emptyDenied);
paa_gate_check($fails, $passes, 'full account still passes every gated key', $fullAllowed);
paa_gate_check($fails, $passes, 'legacy-full account still passes every gated key', $legacyAllowed);
paa_gate_check($fails, $passes, 'unresolved account state is denied for every gated key', $unresolvedDenied);
paa_gate_check(
    $fails,
    $passes,
    'monitoring.view does not allow export, publish, or edit',
    professor_admin_state_allows($onlyView, 'monitoring.view')
    && !professor_admin_state_allows($onlyView, 'monitoring.export')
    && !professor_admin_state_allows($onlyView, 'results.export')
    && !professor_admin_state_allows($onlyView, 'examinations.publish')
    && !professor_admin_state_allows($onlyView, 'examinations.edit')
);

echo $passes . ' passed, ' . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
