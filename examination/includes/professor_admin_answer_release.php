<?php
/**
 * Delegated Teacher answer-key release.
 * Full and legacy-full callers keep the existing review behavior.
 * This file does not start, score, submit, or finalize attempts.
 */
declare(strict_types=1);

require_once __DIR__ . '/college_exam_helpers.php';

/**
 * A delegated Teacher may see correct answers only when the review window is
 * open and every eligible examinee has a completed attempt.
 * Full and legacy-full are not restricted here.
 */
function professor_admin_answer_release_ready(bool $delegatedScope, string $reviewStatus, int $eligibleCount, int $completedCount): bool
{
    if (!$delegatedScope) {
        return true;
    }
    if ($reviewStatus !== 'open' || $eligibleCount < 1 || $completedCount < $eligibleCount) {
        return false;
    }

    return true;
}

/**
 * Reuse the existing college completion rule. An expired attempt counts only
 * when that rule already treats it as submitted.
 */
function professor_admin_examinee_attempt_completed(?array $attempt): bool
{
    return college_exam_attempt_is_effectively_submitted($attempt);
}

/**
 * Positive unique user ids in ascending order.
 *
 * @param list<mixed> $ids
 * @return list<int>
 */
function professor_admin_release_audience_ids(array $ids): array
{
    $out = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $out[$id] = $id;
        }
    }
    $list = array_values($out);
    sort($list);

    return $list;
}

/**
 * Assemble one complete release audience from reads that already happened.
 * null for a read means that read failed. An empty array means the read succeeded and returned nothing.
 * false inside $perUserRows means that one explicit-id lookup failed.
 * A row of null means the user is not an examinee and is omitted.
 * $perUserRows must align with the deduplicated ascending explicit ids.
 * Sections-and-users rechecks those explicit ids with the same scope rule as individual-only mode.
 * Section membership is unchanged and is not filtered by school.
 * Returns null when any required part failed so the caller discards the whole audience.
 *
 * @param list<int>|null $assignedUserIds
 * @param list<string>|null $assignedSections
 * @param list<array<string,mixed>>|null $sectionMembers
 * @param list<int>|null $allStudentIds
 * @param list<array<string,mixed>|null|false>|null $perUserRows
 * @return list<int>|null
 */
function professor_admin_release_audience_compose(
    string $mode,
    string $scope,
    ?array $assignedUserIds,
    ?array $assignedSections,
    ?array $sectionMembers,
    ?array $allStudentIds,
    ?array $perUserRows
): ?array {
    require_once __DIR__ . '/examination_eligibility.php';
    $mode = examination_normalize_assignment_mode($mode);
    $scope = examination_normalize_examinee_scope($scope);
    if ($mode === 'all') {
        if ($allStudentIds === null) {
            return null;
        }

        return professor_admin_release_audience_ids($allStudentIds);
    }

    $ids = [];
    if ($mode === 'users' || $mode === 'sections_and_users') {
        if ($assignedUserIds === null) {
            return null;
        }
        $unique = professor_admin_release_audience_ids($assignedUserIds);
        if ($perUserRows === null || count($perUserRows) !== count($unique)) {
            return null;
        }
        foreach ($unique as $index => $userId) {
            $row = $perUserRows[$index];
            if ($row === false || ($row !== null && !is_array($row))) {
                return null;
            }
            if (is_array($row) && diagnostic_exam_user_matches_examinee_scope($row, $scope)) {
                $ids[] = $userId;
            }
        }
        if ($mode === 'users') {
            return professor_admin_release_audience_ids($ids);
        }
    }

    if ($mode === 'sections' || $mode === 'sections_and_users') {
        if ($assignedSections === null) {
            return null;
        }
        $sections = [];
        foreach ($assignedSections as $section) {
            $sections[] = (string) $section;
        }
        if ($sections !== []) {
            if ($sectionMembers === null) {
                return null;
            }
            foreach ($sectionMembers as $row) {
                if (!is_array($row)) {
                    return null;
                }
                if (examination_section_is_in_list((string) ($row['section'] ?? ''), $sections)) {
                    $ids[] = (int) ($row['user_id'] ?? 0);
                }
            }
        }
    }

    return professor_admin_release_audience_ids($ids);
}

