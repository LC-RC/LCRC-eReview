<?php
/**
 * Delegated answer-release analytics redaction.
 * Pure checks. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php';
require_once dirname(__DIR__) . '/examination/includes/examination_monitor_analytics_export.php';

$fails = [];
$passes = 0;

function analytics_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function analytics_sample(): array
{
    return [
        'submitted_count' => 2,
        'taking_count' => 1,
        'avg_score' => 80.0,
        'pass_count' => 1,
        'fail_count' => 1,
        'passing_rate' => 50.0,
        'passing_rate_label' => '50.0%',
        'weakest_subject' => ['name' => 'Math', 'accuracy' => 20.0, 'accuracy_label' => '20.0%'],
        'histogram' => [['label' => '80-100', 'count' => 1]],
        'questions' => [['question_id' => 9, 'correct' => 1, 'stem' => 'Secret']],
        'weak_questions' => [['question_id' => 9]],
        'weak_subjects' => [['name' => 'Math']],
        'weak_topics' => [['name' => 'Only topic']],
        'subjects' => [[
            'name' => 'Math',
            'presented' => 1,
            'answered' => 1,
            'unanswered' => 0,
            'correct' => 1,
            'incorrect' => 0,
            'accuracy' => 100.0,
            'accuracy_label' => '100.0%',
            'incorrect_rate' => 0.0,
            'incorrect_rate_label' => '0.0%',
        ]],
        'topics' => [[
            'name' => 'Only topic',
            'subject_name' => 'Math',
            'presented' => 1,
            'answered' => 1,
            'unanswered' => 0,
            'correct' => 1,
            'incorrect' => 0,
            'accuracy' => 100.0,
            'accuracy_label' => '100.0%',
            'incorrect_rate_label' => '0.0%',
        ]],
        'examinee_topics' => [[
            'user_id' => 4,
            'full_name' => 'Ada',
            'student_number' => '2026-1',
            'section' => 'Section A',
            'subject_name' => 'Math',
            'topic_name' => 'Only topic',
            'presented' => 1,
            'answered' => 1,
            'correct' => 1,
            'incorrect' => 0,
            'accuracy' => 100.0,
            'accuracy_label' => '100.0%',
            'exam_score_label' => '100%',
        ]],
        'examinee_subjects' => [[
            'user_id' => 4,
            'full_name' => 'Ada',
            'presented' => 1,
            'answered' => 1,
            'correct' => 1,
            'incorrect' => 0,
            'accuracy_label' => '100.0%',
            'exam_score_label' => '100%',
        ]],
        'totals' => [
            'presented' => 1,
            'answered' => 1,
            'correct' => 1,
            'incorrect' => 0,
            'accuracy' => 100.0,
        ],
    ];
}

$original = analytics_sample();
$hidden = professor_admin_withhold_item_answer_keys($original);
$subject = $hidden['subjects'][0];
$topic = $hidden['topics'][0];
$person = $hidden['examinee_topics'][0];

analytics_check(
    $fails,
    $passes,
    'subject correctness is removed before release',
    $subject['correct'] === null
    && $subject['incorrect'] === null
    && $subject['accuracy'] === null
    && $subject['accuracy_label'] === null
    && $subject['presented'] === 1
    && $subject['answered'] === 1
);
analytics_check(
    $fails,
    $passes,
    'topic correctness is removed before release',
    $topic['correct'] === null
    && $topic['incorrect'] === null
    && $topic['accuracy_label'] === null
    && $topic['name'] === 'Only topic'
);
analytics_check(
    $fails,
    $passes,
    'a one-question topic does not keep a correct or incorrect count',
    $topic['presented'] === 1
    && $topic['correct'] === null
    && $topic['incorrect'] === null
    && !str_contains(json_encode($topic), '100.0%')
);
analytics_check(
    $fails,
    $passes,
    'per-student topic correctness is removed before release',
    $person['correct'] === null
    && $person['incorrect'] === null
    && $person['accuracy'] === null
    && $person['exam_score_label'] === null
    && $person['full_name'] === 'Ada'
);
analytics_check(
    $fails,
    $passes,
    'accuracy percentages are removed before release',
    $hidden['totals']['accuracy'] === null
    && $hidden['avg_score'] === null
    && $hidden['passing_rate'] === null
    && $hidden['passing_rate_label'] === null
    && $hidden['histogram'] === []
    && $hidden['weakest_subject'] === null
    && $hidden['submitted_count'] === 2
    && $hidden['taking_count'] === 1
);

$subjectSheet = examination_monitor_analytics_export_sections($hidden, [[
    'student_number' => '2026-1',
    'name' => 'Ada',
    'email' => 'ada@example.test',
    'status' => 'Submitted',
    'score' => '1/1',
    'mark' => 'Pass',
]]);
$subjectLine = implode('|', $subjectSheet[1]['rows'][0]);
$topicLine = implode('|', $subjectSheet[2]['rows'][0]);
$questionLine = implode('|', $subjectSheet[3]['rows'] ?? ['']);
$personLine = implode('|', $subjectSheet[5]['rows'][0]);
analytics_check(
    $fails,
    $passes,
    'analytics sheet cells do not keep correctness counts',
    !str_contains($subjectLine, '100')
    && !str_contains($topicLine, '100')
    && !str_contains($personLine, '100')
    && !str_contains($subjectLine, '|1|0|')
    && str_contains($subjectLine, 'Math')
    && str_contains($personLine, 'Ada')
    && $questionLine === ''
);
$progress = professor_admin_withhold_progress_scores([[
    'student_number' => '2026-1',
    'name' => 'Ada',
    'email' => 'ada@example.test',
    'status' => 'Submitted',
    'score' => '1/1',
    'mark' => 'Pass',
]]);
$progressSheet = examination_monitor_analytics_progress_matrix($progress);
analytics_check(
    $fails,
    $passes,
    'progress export keeps status and removes score and mark',
    ($progressSheet[0][4] ?? '') === 'Submitted'
    && ($progressSheet[0][5] ?? '') === '—'
    && ($progressSheet[0][6] ?? '') === '—'
);

$restored = analytics_sample();
analytics_check(
    $fails,
    $passes,
    'withholding does not change the analytics used after release',
    $original['subjects'][0]['correct'] === 1
    && $original['topics'][0]['accuracy_label'] === '100.0%'
    && $restored['examinee_topics'][0]['correct'] === 1
    && $restored['avg_score'] === 80.0
);
$openSheet = examination_monitor_analytics_class_matrix($restored['subjects'], false);
analytics_check(
    $fails,
    $passes,
    'a released subject row still exports its correctness count',
    in_array('1', $openSheet[0], true)
    && in_array('100.0%', $openSheet[0], true)
);

analytics_check(
    $fails,
    $passes,
    'full and legacy release does not enter the delegated audience gate',
    professor_admin_answer_release_from_audience(false, 'pending', null, false, []) === true
    && professor_admin_answer_release_ready(false, 'no_schedule', 0, 0) === true
);

$live = professor_admin_withhold_live_monitor([
    'avg_score' => 80,
    'pass_count' => 1,
    'fail_count' => 1,
    'submitted_count' => 2,
    'taking_count' => 1,
    'students' => [[
        'full_name' => 'Ada',
        'attempt_status' => 'submitted',
        'answered_count' => 1,
        'correct_count' => 1,
        'score_pct_answered' => 100,
    ]],
]);
analytics_check(
    $fails,
    $passes,
    'live monitoring keeps progress and removes correctness',
    $live['avg_score'] === null
    && $live['pass_count'] === null
    && $live['submitted_count'] === 2
    && $live['taking_count'] === 1
    && $live['students'][0]['answered_count'] === 1
    && $live['students'][0]['attempt_status'] === 'submitted'
    && $live['students'][0]['correct_count'] === null
    && $live['students'][0]['score_pct_answered'] === null
    && $live['students'][0]['full_name'] === 'Ada'
);

$roster = professor_admin_withhold_roster_results([[
    'user_id' => 4,
    'attempt_status' => 'submitted',
    'correct_count' => 1,
    'total_count' => 1,
]]);
$classified = examination_monitor_analytics_classify_examinee(
    'submitted',
    $roster[0]['correct_count'],
    $roster[0]['total_count']
);
analytics_check(
    $fails,
    $passes,
    'a withheld roster is not graded pass or fail',
    $roster[0]['attempt_status'] === 'submitted'
    && $classified['graded'] === false
    && $classified['percent'] === null
    && $classified['mark'] === ''
);

$view = file_get_contents(dirname(__DIR__) . '/examination/includes/examination_monitor_analytics_view.php');
$view = is_string($view) ? $view : '';
$withheldPos = strpos($view, 'answer_keys_withheld');
$profilePos = strpos($view, 'examineeProfiles');
analytics_check(
    $fails,
    $passes,
    'the analytics page returns before embedding correctness profiles',
    $withheldPos !== false && $profilePos !== false && $withheldPos < $profilePos
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
