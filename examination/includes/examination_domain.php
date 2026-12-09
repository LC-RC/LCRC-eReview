<?php
declare(strict_types=1);

/**
 * Examination domain layer — unified read/list/normalize over type adapters.
 * Phase 1A: no writes, no UI routing, no take-flow changes.
 */

require_once __DIR__ . '/examination_assignment.php';
require_once __DIR__ . '/academic_record_protection.php';
require_once __DIR__ . '/examination_archive.php';
require_once __DIR__ . '/examination_type_interface.php';
require_once __DIR__ . '/types/examination_type_regular.php';
require_once __DIR__ . '/types/examination_type_diagnostic.php';
require_once __DIR__ . '/college_exam_helpers.php';

function examination_domain_nullable_datetime(mixed $raw): ?string
{
    if ($raw === null) {
        return null;
    }
    $s = trim((string)$raw);
    if ($s === '' || preg_match('/^0000-00-00(\s00:00:00)?$/', $s)) {
        return null;
    }

    return $s;
}

function examination_domain_window_state(array $row, string $nowSql, bool $isFinished): string
{
    if ($isFinished) {
        return 'finished';
    }
    if (empty($row['is_published'])) {
        return 'draft';
    }
    if (!empty($row['available_from']) && (string)$row['available_from'] > $nowSql) {
        return 'scheduled';
    }
    if (!empty($row['deadline']) && (string)$row['deadline'] < $nowSql) {
        return 'closed';
    }

    return 'open';
}

function examination_domain_status_label(string $windowState, bool $isPublished): string
{
    return match ($windowState) {
        'archived' => 'Archived',
        'finished' => 'Finished',
        'draft' => 'Draft',
        'scheduled' => 'Scheduled',
        'closed' => 'Closed',
        default => $isPublished ? 'Published' : 'Draft',
    };
}

function examination_domain_build_record(array $fields): array
{
    $examType = examination_normalize_exam_type((string)($fields['exam_type'] ?? ''));
    $examineeScope = examination_normalize_examinee_scope((string)($fields['examinee_scope'] ?? 'college_student'));
    $assignmentMode = examination_normalize_assignment_mode((string)($fields['assignment_mode'] ?? 'all'));
    $sectionCount = (int)($fields['section_count'] ?? 0);
    $userCount = (int)($fields['user_count'] ?? 0);
    $assignedSections = is_array($fields['assigned_sections'] ?? null)
        ? array_values(array_filter(array_map(static fn($s) => trim((string)$s), $fields['assigned_sections']), static fn($s) => $s !== ''))
        : [];
    if ($assignedSections === [] && $sectionCount > 0 && is_array($fields['metadata']['assigned_sections'] ?? null)) {
        $assignedSections = $fields['metadata']['assigned_sections'];
    }
    $isArchived = !empty($fields['is_archived']) || examination_record_is_archived($fields);
    $isPublished = !empty($fields['is_published']) && !$isArchived;
    $windowState = $isArchived ? 'archived' : (string)($fields['window_state'] ?? 'draft');

    return [
        'source_id' => (int)($fields['source_id'] ?? 0),
        'source_table' => (string)($fields['source_table'] ?? ''),
        'exam_type' => $examType,
        'title' => (string)($fields['title'] ?? ''),
        'description' => (string)($fields['description'] ?? ''),
        'time_limit_seconds' => (int)($fields['time_limit_seconds'] ?? 3600),
        'available_from' => $fields['available_from'] ?? null,
        'deadline' => $fields['deadline'] ?? null,
        'is_published' => $isPublished,
        'is_archived' => $isArchived,
        'archived_at' => $fields['archived_at'] ?? null,
        'archived_was_published' => !empty($fields['archived_was_published']),
        'submitted_count' => (int)($fields['submitted_count'] ?? 0),
        'examinee_scope' => $examineeScope,
        'assignment_mode' => $assignmentMode,
        'examinee_scope_label' => examination_examinee_scope_label($examineeScope),
        'assignment_mode_label' => examination_assignment_mode_label($assignmentMode),
        'assignment_summary' => examination_audience_display_summary($assignmentMode, $assignedSections, $userCount),
        'exam_type_label' => examination_exam_type_label($examType),
        'question_count' => (int)($fields['question_count'] ?? 0),
        'examinee_count' => (int)($fields['examinee_count'] ?? 0),
        'window_state' => $windowState,
        'status_label' => examination_domain_status_label($windowState, $isPublished),
        'is_finished' => !empty($fields['is_finished']),
        'is_running' => !empty($fields['is_running']),
        'can_manage' => array_key_exists('can_manage', $fields) ? !empty($fields['can_manage']) : true,
        'schedule_line' => examination_format_schedule_line($fields['available_from'] ?? null, $fields['deadline'] ?? null),
        'created_at' => (string)($fields['created_at'] ?? ''),
        'updated_at' => (string)($fields['updated_at'] ?? ''),
        'metadata' => is_array($fields['metadata'] ?? null) ? $fields['metadata'] : [],
    ];
}

