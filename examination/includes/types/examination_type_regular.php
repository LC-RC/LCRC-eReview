<?php
declare(strict_types=1);

/**
 * Regular examination adapter — read/list/normalize via college_exams.
 */

require_once dirname(__DIR__) . '/college_exam_helpers.php';
require_once dirname(__DIR__) . '/college_exam_subject_topic_helpers.php';
require_once dirname(__DIR__) . '/examination_assignment.php';
require_once dirname(__DIR__) . '/examination_eligibility.php';
require_once dirname(__DIR__) . '/academic_record_protection.php';
require_once dirname(__DIR__) . '/examination_archive.php';
require_once dirname(__DIR__) . '/professor_admin_permissions.php';

function examination_type_regular_list_rows(mysqli $conn, int $professorId): array
{
    $rows = [];
    $view = professor_admin_exam_view_sql($conn, $professorId, 'created_by', 'regular', 'exam_id');
    $canWrite = professor_admin_exam_can_write_sql($conn, $professorId, 'created_by', 'regular', 'exam_id');
    $res = @mysqli_query(
        $conn,
        'SELECT *, ' . $canWrite . ' AS paa_can_write FROM college_exams WHERE 1=1' . $view . ' ORDER BY updated_at DESC'
    );
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $rows[] = $r;
        }
        mysqli_free_result($res);
    }

    return $rows;
}

function examination_type_regular_load_raw(mysqli $conn, int $sourceId, int $professorId): ?array
{
    if ($sourceId <= 0) {
        return null;
    }
    $owner = professor_admin_exam_owner_sql($conn, $professorId, 'created_by', 'regular', 'exam_id');
    $st = mysqli_prepare($conn, 'SELECT * FROM college_exams WHERE exam_id=?' . $owner . ' LIMIT 1');
    if (!$st) {
        return null;
    }
    mysqli_stmt_bind_param($st, 'i', $sourceId);
    mysqli_stmt_execute($st);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
    mysqli_stmt_close($st);

    return $row ?: null;
}

function examination_type_regular_question_count(mysqli $conn, int $examId): int
{
    $examId = (int)$examId;
    if ($examId <= 0) {
        return 0;
    }
    $cacheKey = 'regular:' . $examId;
    if (isset($GLOBALS['__ereview_exam_qcount'][$cacheKey])) {
        return (int)$GLOBALS['__ereview_exam_qcount'][$cacheKey];
    }
    require_once dirname(__DIR__) . '/college_exam_subject_topic_helpers.php';
    $supply = college_exam_topic_supply($conn, $examId);
    if (!empty($supply['configured']) && (int)($supply['total_required'] ?? 0) > 0) {
        $n = (int)($supply['total_required'] ?? 0);
        $GLOBALS['__ereview_exam_qcount'][$cacheKey] = $n;

        return $n;
    }
    $q = @mysqli_query($conn, 'SELECT COUNT(*) AS c FROM college_exam_questions WHERE exam_id=' . $examId);
    if ($q && ($r = mysqli_fetch_assoc($q))) {
        mysqli_free_result($q);
        $n = (int)($r['c'] ?? 0);
    } else {
        if ($q) {
            mysqli_free_result($q);
        }
        $n = 0;
    }
    $GLOBALS['__ereview_exam_qcount'][$cacheKey] = $n;

    return $n;
}