/**
 * @return list<array<string,mixed>>|null null when prepare, execute, or the result failed
 */
function professor_admin_release_prepare_rows(mysqli $conn, string $sql, int $id): ?array
{
    $statement = null;
    try {
        $statement = mysqli_prepare($conn, $sql);
        if (!$statement instanceof mysqli_stmt) {
            return null;
        }
        if (!mysqli_stmt_bind_param($statement, 'i', $id)) {
            mysqli_stmt_close($statement);

            return null;
        }
        if (!mysqli_stmt_execute($statement)) {
            mysqli_stmt_close($statement);

            return null;
        }
        $result = mysqli_stmt_get_result($statement);
        if (!$result instanceof mysqli_result) {
            mysqli_stmt_close($statement);

            return null;
        }
        $rows = [];
        while ($row = mysqli_fetch_assoc($result)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }
        mysqli_free_result($result);
        mysqli_stmt_close($statement);

        return $rows;
    } catch (Throwable $e) {
        if ($statement instanceof mysqli_stmt) {
            try {
                mysqli_stmt_close($statement);
            } catch (Throwable $closeError) {
            }
        }

        return null;
    }
}

/**
 * @return list<array<string,mixed>>|null null when the query failed
 */
function professor_admin_release_query_rows(mysqli $conn, string $sql): ?array
{
    try {
        $result = mysqli_query($conn, $sql);
    } catch (Throwable $e) {
        return null;
    }
    if (!$result instanceof mysqli_result) {
        return null;
    }
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        if (is_array($row)) {
            $rows[] = $row;
        }
    }
    mysqli_free_result($result);

    return $rows;
}

/**
 * false when the examinee read failed. null when the user row is absent.
 *
 * @return array<string,mixed>|null|false
 */
function professor_admin_release_load_user_row(mysqli $conn, int $userId)
{
    if ($userId <= 0) {
        return null;
    }
    $rows = professor_admin_release_prepare_rows(
        $conn,
        "SELECT user_id, role, status, review_type, TRIM(COALESCE(section,'')) AS section, student_number FROM users WHERE user_id=? LIMIT 1",
        $userId
    );
    if ($rows === null) {
        return false;
    }

    return $rows[0] ?? null;
}

/**
 * Current college-exam audience for delegated answer release.
 * ok false means the lookup failed or was incomplete. ids is then empty and must not be used.
 * ok true with an empty ids list is a successful audience of nobody.
 * This does not read attempt rows and does not infer that an attempt was eligible.
 *
 * @return array{ok:bool, ids:list<int>}
 */
