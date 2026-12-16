<?php
/**
 * Take Quiz - Exam-style: one question per page, server-side timer, resume, retake.
 * Security: One in-progress attempt per user per quiz; timer and answers stored server-side.
 */
require_once __DIR__ . '/includes/quiz_http_debug.php';
require_once 'auth.php';
require_once __DIR__ . '/includes/quiz_helpers.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

// Ensure paused_remaining_seconds column exists for pause-on-exit & resume support
$__chkPausedCol = @mysqli_query($conn, "SHOW COLUMNS FROM quiz_attempts LIKE 'paused_remaining_seconds'");
if ($__chkPausedCol && mysqli_num_rows($__chkPausedCol) === 0) {
    @mysqli_query($conn, "ALTER TABLE quiz_attempts ADD COLUMN paused_remaining_seconds INT NULL DEFAULT NULL");
}

// PHP 8.1+ mysqli can throw mysqli_sql_exception on failed execute; this project checks return codes manually.
if (function_exists('mysqli_report')) {
    mysqli_report(MYSQLI_REPORT_OFF);
}

$quizId = sanitizeInt($_GET['quiz_id'] ?? 0);
$subjectId = sanitizeInt($_GET['subject_id'] ?? 0);
if ($quizId <= 0) { header('Location: student_subjects'); exit; }

$stmt = mysqli_prepare($conn, "SELECT q.*, s.subject_name FROM quizzes q JOIN subjects s ON s.subject_id=q.subject_id WHERE q.quiz_id=? LIMIT 1");
if (!$stmt) {
    error_log('student_take_quiz: prepare failed (load quiz): ' . mysqli_error($conn));
    $_SESSION['error'] = 'Unable to load this quiz. Please try again.';
    header('Location: student_subjects');
    exit;
}
mysqli_stmt_bind_param($stmt, 'i', $quizId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$quiz = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$quiz) { header('Location: student_subjects'); exit; }

if (!$subjectId && !empty($quiz['subject_id'])) $subjectId = (int)$quiz['subject_id'];

$userId = getCurrentUserId();
if (!sca_has_access($conn, (int)$userId, 'quiz', $quizId)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: ' . ($subjectId > 0 ? 'student_subject?subject_id=' . $subjectId : 'student_subjects'));
    exit;
}

$timeLimitSeconds = getQuizTimeLimitSeconds($quiz);
if ($timeLimitSeconds < 1) $timeLimitSeconds = 1;
if ($timeLimitSeconds > 86400) $timeLimitSeconds = 86400; // max 24 hours
$shuffleMcqQuestions = !empty($quiz['shuffle_mcq_questions']);
$shuffleMcqChoices = !empty($quiz['shuffle_mcq_choices']);
$mcqPickCount = max(0, (int)($quiz['mcq_pick_count'] ?? 0));

function get_question_choices($q) {
  $letters = ['A','B','C','D','E','F','G','H','I','J'];
  $out = [];
  foreach ($letters as $letter) {
    $col = 'choice_' . strtolower($letter);
    if (isset($q[$col]) && trim((string)$q[$col]) !== '') {
      $out[$letter] = trim($q[$col]);
    }
  }
  return $out;
}

/**
 * Deterministic pseudo-random order key (stable across resume for same attempt).
 */
function ereview_quiz_stable_shuffle_key(int $attemptId, int $questionId, string $salt = ''): string {
    return sha1($attemptId . ':' . $questionId . ':' . $salt);
}

/**
 * Apply per-attempt MCQ question shuffle + per-set pick count.
 *
 * @param list<array<string,mixed>> $rows
 * @return list<array<string,mixed>>
 */
function ereview_quiz_apply_attempt_question_selection(array $rows, int $attemptId, bool $shuffleQuestions, int $pickCount): array {
    if ($attemptId <= 0 || $rows === []) {
        return $rows;
    }
    if ($shuffleQuestions) {
        usort($rows, static function (array $a, array $b) use ($attemptId): int {
            $ka = ereview_quiz_stable_shuffle_key($attemptId, (int)($a['question_id'] ?? 0), 'q');
            $kb = ereview_quiz_stable_shuffle_key($attemptId, (int)($b['question_id'] ?? 0), 'q');
            if ($ka === $kb) {
                return (int)($a['question_id'] ?? 0) <=> (int)($b['question_id'] ?? 0);
            }
            return $ka <=> $kb;
        });
    }
    if ($pickCount > 0 && count($rows) > $pickCount) {
        $rows = array_slice($rows, 0, $pickCount);
    }

    return $rows;
}
$timeLimitLabel = formatTimeLimitSeconds($timeLimitSeconds);

// ----- Load question IDs for this quiz -----
$stmt = mysqli_prepare($conn, "SELECT question_id FROM quiz_questions WHERE quiz_id=? ORDER BY question_id ASC");
if (!$stmt) {
    error_log('student_take_quiz: prepare failed (question ids): ' . mysqli_error($conn));
    $_SESSION['error'] = 'Unable to load quiz questions.';
    header('Location: ' . ($subjectId > 0 ? 'student_subject?subject_id=' . (int)$subjectId : 'student_subjects'));
    exit;
}
mysqli_stmt_bind_param($stmt, 'i', $quizId);
mysqli_stmt_execute($stmt);
$qIdsRes = mysqli_stmt_get_result($stmt);
$questionIds = [];
while ($r = mysqli_fetch_assoc($qIdsRes)) $questionIds[] = (int)$r['question_id'];
mysqli_stmt_close($stmt);
$totalQuestionsBase = count($questionIds);

// ----- Retake: create new attempt and redirect -----
if (isset($_GET['retake']) && (int)$_GET['retake'] === 1 && $totalQuestionsBase > 0) {
    $now = time();
    $startedAt = date('Y-m-d H:i:s', $now);
    $expiresAt = date('Y-m-d H:i:s', $now + $timeLimitSeconds);
    $stmt = mysqli_prepare($conn, "INSERT INTO quiz_attempts (user_id, quiz_id, started_at, expires_at, status) VALUES (?, ?, ?, ?, 'in_progress')");
    mysqli_stmt_bind_param($stmt, 'iiss', $userId, $quizId, $startedAt, $expiresAt);
    mysqli_stmt_execute($stmt);
    $attemptId = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    if ($attemptId > 0) {
        require_once __DIR__ . '/includes/student_activity.php';
        student_activity_log_event($conn, (int) $userId, 'quiz_started', [
            'quiz_id' => $quizId, 'subject_id' => $subjectId, 'attempt_id' => $attemptId,
            'page_key' => 'student_take_quiz', 'page_title' => 'Quiz started',
        ]);
        header('Location: student_take_quiz?quiz_id='.$quizId.'&attempt_id='.$attemptId.'&subject_id='.$subjectId);
        exit;
    }
}