function examination_type_regular_normalize(mysqli $conn, array $rawRow, string $nowSql): array
{
    $examId = (int)($rawRow['exam_id'] ?? 0);
    $isArchived = examination_record_is_archived($rawRow);
    $isPublished = !empty($rawRow['is_published']) && !$isArchived;
    $sections = examination_load_assigned_sections($conn, 'regular', $examId);
    $users = examination_load_assigned_user_ids($conn, 'regular', $examId);
    $examineeScope = examination_normalize_examinee_scope((string)($rawRow['examinee_scope'] ?? 'college_student'));
    $assignmentMode = examination_normalize_assignment_mode((string)($rawRow['assignment_mode'] ?? 'all'));

    $submittedCount = 0;
    $submittedKey = 'regular:' . $examId;
    if (isset($GLOBALS['__ereview_exam_submitted'][$submittedKey])) {
        $submittedCount = (int)$GLOBALS['__ereview_exam_submitted'][$submittedKey];
    } else {
        $submittedScope = professor_admin_restricted_user_scope_sql($conn, 'user_id');
        $sq = @mysqli_query(
            $conn,
            "SELECT COUNT(*) AS c FROM college_exam_attempts WHERE exam_id={$examId} AND status='submitted'" . $submittedScope
        );
        if ($sq && ($sr = mysqli_fetch_assoc($sq))) {
            $submittedCount = (int)($sr['c'] ?? 0);
            mysqli_free_result($sq);
        } elseif ($sq) {
            mysqli_free_result($sq);
        }
        $GLOBALS['__ereview_exam_submitted'][$submittedKey] = $submittedCount;
    }

    $examineeCount = college_exam_professor_roster_count($conn, $examId);
    $dead = trim((string)($rawRow['deadline'] ?? ''));
    $allFinishedOpen = ($dead === '' && $examineeCount > 0 && $submittedCount >= $examineeCount);
    $isFinished = ($dead !== '' && (string)$rawRow['deadline'] < $nowSql) || $allFinishedOpen;
    $isOpenBySchedule = $isPublished
        && (empty($rawRow['available_from']) || (string)$rawRow['available_from'] <= $nowSql)
        && (empty($rawRow['deadline']) || (string)$rawRow['deadline'] >= $nowSql);
    $isRunning = $isOpenBySchedule && !$isFinished && !$allFinishedOpen;

    return examination_domain_build_record([
        'source_id' => $examId,
        'source_table' => 'college_exams',
        'exam_type' => 'regular',
        'title' => (string)($rawRow['title'] ?? ''),
        'description' => (string)($rawRow['description'] ?? ''),
        'time_limit_seconds' => (int)($rawRow['time_limit_seconds'] ?? 3600),
        'available_from' => examination_domain_nullable_datetime($rawRow['available_from'] ?? null),
        'deadline' => examination_domain_nullable_datetime($rawRow['deadline'] ?? null),
        'is_published' => $isPublished,
        'is_archived' => $isArchived,
        'archived_at' => examination_domain_nullable_datetime($rawRow['archived_at'] ?? null),
        'archived_was_published' => !empty($rawRow['archived_was_published']),
        'submitted_count' => $submittedCount,
        'examinee_scope' => $examineeScope,
        'assignment_mode' => $assignmentMode,
        'section_count' => count($sections),
        'user_count' => count($users),
        'assigned_sections' => $sections,
        'question_count' => examination_type_regular_question_count($conn, $examId),
        'examinee_count' => $examineeCount,
        'window_state' => examination_domain_window_state($rawRow, $nowSql, $isFinished),
        'is_finished' => $isFinished,
        'is_running' => $isRunning,
        'can_manage' => !array_key_exists('paa_can_write', $rawRow) || (int) $rawRow['paa_can_write'] === 1,
        'created_at' => (string)($rawRow['created_at'] ?? ''),
        'updated_at' => (string)($rawRow['updated_at'] ?? ''),
        'metadata' => [
            'shuffle_questions' => !empty($rawRow['shuffle_questions']),
            'shuffle_choices' => !empty($rawRow['shuffle_choices']),
            'shuffle_mcq_questions' => !empty($rawRow['shuffle_mcq_questions']),
            'shuffle_tf_questions' => !empty($rawRow['shuffle_tf_questions']),
            'description_markdown' => !empty($rawRow['description_markdown']),
            'review_sheet_available_from' => examination_domain_nullable_datetime($rawRow['review_sheet_available_from'] ?? null),
            'review_sheet_available_until' => examination_domain_nullable_datetime($rawRow['review_sheet_available_until'] ?? null),
            'assigned_sections' => $sections,
        ],
    ]);
}