function professor_admin_release_audience_lookup(mysqli $conn, int $examId): array
{
    require_once __DIR__ . '/examination_eligibility.php';
    $failed = ['ok' => false, 'ids' => []];
    $examId = (int) $examId;
    if ($examId <= 0) {
        return $failed;
    }
    $examRows = professor_admin_release_prepare_rows(
        $conn,
        'SELECT examinee_scope, assignment_mode FROM college_exams WHERE exam_id=? LIMIT 1',
        $examId
    );
    if ($examRows === null) {
        return $failed;
    }
    if ($examRows === []) {
        return ['ok' => true, 'ids' => []];
    }
    $record = $examRows[0];
    $scope = examination_normalize_examinee_scope((string) ($record['examinee_scope'] ?? 'college_student'));
    $mode = examination_normalize_assignment_mode((string) ($record['assignment_mode'] ?? 'all'));
    $scopeSql = diagnostic_exam_examinee_scope_sql($scope, 'u');
    $examineeWhere = function_exists('ereview_sql_college_examinee_where')
        ? ereview_sql_college_examinee_where('u')
        : "u.role='college_student' AND u.status='approved'";

    $assignedUserIds = null;
    $assignedSections = null;
    $sectionMembers = null;
    $allStudentIds = null;
    $perUserRows = null;

    if ($mode === 'all') {
        $rows = professor_admin_release_query_rows(
            $conn,
            "SELECT u.user_id FROM users u WHERE {$examineeWhere} AND {$scopeSql}"
        );
        if ($rows === null) {
            return $failed;
        }
        $allStudentIds = [];
        foreach ($rows as $row) {
            $allStudentIds[] = (int) ($row['user_id'] ?? 0);
        }
    } else {
        if ($mode === 'users' || $mode === 'sections_and_users') {
            $rows = professor_admin_release_prepare_rows(
                $conn,
                'SELECT user_id FROM college_exam_users WHERE exam_id=? ORDER BY user_id ASC',
                $examId
            );
            if ($rows === null) {
                return $failed;
            }
            $assignedUserIds = [];
            foreach ($rows as $row) {
                $assignedUserIds[] = (int) ($row['user_id'] ?? 0);
            }
            $perUserRows = [];
            foreach (professor_admin_release_audience_ids($assignedUserIds) as $userId) {
                $loaded = professor_admin_release_load_user_row($conn, $userId);
                if ($loaded === false) {
                    return $failed;
                }
                $perUserRows[] = $loaded;
            }
        }
        if ($mode === 'sections' || $mode === 'sections_and_users') {
            $rows = professor_admin_release_prepare_rows(
                $conn,
                'SELECT section_value FROM college_exam_sections WHERE exam_id=? ORDER BY section_value ASC',
                $examId
            );
            if ($rows === null) {
                return $failed;
            }
            $assignedSections = [];
            foreach ($rows as $row) {
                $assignedSections[] = (string) ($row['section_value'] ?? '');
            }
            if ($assignedSections !== []) {
                $memberRows = professor_admin_release_query_rows(
                    $conn,
                    "SELECT u.user_id, TRIM(COALESCE(u.section,'')) AS section FROM users u WHERE {$examineeWhere} AND {$scopeSql}"
                );
                if ($memberRows === null) {
                    return $failed;
                }
                $sectionMembers = $memberRows;
            } else {
                $sectionMembers = [];
            }
        }
    }

    $ids = professor_admin_release_audience_compose(
        $mode,
        $scope,
        $assignedUserIds,
        $assignedSections,
        $sectionMembers,
        $allStudentIds,
        $perUserRows
    );
    if ($ids === null) {
        return $failed;
    }

    return ['ok' => true, 'ids' => $ids];
}

/**
 * Apply the existing release rule to one complete audience.
 * null means the audience lookup failed. That path stays closed and does not call the completion rule.
 * A failed attempts read uses the complete id list and a completed count of zero.
 *
 * @param list<int>|null $eligible
 * @param array<int,array<string,mixed>> $attemptByUser
 */
function professor_admin_answer_release_from_audience(
    bool $delegatedScope,
    string $reviewStatus,
    ?array $eligible,
    bool $attemptsOk,
    array $attemptByUser
): bool {
    if (!$delegatedScope) {
        return true;
    }
    if ($eligible === null) {
        return false;
    }
    $eligible = professor_admin_release_audience_ids($eligible);
    $completed = 0;
    if ($eligible !== []) {
        if (!$attemptsOk) {
            return professor_admin_answer_release_ready(true, $reviewStatus, count($eligible), 0);
        }
        foreach ($eligible as $userId) {
            $attempt = $attemptByUser[$userId] ?? null;
            if (is_array($attempt) && professor_admin_examinee_attempt_completed($attempt)) {
                $completed++;
            }
        }
    }

    return professor_admin_answer_release_ready(true, $reviewStatus, count($eligible), $completed);
}

/**
 * Full eligible audience, not the Teacher's assigned students.
 * Returns only the release decision.
 * Full and legacy-full return before the audience lookup.
 */
function professor_admin_college_answer_keys_released(mysqli $conn, int $actorId, int $examId, array $examRow): bool
{
    require_once __DIR__ . '/professor_admin_permissions.php';
    require_once __DIR__ . '/examination_eligibility.php';
    if (!professor_admin_student_scope_restricted($conn, $actorId)) {
        return true;
    }
    $examId = (int) $examId;
    if ($examId <= 0) {
        return false;
    }
    $status = college_exam_review_access_status($examRow, date('Y-m-d H:i:s'));
    $lookup = professor_admin_release_audience_lookup($conn, $examId);
    if (empty($lookup['ok'])) {
        return professor_admin_answer_release_from_audience(true, $status, null, false, []);
    }
    $eligible = $lookup['ids'];
    $attemptByUser = [];
    $attemptsOk = true;
    if ($eligible !== []) {
        try {
            $res = mysqli_query(
                $conn,
                'SELECT user_id, status, submitted_at FROM college_exam_attempts WHERE exam_id=' . $examId
                . ' AND user_id IN (' . implode(',', array_map('intval', $eligible)) . ')'
            );
        } catch (Throwable $e) {
            $res = false;
        }
        if ($res instanceof mysqli_result) {
            while ($row = mysqli_fetch_assoc($res)) {
                $userId = (int) ($row['user_id'] ?? 0);
                if ($userId > 0) {
                    $attemptByUser[$userId] = $row;
                }
            }
            mysqli_free_result($res);
        } else {
            $attemptsOk = false;
            $attemptByUser = [];
        }
    }

    return professor_admin_answer_release_from_audience(true, $status, $eligible, $attemptsOk, $attemptByUser);
}