function examination_domain_adapter(string $examType): ?array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '') {
        return null;
    }
    $registry = examination_type_registry();

    return $registry[$examType] ?? null;
}

function examination_domain_call(string $examType, string $hook, array $args = [])
{
    $adapter = examination_domain_adapter($examType);
    if ($adapter === null || !isset($adapter[$hook])) {
        return null;
    }
    $fn = $adapter[$hook];
    if (!is_string($fn) || !function_exists($fn)) {
        return null;
    }

    return $fn(...$args);
}

/**
 * Prefetch list metrics (question / submitted counts) to avoid per-row COUNT queries.
 *
 * @param list<array<string,mixed>> $rows
 */
function examination_domain_warmup_list_metrics(mysqli $conn, string $examType, array $rows): void
{
    $examType = examination_normalize_exam_type($examType);
    if ($rows === []) {
        return;
    }
    if ($examType === 'regular') {
        $ids = [];
        foreach ($rows as $raw) {
            $id = (int)($raw['exam_id'] ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return;
        }
        $in = implode(',', $ids);
        $q = @mysqli_query($conn, "SELECT exam_id, COUNT(*) AS c FROM college_exam_questions WHERE exam_id IN ({$in}) GROUP BY exam_id");
        if ($q) {
            while ($r = mysqli_fetch_assoc($q)) {
                $GLOBALS['__ereview_exam_qcount']['regular:' . (int)$r['exam_id']] = (int)($r['c'] ?? 0);
            }
            mysqli_free_result($q);
        }
        foreach ($ids as $id) {
            $key = 'regular:' . $id;
            if (!isset($GLOBALS['__ereview_exam_qcount'][$key])) {
                $GLOBALS['__ereview_exam_qcount'][$key] = 0;
            }
        }
        $submittedScope = professor_admin_restricted_user_scope_sql($conn, 'user_id');
        $q2 = @mysqli_query(
            $conn,
            "SELECT exam_id, COUNT(*) AS c FROM college_exam_attempts WHERE exam_id IN ({$in}) AND status='submitted'" . $submittedScope . " GROUP BY exam_id"
        );
        if ($q2) {
            while ($r = mysqli_fetch_assoc($q2)) {
                $GLOBALS['__ereview_exam_submitted']['regular:' . (int)$r['exam_id']] = (int)($r['c'] ?? 0);
            }
            mysqli_free_result($q2);
        }
        foreach ($ids as $id) {
            $key = 'regular:' . $id;
            if (!isset($GLOBALS['__ereview_exam_submitted'][$key])) {
                $GLOBALS['__ereview_exam_submitted'][$key] = 0;
            }
        }
    }
}

function examination_domain_list(mysqli $conn, int $professorId, array $filters = []): array
{
    $now = date('Y-m-d H:i:s');
    $typeFilter = examination_normalize_exam_type((string)($filters['exam_type'] ?? ''));
    $pubFilter = strtolower(trim((string)($filters['status'] ?? 'all')));
    $examineeFilter = trim((string)($filters['examinee_type'] ?? ''));
    $search = trim((string)($filters['q'] ?? ''));

    $out = [];
    $types = $typeFilter !== '' ? [$typeFilter] : examination_supported_types();

    foreach ($types as $type) {
        $rows = examination_domain_call($type, 'list_rows', [$conn, $professorId]);
        if (!is_array($rows)) {
            continue;
        }
        examination_domain_warmup_list_metrics($conn, $type, $rows);
        foreach ($rows as $raw) {
            $record = examination_domain_call($type, 'normalize', [$conn, $raw, $now]);
            if (!is_array($record)) {
                continue;
            }
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $hay = mb_strtolower($record['title'] . ' ' . $record['description']);
                if (mb_strpos($hay, $needle) === false) {
                    continue;
                }
            }
            if ($examineeFilter === 'college_student' && $record['examinee_scope'] === 'reviewee') {
                continue;
            }
            if ($examineeFilter === 'reviewee' && $record['examinee_scope'] === 'college_student') {
                continue;
            }
            if ($examineeFilter === 'both' && $record['examinee_scope'] !== 'both') {
                continue;
            }
            if ($pubFilter === 'archived') {
                if (empty($record['is_archived'])) {
                    continue;
                }
            } elseif ($pubFilter === 'draft' && ($record['is_published'] || !empty($record['is_archived']))) {
                continue;
            } elseif ($pubFilter === 'published' && (empty($record['is_published']) || $record['window_state'] === 'finished' || !empty($record['is_archived']))) {
                continue;
            } elseif ($pubFilter === 'finished' && (empty($record['is_finished']) || !empty($record['is_archived']))) {
                continue;
            } elseif (in_array($pubFilter, ['active', 'all'], true) && $pubFilter === 'active' && !empty($record['is_archived'])) {
                continue;
            }
            $out[] = $record;
        }
    }

    usort($out, static function (array $a, array $b): int {
        $ta = strtotime((string)($a['updated_at'] ?? '')) ?: 0;
        $tb = strtotime((string)($b['updated_at'] ?? '')) ?: 0;

        return $tb <=> $ta;
    });

    return $out;
}