function examination_type_regular_config_extras(mysqli $conn, int $professorId, int $sourceId): array
{
    $raw = $sourceId > 0 ? examination_type_regular_load_raw($conn, $sourceId, $professorId) : null;
    $scope = examination_normalize_examinee_scope((string)($raw['examinee_scope'] ?? 'college_student'));
    $sections = $sourceId > 0 ? examination_load_assigned_sections($conn, 'regular', $sourceId) : [];
    $users = $sourceId > 0 ? examination_load_assigned_user_ids($conn, 'regular', $sourceId) : [];
    require_once dirname(__DIR__) . '/college_exam_subject_topic_helpers.php';
    $subjectTree = $sourceId > 0 ? college_exam_load_subjects_with_topics($conn, $sourceId) : [];
    $breakdownMode = $sourceId > 0 ? college_exam_get_breakdown_mode($conn, $sourceId) : 'overall';
    $totalQuestionsRequired = $sourceId > 0 ? college_exam_get_total_questions_required($conn, $sourceId) : 0;
    $topicSupply = $sourceId > 0 ? college_exam_topic_supply($conn, $sourceId) : [
        'ok' => true,
        'configured' => false,
        'mode' => 'overall',
        'total_required' => 0,
        'subjects' => [],
        'errors' => [],
    ];

    return [
        'sections' => $sections !== [] ? $sections : [''],
        'assigned_user_ids' => $users,
        'batch_subjects' => [],
        'questions_required' => [],
        'subjects' => [],
        'regular_breakdown_mode' => $breakdownMode,
        'regular_total_questions_required' => $totalQuestionsRequired,
        'regular_subject_tree' => $subjectTree,
        'regular_topic_supply' => $topicSupply,
        'suggested_sections' => diagnostic_exam_suggest_sections($conn, $scope),
        'shuffle_questions' => !empty($raw['shuffle_questions']),
        'shuffle_choices' => !empty($raw['shuffle_choices']),
        'shuffle_mcq_questions' => !empty($raw['shuffle_mcq_questions'] ?? $raw['shuffle_questions'] ?? 0),
        'shuffle_tf_questions' => !empty($raw['shuffle_tf_questions'] ?? $raw['shuffle_questions'] ?? 0),
        'description_markdown' => !empty($raw['description_markdown']),
        'review_sheet_available_from' => $raw['review_sheet_available_from'] ?? null,
        'review_sheet_available_until' => $raw['review_sheet_available_until'] ?? null,
    ];
}