/**
 * Null one aggregate row's correctness without turning it into a zero score.
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function professor_admin_withhold_correctness_row(array $row): array
{
    foreach ([
        'correct',
        'incorrect',
        'accuracy',
        'accuracy_label',
        'incorrect_rate',
        'incorrect_rate_label',
        'exam_score',
        'exam_score_label',
        'exam_correct',
        'percent',
        'weak',
    ] as $key) {
        if (array_key_exists($key, $row)) {
            $row[$key] = null;
        }
    }

    return $row;
}

/**
 * Remove question text and every correctness aggregate before a delegated render or export.
 * Presented, answered, and submission counts stay. A missing correctness value is null, not zero.
 *
 * @param array<string,mixed> $analytics
 * @return array<string,mixed>
 */
function professor_admin_withhold_item_answer_keys(array $analytics): array
{
    $analytics['answer_keys_withheld'] = true;
    $analytics['questions'] = [];
    $analytics['weak_questions'] = [];
    $analytics['weak_subjects'] = [];
    $analytics['weak_topics'] = [];
    $analytics['weak_examinee_topics'] = [];
    $analytics['weakest_subject'] = null;
    $analytics['avg_score'] = null;
    $analytics['pass_count'] = null;
    $analytics['fail_count'] = null;
    $analytics['passing_rate'] = null;
    $analytics['passing_rate_label'] = null;
    $analytics['histogram'] = [];
    foreach (['subjects', 'topics', 'examinee_subjects', 'examinee_topics', 'section_comparisons'] as $listKey) {
        $rows = [];
        foreach (is_array($analytics[$listKey] ?? null) ? $analytics[$listKey] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = professor_admin_withhold_correctness_row($row);
        }
        $analytics[$listKey] = $rows;
    }
    if (is_array($analytics['totals'] ?? null)) {
        $analytics['totals'] = professor_admin_withhold_correctness_row($analytics['totals']);
    }

    return $analytics;
}

/**
 * Drop selected answers and stored correctness before an analytics export.
 *
 * @param list<array<string,mixed>> $responses
 * @return list<array<string,mixed>>
 */
function professor_admin_withhold_export_response_keys(array $responses): array
{
    $out = [];
    foreach ($responses as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row['stored_is_correct'] = null;
        $row['selected'] = '';
        $row['exam_correct'] = null;
        $row['exam_total'] = null;
        $out[] = $row;
    }

    return $out;
}

/**
 * Keep roster status and identity. Remove score and pass or fail.
 *
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function professor_admin_withhold_progress_scores(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row['score'] = '—';
        $row['mark'] = '—';
        $out[] = $row;
    }

    return $out;
}

/**
 * Stop the performance report from grading a roster while keys are withheld.
 *
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function professor_admin_withhold_roster_results(array $rows): array
{
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $row['correct_count'] = null;
        $row['total_count'] = null;
        $row['score'] = null;
        $out[] = $row;
    }

    return $out;
}

/**
 * Remove live score fields from a monitoring poll. Progress counts stay.
 *
 * @param array<string,mixed> $payload
 * @return array<string,mixed>
 */
function professor_admin_withhold_live_monitor(array $payload): array
{
    $payload['avg_score'] = null;
    $payload['pass_count'] = null;
    $payload['fail_count'] = null;
    $payload['correctness_withheld'] = true;
    $students = [];
    foreach (is_array($payload['students'] ?? null) ? $payload['students'] : [] as $student) {
        if (!is_array($student)) {
            continue;
        }
        $student['correct_count'] = null;
        $student['score_pct_answered'] = null;
        $student['correctness_withheld'] = true;
        $students[] = $student;
    }
    $payload['students'] = $students;

    return $payload;
}