function examination_domain_load(mysqli $conn, string $examType, int $sourceId, int $professorId): ?array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '' || $sourceId <= 0) {
        return null;
    }
    $raw = examination_domain_call($examType, 'load_raw', [$conn, $sourceId, $professorId]);
    if (!is_array($raw)) {
        return null;
    }

    return examination_domain_call($examType, 'normalize', [$conn, $raw, date('Y-m-d H:i:s')]);
}

function examination_domain_list_counts(mysqli $conn, int $professorId, array $filters = []): array
{
    $all = examination_domain_list($conn, $professorId, array_merge($filters, ['status' => 'all']));

    return examination_domain_counts_from_list($all);
}

/**
 * Tab counts from an already-normalized list (avoids a second full list pass).
 *
 * @param list<array<string,mixed>> $rows
 * @return array{all:int,draft:int,published:int,finished:int}
 */
function examination_domain_counts_from_list(array $rows): array
{
    $counts = ['all' => 0, 'active' => 0, 'draft' => 0, 'published' => 0, 'finished' => 0, 'archived' => 0];
    foreach ($rows as $row) {
        $isArchived = !empty($row['is_archived']);
        if ($isArchived) {
            $counts['archived']++;
            continue;
        }
        $counts['active']++;
        $counts['all']++;
        if (empty($row['is_published'])) {
            $counts['draft']++;
        }
        if (!empty($row['is_published']) && empty($row['is_finished'])) {
            $counts['published']++;
        }
        if (!empty($row['is_finished'])) {
            $counts['finished']++;
        }
    }

    return $counts;
}

