<?php
/**
 * Teacher-facing score surfaces use the existing release decision.
 * Source order and pure helper checks. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php';

$fails = [];
$passes = 0;

function surface_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function surface_src(string $relative): string
{
    $src = file_get_contents(dirname(__DIR__) . '/' . ltrim($relative, '/'));

    return is_string($src) ? $src : '';
}

$scoped = surface_src('examination/includes/examination_monitor_scoped_view.php');
$helpers = surface_src('examination/includes/examination_monitor_helpers.php');
$monitor = surface_src('examination/professor/professor_examination_monitor.php');
$dashboard = surface_src('examination/professor/professor_admin_dashboard.php');
$listView = surface_src('examination/includes/examination_monitor_list_view.php');
$release = surface_src('examination/includes/professor_admin_answer_release.php');

$flagPos = strpos($scoped, '$pemCorrectnessWithheld = !isset($delegatedAnswerKeysReleased) || !$delegatedAnswerKeysReleased');
$scoreEcho = strpos($scoped, "\$st['correct_count']");
$jsFlag = strpos($scoped, 'var pemCorrectnessWithheld');
$jsGuard = strpos($scoped, 'if (pemCorrectnessWithheld || s.correctness_withheld)');
$avgGuard = strpos($scoped, "elAvg.textContent = '—'");
surface_check(
    $fails,
    $passes,
    'initial roster HTML withholds scores and does not put them in data attributes',
    $flagPos !== false
    && $scoreEcho !== false
    && $flagPos < $scoreEcho
    && str_contains($scoped, 'average_score')
    && !str_contains($scoped, 'data-score')
    && !str_contains($scoped, 'data-correct')
);
surface_check(
    $fails,
    $passes,
    'live refresh script withholds score cells and the average before using payload numbers',
    $jsFlag !== false
    && $jsGuard !== false
    && $avgGuard !== false
    && $jsFlag < $jsGuard
    && $jsGuard < $avgGuard
);

$payloadBuild = strpos($helpers, "'correct_count' => \$correctLive");
$releaseCall = strpos($helpers, 'professor_admin_monitor_scores_released');
$withholdCall = strpos($helpers, 'professor_admin_withhold_live_monitor($payload)');
$payloadReturn = strrpos($helpers, 'return $payload;');
surface_check(
    $fails,
    $passes,
    'live JSON withholds correct_count and score percentage unless release is explicitly allowed',
    $payloadBuild !== false
    && $releaseCall !== false
    && $withholdCall !== false
    && $payloadReturn !== false
    && $payloadBuild < $releaseCall
    && $releaseCall < $withholdCall
    && $withholdCall < $payloadReturn
    && str_contains($helpers, 'if ($scoresReleased !== true)')
);

surface_check(
    $fails,
    $passes,
    'dashboard recent scores and the monitor list use the existing release helpers',
    str_contains($dashboard, 'professor_admin_withhold_college_activity_scores')
    && str_contains($dashboard, 'a.exam_id')
    && str_contains($dashboard, 'e.review_sheet_available_from')
    && str_contains($monitor, 'professor_admin_withhold_monitor_list_scores')
    && str_contains($monitor, 'professor_admin_apply_diagnostic_score_release')
    && str_contains($monitor, 'professor_admin_monitor_scores_released')
    && str_contains($listView, 'answers_withheld')
);

$audience = strpos($release, 'function professor_admin_college_answer_keys_released');
$audienceEnd = strpos($release, 'function professor_admin_withhold_correctness_row');
$audienceBody = ($audience !== false && $audienceEnd !== false && $audienceEnd > $audience)
    ? substr($release, $audience, $audienceEnd - $audience)
    : '';
surface_check(
    $fails,
    $passes,
    'release audience stays the full eligible set and a failed decision stays closed',
    str_contains($audienceBody, 'professor_admin_release_audience_lookup')
    && str_contains($audienceBody, 'return true')
    && strpos($audienceBody, 'professor_admin_student_scope_restricted') < strpos($audienceBody, 'return true')
    && !str_contains($audienceBody, 'professor_admin_visible_student_ids')
    && str_contains($monitor, '$delegatedAnswerKeysReleased = false')
);

$live = professor_admin_withhold_live_monitor([
    'avg_score' => 88.0,
    'pass_count' => 3,
    'fail_count' => 1,
    'taking_count' => 2,
    'submitted_count' => 4,
    'students' => [[
        'full_name' => 'Ada',
        'attempt_status' => 'submitted',
        'answered_count' => 10,
        'correct_count' => 8,
        'score_pct_answered' => 80.0,
    ]],
]);
surface_check(
    $fails,
    $passes,
    'withheld live payload keeps progress counts and does not replace a score with zero',
    $live['taking_count'] === 2
    && $live['submitted_count'] === 4
    && $live['avg_score'] === null
    && $live['students'][0]['full_name'] === 'Ada'
    && $live['students'][0]['answered_count'] === 10
    && $live['students'][0]['correct_count'] === null
    && $live['students'][0]['score_pct_answered'] === null
    && $live['students'][0]['correct_count'] !== 0
    && !empty($live['correctness_withheld'])
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