/**
 * Full and legacy-full stay open. Delegated college exams use the existing
 * release decision. Diagnostic batches have no answer-key review window, so a
 * delegated Teacher does not receive diagnostic score percentages.
 */
function professor_admin_monitor_scores_released(mysqli $conn, int $actorId, string $examType, int $assessmentId, array $examRow): bool
{
    require_once __DIR__ . '/professor_admin_permissions.php';
    if (!professor_admin_student_scope_restricted($conn, $actorId)) {
        return true;
    }
    if ($examType === 'diagnostic') {
        return false;
    }

    return professor_admin_college_answer_keys_released($conn, $actorId, $assessmentId, $examRow);
}

/**
 * Hide one monitoring-list average without turning it into zero.
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function professor_admin_apply_list_score_release(array $row, bool $released): array
{
    if ($released) {
        return $row;
    }
    $row['avg_score'] = null;
    $row['answers_withheld'] = true;

    return $row;
}

/**
 * @param list<array<string,mixed>> $assessments
 * @return list<array<string,mixed>>
 */
function professor_admin_withhold_monitor_list_scores(mysqli $conn, int $actorId, array $assessments): array
{
    require_once __DIR__ . '/professor_admin_permissions.php';
    $restricted = professor_admin_student_scope_restricted($conn, $actorId);
    $out = [];
    foreach ($assessments as $row) {
        if (!is_array($row)) {
            continue;
        }
        $released = true;
        if ($restricted) {
            $released = (string) ($row['exam_type'] ?? '') === 'diagnostic'
                ? false
                : professor_admin_college_answer_keys_released($conn, $actorId, (int) ($row['assessment_id'] ?? 0), $row);
        }
        $out[] = professor_admin_apply_list_score_release($row, $released);
    }

    return $out;
}

/**
 * Hide one activity-monitor or dashboard score. Status and submission time stay.
 *
 * @param array<string,mixed> $row
 * @return array<string,mixed>
 */
function professor_admin_apply_activity_score_release(array $row, bool $released): array
{
    if ($released) {
        return $row;
    }
    $row['score'] = null;
    if (array_key_exists('correct_count', $row)) {
        $row['correct_count'] = null;
    }

    return $row;
}

/**
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function professor_admin_withhold_college_activity_scores(mysqli $conn, int $actorId, array $rows): array
{
    require_once __DIR__ . '/professor_admin_permissions.php';
    $restricted = professor_admin_student_scope_restricted($conn, $actorId);
    $releasedByExam = [];
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        if (!$restricted) {
            $out[] = $row;
            continue;
        }
        $examId = (int) ($row['exam_id'] ?? 0);
        if (!array_key_exists($examId, $releasedByExam)) {
            $releasedByExam[$examId] = professor_admin_college_answer_keys_released($conn, $actorId, $examId, $row);
        }
        $out[] = professor_admin_apply_activity_score_release($row, $releasedByExam[$examId]);
    }

    return $out;
}

/**
 * Hide diagnostic average and subject percentages. Participation counts stay.
 * A released flag restores the original values.
 *
 * @param array<string,mixed> $metrics
 * @param list<array<string,mixed>> $subjectAverages
 * @return array{metrics:array<string,mixed>, subject_averages:list<array<string,mixed>>}
 */
function professor_admin_apply_diagnostic_score_release(array $metrics, array $subjectAverages, bool $released): array
{
    if ($released) {
        return ['metrics' => $metrics, 'subject_averages' => $subjectAverages];
    }
    $metrics['avg_score'] = null;
    $metrics['pass_count'] = null;
    $metrics['fail_count'] = null;
    $subjects = [];
    foreach ($subjectAverages as $subject) {
        if (!is_array($subject)) {
            continue;
        }
        $subject['average_score'] = null;
        if (array_key_exists('score_pct', $subject)) {
            $subject['score_pct'] = null;
        }
        $subjects[] = $subject;
    }

    return ['metrics' => $metrics, 'subject_averages' => $subjects];
}