/**
 * Filter a normalized list by status tab.
 *
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function examination_domain_filter_list_by_status(array $rows, string $statusFilter): array
{
    $statusFilter = strtolower(trim($statusFilter));
    if ($statusFilter === '' || $statusFilter === 'all' || $statusFilter === 'active') {
        $statusFilter = 'active';
    }

    $out = [];
    foreach ($rows as $row) {
        $isArchived = !empty($row['is_archived']);
        if ($statusFilter === 'archived') {
            if ($isArchived) {
                $out[] = $row;
            }
            continue;
        }
        if ($isArchived) {
            continue;
        }
        if ($statusFilter === 'active') {
            $out[] = $row;
        } elseif ($statusFilter === 'draft' && empty($row['is_published'])) {
            $out[] = $row;
        } elseif ($statusFilter === 'published' && !empty($row['is_published']) && empty($row['is_finished'])) {
            $out[] = $row;
        } elseif ($statusFilter === 'finished' && !empty($row['is_finished'])) {
            $out[] = $row;
        }
    }

    return $out;
}

function examination_domain_resolve_type_from_request(array $request): string
{
    $type = examination_normalize_exam_type((string)($request['exam_type'] ?? ''));
    if ($type !== '') {
        return $type;
    }
    if ((int)($request['batch_id'] ?? 0) > 0) {
        return 'diagnostic';
    }
    if ((int)($request['exam_id'] ?? 0) > 0) {
        return 'regular';
    }

    return 'regular';
}

function examination_domain_source_id_from_request(array $request, string $examType): int
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === 'diagnostic') {
        return (int)($request['batch_id'] ?? $request['source_id'] ?? $request['id'] ?? 0);
    }

    return (int)($request['exam_id'] ?? $request['source_id'] ?? $request['id'] ?? 0);
}

function examination_domain_edit_url(string $examType, int $sourceId, string $step = 'config'): string
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === 'diagnostic') {
        $url = 'professor_examination_edit?exam_type=diagnostic&batch_id=' . $sourceId;
    } else {
        $url = 'professor_examination_edit?exam_type=regular&exam_id=' . $sourceId;
    }
    if ($step !== '' && $step !== 'config') {
        $url .= '&step=' . rawurlencode($step);
    }

    return $url;
}

function examination_domain_questions_url(string $examType, int $sourceId): string
{
    return examination_domain_edit_url($examType, $sourceId, 'questions');
}

function examination_domain_monitor_url(string $examType, int $sourceId): string
{
    if (examination_normalize_exam_type($examType) === 'diagnostic') {
        return 'professor_examination_monitor?exam_type=diagnostic&batch_id=' . $sourceId;
    }

    return 'professor_examination_monitor?exam_type=regular&exam_id=' . $sourceId;
}

function examination_domain_load_for_edit(mysqli $conn, string $examType, int $sourceId, int $professorId): array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '') {
        return ['record' => null, 'extras' => []];
    }

    $record = $sourceId > 0 ? examination_domain_load($conn, $examType, $sourceId, $professorId) : null;
    $extras = examination_domain_call($examType, 'config_extras', [$conn, $professorId, $sourceId]);

    return [
        'record' => $record,
        'extras' => is_array($extras) ? $extras : [],
    ];
}

function examination_domain_save_config(mysqli $conn, string $examType, int $professorId, array $post, int $sourceId = 0): array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '') {
        return ['ok' => false, 'error' => 'Invalid examination type.'];
    }

    if ($sourceId > 0) {
        $existing = examination_domain_call($examType, 'load_raw', [$conn, $sourceId, $professorId]);
        if (is_array($existing) && examination_record_is_archived($existing)
            && strtolower(trim((string)($post['save_action'] ?? 'draft'))) === 'publish') {
            return ['ok' => false, 'error' => 'Restore this examination before publishing. Archived exams stay unpublished.'];
        }
    }

    $saveAction = strtolower(trim((string)($post['save_action'] ?? 'draft')));
    if ($saveAction === 'publish' && $sourceId > 0) {
        require_once __DIR__ . '/examination_questions.php';
        $qCheck = examination_questions_validate_for_publish($conn, $examType, $sourceId);
        if (empty($qCheck['ok'])) {
            return ['ok' => false, 'error' => (string)($qCheck['error'] ?? 'Questions are incomplete.')];
        }
    }

    $result = examination_domain_call($examType, 'save_config', [$conn, $professorId, $post, $sourceId]);
    if (!is_array($result)) {
        return ['ok' => false, 'error' => 'Configuration save is not available for this examination type.'];
    }

    return $result;
}

function examination_domain_build_config_post_from_record(mysqli $conn, string $examType, int $sourceId, int $professorId, array $overrides = []): array
{
    $ctx = examination_domain_load_for_edit($conn, $examType, $sourceId, $professorId);
    $record = is_array($ctx['record'] ?? null) ? $ctx['record'] : null;
    $extras = is_array($ctx['extras'] ?? null) ? $ctx['extras'] : [];
    if ($record === null) {
        return $overrides;
    }

    $timeParts = examination_format_time_limit_parts((int)($record['time_limit_seconds'] ?? 3600));
    $post = [
        'exam_type' => (string)$record['exam_type'],
        'title' => (string)$record['title'],
        'description' => (string)$record['description'],
        'time_limit_hours' => $timeParts['hours'],
        'time_limit_minutes' => $timeParts['minutes'],
        'available_from' => college_exam_format_datetime_local($record['available_from'] ?? null),
        'deadline' => college_exam_format_datetime_local($record['deadline'] ?? null),
        'examinee_scope' => (string)$record['examinee_scope'],
        'assignment_mode' => (string)$record['assignment_mode'],
        'sections' => $extras['sections'] ?? [''],
        'user_ids' => $extras['assigned_user_ids'] ?? [],
        'subject_ids' => array_map(static fn($row) => (int)($row['subject_id'] ?? 0), $extras['batch_subjects'] ?? []),
        'questions_required' => $extras['questions_required'] ?? [],
        'shuffle_questions' => !empty($extras['shuffle_questions']) ? '1' : '',
        'shuffle_choices' => !empty($extras['shuffle_choices']) ? '1' : '',
        'shuffle_mcq_questions' => !empty($extras['shuffle_mcq_questions']) ? '1' : '',
        'shuffle_tf_questions' => !empty($extras['shuffle_tf_questions']) ? '1' : '',
        'description_markdown' => !empty($extras['description_markdown']) ? '1' : '',
        'review_sheet_available_from' => college_exam_format_datetime_local($extras['review_sheet_available_from'] ?? null),
        'review_sheet_available_until' => college_exam_format_datetime_local($extras['review_sheet_available_until'] ?? null),
    ];

    if ($examType === 'diagnostic') {
        $post['batch_id'] = $sourceId;
    } else {
        $post['exam_id'] = $sourceId;
    }

    foreach ($overrides as $key => $value) {
        $post[$key] = $value;
    }

    return $post;
}

/**
 * Permanently delete one examination owned by the professor.
 *
 * @return array{ok:bool,error?:string,title?:string}
 */
