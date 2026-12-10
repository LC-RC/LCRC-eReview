<?php
/**
 * Delegated answer-release audience completeness.
 * Pure checks. No database connection and no writes.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php';
require_once dirname(__DIR__) . '/examination/includes/examination_eligibility.php';

$fails = [];
$passes = 0;

function audience_check(array &$fails, int &$passes, string $name, bool $ok): void
{
    if ($ok) {
        $passes++;
        echo "PASS  {$name}\n";
        return;
    }
    $fails[] = $name;
    echo "FAIL  {$name}\n";
}

function audience_user(int $userId, string $status = 'approved', string $reviewType = 'undergrad'): array
{
    return [
        'user_id' => $userId,
        'role' => 'college_student',
        'status' => $status,
        'review_type' => $reviewType,
        'section' => 'Section A',
    ];
}

function audience_submitted(int $userId): array
{
    return [
        $userId => ['status' => 'submitted', 'submitted_at' => '2026-03-01 09:00:00'],
    ];
}

$all = professor_admin_release_audience_compose(
    'all',
    'college_student',
    null,
    null,
    null,
    [8, 2, 8, 0],
    null
);
audience_check($fails, $passes, 'successful all-students lookup keeps the eligible ids', $all === [2, 8]);

$sections = professor_admin_release_audience_compose(
    'sections',
    'college_student',
    null,
    ['Section A'],
    [
        ['user_id' => 4, 'section' => 'section a'],
        ['user_id' => 5, 'section' => 'Other'],
    ],
    null,
    null
);
audience_check($fails, $passes, 'successful sections lookup keeps only matching section students', $sections === [4]);

$individuals = professor_admin_release_audience_compose(
    'users',
    'college_student',
    [9, 1, 1],
    null,
    null,
    null,
    [audience_user(1), audience_user(9, 'pending')]
);
audience_check(
    $fails,
    $passes,
    'successful individual lookup keeps students who still match the existing scope rule',
    $individuals === [1]
);

$mixed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [6],
    ['Section A'],
    [
        ['user_id' => 7, 'section' => 'Section A'],
        ['user_id' => 6, 'section' => 'Section A'],
    ],
    null,
    [audience_user(6)]
);
audience_check($fails, $passes, 'successful sections-and-users lookup keeps both parts', $mixed === [6, 7]);
$unapprovedExplicit = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [11],
    ['Section A'],
    [],
    null,
    [audience_user(11, 'pending')]
);
$wrongScopeExplicit = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [12],
    [],
    [],
    null,
    [audience_user(12, 'approved', 'reviewee')]
);
audience_check(
    $fails,
    $passes,
    'an unapproved explicit id is excluded from sections-and-users release',
    $unapprovedExplicit === [] && $wrongScopeExplicit === []
);
$moved = audience_user(11);
$moved['section'] = 'Section Z';
$moved['college_school_id'] = 99;
$approvedMoved = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [11],
    ['Section A'],
    [],
    null,
    [$moved]
);
audience_check(
    $fails,
    $passes,
    'an approved explicit id stays after a section or school change when the existing scope rule passes',
    $approvedMoved === [11]
);

$sectionQueryFailed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [4, 5],
    null,
    [['user_id' => 8, 'section' => 'Section A']],
    null,
    null
);
audience_check(
    $fails,
    $passes,
    'a failed section query discards individually assigned students',
    $sectionQueryFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $sectionQueryFailed, true, audience_submitted(4) + audience_submitted(5)) === false
);

$individualQueryFailed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    null,
    ['Section A'],
    [['user_id' => 8, 'section' => 'Section A']],
    null,
    null
);
audience_check(
    $fails,
    $passes,
    'a failed individual query discards section students',
    $individualQueryFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $individualQueryFailed, true, audience_submitted(8)) === false
);

$memberQueryFailed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [4, 5],
    ['Section A'],
    null,
    null,
    null
);
audience_check(
    $fails,
    $passes,
    'a failed section-member query discards the individual ids already loaded',
    $memberQueryFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $memberQueryFailed, true, audience_submitted(4) + audience_submitted(5)) === false
);

$perUserFailed = professor_admin_release_audience_compose(
    'users',
    'college_student',
    [3, 4],
    null,
    null,
    null,
    [audience_user(3), false]
);
audience_check(
    $fails,
    $passes,
    'a failed per-user lookup discards the users that loaded',
    $perUserFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $perUserFailed, true, audience_submitted(3)) === false
);

$emptyAll = professor_admin_release_audience_compose('all', 'college_student', null, null, null, [], null);
$emptySections = professor_admin_release_audience_compose('sections', 'college_student', null, [], null, null, null);
$emptyUsers = professor_admin_release_audience_compose('users', 'college_student', [], null, null, null, []);
audience_check(
    $fails,
    $passes,
    'a successful empty audience stays closed',
    $emptyAll === []
    && $emptySections === []
    && $emptyUsers === []
    && professor_admin_answer_release_from_audience(true, 'open', $emptyAll, true, []) === false
    && professor_admin_answer_release_from_audience(true, 'open', [], true, [])
        === professor_admin_answer_release_ready(true, 'open', 0, 0)
);

$explicitLookupFailed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [11],
    ['Section A'],
    [['user_id' => 7, 'section' => 'Section A']],
    null,
    [false]
);
audience_check(
    $fails,
    $passes,
    'a failed explicit eligibility lookup discards the whole sections-and-users audience',
    $explicitLookupFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $explicitLookupFailed, true, audience_submitted(7)) === false
);

$emptyMixed = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [],
    [],
    [],
    null,
    []
);
audience_check(
    $fails,
    $passes,
    'a successful empty sections-and-users audience is not a failed lookup',
    $emptyMixed === []
    && $explicitLookupFailed === null
    && professor_admin_answer_release_from_audience(true, 'open', $emptyMixed, true, []) === false
);

$duplicates = professor_admin_release_audience_compose(
    'sections_and_users',
    'college_student',
    [7, 7, 3],
    ['Section A'],
    [
        ['user_id' => 7, 'section' => 'Section A'],
        ['user_id' => 3, 'section' => 'Section A'],
    ],
    null,
    [audience_user(3), audience_user(7)]
);
audience_check($fails, $passes, 'duplicate user ids are kept once', $duplicates === [3, 7]);

$attemptsFailed = professor_admin_answer_release_from_audience(
    true,
    'open',
    [1, 2],
    false,
    audience_submitted(1) + audience_submitted(2)
);
audience_check(
    $fails,
    $passes,
    'a failed attempts query keeps a complete audience closed',
    $attemptsFailed === false
    && professor_admin_answer_release_ready(true, 'open', 2, 0) === false
);

audience_check(
    $fails,
    $passes,
    'full and legacy-full release does not wait on the audience lookup',
    professor_admin_answer_release_from_audience(false, 'pending', null, false, []) === true
    && professor_admin_answer_release_ready(false, 'no_schedule', 0, 0) === true
);

$incomplete = professor_admin_release_audience_compose(
    'users',
    'college_student',
    [1, 2],
    null,
    null,
    null,
    [audience_user(1)]
);
audience_check(
    $fails,
    $passes,
    'an incomplete per-user list is not a complete audience',
    $incomplete === null
);

$release = file_get_contents(dirname(__DIR__) . '/examination/includes/professor_admin_answer_release.php');
$release = is_string($release) ? $release : '';
$fnStart = strpos($release, 'function professor_admin_college_answer_keys_released');
$fnEnd = strpos($release, 'function professor_admin_withhold_item_answer_keys');
$body = ($fnStart !== false && $fnEnd !== false && $fnEnd > $fnStart)
    ? substr($release, $fnStart, $fnEnd - $fnStart)
    : '';
$scopePos = strpos($body, 'professor_admin_student_scope_restricted');
$earlyReturn = strpos($body, 'return true');
$lookupPos = strpos($body, 'professor_admin_release_audience_lookup');
$nullPos = strpos($body, 'empty($lookup[\'ok\'])');
audience_check(
    $fails,
    $passes,
    'delegated release returns before the completion check when the lookup fails',
    $scopePos !== false
    && $earlyReturn !== false
    && $lookupPos !== false
    && $nullPos !== false
    && $scopePos < $earlyReturn
    && $earlyReturn < $lookupPos
    && $lookupPos < $nullPos
    && str_contains($body, 'professor_admin_answer_release_from_audience(true, $status, null, false, [])')
    && !str_contains($release, 'examination_pure_assigned_user_ids')
    && function_exists('examination_pure_assigned_user_ids')
);

echo "\n{$passes} passed, " . count($fails) . " failed\n";
exit($fails === [] ? 0 : 1);