function examination_type_regular_save_config(mysqli $conn, int $professorId, array $post, int $sourceId): array
{
    $saveAction = strtolower(trim((string)($post['save_action'] ?? 'draft')));
    $isDraft = $saveAction !== 'publish';
    $title = trim((string)($post['title'] ?? ''));
    if ($title === '' && $isDraft) {
        $title = 'Untitled draft';
    }
    if ($title === '') {
        return ['ok' => false, 'error' => 'Title is required.'];
    }

    $description = trim((string)($post['description'] ?? ''));
    $timeLimit = examination_time_limit_from_post($post);
    if ($timeLimit < 60) {
        $timeLimit = 3600;
    }
    $availSql = college_exam_parse_datetime_local(trim((string)($post['available_from'] ?? '')));
    $deadSql = college_exam_parse_datetime_local(trim((string)($post['deadline'] ?? '')));
    $isPublished = $isDraft ? 0 : 1;
    if ($sourceId > 0) {
        $existingArchive = examination_type_regular_load_raw($conn, $sourceId, $professorId);
        if (is_array($existingArchive) && examination_record_is_archived($existingArchive)) {
            if (!$isDraft) {
                return ['ok' => false, 'error' => 'Restore this examination before publishing. Archived exams stay unpublished.'];
            }
            $isPublished = 0;
        }
    }
    $paperLocked = $sourceId > 0 && examination_questions_mutations_locked($conn, 'regular', $sourceId);
    $shuffleQuestions = !empty($post['shuffle_questions']) ? 1 : 0;
    $shuffleChoices = !empty($post['shuffle_choices']) ? 1 : 0;
    $shuffleMcq = !empty($post['shuffle_mcq_questions']) ? 1 : ($shuffleQuestions ? 1 : 0);
    $shuffleTf = !empty($post['shuffle_tf_questions']) ? 1 : ($shuffleQuestions ? 1 : 0);
    if ($paperLocked) {
        $existingPaper = examination_type_regular_load_raw($conn, $sourceId, $professorId);
        if ($existingPaper) {
            $shuffleQuestions = !empty($existingPaper['shuffle_questions']) ? 1 : 0;
            $shuffleChoices = !empty($existingPaper['shuffle_choices']) ? 1 : 0;
            $shuffleMcq = !empty($existingPaper['shuffle_mcq_questions'] ?? $existingPaper['shuffle_questions'] ?? 0) ? 1 : 0;
            $shuffleTf = !empty($existingPaper['shuffle_tf_questions'] ?? $existingPaper['shuffle_questions'] ?? 0) ? 1 : 0;
        }
    }
    $descriptionMarkdown = !empty($post['description_markdown']) ? 1 : 0;
    $reviewFrom = college_exam_parse_datetime_local(trim((string)($post['review_sheet_available_from'] ?? '')));
    $reviewUntil = college_exam_parse_datetime_local(trim((string)($post['review_sheet_available_until'] ?? '')));
    $examineeScope = examination_normalize_examinee_scope((string)($post['examinee_scope'] ?? 'college_student'));
    $assignmentMode = examination_normalize_assignment_mode((string)($post['assignment_mode'] ?? 'all'));
    $sections = examination_parse_sections_from_post($post);
    $userIds = examination_parse_user_ids_from_post($post);

    if ($sourceId > 0 && examination_assignment_mutations_locked($conn, 'regular', $sourceId)) {
        $existing = examination_type_regular_load_raw($conn, $sourceId, $professorId);
        if ($existing) {
            $examineeScope = examination_normalize_examinee_scope((string)($existing['examinee_scope'] ?? 'college_student'));
            $assignmentMode = examination_normalize_assignment_mode((string)($existing['assignment_mode'] ?? 'all'));
            $sections = examination_load_assigned_sections($conn, 'regular', $sourceId);
            $userIds = examination_load_assigned_user_ids($conn, 'regular', $sourceId);
        }
    }

    if (!$isDraft) {
        $assignErr = examination_validate_assignment_for_publish($assignmentMode, $sections, $userIds);
        if ($assignErr !== null) {
            return ['ok' => false, 'error' => $assignErr];
        }
    }

    require_once dirname(__DIR__) . '/college_exam_subject_topic_helpers.php';
    $parsedSubjects = college_exam_parse_subjects_topics_from_post($post);
    if (empty($parsedSubjects['ok'])) {
        return ['ok' => false, 'error' => (string)($parsedSubjects['error'] ?? 'Invalid subjects/topics configuration.')];
    }
    $breakdownModeSave = college_exam_normalize_breakdown_mode((string)($parsedSubjects['mode'] ?? 'overall'));
    $totalQuestionsSave = max(0, (int)($parsedSubjects['total_questions_required'] ?? 0));
    /** @var list<array{name:string,questions:int,topics:list<array{name:string,questions:int}>}> $subjectTreeSave */
    $subjectTreeSave = $parsedSubjects['subjects'] ?? [];
    if (!$isDraft && !$paperLocked) {
        if ($breakdownModeSave === 'overall' && $totalQuestionsSave < 1 && !empty($post['reg_subjects_present'])) {
            return ['ok' => false, 'error' => 'Enter a total number of questions for Overall mode.'];
        }
        if (($breakdownModeSave === 'subject' || $breakdownModeSave === 'subject_topic') && $subjectTreeSave === []) {
            return ['ok' => false, 'error' => 'Add at least one subject with a question count before publishing.'];
        }
    }

    if (!professor_admin_exam_management_allowed($conn, $professorId)) {
        return ['ok' => false, 'error' => 'You cannot change this examination.'];
    }

    mysqli_begin_transaction($conn);
    try {
        if ($sourceId <= 0) {
            $ins = mysqli_prepare(
                $conn,
                'INSERT INTO college_exams (title, description, time_limit_seconds, available_from, deadline, is_published, examinee_scope, assignment_mode, created_by, shuffle_questions, shuffle_choices, shuffle_mcq_questions, shuffle_tf_questions, description_markdown, review_sheet_available_from, review_sheet_available_until) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            mysqli_stmt_bind_param(
                $ins,
                'ssississiiiiiiss',
                $title,
                $description,
                $timeLimit,
                $availSql,
                $deadSql,
                $isPublished,
                $examineeScope,
                $assignmentMode,
                $professorId,
                $shuffleQuestions,
                $shuffleChoices,
                $shuffleMcq,
                $shuffleTf,
                $descriptionMarkdown,
                $reviewFrom,
                $reviewUntil
            );
            mysqli_stmt_execute($ins);
            $sourceId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($ins);
            if ($sourceId <= 0) {
                mysqli_rollback($conn);

                return ['ok' => false, 'error' => 'Could not record examination access.'];
            }
        } else {
            $existing = examination_type_regular_load_raw($conn, $sourceId, $professorId);
            if (!$existing) {
                mysqli_rollback($conn);

                return ['ok' => false, 'error' => 'Examination not found.'];
            }
            $owner = professor_admin_exam_owner_sql($conn, $professorId, 'created_by', 'regular', 'exam_id');
            $upd = mysqli_prepare(
                $conn,
                'UPDATE college_exams SET title=?, description=?, time_limit_seconds=?, available_from=?, deadline=?, is_published=?, examinee_scope=?, assignment_mode=?, shuffle_questions=?, shuffle_choices=?, shuffle_mcq_questions=?, shuffle_tf_questions=?, description_markdown=?, review_sheet_available_from=?, review_sheet_available_until=? WHERE exam_id=?' . $owner
            );
            mysqli_stmt_bind_param(
                $upd,
                'ssississiiiiissi',
                $title,
                $description,
                $timeLimit,
                $availSql,
                $deadSql,
                $isPublished,
                $examineeScope,
                $assignmentMode,
                $shuffleQuestions,
                $shuffleChoices,
                $shuffleMcq,
                $shuffleTf,
                $descriptionMarkdown,
                $reviewFrom,
                $reviewUntil,
                $sourceId
            );
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }

        if (!examination_assignment_mutations_locked($conn, 'regular', $sourceId)) {
            @mysqli_query($conn, 'DELETE FROM college_exam_sections WHERE exam_id=' . (int)$sourceId);
            @mysqli_query($conn, 'DELETE FROM college_exam_users WHERE exam_id=' . (int)$sourceId);

            if ($assignmentMode === 'sections' || $assignmentMode === 'sections_and_users') {
                foreach ($sections as $sec) {
                    $st = mysqli_prepare($conn, 'INSERT INTO college_exam_sections (exam_id, section_value) VALUES (?,?)');
                    mysqli_stmt_bind_param($st, 'is', $sourceId, $sec);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
            }

            if ($assignmentMode === 'users' || $assignmentMode === 'sections_and_users') {
                foreach ($userIds as $userId) {
                    $st = mysqli_prepare($conn, 'INSERT INTO college_exam_users (exam_id, user_id) VALUES (?,?)');
                    mysqli_stmt_bind_param($st, 'ii', $sourceId, $userId);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
            }
        }

        // Persist breakdown mode + subject/topic quotas when the config form posted them.
        if (!$paperLocked && !empty($post['reg_subjects_present'])) {
            $modeSave = college_exam_save_breakdown_mode($conn, $sourceId, $breakdownModeSave, $totalQuestionsSave);
            if (empty($modeSave['ok'])) {
                mysqli_rollback($conn);

                return ['ok' => false, 'error' => (string)($modeSave['error'] ?? 'Could not save question breakdown mode.')];
            }

            $rawSubjectsPost = is_array($post['reg_subjects'] ?? null) ? $post['reg_subjects'] : [];
            $postedAnyName = false;
            foreach ($rawSubjectsPost as $rs) {
                if (!is_array($rs)) {
                    continue;
                }
                if (trim((string)($rs['name'] ?? '')) !== '') {
                    $postedAnyName = true;
                    break;
                }
            }
            // Overall always clears the tree. Subject modes: blank placeholder-only posts must not wipe.
            $shouldSaveTree = ($breakdownModeSave === 'overall')
                || $postedAnyName
                || $rawSubjectsPost === [];
            if ($shouldSaveTree) {
                $stSave = college_exam_save_subjects_topics($conn, $sourceId, $subjectTreeSave, $breakdownModeSave);
                if (empty($stSave['ok'])) {
                    mysqli_rollback($conn);

                    return ['ok' => false, 'error' => (string)($stSave['error'] ?? 'Could not save subjects/topics.')];
                }
            }
        }

        mysqli_commit($conn);

        return [
            'ok' => true,
            'source_id' => $sourceId,
            'exam_type' => 'regular',
            'is_published' => (bool)$isPublished,
        ];
    } catch (Throwable $e) {
        mysqli_rollback($conn);

        return ['ok' => false, 'error' => 'Could not save regular examination configuration.'];
    }
}

/**
 * Permanently delete a regular examination and related rows (owner-scoped).
 *
 * @return array{ok:bool,error?:string,title?:string}
 */
function examination_type_regular_delete(mysqli $conn, int $sourceId, int $professorId): array
{
    if ($sourceId <= 0 || $professorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid examination.'];
    }
    if (!professor_admin_exam_management_allowed($conn, $professorId)) {
        return ['ok' => false, 'error' => 'You cannot change this examination.'];
    }

    $raw = examination_type_regular_load_raw($conn, $sourceId, $professorId);
    if ($raw === null) {
        return ['ok' => false, 'error' => 'Examination not found.'];
    }
    $record = examination_type_regular_normalize($conn, $raw, date('Y-m-d H:i:s'));
    if (!empty($record['is_running'])) {
        return ['ok' => false, 'error' => 'Cannot delete while this examination is running.'];
    }

    $title = (string)($record['title'] ?? '');
    $examId = $sourceId;

    mysqli_begin_transaction($conn);
    try {
        $owner = professor_admin_exam_owner_sql($conn, $professorId, 'created_by', 'regular', 'exam_id');
        $lock = mysqli_prepare($conn, 'SELECT exam_id FROM college_exams WHERE exam_id=?' . $owner . ' LIMIT 1 FOR UPDATE');
        if (!$lock) {
            throw new RuntimeException('Could not lock examination.');
        }
        mysqli_stmt_bind_param($lock, 'i', $examId);
        if (!mysqli_stmt_execute($lock)) {
            mysqli_stmt_close($lock);
            throw new RuntimeException('Could not lock examination.');
        }
        mysqli_stmt_get_result($lock);
        mysqli_stmt_close($lock);

        $block = examination_archive_delete_block_reason($conn, 'regular', $examId);
        if ($block !== null) {
            mysqli_rollback($conn);

            return ['ok' => false, 'error' => $block, 'title' => $title];
        }

        @mysqli_query(
            $conn,
            'DELETE a FROM college_exam_answers a
             INNER JOIN college_exam_attempts t ON t.attempt_id = a.attempt_id
             WHERE t.exam_id=' . (int)$examId
        );
        @mysqli_query($conn, 'DELETE FROM college_exam_attempt_events WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_attempts WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_questions WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_topics WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_subjects WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_users WHERE exam_id=' . (int)$examId);
        @mysqli_query($conn, 'DELETE FROM college_exam_sections WHERE exam_id=' . (int)$examId);

        $st = mysqli_prepare($conn, 'DELETE FROM college_exams WHERE exam_id=?' . $owner . ' LIMIT 1');
        if (!$st) {
            throw new RuntimeException('prepare failed');
        }
        mysqli_stmt_bind_param($st, 'i', $examId);
        mysqli_stmt_execute($st);
        $affected = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);
        if ($affected < 1) {
            throw new RuntimeException('exam missing');
        }

        mysqli_commit($conn);

        return ['ok' => true, 'title' => $title];
    } catch (Throwable $e) {
        mysqli_rollback($conn);

        return ['ok' => false, 'error' => 'Could not delete this examination.'];
    }
}

/**
 * Clone a regular examination (config + assignment + questions) as a new draft.
 * Attempts/answers are not copied.
 *
 * @return array{ok:bool,error?:string,title?:string,source_id?:int,exam_type?:string,question_count?:int}
 */
function examination_type_regular_duplicate(mysqli $conn, int $sourceId, int $professorId): array
{
    if ($sourceId <= 0 || $professorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid examination.'];
    }
    if (!professor_admin_exam_management_allowed($conn, $professorId)) {
        return ['ok' => false, 'error' => 'You cannot change this examination.'];
    }

    $raw = examination_type_regular_load_raw($conn, $sourceId, $professorId);
    if ($raw === null) {
        return ['ok' => false, 'error' => 'Examination not found.'];
    }

    $baseTitle = trim((string)($raw['title'] ?? ''));
    if ($baseTitle === '') {
        $baseTitle = 'Untitled draft';
    }
    if (preg_match('/^(.*) \(Copy(?: (\d+))?\)$/u', $baseTitle, $m)) {
        $n = isset($m[2]) && $m[2] !== '' ? ((int)$m[2] + 1) : 2;
        $title = $m[1] . ' (Copy ' . $n . ')';
    } else {
        $title = $baseTitle . ' (Copy)';
    }

    $description = (string)($raw['description'] ?? '');
    $timeLimit = max(60, (int)($raw['time_limit_seconds'] ?? 3600));
    $availSql = examination_domain_nullable_datetime($raw['available_from'] ?? null);
    $deadSql = examination_domain_nullable_datetime($raw['deadline'] ?? null);
    $isPublished = 0;
    $examineeScope = examination_normalize_examinee_scope((string)($raw['examinee_scope'] ?? 'college_student'));
    $assignmentMode = examination_normalize_assignment_mode((string)($raw['assignment_mode'] ?? 'all'));
    $shuffleQuestions = !empty($raw['shuffle_questions']) ? 1 : 0;
    $shuffleChoices = !empty($raw['shuffle_choices']) ? 1 : 0;
    $shuffleMcq = !empty($raw['shuffle_mcq_questions']) ? 1 : ($shuffleQuestions ? 1 : 0);
    $shuffleTf = !empty($raw['shuffle_tf_questions']) ? 1 : ($shuffleQuestions ? 1 : 0);
    $descriptionMarkdown = !empty($raw['description_markdown']) ? 1 : 0;
    $reviewFrom = examination_domain_nullable_datetime($raw['review_sheet_available_from'] ?? null);
    $reviewUntil = examination_domain_nullable_datetime($raw['review_sheet_available_until'] ?? null);

    mysqli_begin_transaction($conn);
    try {
        $ins = mysqli_prepare(
            $conn,
            'INSERT INTO college_exams (title, description, time_limit_seconds, available_from, deadline, is_published, examinee_scope, assignment_mode, created_by, shuffle_questions, shuffle_choices, shuffle_mcq_questions, shuffle_tf_questions, description_markdown, review_sheet_available_from, review_sheet_available_until) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        if (!$ins) {
            throw new RuntimeException('prepare insert failed');
        }
        mysqli_stmt_bind_param(
            $ins,
            'ssississiiiiiiss',
            $title,
            $description,
            $timeLimit,
            $availSql,
            $deadSql,
            $isPublished,
            $examineeScope,
            $assignmentMode,
            $professorId,
            $shuffleQuestions,
            $shuffleChoices,
            $shuffleMcq,
            $shuffleTf,
            $descriptionMarkdown,
            $reviewFrom,
            $reviewUntil
        );
        mysqli_stmt_execute($ins);
        $newId = (int)mysqli_insert_id($conn);
        mysqli_stmt_close($ins);
        if ($newId <= 0) {
            throw new RuntimeException('Could not record examination access.');
        }

        $okSec = @mysqli_query(
            $conn,
            'INSERT INTO college_exam_sections (exam_id, section_value)
             SELECT ' . (int)$newId . ', section_value FROM college_exam_sections WHERE exam_id=' . (int)$sourceId
        );
        if ($okSec === false) {
            throw new RuntimeException('copy sections failed');
        }

        $okUsers = @mysqli_query(
            $conn,
            'INSERT INTO college_exam_users (exam_id, user_id)
             SELECT ' . (int)$newId . ', user_id FROM college_exam_users WHERE exam_id=' . (int)$sourceId
        );
        if ($okUsers === false) {
            throw new RuntimeException('copy users failed');
        }

        require_once dirname(__DIR__) . '/examination_duplicate_copy.php';
        $paper = examination_duplicate_copy_regular_paper($conn, $sourceId, $newId);
        if (empty($paper['ok'])) {
            throw new RuntimeException((string) ($paper['error'] ?? 'Could not copy questions and allocation.'));
        }
        $qCount = (int) ($paper['question_count'] ?? 0);

        mysqli_commit($conn);

        return [
            'ok' => true,
            'source_id' => $newId,
            'exam_type' => 'regular',
            'title' => $title,
            'question_count' => $qCount,
        ];
    } catch (Throwable $e) {
        mysqli_rollback($conn);
        $msg = trim($e->getMessage());
        if ($msg !== '' && !preg_match('/^(copy |prepare |insert )/i', $msg) && !str_contains(strtolower($msg), 'sql')) {
            return ['ok' => false, 'error' => $msg];
        }

        return ['ok' => false, 'error' => 'Could not duplicate this examination.'];
    }
}
