<?php
/**
 * Delegated score withholding before answer release.
 * Pure checks. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php';

$fails = [];
$passes = 0;

function score_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

$list = [
    'exam_type' => 'college_exam',
    'assessment_id' => 4,
    'roster_count' => 3,
    'taking_count' => 1,
    'submitted_count' => 2,
    'avg_score' => 81.5,
];
$hiddenList = professor_admin_apply_list_score_release($list, false);
$shownList = professor_admin_apply_list_score_release($list, true);
score_check(
    $fails,
    $passes,
    'monitoring-list average is withheld before release and restored after release',
    $hiddenList['avg_score'] === null
    && !empty($hiddenList['answers_withheld'])
    && $hiddenList['avg_score'] !== 0
    && $hiddenList['taking_count'] === 1
    && $hiddenList['submitted_count'] === 2
    && $hiddenList['roster_count'] === 3
    && $shownList['avg_score'] === 81.5
    && empty($shownList['answers_withheld'])
);

$activity = [
    'exam_id' => 4,
    'full_name' => 'Ada',
    'status' => 'submitted',
    'submitted_at' => '2026-03-01 09:00:00',
    'score' => 80,
    'correct_count' => 8,
];
$hiddenActivity = professor_admin_apply_activity_score_release($activity, false);
$shownActivity = professor_admin_apply_activity_score_release($activity, true);
score_check(
    $fails,
    $passes,
    'dashboard and activity-monitor scores are withheld before release and restored after release',
    $hiddenActivity['score'] === null
    && $hiddenActivity['correct_count'] === null
    && $hiddenActivity['score'] !== 0
    && $hiddenActivity['status'] === 'submitted'
    && $hiddenActivity['submitted_at'] === '2026-03-01 09:00:00'
    && $hiddenActivity['full_name'] === 'Ada'
    && $shownActivity['score'] === 80
    && $shownActivity['correct_count'] === 8
    && $shownActivity['status'] === 'submitted'
);

$metrics = [
    'taking_count' => 1,
    'submitted_count' => 2,
    'avg_score' => 76.5,
    'pass_count' => 2,
    'fail_count' => 1,
];
$subjects = [[
    'subject_code' => 'MATH',
    'subject_name' => 'Math',
    'average_score' => 76.5,
    'score_pct' => 76.5,
    'attempt_count' => 2,
]];
$hiddenDiag = professor_admin_apply_diagnostic_score_release($metrics, $subjects, false);
$shownDiag = professor_admin_apply_diagnostic_score_release($metrics, $subjects, true);
score_check(
    $fails,
    $passes,
    'diagnostic average and subject percentages are withheld before release and restored after release',
    $hiddenDiag['metrics']['avg_score'] === null
    && $hiddenDiag['metrics']['pass_count'] === null
    && $hiddenDiag['metrics']['fail_count'] === null
    && $hiddenDiag['metrics']['avg_score'] !== 0
    && $hiddenDiag['metrics']['taking_count'] === 1
    && $hiddenDiag['metrics']['submitted_count'] === 2
    && $hiddenDiag['subject_averages'][0]['average_score'] === null
    && $hiddenDiag['subject_averages'][0]['score_pct'] === null
    && $hiddenDiag['subject_averages'][0]['attempt_count'] === 2
    && $hiddenDiag['subject_averages'][0]['subject_code'] === 'MATH'
    && $shownDiag['metrics']['avg_score'] === 76.5
    && $shownDiag['metrics']['pass_count'] === 2
    && $shownDiag['subject_averages'][0]['average_score'] === 76.5
);

$progress = professor_admin_withhold_progress_scores([[
    'name' => 'Ada',
    'status' => 'Submitted',
    'score' => '80%',
    'mark' => 'Pass',
]]);
score_check(
    $fails,
    $passes,
    'progress export status stays while a withheld score is not zero',
    $progress[0]['status'] === 'Submitted'
    && $progress[0]['name'] === 'Ada'
    && $progress[0]['score'] === '—'
    && $progress[0]['mark'] === '—'
    && $progress[0]['score'] !== '0'
    && $progress[0]['score'] !== '0%'
);

$release = file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php');
$helpers = file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_helpers.php');
$listView = file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_list_view.php');
$scoped = file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_scoped_view.php');
$dashboard = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_admin_dashboard.php');
$activityPage = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_monitor.php');
$monitor = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_examination_monitor.php');
$pdf = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_examination_monitor_pdf.php');
$xlsx = file_get_contents(dirname(__DIR__) . '/examination/professor/professor_examination_monitor_xlsx.php');
$release = is_string($release) ? $release : '';
$helpers = is_string($helpers) ? $helpers : '';
$listView = is_string($listView) ? $listView : '';
$scoped = is_string($scoped) ? $scoped : '';
$dashboard = is_string($dashboard) ? $dashboard : '';
$activityPage = is_string($activityPage) ? $activityPage : '';
$monitor = is_string($monitor) ? $monitor : '';
$pdf = is_string($pdf) ? $pdf : '';
$xlsx = is_string($xlsx) ? $xlsx : '';

$decisionStart = strpos($release, 'function professor_admin_monitor_scores_released');
$decisionEnd = strpos($release, 'function professor_admin_apply_list_score_release');
$decision = ($decisionStart !== false && $decisionEnd !== false && $decisionEnd > $decisionStart)
    ? substr($release, $decisionStart, $decisionEnd - $decisionStart)
    : '';
$scopePos = strpos($decision, 'professor_admin_student_scope_restricted');
$earlyTrue = strpos($decision, 'return true');
$diagnosticFalse = strpos($decision, "return false");
$collegeCall = strpos($decision, 'professor_admin_college_answer_keys_released');
score_check(
    $fails,
    $passes,
    'full and legacy-full score release returns before the delegated diagnostic and college decisions',
    $scopePos !== false
    && $earlyTrue !== false
    && $diagnosticFalse !== false
    && $collegeCall !== false
    && $scopePos < $earlyTrue
    && $earlyTrue < $diagnosticFalse
    && $diagnosticFalse < $collegeCall
    && !str_contains($decision, 'examination_pure_assigned_user_ids')
);

score_check(
    $fails,
    $passes,
    'list, dashboard, activity, diagnostic, live, and export routes use the release decision before rendering scores',
    str_contains($listView, 'answers_withheld')
    && str_contains($monitor, 'professor_admin_withhold_monitor_list_scores')
    && str_contains($monitor, 'professor_admin_apply_diagnostic_score_release')
    && str_contains($dashboard, 'professor_admin_withhold_college_activity_scores')
    && str_contains($activityPage, 'professor_admin_withhold_college_activity_scores')
    && str_contains($scoped, 'pemCorrectnessWithheld')
    && str_contains($scoped, 'average_score')
    && str_contains($helpers, 'professor_admin_monitor_scores_released')
    && str_contains($pdf, 'professor_admin_monitor_scores_released')
    && str_contains($xlsx, 'professor_admin_monitor_scores_released')
    && str_contains($helpers, 'professor_admin_withhold_live_monitor')
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