function examination_domain_delete(mysqli $conn, string $examType, int $sourceId, int $professorId): array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '' || $sourceId <= 0 || $professorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid examination.'];
    }

    $result = examination_domain_call($examType, 'delete', [$conn, $sourceId, $professorId]);
    if (!is_array($result)) {
        return ['ok' => false, 'error' => 'Delete is not available for this examination type.'];
    }

    return $result;
}

/**
 * Duplicate one examination (config + questions + assignment) owned by the professor.
 * Creates a new draft copy. Attempts are not copied.
 *
 * @return array{ok:bool,error?:string,title?:string,source_id?:int,exam_type?:string,question_count?:int}
 */
function examination_domain_duplicate(mysqli $conn, string $examType, int $sourceId, int $professorId): array
{
    $examType = examination_normalize_exam_type($examType);
    if ($examType === '' || $sourceId <= 0 || $professorId <= 0) {
        return ['ok' => false, 'error' => 'Invalid examination.'];
    }

    $result = examination_domain_call($examType, 'duplicate', [$conn, $sourceId, $professorId]);
    if (!is_array($result)) {
        return ['ok' => false, 'error' => 'Duplicate is not available for this examination type.'];
    }

    return $result;
}

/**
 * Delete many examinations. Keys are "exam_type:source_id" (e.g. regular:12).
 *
 * @param list<string> $keys
 * @return array{ok:bool,deleted:int,skipped:int,errors:list<string>}
 */
function examination_domain_delete_many(mysqli $conn, array $keys, int $professorId): array
{
    $deleted = 0;
    $skipped = 0;
    $errors = [];
    $seen = [];

    foreach ($keys as $rawKey) {
        $key = trim((string)$rawKey);
        if ($key === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;

        $parts = explode(':', $key, 2);
        if (count($parts) !== 2) {
            $skipped++;
            $errors[] = 'Invalid selection: ' . $key;
            continue;
        }
        $examType = examination_normalize_exam_type($parts[0]);
        $sourceId = (int)$parts[1];
        if ($examType === '' || $sourceId <= 0) {
            $skipped++;
            $errors[] = 'Invalid selection: ' . $key;
            continue;
        }

        $result = examination_domain_delete($conn, $examType, $sourceId, $professorId);
        if (!empty($result['ok'])) {
            $deleted++;
            continue;
        }

        $skipped++;
        $label = trim((string)($result['title'] ?? ''));
        if ($label === '') {
            $label = $examType . ' #' . $sourceId;
        }
        $errors[] = $label . ': ' . (string)($result['error'] ?? 'Could not delete.');
    }

    return [
        'ok' => $deleted > 0 && $skipped === 0,
        'deleted' => $deleted,
        'skipped' => $skipped,
        'errors' => $errors,
    ];
}