// ----- POST: Start attempt -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['start_attempt']) && $totalQuestionsBase > 0) {
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($token)) {
        $_SESSION['error'] = 'Invalid request. Please try again.';
        header('Location: student_take_quiz?quiz_id='.$quizId.'&subject_id='.$subjectId);
        exit;
    }
    $stmt = mysqli_prepare($conn, "SELECT attempt_id FROM quiz_attempts WHERE user_id=? AND quiz_id=? AND status='in_progress' ORDER BY attempt_id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $quizId);
    mysqli_stmt_execute($stmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($existing) {
        header('Location: student_take_quiz?quiz_id='.$quizId.'&attempt_id='.(int)$existing['attempt_id'].'&subject_id='.$subjectId);
        exit;
    }
    $now = time();
    $startedAt = date('Y-m-d H:i:s', $now);
    $expiresAt = date('Y-m-d H:i:s', $now + $timeLimitSeconds);
    $stmt = mysqli_prepare($conn, "INSERT INTO quiz_attempts (user_id, quiz_id, started_at, expires_at, status) VALUES (?, ?, ?, ?, 'in_progress')");
    mysqli_stmt_bind_param($stmt, 'iiss', $userId, $quizId, $startedAt, $expiresAt);
    mysqli_stmt_execute($stmt);
    $attemptId = (int)mysqli_insert_id($conn);
    mysqli_stmt_close($stmt);
    if ($attemptId > 0) {
        require_once __DIR__ . '/includes/student_activity.php';
        student_activity_log_event($conn, (int) $userId, 'quiz_started', [
            'quiz_id' => $quizId, 'subject_id' => $subjectId, 'attempt_id' => $attemptId,
            'page_key' => 'student_take_quiz', 'page_title' => 'Quiz started',
        ]);
        header('Location: student_take_quiz?quiz_id='.$quizId.'&attempt_id='.$attemptId.'&subject_id='.$subjectId);
        exit;
    }
}

// ----- POST: Submit quiz -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_quiz'])) {
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($token)) {
        $_SESSION['error'] = 'Invalid request.';
        header('Location: ' . ($subjectId > 0 ? 'student_subject?subject_id='.(int)$subjectId : 'student_subjects'));
        exit;
    }
    $attemptId = sanitizeInt($_POST['attempt_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "SELECT attempt_id, quiz_id, status, expires_at, started_at FROM quiz_attempts WHERE attempt_id=? AND user_id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $attemptId, $userId);
    mysqli_stmt_execute($stmt);
    $attemptRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$attemptRow || (int)$attemptRow['quiz_id'] !== $quizId) {
        $_SESSION['error'] = 'Invalid attempt.';
        header('Location: ' . ($subjectId > 0 ? 'student_subject?subject_id='.(int)$subjectId : 'student_subjects'));
        exit;
    }
    if ($attemptRow['status'] === 'submitted') {
        $_SESSION['quiz_result'] = ['quiz_id' => $quizId, 'score' => (float)$attemptRow['score'] ?? 0, 'correct' => (int)($attemptRow['correct_count'] ?? 0), 'total' => (int)($attemptRow['total_count'] ?? 0), 'attempt_id' => $attemptId];
        header('Location: student_take_quiz?quiz_id='.$quizId.'&result=1&subject_id='.$subjectId);
        exit;
    }
    $total = 0;
    $correct = 0;
    $countRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM quiz_answers WHERE attempt_id=".(int)$attemptId);
    if ($countRes) $total = (int)mysqli_fetch_assoc($countRes)['cnt'];
    $correctRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM quiz_answers WHERE attempt_id=".(int)$attemptId." AND is_correct=1");
    if ($correctRes) $correct = (int)mysqli_fetch_assoc($correctRes)['cnt'];
    $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;
    $nowTs = time();
    $submittedAt = date('Y-m-d H:i:s', $nowTs);
    $startedTs = strtotime($attemptRow['started_at'] ?? $submittedAt);
    $timeSpentSeconds = $nowTs > $startedTs ? ($nowTs - $startedTs) : 0;
    $stmt = mysqli_prepare($conn, "UPDATE quiz_attempts SET status='submitted', score=?, correct_count=?, total_count=?, submitted_at=? WHERE attempt_id=? AND user_id=?");
    mysqli_stmt_bind_param($stmt, 'diisii', $score, $correct, $total, $submittedAt, $attemptId, $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    require_once __DIR__ . '/includes/student_activity.php';
    student_activity_log_event($conn, (int) $userId, 'quiz_submitted', [
        'quiz_id' => $quizId, 'subject_id' => $subjectId, 'attempt_id' => $attemptId,
        'page_key' => 'student_take_quiz', 'page_title' => 'Quiz submitted',
        'meta' => ['score' => $score, 'correct' => $correct, 'total' => $total],
    ]);
    require_once __DIR__ . '/includes/student_cpa_review.php';
    student_cpa_sync_quiz_mistakes($conn, $userId, $attemptId);
    $_SESSION['quiz_result'] = ['quiz_id' => $quizId, 'score' => $score, 'correct' => $correct, 'total' => $total, 'attempt_id' => $attemptId];
    header('Location: student_take_quiz?quiz_id='.$quizId.'&result=1&subject_id='.$subjectId);
    exit;
}

// ----- Result view -----
$showResult = isset($_GET['result']) && isset($_SESSION['quiz_result']) && (int)$_SESSION['quiz_result']['quiz_id'] === $quizId;
$result = $showResult ? $_SESSION['quiz_result'] : null;
if ($showResult) unset($_SESSION['quiz_result']);

// If user refreshes the ?result=1 page after session flash was consumed, reload latest submitted attempt
if (isset($_GET['result']) && !$showResult && $userId) {
    $stmt = mysqli_prepare($conn, "SELECT attempt_id, score, correct_count, total_count FROM quiz_attempts WHERE user_id=? AND quiz_id=? AND status='submitted' ORDER BY attempt_id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $quizId);
    mysqli_stmt_execute($stmt);
    $lastAttempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($lastAttempt) {
        $showResult = true;
        $result = [
            'quiz_id' => $quizId,
            'score' => (float)$lastAttempt['score'],
            'correct' => (int)$lastAttempt['correct_count'],
            'total' => (int)$lastAttempt['total_count'],
            'attempt_id' => (int)$lastAttempt['attempt_id']
        ];
    }
}

// ----- View last result (from subject quiz dashboard) -----
if (isset($_GET['view_result']) && (int)$_GET['view_result'] === 1 && !$showResult && $userId) {
    $stmt = mysqli_prepare($conn, "SELECT attempt_id, score, correct_count, total_count FROM quiz_attempts WHERE user_id=? AND quiz_id=? AND status='submitted' ORDER BY attempt_id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $quizId);
    mysqli_stmt_execute($stmt);
    $lastAttempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($lastAttempt) {
        $_SESSION['quiz_result'] = [
            'quiz_id' => $quizId,
            'score' => (float)$lastAttempt['score'],
            'correct' => (int)$lastAttempt['correct_count'],
            'total' => (int)$lastAttempt['total_count'],
            'attempt_id' => (int)$lastAttempt['attempt_id']
        ];
        header('Location: student_take_quiz?quiz_id='.$quizId.'&result=1&subject_id='.$subjectId);
        exit;
    }
}

// ----- Attempt in progress: redirect to resume if no attempt_id -----
$attemptId = sanitizeInt($_GET['attempt_id'] ?? 0);
if ($attemptId <= 0 && !$showResult && $totalQuestionsBase > 0) {
    $stmt = mysqli_prepare($conn, "SELECT attempt_id FROM quiz_attempts WHERE user_id=? AND quiz_id=? AND status='in_progress' ORDER BY attempt_id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $quizId);
    mysqli_stmt_execute($stmt);
    $resume = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($resume) {
        header('Location: student_take_quiz?quiz_id='.$quizId.'&attempt_id='.(int)$resume['attempt_id'].'&subject_id='.$subjectId);
        exit;
    }
}

$attempt = null;
$savedAnswers = [];
$expiresAt = null;
$remainingSeconds = 0;
$answeredCount = 0;

if ($attemptId > 0 && $totalQuestionsBase > 0) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM quiz_attempts WHERE attempt_id=? AND user_id=? AND quiz_id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'iii', $attemptId, $userId, $quizId);
    mysqli_stmt_execute($stmt);
    $attempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$attempt || $attempt['status'] !== 'in_progress') {
        if ($attempt && $attempt['status'] === 'submitted') {
            $_SESSION['quiz_result'] = ['quiz_id' => $quizId, 'score' => (float)$attempt['score'], 'correct' => (int)$attempt['correct_count'], 'total' => (int)$attempt['total_count'], 'attempt_id' => $attemptId];
            header('Location: student_take_quiz?quiz_id='.$quizId.'&result=1&subject_id='.$subjectId);
            exit;
        }
        header('Location: student_take_quiz?quiz_id='.$quizId.'&subject_id='.$subjectId);
        exit;
    }

    $pausedRemRaw = $attempt['paused_remaining_seconds'] ?? null;
    if ($pausedRemRaw !== null && (int)$pausedRemRaw > 0) {
        $remainingSeconds = min($timeLimitSeconds, (int)$pausedRemRaw);
        $newExpires = date('Y-m-d H:i:s', time() + $remainingSeconds);
        $upd = mysqli_prepare($conn, "UPDATE quiz_attempts SET expires_at=?, paused_remaining_seconds=NULL WHERE attempt_id=? AND user_id=?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, 'sii', $newExpires, $attemptId, $userId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
        $expiresAt = $newExpires;
    } else {
        $expiresAtRaw = $attempt['expires_at'] ?? null;
        $expiresTs = null;
        if ($expiresAtRaw !== null && $expiresAtRaw !== '') {
            $expiresTs = strtotime((string)$expiresAtRaw);
            if ($expiresTs === false) {
                $expiresTs = null;
            }
        }
        // Missing or invalid expires_at (older rows / bad data): repair so the exam view can load
        if ($expiresTs === null) {
            $newExpires = date('Y-m-d H:i:s', time() + $timeLimitSeconds);
            $upd = mysqli_prepare($conn, "UPDATE quiz_attempts SET expires_at=? WHERE attempt_id=? AND user_id=?");
            if ($upd) {
                mysqli_stmt_bind_param($upd, 'sii', $newExpires, $attemptId, $userId);
                mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
            }
            $expiresAt = $newExpires;
            $remainingSeconds = $timeLimitSeconds;
        } else {
            $expiresAt = date('Y-m-d H:i:s', $expiresTs);
            $remainingSeconds = max(0, $expiresTs - time());
        }
    }
    $maxAllowedSeconds = $timeLimitSeconds;
    if ($remainingSeconds > $maxAllowedSeconds) {
        $remainingSeconds = $maxAllowedSeconds;
        $newExpires = date('Y-m-d H:i:s', time() + $remainingSeconds);
        $upd = mysqli_prepare($conn, "UPDATE quiz_attempts SET expires_at=? WHERE attempt_id=? AND user_id=?");
        if ($upd) {
            mysqli_stmt_bind_param($upd, 'sii', $newExpires, $attemptId, $userId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
    }

    if ($remainingSeconds <= 0) {
        $total = 0; $correct = 0;
        $cr = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM quiz_answers WHERE attempt_id=".(int)$attemptId);
        if ($cr) $total = (int)mysqli_fetch_assoc($cr)['cnt'];
        $cr2 = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM quiz_answers WHERE attempt_id=".(int)$attemptId." AND is_correct=1");
        if ($cr2) $correct = (int)mysqli_fetch_assoc($cr2)['cnt'];
        $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;
        $nowTs = time();
        $submittedAt = date('Y-m-d H:i:s', $nowTs);
        $stmt = mysqli_prepare($conn, "UPDATE quiz_attempts SET status='submitted', score=?, correct_count=?, total_count=?, submitted_at=? WHERE attempt_id=? AND user_id=?");
        mysqli_stmt_bind_param($stmt, 'diisii', $score, $correct, $total, $submittedAt, $attemptId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        $_SESSION['quiz_result'] = ['quiz_id' => $quizId, 'score' => $score, 'correct' => $correct, 'total' => $total, 'attempt_id' => $attemptId];
        header('Location: student_take_quiz?quiz_id='.$quizId.'&result=1&subject_id='.$subjectId);
        exit;
    }

    $ansRes = mysqli_query($conn, "SELECT question_id, selected_answer FROM quiz_answers WHERE attempt_id=".(int)$attemptId);
    if ($ansRes) {
        while ($a = mysqli_fetch_assoc($ansRes)) {
            $savedAnswers[(int)$a['question_id']] = $a['selected_answer'];
        }
    }
    $answeredCount = count($savedAnswers);
}

// Load all questions for single-page scroll view
$allQuestions = [];
if ($totalQuestionsBase > 0) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM quiz_questions WHERE quiz_id=? ORDER BY question_id ASC");
    if (!$stmt) {
        error_log('student_take_quiz: prepare failed (all questions): ' . mysqli_error($conn));
        $_SESSION['error'] = 'Unable to load quiz questions.';
        header('Location: student_take_quiz?quiz_id=' . $quizId . '&subject_id=' . $subjectId);
        exit;
    }
    mysqli_stmt_bind_param($stmt, 'i', $quizId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) $allQuestions[] = $row;
    mysqli_stmt_close($stmt);
}
$activeQuestionIds = array_map(static function (array $q): int {
    return (int)($q['question_id'] ?? 0);
}, $allQuestions);

$allQuestions = ereview_quiz_apply_attempt_question_selection(
    $allQuestions,
    (int)$attemptId,
    $shuffleMcqQuestions,
    $mcqPickCount
);
$activeQuestionIds = array_map(static function (array $q): int {
    return (int)($q['question_id'] ?? 0);
}, $allQuestions);
$totalQuestions = count($activeQuestionIds);
$answeredCount = 0;
foreach ($activeQuestionIds as $aqid) {
    if (isset($savedAnswers[$aqid]) && $savedAnswers[$aqid] !== '') {
        $answeredCount++;
    }
}
$allAnswered = ($totalQuestions > 0 && $answeredCount >= $totalQuestions);

$pageTitle = 'Take Quiz - ' . ($quiz['title'] ?? '');
$headerBackUrl = $subjectId > 0 ? 'student_subject?subject_id='.(int)$subjectId.'#quizzers' : 'student_subjects';
$csrf = generateCSRFToken();

// For result view: load review questions (with answers from submitted attempt)
$reviewQuestions = [];
if ($showResult && $result && getCurrentUserId()) {
    $aid = (int)($result['attempt_id'] ?? 0);
    if ($aid > 0) {
        $qRes = mysqli_query($conn, "SELECT qq.*, qa.selected_answer, qa.is_correct FROM quiz_questions qq LEFT JOIN quiz_answers qa ON qa.question_id=qq.question_id AND qa.attempt_id=".$aid." WHERE qq.quiz_id=".(int)$quizId." ORDER BY qq.question_id ASC");
        if ($qRes) { while ($r = mysqli_fetch_assoc($qRes)) $reviewQuestions[] = $r; }
        $reviewQuestions = ereview_quiz_apply_attempt_question_selection(
            $reviewQuestions,
            $aid,
            $shuffleMcqQuestions,
            $mcqPickCount
        );
    }
}

$attemptCount = 0;
$lastAttempt = null;
$quizHistoryAttempts = [];
if ($userId) {
    $res = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM quiz_attempts WHERE user_id=".(int)$userId." AND quiz_id=".(int)$quizId);
    if ($res) $attemptCount = (int)mysqli_fetch_assoc($res)['cnt'];
    $res2 = mysqli_query($conn, "SELECT score, correct_count, total_count, submitted_at FROM quiz_attempts WHERE user_id=".(int)$userId." AND quiz_id=".(int)$quizId." AND status='submitted' ORDER BY submitted_at DESC LIMIT 1");
    if ($res2) $lastAttempt = mysqli_fetch_assoc($res2);
    // Load quiz history (submitted attempts) - order by attempt_id DESC for consistent, accurate attempt order
    $histRes = mysqli_query($conn, "SELECT attempt_id, started_at, submitted_at, score, correct_count, total_count FROM quiz_attempts WHERE user_id=".(int)$userId." AND quiz_id=".(int)$quizId." AND status='submitted' ORDER BY attempt_id DESC LIMIT 10");
    if ($histRes) {
        $attemptNum = 0;
        while ($row = mysqli_fetch_assoc($histRes)) {
            $attemptNum++;
            $started = !empty($row['started_at']) ? strtotime($row['started_at']) : 0;
            $submitted = !empty($row['submitted_at']) ? strtotime($row['submitted_at']) : 0;
            $row['time_spent_seconds'] = ($submitted > 0 && $started > 0 && $submitted >= $started) ? ($submitted - $started) : 0;
            $row['attempt_number'] = $attemptNum;
            $row['questions'] = [];
            $qRes = mysqli_query($conn, "SELECT qq.*, qa.selected_answer, qa.is_correct FROM quiz_questions qq LEFT JOIN quiz_answers qa ON qa.question_id=qq.question_id AND qa.attempt_id=".(int)$row['attempt_id']." WHERE qq.quiz_id=".(int)$quizId." ORDER BY qq.question_id ASC");
            if ($qRes) { while ($r = mysqli_fetch_assoc($qRes)) $row['questions'][] = $r; }
            $row['questions'] = ereview_quiz_apply_attempt_question_selection(
                $row['questions'],
                (int)$row['attempt_id'],
                $shuffleMcqQuestions,
                $mcqPickCount
            );
            $quizHistoryAttempts[] = $row;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    /* Exam UI - professional exam-style layout */
    :root {
      /* Aligned with site theme blues (#1665A0 / #143D59) */
      --exam-primary: #1665A0;
      --exam-primary-light: #e8f2fa;
      --exam-success: #059669;
      --exam-warning: #d97706;
      --exam-danger: #dc2626;
      --exam-surface: #ffffff;
      --exam-bg: #f6f9ff;
      --exam-text: #143D59;
      --exam-muted: #64748b;
      --exam-border: rgba(22, 101, 160, 0.16);
      --exam-radius: 14px;
      --exam-radius-sm: 10px;
      --exam-shadow: 0 1px 3px rgba(0,0,0,0.06);
      --exam-shadow-lg: 0 10px 25px -5px rgba(0,0,0,0.08);
      --exam-space: 1rem;
      --exam-space-lg: 1.5rem;
      --exam-space-xl: 2rem;
    }
    html[data-student-theme="dark"] {
      --exam-primary: #3b9fd9;
      --exam-primary-light: rgba(59, 159, 217, 0.18);
      --exam-success: #22c55e;
      --exam-warning: #f59e0b;
      --exam-danger: #ef4444;
      --exam-surface: rgba(12, 18, 32, 0.88);
      --exam-bg: #070b14;
      --exam-text: #f4f7fb;
      --exam-muted: #9aa8c0;
      --exam-border: rgba(148, 183, 255, 0.14);
      --exam-shadow: 0 1px 3px rgba(0, 0, 0, 0.35);
      --exam-shadow-lg: 0 16px 40px rgba(0, 0, 0, 0.4);
    }
    .student-shell-page {
      background: transparent;
      min-height: 100%;
    }
    html[data-student-theme="light"] .student-shell-page {
      background: linear-gradient(180deg, #eef5fc 0%, #e4f0fa 45%, #ebf4fc 100%);
    }
    .dash-anim { opacity: 0; transform: translateY(10px); animation: dashFadeUp .55s ease-out forwards; }
    .delay-1 { animation-delay: .05s; } .delay-2 { animation-delay: .12s; } .delay-3 { animation-delay: .18s; }
    @keyframes dashFadeUp { to { opacity: 1; transform: translateY(0); } }
    /* Sticky exam header - clear hierarchy, balanced spacing */
    .exam-bar {
      position: sticky;
      top: 0;
      z-index: 100;
      background: var(--exam-surface);
      box-shadow: var(--exam-shadow-lg);
      border: 1px solid var(--exam-border);
      border-radius: .75rem;
      overflow: hidden;
    }
    .exam-header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: var(--exam-space-lg);
      padding: 1rem 1.75rem;
    }
    .exam-header-left {
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
    }
    .exam-title {
      font-size: 1.125rem;
      font-weight: 700;
      color: var(--exam-text);
      letter-spacing: -0.02em;
      line-height: 1.3;
    }
    .exam-subject {
      font-size: 0.8125rem;
      color: var(--exam-muted);
      font-weight: 500;
    }
    .exam-q-badge {
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--exam-muted);
      padding: 0.4rem 0.75rem;
      background: var(--exam-bg);
      border-radius: var(--exam-radius-sm);
    }
    .exam-q-badge strong { color: var(--exam-text); }
    .exam-progress-wrap {
      padding: 0 1.75rem 1rem;
    }
    .exam-progress-bar {
      height: 8px;
      background: var(--exam-border);
      border-radius: 9999px;
      overflow: hidden;
      transition: width 0.4s ease;
    }
    .exam-progress-fill {
      transition: width 0.4s ease, box-shadow 0.25s ease;
      height: 100%;
      background: linear-gradient(90deg, var(--exam-primary), #3393FF);
      border-radius: 9999px;
    }
    .exam-progress-wrap:hover .exam-progress-fill {
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.55),
        0 0 20px rgba(51, 147, 255, 0.6);
    }
    .exam-progress-label {
      font-size: 0.8125rem;
      font-weight: 600;
      color: var(--exam-muted);
      margin-top: 0.5rem;
    }
    /* Instructions (start screen only) */
    .exam-instructions-wrap {
      background: linear-gradient(135deg, #f0f7fc 0%, #e8f2fa 100%);
      border: 1px solid rgba(22, 101, 160, 0.16);
      border-radius: var(--exam-radius);
      margin-bottom: 1.5rem;
      overflow: hidden;
      box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    }
    .exam-instructions-head {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.8125rem;
      font-weight: 700;
      color: #1665A0;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      margin-bottom: 0.75rem;
    }
    .exam-instructions-list {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 0.4rem 1.25rem;
      list-style: none;
      margin: 0;
      padding: 0;
    }
    .exam-instructions-list li {
      display: flex;
      align-items: flex-start;
      gap: 0.5rem;
      font-size: 0.8125rem;
      color: #475569;
      line-height: 1.5;
    }
    .exam-instructions-list li i {
      color: #22c55e;
      margin-top: 0.2rem;
      flex-shrink: 0;
      font-size: 0.85rem;
    }
    .exam-instructions-list li strong { color: #1e293b; }
    @media (max-width: 640px) {
      .exam-instructions-list { grid-template-columns: 1fr; }
    }
    .exam-question-card {
      background: var(--exam-surface);
      border-radius: var(--exam-radius);
      border: 1px solid var(--exam-border);
      box-shadow: 0 2px 12px rgba(0,0,0,0.06), 0 1px 3px rgba(0,0,0,0.04);
      padding: var(--exam-space-xl) 2.25rem;
      margin-bottom: 1.5rem;
      transition: box-shadow 0.25s ease, border-color 0.2s ease, transform 0.18s ease;
      scroll-margin-top: 1.5rem;
    }
    .exam-question-card {
      background: var(--exam-surface);
      border-color: var(--exam-border);
      box-shadow: var(--exam-shadow-lg);
    }
    html { scroll-behavior: smooth; }
    .exam-question-card:focus-within {
      box-shadow: 0 8px 24px rgba(65, 84, 241, 0.12), 0 2px 8px rgba(0,0,0,0.06);
      border-color: rgba(65, 84, 241, 0.25);
    }
    .exam-question-label {
      font-size: 0.6875rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.1em;
      color: var(--exam-muted);
      margin-bottom: 0.75rem;
    }
    .exam-question-text {
      font-size: 1.1875rem;
      line-height: 1.65;
      color: var(--exam-text);
      font-weight: 500;
      margin-bottom: 1.5rem;
    }
    .exam-question-text table,
    .exam-choice-text table,
    .quiz-rich-text table {
      width: 100%;
      border-collapse: collapse;
      margin: 0.75rem 0;
    }
    .exam-question-text th,
    .exam-question-text td,
    .exam-choice-text th,
    .exam-choice-text td,
    .quiz-rich-text th,
    .quiz-rich-text td {
      border: 1px solid var(--exam-border);
      padding: 0.4rem 0.55rem;
      vertical-align: top;
    }
    .exam-question-text thead th,
    .exam-choice-text thead th,
    .quiz-rich-text thead th {
      background: var(--exam-primary-light);
      font-weight: 700;
    }
    .exam-choices {
      display: flex;
      flex-direction: column;
      gap: 1rem;
    }
    .exam-choice {
      display: flex;
      align-items: center;
      gap: 1.125rem;
      min-height: 3.5rem;
      padding: 1.125rem 1.5rem;
      border-radius: var(--exam-radius);
      border: 2px solid var(--exam-border);
      background: var(--exam-surface);
      cursor: pointer;
      transition: border-color 0.2s, background-color 0.2s, box-shadow 0.2s;
    }
    .exam-choice:hover {
      border-color: rgba(51, 147, 255, 0.55);
      background: var(--exam-primary-light);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.55),
        0 8px 20px rgba(51, 147, 255, 0.45);
    }
    .exam-choice.selected {
      border-color: var(--exam-success);
      background: #f0fdf4;
      box-shadow:
        0 0 0 1px rgba(34, 197, 94, 0.45),
        0 6px 18px rgba(22, 163, 74, 0.35);
    }
    .exam-choice-letter {
      flex-shrink: 0;
      width: 2.25rem;
      height: 2.25rem;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 50%;
      font-weight: 700;
      font-size: 0.9375rem;
      background: #d4e8f7;
      color: var(--exam-text);
      transition: background 0.2s, color 0.2s;
    }
    .exam-choice.selected .exam-choice-letter {
      background: var(--exam-primary);
      color: white;
    }
    .exam-choice-text { font-size: 1rem; color: var(--exam-text); line-height: 1.55; flex: 1; }
    /* Keep radio focusable/clickable for reliable change events (pointer-events:none broke some browsers) */
    .exam-choice input[type="radio"] {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
      opacity: 0.01;
    }
    .exam-nav-card {
      background: var(--exam-surface);
      border-radius: var(--exam-radius);
      border: 1px solid var(--exam-border);
      padding: 1.5rem 1.75rem;
      margin-top: 1.5rem;
      margin-bottom: 1rem;
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: center;
      gap: var(--exam-space-lg);
      box-shadow: 0 2px 12px rgba(0,0,0,0.06), 0 1px 3px rgba(0,0,0,0.04);
    }
    .exam-nav-card {
      background: var(--exam-surface);
      border-color: var(--exam-border);
      box-shadow: var(--exam-shadow-lg);
    }
    .exam-nav-card .exam-nav-group {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      flex-wrap: wrap;
    }
    .exam-btn-prev, .exam-btn-next {
      padding: 0.75rem 1.5rem;
      border-radius: var(--exam-radius-sm);
      font-weight: 600;
      font-size: 0.9375rem;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      transition: all 0.2s ease;
    }
    .exam-btn-prev {
      border: 2px solid var(--exam-border);
      color: var(--exam-muted);
      background: var(--exam-surface);
    }
    .exam-btn-prev:hover { border-color: var(--exam-primary); color: var(--exam-text); background: var(--exam-primary-light); }
    .exam-btn-next {
      background: var(--exam-primary);
      color: white;
      border: 2px solid var(--exam-primary);
    }
    .exam-btn-next:hover {
      background: #2563eb;
      border-color: #2563eb;
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.7),
        0 10px 26px rgba(51, 147, 255, 0.6);
      transform: translateY(-1px);
    }
    .exam-btn-submit {
      min-height: 3rem;
      padding: 0.75rem 1.75rem;
      border-radius: var(--exam-radius-sm);
      font-weight: 700;
      font-size: 1rem;
      background: var(--exam-primary);
      color: white;
      border: none;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      transition: background 0.2s ease, transform 0.2s ease, opacity 0.2s ease, box-shadow 0.2s ease;
    }
    .exam-btn-submit:hover:not(:disabled) {
      background: #2563eb;
      transform: translateY(-2px);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.7),
        0 12px 30px rgba(51, 147, 255, 0.65);
    }
    .exam-btn-submit:active:not(:disabled) { transform: scale(0.98); }
    .exam-btn-submit:disabled {
      background: #cbd5e1;
      color: #94a3b8;
      cursor: not-allowed;
      opacity: 0.9;
    }
    .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
    /* Page container: consistent max-width and padding */
    .exam-page-container {
      /* Full-width inside main content (no extra side gaps; main already has padding) */
      width: 100%;
      max-width: 100%;
      margin-left: auto;
      margin-right: auto;
      padding-left: 0;
      padding-right: 0;
    }
    .exam-page-container-result {
      /* Full-width page container; inner content handles max-width */
      width: 100%;
      padding-top: 1.75rem;
      padding-bottom: 2.5rem;
      margin-left: auto;
      margin-right: auto;
    }
    .exam-result-inner {
      /* Let the result card span the full content width (no large side gaps) */
      max-width: 100%;
      margin-left: auto;
      margin-right: auto;
    }
    .exam-page-header {
      display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem;
      padding: 0.5rem 0 1rem; margin-bottom: 0.5rem;
    }
    .exam-page-header h1 {
      font-size: 1.125rem;
      font-weight: 700;
      color: #143D59;
      margin: 0;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .exam-page-header .exam-back-link {
      display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem; border-radius: var(--exam-radius-sm);
      font-size: 0.875rem; font-weight: 600; color: var(--exam-primary); text-decoration: none;
      border: 2px solid var(--exam-primary); background: transparent; transition: all 0.2s;
    }
    .exam-page-header .exam-back-link:hover { background: var(--exam-primary); color: white; }
    /* Result screen: action buttons row - all same visual weight */
    .result-card-actions { display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 0.75rem; margin-top: 1.5rem; }
    .result-card-actions .exam-btn-prev, .result-card-actions .exam-btn-next,
    .result-card-actions .exam-btn-view-history { padding: 0.75rem 1.5rem; border-radius: var(--exam-radius-sm); font-weight: 600; font-size: 0.9375rem; display: inline-flex; align-items: center; gap: 0.5rem; text-decoration: none; transition: all 0.2s; }
    .result-card-actions .exam-btn-view-history { border: 2px solid var(--exam-primary); color: var(--exam-primary); background: var(--exam-surface); }
    .result-card-actions .exam-btn-view-history:hover { background: var(--exam-primary); color: white; }
    /* Layout: full-width main + right sidebar (Quiz Questions List) */
    .exam-layout { display: flex; flex-wrap: wrap; gap: 2rem; align-items: flex-start; width: 100%; }
    .exam-main { flex: 1; min-width: 0; }
    .exam-sidebar { flex: 0 0 280px; position: sticky; top: 1.25rem; }
    .exam-sidebar-card {
      background: var(--exam-surface);
      border-radius: var(--exam-radius);
      border: 1px solid var(--exam-border);
      box-shadow: 0 2px 12px rgba(0,0,0,0.06), 0 1px 3px rgba(0,0,0,0.04);
      overflow: hidden;
    }
    .exam-sidebar-title { font-size: 0.875rem; font-weight: 700; color: var(--exam-text); padding: 1.125rem 1.25rem; border-bottom: 1px solid var(--exam-border); }
    /* Circular timer in sidebar: SVG progress ring */
    .exam-timer-circle-wrap {
      width: 140px; height: 140px;
      margin: 1.25rem auto;
      position: relative;
      display: flex;
      align-items: center;
      justify-content: center;
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.35),
        0 14px 32px rgba(51, 147, 255, 0.5);
      border-radius: 9999px;
      transition: box-shadow 0.25s ease, transform 0.18s ease;
    }
    .exam-timer-circle-wrap svg {
      position: absolute;
      inset: 0;
      width: 100%; height: 100%;
      transform: rotate(-90deg);
    }
    .exam-timer-circle-track {
      fill: none;
      stroke: var(--exam-border);
      stroke-width: 10;
    }
    .exam-timer-circle-progress {
      fill: none;
      stroke-width: 10;
      stroke-linecap: round;
      stroke: #059669;
      transition: stroke-dashoffset 0.8s ease-out, stroke 0.3s ease;
    }
    .exam-timer-circle-wrap.warning .exam-timer-circle-progress { stroke: #d97706; }
    .exam-timer-circle-wrap.danger .exam-timer-circle-progress { stroke: #dc2626; }
    .exam-timer-circle-inner {
      position: relative;
      z-index: 1;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      font-variant-numeric: tabular-nums;
    }
    .exam-timer-circle-value {
      font-size: 1.5rem; font-weight: 800; color: #047857;
      line-height: 1.2;
      transition: color 0.3s ease;
    }
    .exam-timer-circle-wrap.warning .exam-timer-circle-value { color: #b45309; }
    .exam-timer-circle-wrap.danger .exam-timer-circle-value { color: #b91c1c; }
    .exam-timer-circle-wrap.danger .exam-timer-circle-inner { animation: exam-pulse 1s ease-in-out infinite; }
    @keyframes exam-pulse { 50% { opacity: 0.92; } }
    .exam-timer-circle-label { font-size: 0.65rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: var(--exam-muted); margin-top: 0.25rem; }
    /* Collapsible Quiz Questions List */
    .exam-sidebar-section { border-bottom: 1px solid var(--exam-border); }
    .exam-sidebar-section:last-child { border-bottom: none; }
    .exam-sidebar-section-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      width: 100%;
      padding: 1rem 1.25rem;
      background: transparent;
      border: none;
      font-size: 0.875rem;
      font-weight: 700;
      color: var(--exam-text);
      cursor: pointer;
      transition: background 0.15s;
      text-align: left;
    }
    .exam-sidebar-section-head:hover {
      background: #f1f5ff;
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.55),
        0 8px 22px rgba(51, 147, 255, 0.5);
    }
    .exam-sidebar-section-head i.bi-chevron-up { transition: transform 0.2s ease; }
    .exam-sidebar-section.collapsed .exam-sidebar-section-head i.bi-chevron-up { transform: rotate(180deg); }
    .exam-sidebar-section.collapsed .exam-q-list { display: none; }
    /* Breadcrumb */
    .exam-breadcrumb {
      font-size: 0.8125rem;
      color: var(--exam-muted);
      margin-bottom: 1rem;
      padding: 0 0.25rem;
    }
    .exam-breadcrumb a { color: var(--exam-primary); text-decoration: none; font-weight: 500; transition: color 0.15s; }
    .exam-breadcrumb a:hover { color: #2d3fc7; }
    .exam-breadcrumb span { color: var(--exam-muted); }
    /* Quiz Questions List - interactive */
    .exam-q-list { padding: 0.5rem 0.75rem 1.25rem; max-height: 280px; overflow-y: auto; }
    .exam-q-list a {
      display: flex;
      align-items: center;
      gap: 0.625rem;
      padding: 0.65rem 0.875rem;
      border-radius: var(--exam-radius-sm);
      text-decoration: none;
      font-size: 0.875rem;
      color: var(--exam-text);
      transition: background 0.2s, transform 0.15s ease, box-shadow 0.2s;
    }
    .exam-q-list a:hover {
      background: #eff6ff;
      transform: translateX(2px);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.6),
        0 6px 18px rgba(51, 147, 255, 0.55);
    }
    .exam-q-list a.current { background: var(--exam-primary-light); color: var(--exam-primary); font-weight: 600; box-shadow: 0 1px 3px rgba(65, 84, 241, 0.12); }
    .exam-q-list a .q-num { flex-shrink: 0; width: 1.5rem; height: 1.5rem; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: var(--exam-border); color: var(--exam-muted); font-size: 0.75rem; font-weight: 700; transition: background 0.2s, color 0.2s; }
    .exam-q-list a.answered .q-num { background: #059669; color: white; }
    .exam-q-list a.current .q-num { background: var(--exam-primary); color: white; }
    .exam-q-list a .q-check { margin-left: auto; color: #059669; font-size: 0.875rem; transition: transform 0.2s; }
    .exam-q-list a.answered:hover .q-check { transform: scale(1.1); }
    /* Answer style - green when selected (saved), checkmark on right, interactive */
    .exam-choice.selected {
      border-color: var(--exam-success);
      background: #f0fdf4;
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.5),
        0 0 0 3px rgba(5, 150, 105, 0.28);
    }
    html { scroll-behavior: auto !important; }
    .exam-layout { display: grid !important; grid-template-columns: minmax(0, 1fr) 280px !important; gap: 1.5rem !important; align-items: start !important; width: 100% !important; box-sizing: border-box !important; }
    @media (max-width: 900px) { .exam-layout { grid-template-columns: minmax(0, 1fr) !important; } .exam-sidebar { order: -1 !important; } }
    .exam-main, .exam-sidebar { min-width: 0 !important; max-width: 100% !important; width: 100% !important; position: static !important; top: auto !important; box-sizing: border-box !important; }
    .exam-question-card, .exam-sidebar-card, .exam-nav-card { overflow: hidden !important; box-sizing: border-box !important; max-width: 100% !important; transition: border-color 0.15s ease !important; transform: none !important; }
    .exam-nav-card { flex-direction: column !important; gap: 0.45rem !important; padding: 1.25rem 1.5rem !important; }
    .exam-timer-circle-wrap { width: auto !important; height: auto !important; margin: 0 !important; padding: 1rem 1rem 0.45rem !important; border-radius: 0 !important; box-shadow: none !important; background: transparent !important; transition: none !important; transform: none !important; }
    .exam-timer-circle-value { font-size: 1.85rem !important; letter-spacing: -0.02em !important; transition: none !important; }
    .exam-timer-circle-wrap.danger .exam-timer-circle-inner { animation: none !important; }
    .exam-choice:hover, .exam-choice:active, .exam-q-list a:hover { transform: none !important; }
    .exam-choices { gap: 0.55rem !important; }
    .exam-choice { position: relative !important; padding: 0.65rem 0.95rem !important; min-height: 2.65rem !important; gap: 0.7rem !important; border-radius: 10px !important; max-width: 100% !important; box-sizing: border-box !important; overflow-wrap: anywhere !important; }
    .exam-choice-letter { width: 1.75rem !important; height: 1.75rem !important; font-size: 0.8125rem !important; }
    .exam-choice-text { font-size: 0.875rem !important; line-height: 1.45 !important; }
    .exam-choice input[type="radio"] { position: absolute !important; inset: 0 !important; width: 100% !important; height: 100% !important; opacity: 0 !important; margin: 0 !important; padding: 0 !important; pointer-events: none !important; clip: auto !important; }
    .exam-choice.selected .exam-choice-letter { background: #059669 !important; color: #ffffff !important; border-color: #059669 !important; }
    .exam-choice .exam-choice-check { margin-left: auto; flex-shrink: 0; width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #059669; color: white; display: inline-flex; align-items: center; justify-content: center; font-size: 1rem; line-height: 1; opacity: 0; transition: opacity 0.2s; }
    .exam-choice .exam-choice-check i { display: inline-flex; align-items: center; justify-content: center; line-height: 1; }
    .exam-choice.selected .exam-choice-check { opacity: 1; }
    .exam-choice { transition: transform 0.15s ease, box-shadow 0.2s ease; }
    .exam-choice:hover {
      transform: translateY(-2px);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.6),
        0 10px 22px rgba(51, 147, 255, 0.5);
    }
    .exam-choice.selected:hover {
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.55),
        0 0 0 3px rgba(5, 150, 105, 0.3),
        0 10px 22px rgba(51, 147, 255, 0.5);
    }
    .exam-choice:active { transform: translateY(0); }
    .exam-choice:focus-visible {
      outline: none;
      box-shadow:
        0 0 0 2px rgba(51, 147, 255, 0.7),
        0 0 0 4px rgba(148, 163, 184, 0.6);
    }
    .exam-q-list a:focus-visible {
      outline: none;
      box-shadow:
        0 0 0 2px rgba(51, 147, 255, 0.85);
    }
    .exam-btn-submit:focus-visible {
      outline: none;
      box-shadow:
        0 0 0 2px rgba(51, 147, 255, 0.8),
        0 0 0 4px rgba(5, 150, 105, 0.45);
    }
    .exam-question-card:target { border-color: rgba(65, 84, 241, 0.35); box-shadow: 0 6px 20px rgba(65, 84, 241, 0.1); }
    .exam-nav-card { transition: box-shadow 0.2s ease, border-color 0.2s ease; }
    .exam-nav-card:focus-within { box-shadow: 0 4px 16px rgba(0,0,0,0.08); border-color: rgba(5, 150, 105, 0.25); }
    /* Saved feedback toast */
    .exam-saved-toast {
      position: fixed; bottom: 1.75rem; left: 50%; transform: translateX(-50%) translateY(100px);
      padding: 0.625rem 1.25rem; background: #059669; color: white; border-radius: 9999px;
      font-size: 0.875rem; font-weight: 600; box-shadow: 0 4px 20px rgba(5, 150, 105, 0.4);
      opacity: 0; transition: transform 0.3s ease, opacity 0.3s ease; z-index: 999;
    }
    .exam-saved-toast.show { transform: translateX(-50%) translateY(0); opacity: 1; }
    /* Resume banner + time warning toast */
    .exam-resume-banner {
      display: flex; align-items: center; justify-content: space-between; gap: 0.75rem;
      padding: 0.75rem 1rem; margin-bottom: 1rem; border-radius: var(--exam-radius);
      background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%); border: 1px solid #93c5fd;
      font-size: 0.875rem; color: #1e40af; transition: opacity 0.3s ease, transform 0.3s ease, max-height 0.3s ease;
    }
    .exam-resume-banner.dismissed { opacity: 0; max-height: 0; margin: 0; padding: 0; overflow: hidden; pointer-events: none; }
    .exam-resume-banner-inner { display: flex; align-items: center; gap: 0.5rem; flex: 1; min-width: 0; }
    .exam-resume-banner-inner i { flex-shrink: 0; font-size: 1.125rem; }
    .exam-resume-banner-dismiss { background: none; border: none; font-size: 1.25rem; line-height: 1; color: #64748b; cursor: pointer; padding: 0.25rem; border-radius: 4px; transition: color 0.2s, background 0.2s; }
    .exam-resume-banner-dismiss:hover { color: #1e293b; background: rgba(0,0,0,0.06); }
    .exam-time-warning-toast {
      position: fixed; bottom: 1.75rem; left: 50%; transform: translateX(-50%) translateY(100px);
      padding: 0.75rem 1.5rem; border-radius: var(--exam-radius); font-size: 0.9375rem; font-weight: 600;
      box-shadow: 0 8px 24px rgba(0,0,0,0.15); opacity: 0; transition: transform 0.3s ease, opacity 0.3s ease; z-index: 1000;
    }
    .exam-time-warning-toast.show { transform: translateX(-50%) translateY(0); opacity: 1; }
    .exam-time-warning-toast.warning { background: #fef3c7; color: #92400e; border: 1px solid #f59e0b; }
    .exam-time-warning-toast.danger { background: #fef2f2; color: #b91c1c; border: 1px solid #dc2626; }
    /* Global quiz submit loading overlay - similar to welcome modal feel */
    .quiz-submit-overlay {
      position: fixed;
      inset: 0;
      z-index: 1400;
      display: flex;
      align-items: center;
      justify-content: center;
      background: radial-gradient(circle at top, rgba(51,147,255,0.18), transparent 55%),
                  rgba(15,23,42,0.78);
      backdrop-filter: blur(6px);
      opacity: 0;
      pointer-events: none;
      transition: opacity 0.25s ease;
    }
    .quiz-submit-overlay.show {
      opacity: 1;
      pointer-events: auto;
    }
    .quiz-submit-card {
      background: linear-gradient(135deg, #0f172a 0%, #020617 55%, #020617 100%);
      border-radius: 1rem;
      padding: 1.75rem 2rem;
      max-width: 380px;
      width: 100%;
      text-align: center;
      box-shadow: 0 25px 60px rgba(0,0,0,0.65);
      border: 1px solid rgba(148,163,184,0.35);
      color: #e5e7eb;
    }
    .quiz-submit-spinner {
      width: 3rem;
      height: 3rem;
      border-radius: 9999px;
      border-width: 3px;
      border-style: solid;
      border-color: #3393ff transparent #60a5fa transparent;
      margin: 0 auto 1.25rem;
      animation: quiz-spin 0.9s linear infinite;
      box-shadow:
        0 0 0 1px rgba(51,147,255,0.55),
        0 0 30px rgba(51,147,255,0.85);
    }
    @keyframes quiz-spin {
      to { transform: rotate(360deg); }
    }
    .quiz-submit-title {
      font-size: 1.1rem;
      font-weight: 700;
      margin-bottom: 0.25rem;
      color: #f9fafb;
    }
    .quiz-submit-text {
      font-size: 0.9rem;
      color: #cbd5f5;
    }
    /* App modal - dark gradient format (same style for all confirmations/alerts) */
    .quiz-confirm-overlay {
      position: fixed; inset: 0; z-index: 1200; display: flex; align-items: center; justify-content: center; padding: 1rem;
      background: rgba(0, 0, 0, 0.6); backdrop-filter: blur(6px);
      opacity: 0; visibility: hidden; transition: opacity 0.2s ease, visibility 0.2s ease;
    }
    .quiz-confirm-overlay.show { opacity: 1; visibility: visible; }
    .quiz-confirm-card {
      background: linear-gradient(135deg, #1e293b 0%, #0f172a 50%, #0c0a14 100%);
      border-radius: 1rem; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5);
      max-width: 400px; width: 100%; overflow: hidden; padding: 1.75rem 1.5rem; text-align: center;
      transform: scale(0.95); transition: transform 0.2s ease;
      border: 1px solid rgba(255,255,255,0.08);
    }
    .quiz-confirm-overlay.show .quiz-confirm-card { transform: scale(1); }
    .quiz-confirm-card .quiz-confirm-icon-wrap {
      width: 4rem; height: 4rem; margin: 0 auto 1.25rem; border-radius: 50%;
      display: flex; align-items: center; justify-content: center;
      box-shadow: 0 0 0 4px rgba(255,255,255,0.1), inset 0 0 20px rgba(255,255,255,0.05);
    }
    .quiz-confirm-card .quiz-confirm-icon-wrap.info { background: rgba(59, 130, 246, 0.25); color: #93c5fd; }
    .quiz-confirm-card .quiz-confirm-icon-wrap.warning { background: rgba(245, 158, 11, 0.25); color: #fcd34d; }
    .quiz-confirm-card .quiz-confirm-icon-wrap.error { background: rgba(239, 68, 68, 0.3); color: #fca5a5; box-shadow: 0 0 0 4px rgba(255,255,255,0.1), inset 0 0 24px rgba(239, 68, 68, 0.2); }
    .quiz-confirm-card .quiz-confirm-icon-wrap i { font-size: 1.75rem; }
    .quiz-confirm-card .quiz-confirm-header {
      font-size: 1.25rem; font-weight: 700; color: #f1f5f9; margin-bottom: 0.5rem; line-height: 1.3;
    }
    .quiz-confirm-card .quiz-confirm-body {
      color: rgba(241, 245, 249, 0.85); font-size: 0.9375rem; line-height: 1.6; margin-bottom: 1.5rem;
    }
    .quiz-confirm-card .quiz-confirm-actions {
      display: flex; justify-content: center; gap: 0.75rem; flex-wrap: wrap;
    }
    .quiz-confirm-btn {
      padding: 0.625rem 1.5rem; border-radius: 0.5rem; font-size: 0.875rem; font-weight: 600; cursor: pointer;
      transition: background 0.2s, color 0.2s, border-color 0.2s, transform 0.15s, opacity 0.2s;
    }
    .quiz-confirm-btn:active { transform: scale(0.98); }
    .quiz-confirm-btn-cancel {
      background: transparent; color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.4);
    }
    .quiz-confirm-btn-cancel:hover { background: rgba(255,255,255,0.06); color: #e2e8f0; border-color: rgba(255,255,255,0.2); }
    .quiz-confirm-btn-primary {
      background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.6);
    }
    .quiz-confirm-btn-primary:hover { background: rgba(255,255,255,0.1); border-color: #fff; }
    /* Result card: modern, compact, and cleaner visual hierarchy */
    .result-card {
      border-width: 1px;
      border-radius: 14px;
      padding: 1.1rem 1.25rem 1.2rem;
      width: 100%;
      position: relative;
      overflow: hidden;
      background: var(--exam-surface);
      border-color: var(--exam-border);
      box-shadow: var(--exam-shadow-lg);
      border-left: 4px solid var(--exam-primary);
    }
    .result-card::before {
      content: "";
      position: absolute;
      inset: -30%;
      background:
        radial-gradient(circle at 0 0, rgba(255,255,255,0.55), transparent 55%),
        radial-gradient(circle at 100% 0, rgba(148, 197, 255,0.3), transparent 60%);
      opacity: 0.5;
      z-index: -1;
    }
    .result-card-inner {
      position: relative;
      z-index: 1;
      border-radius: inherit;
      padding: 0.25rem 0 0;
    }
    .result-headline {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: center;
      gap: 0.75rem;
      margin-bottom: 0.75rem;
    }
    .result-title {
      margin: 0;
      font-size: 1.5rem;
      line-height: 1.2;
      font-weight: 800;
      color: var(--exam-text);
      letter-spacing: -0.01em;
    }
    .result-metrics {
      margin: 0 auto 0.85rem;
      max-width: 720px;
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.6rem;
    }
    .result-metric {
      border: 1px solid var(--exam-border);
      background: var(--exam-primary-light);
      border-radius: 10px;
      padding: 0.55rem 0.6rem;
      text-align: center;
      box-shadow: var(--exam-shadow);
    }
    .result-metric .k {
      display: block;
      font-size: 0.68rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: var(--exam-muted);
      margin-bottom: 0.2rem;
    }
    .result-metric .v {
      display: block;
      font-size: 1rem;
      font-weight: 800;
      color: var(--exam-text);
      line-height: 1.1;
    }
    .review-empty-note {
      border: 1px dashed var(--exam-border);
      border-radius: 12px;
      background: var(--exam-primary-light);
      text-align: center;
      padding: 1.5rem 1rem;
      color: var(--exam-muted);
    }
    .review-empty-note i {
      font-size: 1.85rem;
      color: #94a3b8;
      margin-bottom: 0.45rem;
      display: block;
    }
    .result-card.result-pass { border-left-color: #059669; }
    .result-card.result-pass .result-score { color: #047857; }
    html[data-student-theme="dark"] .result-card.result-pass .result-score { color: #4ade80; }
    html[data-student-theme="dark"] .result-card.result-fail .result-score { color: #fca5a5; }
    html[data-student-theme="dark"] .result-card.result-fair .result-score { color: #fbbf24; }
    .result-card.result-pass .result-badge { background: #059669; color: white; }
    .result-card.result-pass h2 i { color: #059669; }
    .result-card.result-fair { border-left-color: #d97706; }
    .result-card.result-fair .result-score { color: #b45309; }
    .result-card.result-fair .result-badge { background: #d97706; color: white; }
    .result-card.result-fair h2 i { color: #d97706; }
    .result-card.result-fail { border-left-color: #dc2626; }
    .result-card.result-fail .result-score { color: #b91c1c; }
    .result-card.result-fail .result-badge { background: #dc2626; color: white; }
    .result-card.result-fail h2 i { color: #dc2626; }
    .result-badge {
      display: inline-block;
      padding: 0.25rem 0.8rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      margin-bottom: 0.5rem;
      background: rgba(255,255,255,0.9);
    }
    .result-card h2 { margin-bottom: 0.35rem; }
    .result-card .result-score { margin-bottom: 0.35rem; }
    /* Result actions: vertically stacked on mobile, evenly spaced on desktop */
    .result-card-actions {
      display: flex;
      flex-direction: column;
      align-items: stretch;
      gap: 0.75rem;
      margin-top: 1.75rem;
      max-width: 380px;
      margin-left: auto;
      margin-right: auto;
    }
    .result-card-actions .exam-btn-prev,
    .result-card-actions .exam-btn-next,
    .result-card-actions .exam-btn-view-history {
      padding: 0.7rem 1.5rem;
      border-radius: var(--exam-radius-sm);
      font-weight: 600;
      font-size: 0.9375rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      text-decoration: none;
      transition: all 0.2s ease;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
    }
    .result-card-actions .exam-btn-prev:hover,
    .result-card-actions .exam-btn-next:hover,
    .result-card-actions .exam-btn-view-history:hover {
      transform: translateY(-1px);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.75),
        0 10px 26px rgba(51, 147, 255, 0.65);
    }
    .result-card-actions .exam-btn-view-history {
      border: 2px solid var(--exam-primary);
      color: var(--exam-primary);
      background: var(--exam-surface);
    }
    .result-card-actions .exam-btn-view-history:hover {
      background: var(--exam-primary);
      color: #ffffff;
    }
    @media (min-width: 640px) {
      .result-card-actions {
        flex-direction: row;
        align-items: center;
        justify-content: center;
      }
    }
    /* Result stats row under main score */
    .result-stats-row {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.75rem;
      margin-top: 0.35rem;
      margin-bottom: 0.35rem;
    }
    .result-stat-card {
      border-radius: 9999px;
      padding: 0.5rem 0.75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.4rem;
      font-size: 0.8rem;
      font-weight: 600;
      background: rgba(255,255,255,0.78);
      color: #0f172a;
      box-shadow: 0 1px 4px rgba(15,23,42,0.08);
    }
    .result-stat-card i {
      font-size: 0.9rem;
    }
    .result-stat-correct i { color: #16a34a; }
    .result-stat-wrong i { color: #dc2626; }
    .result-stat-total i { color: #0ea5e9; }
    @media (max-width: 640px) {
      .result-stats-row {
        grid-template-columns: 1fr;
      }
      .result-metrics {
        grid-template-columns: 1fr;
      }
    }
    /* Section 2: compact actions under result card */
    .result-actions-bar {
      display: flex;
      flex-wrap: wrap;
      justify-content: center;
      gap: 0.5rem;
      margin-bottom: 1.5rem;
    }
    .result-actions-bar a,
    .result-actions-bar button {
      font-size: 0.875rem;
      padding: 0.55rem 1.1rem;
      border-radius: 9999px;
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      border-width: 1px;
      border-style: solid;
      transition: background-color 0.18s ease, color 0.18s ease, box-shadow 0.22s ease, transform 0.16s ease;
    }
    .result-actions-primary {
      background: #4154f1;
      border-color: #4154f1;
      color: #ffffff;
    }
    .result-actions-primary:hover {
      background: #2563eb;
      box-shadow:
        0 0 0 1px rgba(51,147,255,0.75),
        0 10px 26px rgba(51,147,255,0.65);
      transform: translateY(-1px);
    }
    .result-actions-ghost {
      background: var(--exam-surface);
      border-color: var(--exam-border);
      color: var(--exam-muted);
    }
    .result-actions-ghost:hover {
      background: var(--exam-primary-light);
      box-shadow:
        0 0 0 1px rgba(51,147,255,0.45),
        0 8px 20px rgba(51,147,255,0.4);
      transform: translateY(-1px);
    }
    /* Review: correct = green, wrong = red - consistent padding */
    .review-item-correct { background: rgba(34, 197, 94, 0.12) !important; border-color: var(--exam-success) !important; padding: 1.25rem !important; color: var(--exam-text) !important; }
    .review-item-wrong { background: rgba(239, 68, 68, 0.14) !important; border-color: var(--exam-danger) !important; padding: 1.25rem !important; color: var(--exam-text) !important; }
    .review-item-correct .text-\[\#1e293b\],
    .review-item-wrong .text-\[\#1e293b\],
    .review-item-correct .text-\[\#475569\],
    .review-item-wrong .text-\[\#475569\],
    .review-item-correct .quiz-rich-text,
    .review-item-wrong .quiz-rich-text,
    .review-item-correct .quiz-rich-text *,
    .review-item-wrong .quiz-rich-text * {
      color: var(--exam-text) !important;
    }
    .review-item-correct .text-\[\#64748b\],
    .review-item-wrong .text-\[\#64748b\] {
      color: var(--exam-muted) !important;
    }
    /* Correct answer choice = highlighted (main focus in review) */
    .review-correct-choice { background: rgba(34, 197, 94, 0.16) !important; border: 2px solid var(--exam-success) !important; box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.25); color: var(--exam-text) !important; }
    .review-correct-choice .review-choice-letter { background: var(--exam-success) !important; color: white !important; }
    .review-correct-choice .review-correct-label { color: var(--exam-success); font-weight: 700; }
    html[data-student-theme="dark"] .review-item-wrong .bg-\[\#fef2f2\],
    html[data-student-theme="dark"] .bg-\[\#fef2f2\].border-\[\#dc2626\] {
      background: rgba(239, 68, 68, 0.18) !important;
      border-color: var(--exam-danger) !important;
      color: var(--exam-text) !important;
    }
    html[data-student-theme="dark"] .review-item-correct .bg-white,
    html[data-student-theme="dark"] .review-item-wrong .bg-white,
    html[data-student-theme="dark"] .review-item-correct .bg-\[\#e2e8f0\],
    html[data-student-theme="dark"] .review-item-wrong [class*="bg-white"] {
      background: var(--exam-primary-light) !important;
      border-color: var(--exam-border) !important;
      color: var(--exam-text) !important;
    }
    html[data-student-theme="dark"] .exam-question-card .text-\[\#1e293b\],
    html[data-student-theme="dark"] .exam-question-card .text-\[\#0f172a\],
    html[data-student-theme="dark"] .result-card .text-\[\#1e293b\] {
      color: var(--exam-text) !important;
    }
    html[data-student-theme="dark"] .exam-question-card .text-\[\#64748b\],
    html[data-student-theme="dark"] .exam-question-card .text-\[\#475569\] {
      color: var(--exam-muted) !important;
    }
    /* Embedded Quiz History - collapsible + accordion, detailed layout */
    .quiz-history-wrap { border: 1px solid var(--exam-border); border-radius: var(--exam-radius); background: var(--exam-surface); box-shadow: var(--exam-shadow); margin-top: 1.5rem; overflow: hidden; }
    .quiz-history-toggle { width: 100%; display: flex; align-items: center; justify-content: space-between; padding: 1.125rem 1.5rem; background: var(--exam-primary-light); border: none; font-size: 0.9375rem; font-weight: 700; color: var(--exam-text); cursor: pointer; transition: background 0.2s; text-align: left; }
    .quiz-history-toggle:hover { background: var(--exam-primary-light); color: var(--exam-primary); }
    .quiz-history-toggle i.bi-chevron-down { transition: transform 0.25s ease; flex-shrink: 0; }
    .quiz-history-wrap.open .quiz-history-toggle i.bi-chevron-down { transform: rotate(180deg); }
    .quiz-history-body { display: none; padding: 1.25rem 1.5rem; }
    .quiz-history-wrap.open .quiz-history-body { display: block; }
    .quiz-history-accordion { border: 1px solid var(--exam-border); border-radius: var(--exam-radius-sm); overflow: hidden; background: var(--exam-surface); }
    .quiz-history-attempt { border-bottom: 1px solid var(--exam-border); }
    .quiz-history-attempt:last-child { border-bottom: none; }
    .quiz-history-attempt-head { width: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 0; padding: 1.125rem 1.5rem; background: var(--exam-surface); border: none; font-size: 0.875rem; text-align: left; cursor: pointer; transition: background 0.15s; }
    .quiz-history-attempt-head:hover { background: var(--exam-primary-light); }
    .quiz-history-attempt-head .attempt-head-left { flex: 1; min-width: 0; }
    .quiz-history-attempt-head .attempt-head-title { font-weight: 700; color: var(--exam-text); margin-bottom: 0.35rem; }
    .quiz-history-attempt-head .attempt-meta-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.75rem 1rem; font-size: 0.8125rem; }
    @media (max-width: 640px) {
      .quiz-history-attempt-head .attempt-meta-grid { grid-template-columns: repeat(2, 1fr); }
    }
    .quiz-history-attempt-head .attempt-meta-item { display: flex; flex-direction: column; gap: 0.15rem; min-width: 0; }
    .quiz-history-attempt-head .attempt-meta-label { color: var(--exam-muted); font-size: 0.6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; }
    .quiz-history-attempt-head .attempt-meta-value { color: var(--exam-text); font-weight: 600; word-break: break-word; }
    .quiz-history-attempt-head i.bi-chevron-down { flex-shrink: 0; margin-left: 0.75rem; font-size: 0.875rem; transition: transform 0.2s ease; color: var(--exam-muted); }
    .quiz-history-attempt.open .quiz-history-attempt-head i.bi-chevron-down { transform: rotate(180deg); }
    .quiz-history-attempt-body { display: none; padding: 1.5rem; background: var(--exam-primary-light); border-top: 1px solid var(--exam-border); }
    .quiz-history-attempt.open .quiz-history-attempt-body { display: block; }
    .quiz-history-score-pass { color: var(--exam-success) !important; }
    .quiz-history-score-fair { color: var(--exam-warning) !important; }
    .quiz-history-score-fail { color: var(--exam-danger) !important; }
    /* Start screen - full-width card with history inside */
    .quiz-history-wrap.quiz-history-inside { margin-top: 0; margin-left: 0; margin-right: 0; border: none; border-radius: 0; box-shadow: none; border-top: 1px solid var(--exam-border); }
    .quiz-start-card {
      background: var(--exam-surface);
      border-radius: var(--exam-radius);
      border: 1px solid var(--exam-border);
      box-shadow: var(--exam-shadow-lg);
      border-left: 4px solid var(--exam-primary);
    }
    .quiz-start-hero { padding-bottom: 1.75rem; border-bottom: 1px solid var(--exam-border); margin-bottom: 1.75rem; }
    .quiz-start-hero .exam-question-label { margin-bottom: 0.5rem; }
    .quiz-start-hero h1 { font-size: 1.75rem; line-height: 1.3; color: var(--exam-text); }
    .quiz-start-meta { display: flex; flex-wrap: wrap; gap: 1.25rem 2rem; margin-top: 1rem; }
    .quiz-start-meta-item { display: flex; align-items: center; gap: 0.5rem; font-size: 0.9375rem; color: var(--exam-muted); }
    .quiz-start-meta-item i { color: var(--exam-primary); font-size: 1.1rem; }
    .quiz-start-last { padding: 1rem 1.25rem; background: rgba(245, 158, 11, 0.14); border: 1px solid rgba(245, 158, 11, 0.35); border-radius: var(--exam-radius-sm); margin-bottom: 1.5rem; font-size: 0.875rem; color: var(--exam-warning); }
    .quiz-start-last strong { color: var(--exam-text); }
    .quiz-start-card .exam-instructions-wrap { margin-bottom: 1.5rem; }
    .quiz-start-card .exam-btn-submit { width: 100%; min-height: 3.25rem; font-size: 1.0625rem; }
    @media (max-width: 900px) {
      .exam-sidebar { flex: 0 0 100%; position: static; order: -1; }
      .exam-layout { flex-direction: column; }
    }
    @media (max-width: 640px) {
      .exam-header { flex-wrap: wrap; justify-content: center; text-align: center; }
      .exam-header-left { align-items: center; }
      .exam-question-card { padding: 1.25rem 1.25rem; margin-bottom: 1.25rem; }
      .exam-choices { gap: 0.75rem; }
      .exam-choice { padding: 1rem 1.25rem; min-height: 3.25rem; }
      .exam-nav-card { flex-direction: column; align-items: stretch; padding: 1.25rem 1.25rem; }
      .exam-nav-card .exam-nav-group { justify-content: center; }
      .exam-nav-card form { display: flex; justify-content: center; width: 100%; }
    }
  </style>
  <style>
    /* Exam content protection: discourage copying (non-visual) */
    .exam-protected {
      -webkit-user-select: none;
      -moz-user-select: none;
      -ms-user-select: none;
      user-select: none;
    }
    .exam-protected ::selection {
      background: transparent;
    }
    .exam-protected * {
      -webkit-user-drag: none;
    }
    /* Clean white editorial styling matching student_subject & student_lesson_viewer */
    body.exam-protected .student-main-content {
      background: #ffffff !important;
      padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem !important;
    }
    .exam-question-card:not(.result-card),
    .exam-sidebar-card,
    .quiz-start-card {
      background: #ffffff !important;
      border: 1px solid #e2e8f0 !important;
      border-radius: 16px !important;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
    }
    .exam-timer-limit,
    .exam-sidebar-card .exam-timer-wrap {
      padding-bottom: 0.85rem !important;
    }
    .exam-btn-submit {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
      border-color: transparent !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25) !important;
    }
    .exam-btn-submit:hover {
      background: linear-gradient(135deg, #d97706 0%, #b45309 100%) !important;
      color: #ffffff !important;
    }
    .quiz-submit-overlay,
    .quiz-confirm-overlay {
      z-index: 100050 !important;
    }
    .quiz-history-wrap {
      background: #ffffff !important;
      border: 1px solid #e2e8f0 !important;
      border-radius: 16px !important;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
      overflow: hidden !important;
    }
    .quiz-history-toggle {
      background: #ffffff !important;
      color: #0f172a !important;
      border: 0 !important;
    }
    .quiz-history-toggle:hover {
      background: #f8fafc !important;
      color: #1F58C3 !important;
    }
    .exam-page-container-result {
      padding-top: 0 !important;
      margin-top: 0 !important;
    }
    html[data-student-theme="dark"] body.exam-protected .student-main-content {
      background: transparent !important;
    }
    html[data-student-theme="dark"] .exam-question-card:not(.result-card),
    html[data-student-theme="dark"] .exam-sidebar-card,
    html[data-student-theme="dark"] .quiz-start-card,
    html[data-student-theme="dark"] .quiz-history-wrap,
    html[data-student-theme="dark"] .quiz-history-toggle {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .exam-sidebar-title,
    html[data-student-theme="dark"] .exam-sidebar-section-head,
    html[data-student-theme="dark"] .exam-question-text,
    html[data-student-theme="dark"] .exam-choice,
    html[data-student-theme="dark"] .exam-choice-label {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .exam-sidebar-section-head:hover,
    html[data-student-theme="dark"] .quiz-history-toggle:hover {
      background: #182236 !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .exam-timer-circle-wrap {
      background: transparent !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .exam-timer-limit,
    html[data-student-theme="dark"] .exam-timer-circle-label {
      color: #93a4be !important;
    }
  </style>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
      document.querySelectorAll('.quiz-submit-overlay, .quiz-confirm-overlay').forEach(function(el) {
        if (el.parentElement !== document.body) {
          document.body.appendChild(el);
        }
      });
    });
  </script>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    @media (max-width: 640px) {
      .student-dashboard-page { padding-left: 0.75rem; padding-right: 0.75rem; }
      .student-dashboard-page header h1 { font-size: 1.45rem !important; line-height: 1.18 !important; word-break: break-word; }
      .quiz-question-card { padding: 1rem !important; border-radius: 14px !important; }
      .quiz-option-row { min-height: 44px; padding: 0.65rem 0.85rem !important; }
      .quiz-submit-bar { flex-direction: column; align-items: stretch !important; gap: 0.65rem; }
      .quiz-submit-bar button, .quiz-submit-bar a { width: 100%; justify-content: center; }
      #quizHistoryWrap .qh-row { flex-wrap: wrap; gap: 0.5rem !important; padding: 0.8rem 0.9rem !important; }
      .exam-security-overlay, .quiz-confirm-overlay { padding: 1rem !important; }
      .exam-security-card, .quiz-confirm-card { max-width: calc(100vw - 2rem) !important; padding: 1.35rem 1.15rem !important; }
    }
  </style>
</head>
<body class="font-sans antialiased exam-protected student-shell-page">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="w-full" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <?php if (isset($_SESSION['error'])): ?>
      <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-2 text-red-800">
        <i class="bi bi-exclamation-triangle-fill"></i><span><?php echo h($_SESSION['error']); unset($_SESSION['error']); ?></span>
      </div>
    <?php endif; ?>

    <!-- Flat header matching student_subject.php & student_lesson_viewer.php -->
    <section class="mb-5 dash-anim delay-1">
      <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <?php if (!empty($quiz['subject_name'])): ?>
          <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;"><?php echo h($quiz['subject_name']); ?></span>
        <?php endif; ?>
        <a href="<?php echo htmlspecialchars($headerBackUrl); ?>" class="exam-leave-link inline-flex items-center justify-center rounded-full border border-slate-200 bg-white text-[#143D59] hover:border-[#1F58C3] hover:text-[#1F58C3] transition shrink-0 no-underline" style="grid-column: 1; grid-row: 2; width: 2.5rem; height: 2.5rem;" aria-label="Leave quiz" title="Leave quiz">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <div style="grid-column: 2; grid-row: 2; min-width: 0;">
          <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent; line-height: 1.12;"><?php echo h($quiz['title'] ?? 'Quiz'); ?></h1>
        </div>
        <p class="text-sm text-slate-500 mt-1 mb-0 flex flex-wrap items-center" style="grid-column: 2; grid-row: 3; gap: 0.65rem;">
          <?php if ($showResult && $result):
            $hdrScore = (float)$result['score'];
            $hdrPassed = $hdrScore >= 50;
          ?>
            <span class="inline-flex items-center gap-1.5 font-bold" style="color: <?php echo $hdrPassed ? '#059669' : '#dc2626'; ?>;"><i class="bi <?php echo $hdrPassed ? 'bi-check-circle-fill' : 'bi-x-circle-fill'; ?>" aria-hidden="true"></i> <?php echo number_format($hdrScore, 0); ?>%</span>
            <span class="text-slate-300">·</span>
            <span class="inline-flex items-center gap-1.5"><i class="bi bi-list-check text-[#1F58C3]" aria-hidden="true"></i> <?php echo (int)$result['correct']; ?> / <?php echo (int)$result['total']; ?> correct</span>
            <span class="text-slate-300">·</span>
            <span class="inline-flex items-center gap-1.5"><i class="bi bi-clock-history text-[#1F58C3]" aria-hidden="true"></i> Attempt #<?php echo (int)($result['attempt_id'] ?? 0); ?></span>
          <?php else: ?>
            <span class="inline-flex items-center gap-1.5"><i class="bi bi-list-ol text-[#1F58C3]" aria-hidden="true"></i> <?php echo $totalQuestions; ?> <?php echo $totalQuestions === 1 ? 'question' : 'questions'; ?></span>
            <span class="text-slate-300">·</span>
            <span class="inline-flex items-center gap-1.5"><i class="bi bi-clock text-[#1F58C3]" aria-hidden="true"></i> <?php echo h($timeLimitLabel); ?></span>
          <?php endif; ?>
        </p>
      </header>
    </section>

    <?php if ($showResult && $result):
      $score = (float)$result['score'];
      $resultClass = $score >= 50 ? 'result-pass' : 'result-fail';
      $resultLabel = $score >= 50 ? 'Passed' : 'Failed';
      $backUrl = $subjectId > 0 ? 'student_subject?subject_id='.(int)$subjectId.'#quizzers' : 'student_subjects';
      // Personal best + time insight (compare with previous attempts)
      $currentAttemptId = (int)($result['attempt_id'] ?? 0);
      $bestBefore = null;
      $currentTimeSpent = null;
      $prevTimeSum = 0;
      $prevTimeCount = 0;
      foreach ($quizHistoryAttempts as $h) {
        $s = isset($h['score']) ? (float)$h['score'] : null;
        $t = isset($h['time_spent_seconds']) ? (int)$h['time_spent_seconds'] : 0;
        if ($currentAttemptId && (int)$h['attempt_id'] === $currentAttemptId) {
          $currentTimeSpent = $t;
          continue;
        }
        if ($s !== null) {
          if ($bestBefore === null || $s > $bestBefore) $bestBefore = $s;
        }
        if ($t > 0) {
          $prevTimeSum += $t;
          $prevTimeCount++;
        }
      }
      $isPersonalBest = ($bestBefore !== null && $score > $bestBefore);
      $prevAvgTime = $prevTimeCount > 0 ? (int)round($prevTimeSum / $prevTimeCount) : null;
      function formatSecondsShort(int $sec): string {
        if ($sec <= 0) return '0s';
        $m = intdiv($sec, 60);
        $s = $sec % 60;
        if ($m && $s) return $m . 'm ' . $s . 's';
        if ($m) return $m . 'm';
        return $s . 's';
      }
    ?>
      <div class="exam-page-container exam-page-container-result dash-anim delay-2">
        <div class="exam-result-inner">
      <?php if (!empty($quizHistoryAttempts)): ?>
      <div class="quiz-history-wrap w-full mb-5" id="quizHistoryWrap">
        <button type="button" class="quiz-history-toggle" id="quizHistoryToggle" aria-expanded="false">
          <span><i class="bi bi-clock-history mr-2 text-[#1F58C3]"></i>Quiz History</span>
          <i class="bi bi-chevron-down"></i>
        </button>
        <div class="quiz-history-body" style="padding: 0 !important; border-top: 1px solid #e2e8f0;">
          <div style="display: flex; flex-direction: column;">
            <?php foreach ($quizHistoryAttempts as $idx => $h):
              $hScore = (float)$h['score'];
              $hScoreClass = $hScore >= 50 ? 'quiz-history-score-pass' : 'quiz-history-score-fail';
              $hSpent = (int)($h['time_spent_seconds'] ?? 0);
              $hMins = floor($hSpent / 60);
              $hSecs = $hSpent % 60;
              $hTimeStr = $hMins > 0 ? $hMins . 'm ' . $hSecs . 's' : ($hSecs . 's');
              $hDateStr = !empty($h['submitted_at']) ? date('M j, Y g:i A', strtotime($h['submitted_at'])) : '-';
            ?>
            <div style="padding: 1rem 1.25rem; <?php echo $idx > 0 ? 'border-top: 1px solid #e2e8f0;' : ''; ?>">
              <div class="attempt-head-title" style="margin-bottom: 0.45rem;">Attempt <?php echo (int)$h['attempt_number']; ?></div>
              <div class="attempt-meta-grid">
                <div class="attempt-meta-item">
                  <span class="attempt-meta-label">Date &amp; time</span>
                  <span class="attempt-meta-value"><?php echo h($hDateStr); ?></span>
                </div>
                <div class="attempt-meta-item">
                  <span class="attempt-meta-label">Score</span>
                  <span class="attempt-meta-value <?php echo $hScoreClass; ?>"><?php echo number_format($hScore, 0); ?>%</span>
                </div>
                <div class="attempt-meta-item">
                  <span class="attempt-meta-label">Correct answers</span>
                  <span class="attempt-meta-value"><?php echo (int)$h['correct_count']; ?> / <?php echo (int)$h['total_count']; ?></span>
                </div>
                <div class="attempt-meta-item">
                  <span class="attempt-meta-label">Time spent</span>
                  <span class="attempt-meta-value"><?php echo h($hTimeStr); ?></span>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <div class="exam-question-card w-full mb-5" id="reviewAnswers">
        <h3 class="text-lg font-bold text-[#1e293b] mb-4"><i class="bi bi-journal-text text-[#4154f1] mr-2"></i>Review answers</h3>
        <?php if (!empty($reviewQuestions)): ?>
          <p class="text-[#64748b] text-sm mb-4">Review each question, your answer, and the correct answer below.</p>
          <div class="space-y-5">
            <?php foreach ($reviewQuestions as $i => $q):
              $choices = get_question_choices($q);
              $sel = $q['selected_answer'] ?? '';
              $correctAns = $q['correct_answer'] ?? '';
              $isCorrect = !empty($q['is_correct']);
            ?>
              <div class="border rounded-xl p-5 <?php echo $isCorrect ? 'review-item-correct' : 'review-item-wrong'; ?>"
                   data-question-id="<?php echo (int) ($q['question_id'] ?? 0); ?>"
                   data-attempt-id="<?php echo (int) ($result['attempt_id'] ?? 0); ?>">
                <div class="text-xs font-bold uppercase tracking-wide text-[#64748b] mb-1">Question <?php echo $i + 1; ?> of <?php echo count($reviewQuestions); ?></div>
                <div class="text-base font-semibold text-[#1e293b] mb-4 leading-relaxed"><?php echo renderQuizRichText($q['question_text']); ?></div>
                <div class="space-y-2 mb-4">
                  <?php foreach ($choices as $letter => $choiceText): ?>
                    <?php
                      $isYourAnswer = ($sel === $letter);
                      $isCorrectChoice = ($correctAns === $letter);
                    ?>
                    <div class="p-3 rounded-lg border <?php
                      if ($isCorrectChoice) echo 'review-correct-choice';
                      elseif ($isYourAnswer && !$isCorrect) echo 'bg-[#fef2f2] border-[#dc2626]';
                      else echo 'bg-white border-[#e2e8f0]';
                    ?>" style="display: flex; align-items: center; gap: 0.75rem;">
                      <span class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-sm font-bold review-choice-letter <?php echo $isCorrectChoice ? 'bg-[#059669] text-white' : ($isYourAnswer && !$isCorrect ? 'bg-[#dc2626] text-white' : 'bg-[#e2e8f0] text-[#64748b]'); ?>"><?php echo $letter; ?></span>
                      <div class="text-[#1e293b] flex-1 quiz-rich-text"><?php echo renderQuizRichText($choiceText); ?></div>
                      <?php if ($isYourAnswer && $isCorrectChoice): ?>
                        <span class="ml-auto review-correct-label text-sm"><i class="bi bi-check-circle-fill"></i> Your answer · Correct</span>
                      <?php elseif ($isCorrectChoice): ?>
                        <span class="ml-auto review-correct-label text-sm"><i class="bi bi-check-circle-fill"></i> Correct answer</span>
                      <?php elseif ($isYourAnswer): ?>
                        <span class="ml-auto text-[#dc2626] font-semibold text-sm"><i class="bi bi-x-circle-fill"></i> Your answer · Wrong</span>
                      <?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
                <?php if (!empty(trim((string)($q['explanation'] ?? '')))): ?>
                  <div class="pt-3 mt-3 border-t border-[#e2e8f0]">
                    <p class="text-xs font-bold uppercase tracking-wide text-[#64748b] mb-1">Explanation</p>
                    <div class="text-sm text-[#475569] leading-relaxed quiz-rich-text"><?php echo renderQuizRichText($q['explanation']); ?></div>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="review-empty-note" role="status">
            <i class="bi bi-journal-x"></i>
            <p class="m-0 font-semibold">No answer details available yet.</p>
            <p class="mt-1 mb-0 text-sm">This attempt has no saved answer records to review.</p>
          </div>
        <?php endif; ?>
      </div>
      </div><!-- end exam-result-inner -->
      </div><!-- end exam-page-container (result) -->
    <?php elseif ($totalQuestions === 0): ?>
      <div class="exam-page-container dash-anim delay-2">
        <header class="exam-page-header">
          <h1><i class="bi bi-question-circle text-[#4154f1]"></i> <?php echo h($quiz['title']); ?></h1>
          <a href="<?php echo htmlspecialchars($headerBackUrl); ?>" class="exam-back-link"><i class="bi bi-arrow-left"></i> Back</a>
        </header>
        <div class="exam-question-card w-full text-center py-12">
          <i class="bi bi-inbox text-5xl text-[#cbd5e1] block mb-4"></i>
          <p class="text-lg font-semibold text-[#64748b]">No questions available for this quiz.</p>
          <a href="<?php echo $subjectId > 0 ? 'student_subject?subject_id='.(int)$subjectId.'#quizzers' : 'student_subjects'; ?>" class="mt-4 inline-flex items-center gap-2 exam-btn-prev">Back to Subject</a>
        </div>
      </div>

    <?php elseif ($attemptId <= 0): ?>
      <!-- Start Exam screen -->
      <?php $backUrlStart = $headerBackUrl; ?>
      <div class="exam-page-container exam-page-container--wide dash-anim delay-2">
        <div class="exam-question-card quiz-start-card w-full">
          <div class="quiz-start-hero">
            <div class="exam-question-label"><?php echo h($quiz['subject_name']); ?></div>
            <h2 class="text-2xl font-bold text-[#012970] mb-0"><?php echo h($quiz['title']); ?></h2>
            <div class="quiz-start-meta">
              <span class="quiz-start-meta-item"><i class="bi bi-list-ol"></i> <?php echo $totalQuestions; ?> questions</span>
              <span class="quiz-start-meta-item"><i class="bi bi-clock"></i> <?php echo h($timeLimitLabel); ?></span>
            </div>
          </div>
          <div class="p-5 rounded-xl mb-5 exam-instructions-wrap">
            <div class="exam-instructions-head mb-3">
              <i class="bi bi-lightbulb-fill"></i>
              <span>Instructions</span>
            </div>
            <ul class="exam-instructions-list" style="grid-template-columns: 1fr;">
              <li><i class="bi bi-check-circle-fill"></i> All questions are shown on one page. <strong>Scroll down</strong> to answer each one. You must answer all questions before you can submit.</li>
              <li><i class="bi bi-check-circle-fill"></i> Answers are saved automatically. You can leave and resume later.</li>
              <li><i class="bi bi-check-circle-fill"></i> When time runs out, the quiz will be submitted automatically.</li>
            </ul>
          </div>
          <?php if ($attemptCount > 0 && $lastAttempt): ?>
            <div class="quiz-start-last">
              <strong>Last attempt:</strong> <?php echo number_format((float)$lastAttempt['score'], 0); ?>% - <?php echo (int)$lastAttempt['correct_count']; ?> of <?php echo (int)$lastAttempt['total_count']; ?> correct
            </div>
          <?php endif; ?>
          <div class="flex flex-col sm:flex-row gap-3 justify-center items-stretch sm:items-center">
            <form method="POST" action="student_take_quiz?quiz_id=<?php echo $quizId; ?>&subject_id=<?php echo $subjectId; ?>" class="w-full sm:max-w-xs">
              <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
              <input type="hidden" name="start_attempt" value="1">
              <button type="submit" class="exam-btn-submit bg-[#4154f1] hover:bg-[#2d3fc7] w-full justify-center py-3 text-lg"><i class="bi bi-play-circle-fill"></i> Start Exam</button>
            </form>
            <?php if (!empty($quizHistoryAttempts)): ?>
              <button type="button" class="exam-btn-prev w-full sm:max-w-xs justify-center py-3 text-lg no-underline js-open-quiz-history" data-target="quizHistoryWrapStart">
                <i class="bi bi-clock-history"></i> View History
              </button>
            <?php endif; ?>
          </div>

      <?php if (!empty($quizHistoryAttempts)): ?>
      <div class="quiz-history-wrap quiz-history-inside mt-5" id="quizHistoryWrapStart">
        <button type="button" class="quiz-history-toggle" id="quizHistoryToggleStart" aria-expanded="false">
          <span><i class="bi bi-clock-history mr-2"></i>Quiz History - Past attempts for this quiz</span>
          <i class="bi bi-chevron-down"></i>
        </button>
        <div class="quiz-history-body">
          <div class="quiz-history-accordion">
            <?php foreach ($quizHistoryAttempts as $h): 
              $hScore = (float)$h['score'];
              $hScoreClass = $hScore >= 50 ? 'quiz-history-score-pass' : 'quiz-history-score-fail';
              $hSpent = (int)($h['time_spent_seconds'] ?? 0);
              $hMins = floor($hSpent / 60);
              $hSecs = $hSpent % 60;
              $hTimeStr = $hMins > 0 ? $hMins . 'm ' . $hSecs . 's' : ($hSecs . 's');
              $hDateStr = !empty($h['submitted_at']) ? date('M j, Y g:i A', strtotime($h['submitted_at'])) : '-';
            ?>
            <div class="quiz-history-attempt">
              <button type="button" class="quiz-history-attempt-head">
                <div class="attempt-head-left">
                  <div class="attempt-head-title">Attempt <?php echo (int)$h['attempt_number']; ?></div>
                  <div class="attempt-meta-grid">
                    <div class="attempt-meta-item">
                      <span class="attempt-meta-label">Date &amp; time</span>
                      <span class="attempt-meta-value"><?php echo h($hDateStr); ?></span>
                    </div>
                    <div class="attempt-meta-item">
                      <span class="attempt-meta-label">Score</span>
                      <span class="attempt-meta-value <?php echo $hScoreClass; ?>"><?php echo number_format($hScore, 0); ?>%</span>
                    </div>
                    <div class="attempt-meta-item">
                      <span class="attempt-meta-label">Correct answers</span>
                      <span class="attempt-meta-value"><?php echo (int)$h['correct_count']; ?> / <?php echo (int)$h['total_count']; ?></span>
                    </div>
                    <div class="attempt-meta-item">
                      <span class="attempt-meta-label">Time spent</span>
                      <span class="attempt-meta-value"><?php echo h($hTimeStr); ?></span>
                    </div>
                  </div>
                </div>
                <i class="bi bi-chevron-down"></i>
              </button>
              <div class="quiz-history-attempt-body">
                <p class="text-[#64748b] text-sm mb-3">Review each question and your answers below.</p>
                <div class="space-y-4">
                  <?php foreach ($h['questions'] as $qi => $hq):
                    $hChoices = get_question_choices($hq);
                    $hSel = $hq['selected_answer'] ?? '';
                    $hCorrectAns = $hq['correct_answer'] ?? '';
                    $hIsCorrect = !empty($hq['is_correct']);
                  ?>
                  <div class="border rounded-xl p-4 <?php echo $hIsCorrect ? 'review-item-correct' : 'review-item-wrong'; ?>">
                    <div class="text-xs font-bold uppercase tracking-wide text-[#64748b] mb-1">Question <?php echo $qi + 1; ?> of <?php echo count($h['questions']); ?></div>
                    <div class="text-base font-semibold text-[#1e293b] mb-3 leading-relaxed"><?php echo renderQuizRichText($hq['question_text']); ?></div>
                    <div class="space-y-2 mb-3">
                      <?php foreach ($hChoices as $letter => $hChoiceText): ?>
                        <?php $isYour = ($hSel === $letter); $isCorrectChoice = ($hCorrectAns === $letter); ?>
                        <div class="flex items-start gap-2 p-2 rounded-lg border <?php echo $isCorrectChoice ? 'review-correct-choice' : ($isYour && !$hIsCorrect ? 'bg-[#fef2f2] border-[#dc2626]' : 'bg-white border-[#e2e8f0]'); ?>">
                          <span class="flex-shrink-0 w-6 h-6 rounded-full flex items-center justify-center text-xs font-bold review-choice-letter <?php echo $isCorrectChoice ? 'bg-[#059669] text-white' : ($isYour && !$hIsCorrect ? 'bg-[#dc2626] text-white' : 'bg-[#e2e8f0] text-[#64748b]'); ?>"><?php echo $letter; ?></span>
                          <div class="text-sm text-[#1e293b] flex-1 quiz-rich-text"><?php echo renderQuizRichText($hChoiceText); ?></div>
                          <?php if ($isYour && $isCorrectChoice): ?><span class="ml-auto review-correct-label text-xs"><i class="bi bi-check-circle-fill"></i> Your answer · Correct</span>
                          <?php elseif ($isCorrectChoice): ?><span class="ml-auto review-correct-label text-xs"><i class="bi bi-check-circle-fill"></i> Correct answer</span>
                          <?php elseif ($isYour): ?><span class="ml-auto text-[#dc2626] font-semibold text-xs"><i class="bi bi-x-circle-fill"></i> Your answer · Wrong</span><?php endif; ?>
                        </div>
                      <?php endforeach; ?>
                    </div>
                    <?php if (!empty(trim((string)($hq['explanation'] ?? '')))): ?>
                      <div class="text-xs text-[#64748b] mt-2 pt-2 border-t border-[#e2e8f0] quiz-rich-text"><strong>Explanation:</strong> <?php echo renderQuizRichText($hq['explanation']); ?></div>
                    <?php endif; ?>
                  </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <?php endif; ?>
        </div><!-- end quiz-start-card -->
      </div><!-- end exam-page-container (start) -->

    <?php else: ?>
      <?php
        $min = floor($remainingSeconds / 60);
        $sec = $remainingSeconds % 60;
        $timerDisplay = $remainingSeconds >= 3600
          ? sprintf('%d:%02d:%02d', floor($remainingSeconds / 3600), (int)($remainingSeconds / 60) % 60, $sec)
          : sprintf('%02d:%02d', $min, $sec);
      ?>
      <?php if ($answeredCount > 0): ?>
      <div class="exam-resume-banner" id="examResumeBanner" role="status">
        <div class="exam-resume-banner-inner">
          <i class="bi bi-info-circle-fill"></i>
          <span>You're resuming this quiz. Your progress is saved. You can leave anytime and come back later.</span>
        </div>
        <button type="button" class="exam-resume-banner-dismiss" onclick="this.closest('.exam-resume-banner').classList.add('dismissed')" aria-label="Dismiss">×</button>
      </div>
      <?php endif; ?>
      <div class="exam-page-container dash-anim delay-2">
      <!-- Hidden progress hooks (UI removed per compact layout) -->
      <div class="exam-bar" style="display: none;" aria-hidden="true">
        <strong id="answeredCountNum"><?php echo $answeredCount; ?></strong>
        <div id="progressBar" style="width: 0%"></div>
        <div id="progressText"><?php echo $answeredCount; ?> of <?php echo $totalQuestions; ?> answered</div>
      </div>

      <div class="exam-layout exam-protected">
        <div class="exam-main">
      <?php foreach ($allQuestions as $idx => $q): $num = $idx + 1; ?>
      <div class="exam-question-card" id="q<?php echo $num; ?>">
        <div class="exam-question-label">Question <?php echo $num; ?> of <?php echo $totalQuestions; ?></div>
        <div class="exam-question-text mb-6"><?php echo renderQuizRichText($q['question_text']); ?></div>
        <div class="exam-choices">
          <?php
            $choices = get_question_choices($q);
            if ($shuffleMcqChoices && $attemptId > 0 && count($choices) > 1) {
                $choicePairs = [];
                foreach ($choices as $letter0 => $text0) {
                    $choicePairs[] = ['letter' => $letter0, 'text' => $text0];
                }
                usort($choicePairs, static function (array $a, array $b) use ($attemptId, $q): int {
                    $qid = (int)($q['question_id'] ?? 0);
                    $ka = ereview_quiz_stable_shuffle_key($attemptId, $qid, 'c:' . (string)$a['letter']);
                    $kb = ereview_quiz_stable_shuffle_key($attemptId, $qid, 'c:' . (string)$b['letter']);
                    if ($ka === $kb) {
                        return strcmp((string)$a['letter'], (string)$b['letter']);
                    }
                    return $ka <=> $kb;
                });
                $choices = [];
                foreach ($choicePairs as $cp) {
                    $choices[$cp['letter']] = $cp['text'];
                }
            }
          ?>
          <?php foreach ($choices as $letter => $choiceText): ?>
            <?php $isSelected = (isset($savedAnswers[$q['question_id']]) && $savedAnswers[$q['question_id']] === $letter); ?>
            <label class="exam-choice <?php echo $isSelected ? 'selected' : ''; ?>">
              <input type="radio" name="answer_<?php echo (int)$q['question_id']; ?>" value="<?php echo $letter; ?>" class="sr-only" data-question-id="<?php echo (int)$q['question_id']; ?>"
                <?php echo $isSelected ? ' checked' : ''; ?>>
              <span class="exam-choice-letter"><?php echo $letter; ?></span>
              <div class="exam-choice-text"><?php echo renderQuizRichText($choiceText); ?></div>
              <span class="exam-choice-check"><i class="bi bi-check"></i></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>

      <div class="exam-nav-card">
        <form method="POST" id="submitForm" action="student_take_quiz?quiz_id=<?php echo $quizId; ?>&subject_id=<?php echo $subjectId; ?>" class="w-full">
          <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
          <input type="hidden" name="submit_quiz" value="1">
          <input type="hidden" name="attempt_id" value="<?php echo $attemptId; ?>">
          <button type="submit" id="submitQuizBtn" class="exam-btn-submit w-full justify-center" <?php echo $allAnswered ? '' : 'disabled'; ?>>
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            Submit Answers
          </button>
        </form>
      </div>
        </div>

        <!-- Right sidebar: simple countdown timer + Questions list -->
        <aside class="exam-sidebar">
          <div class="exam-sidebar-card mb-4">
            <div class="exam-sidebar-title text-center">Time remaining</div>
            <div class="exam-timer-circle-wrap" id="examTimerCircle" data-remaining="<?php echo $remainingSeconds; ?>" data-total="<?php echo (int)$timeLimitSeconds; ?>">
              <div class="exam-timer-circle-inner">
                <span class="exam-timer-circle-value" id="examTimerCircleValue"><?php echo $timerDisplay; ?></span>
                <span class="exam-timer-circle-label"><?php echo $remainingSeconds >= 3600 ? 'HH : MM : SS' : 'MM : SS'; ?></span>
              </div>
            </div>
            <p class="text-center text-xs text-[#64748b]" style="margin: 0; padding: 0 0.75rem 1rem;">Limit: <?php echo h($timeLimitLabel); ?></p>
          </div>
          <div class="exam-sidebar-card">
            <div class="exam-sidebar-title flex items-center justify-between flex-wrap gap-1">
              <span>Questions</span>
              <span class="text-xs font-normal text-[#64748b]"><?php echo $totalQuestions; ?> total</span>
            </div>
            <div class="exam-sidebar-section" id="examQListSection">
              <button type="button" class="exam-sidebar-section-head" id="examQListTrigger" aria-expanded="true">
                <span>Jump to question</span>
                <i class="bi bi-chevron-up"></i>
              </button>
              <div class="exam-q-list">
                <?php for ($n = 1; $n <= $totalQuestions; $n++): ?>
                  <?php $qIdForN = $activeQuestionIds[$n - 1] ?? 0; $answered = isset($savedAnswers[$qIdForN]); ?>
                  <a href="#q<?php echo $n; ?>" class="<?php echo $answered ? 'answered' : ''; ?>" data-question-id="<?php echo $qIdForN; ?>">
                    <span class="q-num"><?php echo $n; ?></span>
                    <span>Question <?php echo $n; ?></span>
                    <?php if ($answered): ?><i class="bi bi-check-circle-fill q-check"></i><?php endif; ?>
                  </a>
                <?php endfor; ?>
              </div>
            </div>
          </div>
        </aside>
      </div>
      </div><!-- end exam-page-container (in-progress) -->

      <div class="exam-time-warning-toast" id="examTimeWarningToast" aria-live="assertive" role="alert"></div>

      <!-- Security modal: shown on tab switch / window blur (clean white modal matching login/logout) -->
      <div class="quiz-submit-overlay" id="examSecurityOverlay" aria-live="assertive" aria-modal="true" role="dialog" style="z-index: 100050 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important;">
        <div class="quiz-submit-card" style="background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-radius: 16px !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important; max-width: 400px !important; width: 100% !important; padding: 1.75rem !important; text-align: center !important;">
          <div style="margin-bottom: 0.75rem; color: #dc2626; font-size: 2.35rem; line-height: 1;" aria-hidden="true">
            <i class="bi bi-shield-exclamation"></i>
          </div>
          <div class="quiz-submit-title" style="color: #0f172a !important; font-size: 1.15rem !important; font-weight: 700 !important; margin-bottom: 0.45rem !important;">Screen activity detected</div>
          <p class="quiz-submit-text" style="color: #64748b !important; font-size: 0.875rem !important; line-height: 1.5 !important; margin: 0 0 1.25rem !important;">Switching tabs or windows is not allowed during the quiz. Please stay on this page to continue.</p>
          <button type="button" id="examSecurityContinue" style="display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem; min-width: 150px; padding: 0.65rem 1.5rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">
            Continue
          </button>
        </div>
      </div>

      <!-- App modal: Leave quiz (clean white modal matching login/logout) -->
      <div class="quiz-confirm-overlay" id="examLeaveConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="examLeaveConfirmTitle" aria-describedby="examLeaveConfirmMessage" style="z-index: 100050 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important;">
        <div class="quiz-confirm-card" style="background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-radius: 16px !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important; max-width: 400px !important; width: 100% !important; padding: 1.75rem !important; text-align: center !important;">
          <div style="margin-bottom: 0.75rem; color: #d97706; font-size: 2.15rem; line-height: 1;" aria-hidden="true">
            <i class="bi bi-exclamation-circle"></i>
          </div>
          <div class="quiz-confirm-header" id="examLeaveConfirmTitle" style="color: #0f172a !important; font-size: 1.15rem !important; font-weight: 700 !important; margin-bottom: 0.45rem !important;">Leave quiz?</div>
          <div class="quiz-confirm-body" id="examLeaveConfirmMessage" style="color: #64748b !important; font-size: 0.875rem !important; line-height: 1.5 !important; margin: 0 0 1.25rem !important;">
            Are you sure you want to leave the quiz? Your progress will be saved and you can resume later.
          </div>
          <div class="quiz-confirm-actions" style="display: flex; gap: 0.65rem; justify-content: center;">
            <button type="button" class="quiz-confirm-btn quiz-confirm-btn-cancel" id="examLeaveConfirmCancel" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.875rem; font-weight: 600; cursor: pointer;">Stay</button>
            <button type="button" class="quiz-confirm-btn quiz-confirm-btn-primary" id="examLeaveConfirmLeave" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">Leave</button>
          </div>
        </div>
      </div>

      <script>
      (function() {
        // Client-side only: custom modal for leave confirmation (no browser "localhost says" dialog).
        var LEAVE_MSG = 'Are you sure you want to leave the quiz? Your progress will be saved.';
        function setLeavingAllowed(allow) {
          window.__examLeavingAllowed = !!allow;
        }
        setLeavingAllowed(false);
        window.addEventListener('beforeunload', function(e) {
          if (window.__examLeavingAllowed) return;
          e.preventDefault();
          e.returnValue = LEAVE_MSG;
          return LEAVE_MSG;
        });
        var leaveOverlay = document.getElementById('examLeaveConfirmOverlay');
        var leaveCancelBtn = document.getElementById('examLeaveConfirmCancel');
        var leaveLeaveBtn = document.getElementById('examLeaveConfirmLeave');
        var leaveUrl = '';
        function hideLeaveModal() {
          if (leaveOverlay) leaveOverlay.classList.remove('show');
        }
        function showLeaveModal(url) {
          leaveUrl = url || '';
          if (leaveOverlay) leaveOverlay.classList.add('show');
        }
        document.addEventListener('click', function(e) {
          var link = e.target.closest('a.exam-leave-link');
          if (!link || !link.href) return;
          e.preventDefault();
          showLeaveModal(link.getAttribute('href'));
        });
        if (leaveCancelBtn) leaveCancelBtn.addEventListener('click', hideLeaveModal);
        if (leaveLeaveBtn) leaveLeaveBtn.addEventListener('click', function() {
          setLeavingAllowed(true);
          hideLeaveModal();
          var dest = leaveUrl;
          if (typeof window.__pauseQuizAttempt === 'function') {
            window.__pauseQuizAttempt(function() {
              if (dest) window.location.href = dest;
            });
          } else if (dest) {
            window.location.href = dest;
          }
        });
        if (leaveOverlay) leaveOverlay.addEventListener('click', function(e) {
          if (e.target === leaveOverlay) hideLeaveModal();
        });
        document.addEventListener('keydown', function(e) {
          if (e.key === 'Escape' && leaveOverlay && leaveOverlay.classList.contains('show')) hideLeaveModal();
        });

        // Suspicious activity protection: tab switch / window blur / devtools
        var SECURITY_MODE = 'pause'; // 'pause' or 'autosubmit'
        var securityOverlay = document.getElementById('examSecurityOverlay');
        var securityContinue = document.getElementById('examSecurityContinue');
        var securityReason = '';
        function showSecurityOverlay(reason) {
          if (!securityOverlay) return;
          securityOverlay.classList.add('show');
          window.__examTimerPaused = true;
          securityReason = reason || '';
        }
        function hideSecurityOverlay() {
          if (!securityOverlay) return;
          securityOverlay.classList.remove('show');
          window.__examTimerPaused = false;
        }
        if (securityContinue) {
          securityContinue.addEventListener('click', hideSecurityOverlay);
        }
        document.addEventListener('visibilitychange', function() {
          if (document.hidden) {
            if (SECURITY_MODE === 'autosubmit') {
              // Auto-submit best-effort when student leaves the tab
              setLeavingAllowed(true);
              form && form.submit();
            } else {
              showSecurityOverlay('visibility');
            }
          }
        });
        window.addEventListener('blur', function() {
          if (SECURITY_MODE === 'autosubmit') {
            setLeavingAllowed(true);
            form && form.submit();
          } else {
            showSecurityOverlay('blur');
          }
        });
        window.addEventListener('focus', function() {
          // don't auto-hide; user must click Continue to acknowledge
        });

        // Basic DevTools detection (best-effort)
        function detectDevToolsOnce() {
          var threshold = 160;
          var widthDiff = Math.abs((window.outerWidth || 0) - (window.innerWidth || 0));
          var heightDiff = Math.abs((window.outerHeight || 0) - (window.innerHeight || 0));
          if (widthDiff > threshold || heightDiff > threshold) {
            if (SECURITY_MODE === 'autosubmit') {
              setLeavingAllowed(true);
              form && form.submit();
            } else {
              showSecurityOverlay('devtools');
            }
          }
        }
        window.addEventListener('resize', detectDevToolsOnce);
        window.addEventListener('keydown', function(e) {
          var key = (e.key || '').toLowerCase();
          var ctrlLike = e.ctrlKey || e.metaKey;
          var devToolsCombo =
            key === 'f12' ||
            (ctrlLike && e.shiftKey && (key === 'i' || key === 'j' || key === 'c'));
          if (devToolsCombo) {
            e.preventDefault();
            if (SECURITY_MODE === 'autosubmit') {
              setLeavingAllowed(true);
              form && form.submit();
            } else {
              showSecurityOverlay('devtools');
            }
          }
        }, true);

        var circleTimer = document.getElementById('examTimerCircle');
        var circleTimerValue = document.getElementById('examTimerCircleValue');
        var circleProgress = document.getElementById('examTimerCircleProgress');
        var form = document.getElementById('submitForm');
        var submitOverlay = document.getElementById('quizSubmitOverlay');
        var submitBtn = document.getElementById('submitQuizBtn');
        var submitIntercepted = false;

        function showSavedToast() {}
        function scrollExamTargetIntoView(target, reduce) {
          if (!target) return;
          var scroller = document.querySelector('#main.app-shell-main--student > .app-shell-main-scroll');
          if (scroller) {
            var sRect = scroller.getBoundingClientRect();
            var tRect = target.getBoundingClientRect();
            var nextTop = Math.max(0, scroller.scrollTop + (tRect.top - sRect.top) - 16);
            scroller.scrollTo({ top: nextTop, behavior: reduce ? 'auto' : 'smooth' });
            if (window.scrollY) window.scrollTo(0, 0);
            return;
          }
          target.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        }
        function showExamErrorToast(msg) {
          var el = document.getElementById('examTimeWarningToast');
          if (!el) { try { alert(msg); } catch (e) {} return; }
          el.textContent = msg;
          el.className = 'exam-time-warning-toast show danger';
          setTimeout(function() { el.classList.remove('show'); }, 6000);
        }

        var csrf = '<?php echo addslashes($csrf); ?>';
        var attemptId = <?php echo (int)$attemptId; ?>;
        var progressEl = document.getElementById('progressText');
        var progressBar = document.getElementById('progressBar');
        var totalQs = <?php echo (int)$totalQuestions; ?>;
        var answeredCountEl = document.getElementById('answeredCountNum');
        var quizAjaxUrl = 'quiz_ajax';

        function countAnsweredInDom() {
          var seen = Object.create(null);
          document.querySelectorAll('input[type="radio"][name^="answer_"]:checked').forEach(function(inp) {
            var id = inp.getAttribute('data-question-id');
            if (id) seen[id] = true;
          });
          return Object.keys(seen).length;
        }
        function updateProgressUi(answered) {
          if (!totalQs) return;
          var n = Math.min(Math.max(0, answered), totalQs);
          if (progressBar) progressBar.style.width = Math.round((n / totalQs) * 100) + '%';
          if (progressEl) progressEl.textContent = n + ' of ' + totalQs + ' answered';
          if (answeredCountEl) answeredCountEl.textContent = String(n);
          if (submitBtn) {
            submitBtn.disabled = n < totalQs;
          }
        }
        function syncChoiceVisualForQuestion(qId) {
          var sel = document.querySelector('input[type="radio"][name^="answer_"][data-question-id="' + qId + '"]:checked');
          var card = sel && sel.closest('.exam-question-card');
          if (card) {
            card.querySelectorAll('.exam-choice').forEach(function(c) { c.classList.remove('selected'); });
            var lab = sel.closest('.exam-choice');
            if (lab) lab.classList.add('selected');
          }
        }
        function scrollToNextExamQuestion(fromEl) {
          var card = fromEl && fromEl.closest ? fromEl.closest('.exam-question-card') : null;
          if (!card || !card.id || !/^q\d+$/.test(card.id)) return;
          var cards = Array.prototype.slice.call(document.querySelectorAll('.exam-question-card[id^="q"]')).filter(function(el) {
            return /^q\d+$/.test(el.id);
          });
          var idx = cards.indexOf(card);
          if (idx < 0) return;
          var target = cards[idx + 1] || document.querySelector('.exam-nav-card');
          if (!target) return;
          var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
          window.setTimeout(function() {
            scrollExamTargetIntoView(target, reduce);
          }, 140);
        }
        function saveAnswerToServer(qId, val, onDone) {
          var tries = 0;
          var maxTries = 4;
          function attempt() {
            var fd = new FormData();
            fd.append('action', 'save_answer');
            fd.append('csrf_token', csrf);
            fd.append('attempt_id', String(attemptId));
            fd.append('question_id', String(qId));
            fd.append('selected_answer', String(val));
            fetch(quizAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
              .then(function(r) { return r.text().then(function(t) { return { okHttp: r.ok, text: t }; }); })
              .then(function(res) {
                var data = null;
                try {
                  data = JSON.parse(res.text);
                } catch (e1) {
                  data = { ok: false, error: 'Invalid server response' };
                }
                if (data && data.ok) {
                  if (typeof onDone === 'function') onDone(data);
                  return;
                }
                tries++;
                if (tries < maxTries) {
                  setTimeout(attempt, 450);
                  return;
                }
                if (typeof onDone === 'function') onDone(data || { ok: false, error: 'Save failed' });
              })
              .catch(function() {
                tries++;
                if (tries < maxTries) {
                  setTimeout(attempt, 450);
                  return;
                }
                if (typeof onDone === 'function') onDone({ ok: false, error: 'Network error' });
              });
          }
          attempt();
        }

        function resetOuterScroll() {
          var mainEl = document.getElementById('main');
          if (mainEl && mainEl.scrollTop) mainEl.scrollTop = 0;
          if (window.scrollY) window.scrollTo(0, 0);
        }
        document.querySelectorAll('.exam-choice').forEach(function(label) {
          label.addEventListener('click', function(e) {
            var radio = label.querySelector('input[type="radio"][name^="answer_"]');
            if (!radio) return;
            e.preventDefault();
            resetOuterScroll();
            var qId = radio.getAttribute('data-question-id');
            if (!qId) return;
            var card = label.closest('.exam-question-card');
            var wasChecked = radio.checked;
            var val = wasChecked ? '' : radio.value;
            if (card) {
              card.querySelectorAll('input[type="radio"][name^="answer_"]').forEach(function(r) { r.checked = false; });
              card.querySelectorAll('.exam-choice').forEach(function(c) { c.classList.remove('selected'); });
            }
            if (!wasChecked) {
              radio.checked = true;
              label.classList.add('selected');
            }
            updateProgressUi(countAnsweredInDom());
            var link = document.querySelector('.exam-q-list a[data-question-id="' + qId + '"]');
            if (link) {
              if (wasChecked) {
                link.classList.remove('answered');
                var oldIc = link.querySelector('.q-check');
                if (oldIc) oldIc.remove();
              } else {
                link.classList.add('answered');
                if (!link.querySelector('.q-check')) {
                  var ic = document.createElement('i');
                  ic.className = 'bi bi-check-circle-fill q-check';
                  link.appendChild(ic);
                }
              }
            }
            saveAnswerToServer(qId, val, function(data) {
              if (data && data.ok && typeof data.answered_count !== 'undefined') {
                updateProgressUi(data.answered_count);
              } else {
                var err = (data && data.error) ? data.error : 'Could not save answer';
                showExamErrorToast(err + '. Check your connection and try again.');
              }
            });
          });
        });

        if (!circleTimer || !form) return;
        form.addEventListener('submit', function(e) {
          if (!submitIntercepted) {
            e.preventDefault();
            submitIntercepted = true;
            setLeavingAllowed(true);
            if (submitBtn) {
              submitBtn.disabled = true;
              submitBtn.classList.add('opacity-90', 'cursor-not-allowed');
              submitBtn.innerHTML = '<span class="inline-flex items-center gap-2"><span class="inline-block w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>Submitting...</span>';
            }
            setTimeout(function() {
              form.submit();
            }, 200);
            return;
          }
          setLeavingAllowed(true);
        });
        var serverRemaining = parseInt(circleTimer.getAttribute('data-remaining'), 10);
        var totalSec = parseInt(circleTimer.getAttribute('data-total'), 10) || Math.max(1, serverRemaining);
        var circumference = 327;
        var expires = new Date(Date.now() + (isNaN(serverRemaining) ? 0 : serverRemaining) * 1000);
        var pausedSent = false;
        function buildPauseFormData() {
          var rem = Math.max(1, Math.floor((expires - new Date()) / 1000));
          var fd = new FormData();
          fd.append('action', 'pause_attempt');
          fd.append('csrf_token', csrf);
          fd.append('attempt_id', attemptId);
          fd.append('remaining_seconds', String(rem));
          return fd;
        }
        window.__pauseQuizAttempt = function(done) {
          if (submitIntercepted || pausedSent) { if (typeof done === 'function') done(); return; }
          pausedSent = true;
          window.__examTimerPaused = true;
          var finished = false;
          function go() {
            if (finished) return;
            finished = true;
            if (typeof done === 'function') done();
          }
          setTimeout(go, 400);
          try {
            fetch(quizAjaxUrl, { method: 'POST', body: buildPauseFormData(), credentials: 'same-origin', keepalive: true })
              .then(go, go);
          } catch (e) { go(); }
        };
        window.addEventListener('pagehide', function() {
          if (submitIntercepted || pausedSent) return;
          pausedSent = true;
          try {
            if (navigator.sendBeacon) navigator.sendBeacon(quizAjaxUrl, buildPauseFormData());
          } catch (e) {}
        });
        var lastSyncAt = Date.now();
        var SYNC_INTERVAL_MS = 30000;
        var timeWarned = { 300: false, 60: false, 30: false };
        var timeWarningToast = document.getElementById('examTimeWarningToast');
        function showTimeWarning(text, isDanger) {
          if (!timeWarningToast) return;
          timeWarningToast.textContent = text;
          timeWarningToast.className = 'exam-time-warning-toast show ' + (isDanger ? 'danger' : 'warning');
          setTimeout(function() {
            timeWarningToast.classList.remove('show');
          }, 5000);
        }
        function formatTime(sec) {
          var h = Math.floor(sec / 3600);
          var m = Math.floor((sec % 3600) / 60);
          var s = sec % 60;
          if (h > 0) return h + ':' + (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
          return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        }
        function syncTimerFromServer() {
          var fd = new FormData();
          fd.append('action', 'get_time');
          fd.append('attempt_id', attemptId);
          fetch('quiz_ajax', { method: 'POST', body: fd })
            .then(function(r) { return r.json(); })
            .then(function(data) {
              if (data.ok && typeof data.remaining_seconds === 'number' && data.remaining_seconds >= 0) {
                expires = new Date(Date.now() + data.remaining_seconds * 1000);
                lastSyncAt = Date.now();
              }
            });
        }
        window.__examTimerPaused = false;

        function updateTimer() {
          if (window.__examTimerPaused) {
            setTimeout(updateTimer, 500);
            return;
          }
          if (Date.now() - lastSyncAt >= SYNC_INTERVAL_MS) syncTimerFromServer();
          var now = new Date();
          var rem = Math.max(0, Math.floor((expires - now) / 1000));
          if (circleTimerValue) circleTimerValue.textContent = formatTime(rem);
          var pct = totalSec > 0 ? rem / totalSec : 0;
          if (circleProgress) circleProgress.setAttribute('stroke-dashoffset', circumference * (1 - pct));
          circleTimer.classList.remove('warning', 'danger');
          if (rem <= 60) circleTimer.classList.add('danger');
          else if (rem <= 300) circleTimer.classList.add('warning');
          if (rem === 300 && !timeWarned[300]) { timeWarned[300] = true; showTimeWarning('5 minutes remaining.', false); }
          if (rem === 60 && !timeWarned[60]) { timeWarned[60] = true; showTimeWarning('1 minute remaining!', true); }
          if (rem === 30 && !timeWarned[30]) { timeWarned[30] = true; showTimeWarning('30 seconds left! Submit soon.', true); }
          if (rem <= 0) { setLeavingAllowed(true); form.submit(); return; }
          setTimeout(updateTimer, 1000);
        }
        updateTimer();

        var qListSection = document.getElementById('examQListSection');
        var qListTrigger = document.getElementById('examQListTrigger');
        if (qListSection && qListTrigger) {
          qListTrigger.addEventListener('click', function() {
            qListSection.classList.toggle('collapsed');
            qListTrigger.setAttribute('aria-expanded', !qListSection.classList.contains('collapsed'));
          });
        }

        document.addEventListener('keydown', function(e) {
          if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;
          var sb = document.getElementById('submitQuizBtn');
          if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey && sb && !sb.disabled) {
            e.preventDefault();
            sb.click();
          }
        });
      })();

      // Basic client-side protections: disable right-click, selection, and common shortcuts inside exam
      (function() {
        var examRoot = document.querySelector('.exam-layout') || document.body;
        if (!examRoot) return;
        function isInputLike(el) {
          if (!el) return false;
          var tag = el.tagName ? el.tagName.toLowerCase() : '';
          var type = (el.type || '').toLowerCase();
          return tag === 'input' || tag === 'textarea' || el.isContentEditable || type === 'text' || type === 'password';
        }
        examRoot.addEventListener('contextmenu', function(e) {
          if (!isInputLike(e.target)) {
            e.preventDefault();
          }
        });
        examRoot.addEventListener('selectstart', function(e) {
          if (!isInputLike(e.target)) {
            e.preventDefault();
          }
        });
        window.addEventListener('keydown', function(e) {
          var ctrlLike = e.ctrlKey || e.metaKey;
          var key = (e.key || '').toLowerCase();
          if (ctrlLike && ['c', 'x', 's', 'p', 'u', 'a'].indexOf(key) !== -1 && !isInputLike(e.target)) {
            e.preventDefault();
          }
        }, true);
      })();
      </script>
    <?php endif; ?>
  </div>
<script>
(function() {
  document.querySelectorAll('.quiz-history-toggle').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var wrap = btn.closest('.quiz-history-wrap');
      if (wrap) wrap.classList.toggle('open');
      btn.setAttribute('aria-expanded', wrap && wrap.classList.contains('open'));
    });
  });
  document.querySelectorAll('.quiz-history-attempt-head').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var attempt = btn.closest('.quiz-history-attempt');
      if (attempt) attempt.classList.toggle('open');
    });
  });
  // Buttons like "View History" should open the embedded history section and scroll to it
  document.querySelectorAll('.js-open-quiz-history').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var targetId = btn.getAttribute('data-target');
      if (!targetId) return;
      var wrap = document.getElementById(targetId);
      if (!wrap) return;
      wrap.classList.add('open');
      var toggle = wrap.querySelector('.quiz-history-toggle');
      if (toggle) toggle.setAttribute('aria-expanded', 'true');
      var scroller = document.querySelector('#main.app-shell-main--student > .app-shell-main-scroll');
      if (scroller) {
        var sRect = scroller.getBoundingClientRect();
        var wRect = wrap.getBoundingClientRect();
        scroller.scrollTo({ top: Math.max(0, scroller.scrollTop + (wRect.top - sRect.top) - 16), behavior: 'smooth' });
      } else {
        wrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    });
  });
})();
</script>
</main>
</div>
<?php
$studentActivityBoot = [
    'event_type' => 'page_view',
    'page_key' => 'student_take_quiz',
    'page_title' => ($quiz['title'] ?? 'Quiz'),
    'subject_id' => (int) ($subjectId ?? 0),
    'quiz_id' => (int) ($quizId ?? 0),
    'attempt_id' => (int) ($attemptId ?? 0),
];
include __DIR__ . '/includes/student_activity_boot.php';
if (!empty($showResult) && !empty($reviewQuestions)) {
    require_once __DIR__ . '/includes/components/cpa_review_styles.php';
    $cpaQuizCsrf = $csrf ?? generateCSRFToken();
    echo '<script>window.CPA_REVIEW={apiUrl:"student_cpa_review_api",csrf:' . json_encode($cpaQuizCsrf) . '};</script>';
    echo '<script src="assets/js/student-cpa-review.js"></script>';
}
?>
</body>
</html>
