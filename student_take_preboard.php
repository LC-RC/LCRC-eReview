<?php
/**
 * Take Preboard - One attempt per set. No retake once submitted.
 * Security model mirrors student_take_quiz.php:
 * - One attempt per user per set
 * - Server-side expires_at timer
 * - Answers saved server-side via preboards_ajax
 */
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');
require_once __DIR__ . '/includes/preboards_migrate.php';
require_once __DIR__ . '/includes/preboards_helpers.php';
require_once __DIR__ . '/includes/quiz_helpers.php';

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$setId = sanitizeInt($_GET['preboards_set_id'] ?? 0);
$subjectId = sanitizeInt($_GET['preboards_subject_id'] ?? 0);
$attemptId = sanitizeInt($_GET['attempt_id'] ?? 0);
if ($setId <= 0) {
    header('Location: student_preboards');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT s.*, p.subject_name FROM preboards_sets s JOIN preboards_subjects p ON p.preboards_subject_id=s.preboards_subject_id WHERE s.preboards_set_id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $setId);
mysqli_stmt_execute($stmt);
$setRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$setRow) {
    header('Location: student_preboards');
    exit;
}
if (!$subjectId) $subjectId = (int)$setRow['preboards_subject_id'];

$userId = getCurrentUserId();
if (!sca_has_access($conn, (int)$userId, 'preboard_set', $setId)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: student_preboards_view?preboards_subject_id=' . (int)$subjectId);
    exit;
}

// Enforce lock: effective open window, one-time grant, or existing attempt.
$effectiveOpen = preboards_set_is_open_for_students($setRow);
$hasUnusedAccessGrant = false;
if (!$effectiveOpen && $userId) {
    // Allow review/finish for existing attempts even when locked
    $stmt = mysqli_prepare($conn, "SELECT status FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $userId, $setId);
    mysqli_stmt_execute($stmt);
    $lastAtt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $hasAnyAttempt = !empty($lastAtt);
    $isInProgress = $hasAnyAttempt && ($lastAtt['status'] ?? '') === 'in_progress';
    $isSubmitted = $hasAnyAttempt && ($lastAtt['status'] ?? '') === 'submitted';

    if ($isInProgress) {
        // resume allowed
    } elseif ($isSubmitted) {
        // If student is trying to start a new attempt on a locked set:
        // allow only if there is an unused retake token; otherwise force review.
        $isReviewOrResult = (isset($_GET['review']) && (int)($_GET['review'] ?? 0) === 1) || (isset($_GET['result']) && (int)($_GET['result'] ?? 0) === 1);
        if (!$isReviewOrResult) {
            $tok = mysqli_prepare($conn, "SELECT preboards_retake_token_id FROM preboards_retake_tokens WHERE user_id=? AND preboards_set_id=? AND used_at IS NULL LIMIT 1");
            mysqli_stmt_bind_param($tok, 'ii', $userId, $setId);
            mysqli_stmt_execute($tok);
            $hasTok = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($tok));
            mysqli_stmt_close($tok);
            if (!$hasTok) {
                $stmt = mysqli_prepare($conn, "SELECT preboards_attempt_id FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
                mysqli_stmt_bind_param($stmt, 'ii', $userId, $setId);
                mysqli_stmt_execute($stmt);
                $aidRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                $aid = $aidRow ? (int)$aidRow['preboards_attempt_id'] : 0;
                header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . $aid . '&review=1');
                exit;
            }
        }
    } else {
        // No attempts yet: require an unused access grant.
        $acc = mysqli_prepare($conn, "SELECT preboards_set_access_id FROM preboards_set_access WHERE user_id=? AND preboards_set_id=? AND used_at IS NULL AND revoked_at IS NULL LIMIT 1");
        mysqli_stmt_bind_param($acc, 'ii', $userId, $setId);
        mysqli_stmt_execute($acc);
        $hasUnusedAccessGrant = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($acc));
        mysqli_stmt_close($acc);
        if (!$hasUnusedAccessGrant) {
            $_SESSION['error'] = 'This set is currently locked.';
            header('Location: student_preboards_view?preboards_subject_id=' . $subjectId);
            exit;
        }
    }
}
$timeLimitSeconds = preboards_set_effective_time_limit_seconds($setRow);

// Load questions
$questions = [];
$qRes = mysqli_query($conn, "SELECT * FROM preboards_questions WHERE preboards_set_id=$setId ORDER BY sort_order ASC, preboards_question_id ASC");
if ($qRes) {
    while ($r = mysqli_fetch_assoc($qRes)) {
        $questions[] = $r;
    }
}
$totalQuestions = count($questions);

// Compute remaining seconds from attempt row (respects scheduled close time)
function preboards_remaining_seconds($attemptRow, $setRow, $timeLimitSeconds) {
    if (!$attemptRow) return 0;
    $now = time();
    $candidates = [];
    if (!empty($attemptRow['expires_at'])) {
        $exp = strtotime($attemptRow['expires_at']);
        if ($exp !== false) {
            $candidates[] = $exp;
        }
    }
    if (preboards_set_uses_schedule($setRow)) {
        $closesRaw = trim((string)($setRow['closes_at'] ?? ''));
        if ($closesRaw !== '') {
            $closesTs = strtotime($closesRaw);
            if ($closesTs !== false) {
                $candidates[] = $closesTs;
            }
        }
    }
    if ($candidates !== []) {
        return max(0, min($candidates) - $now);
    }
    $started = !empty($attemptRow['started_at']) ? strtotime($attemptRow['started_at']) : time();
    return max(0, ($started + (int)$timeLimitSeconds) - $now);
}

// ----- POST: Submit preboard -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_preboard']) && $totalQuestions > 0) {
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCSRFToken($token)) {
        $_SESSION['error'] = 'Invalid request.';
        header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . $attemptId);
        exit;
    }
    $aid = sanitizeInt($_POST['attempt_id'] ?? 0);
    $stmt = mysqli_prepare($conn, "SELECT * FROM preboards_attempts WHERE preboards_attempt_id=? AND user_id=? AND preboards_set_id=? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'iii', $aid, $userId, $setId);
    mysqli_stmt_execute($stmt);
    $att = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if (!$att || $att['status'] !== 'in_progress') {
        $_SESSION['error'] = 'Attempt not found or already submitted.';
        header('Location: student_preboards_view?preboards_subject_id=' . $subjectId);
        exit;
    }
    $attemptId = (int)$att['preboards_attempt_id'];
    // If expired, still allow submission (auto-submit behavior)
    $total = $totalQuestions;
    $countRes = mysqli_query($conn, "SELECT COUNT(DISTINCT preboards_question_id) AS cnt FROM preboards_answers WHERE preboards_attempt_id=".(int)$attemptId);
    $answered = $countRes ? (int)mysqli_fetch_assoc($countRes)['cnt'] : 0;
    $correctRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM preboards_answers WHERE preboards_attempt_id=".(int)$attemptId." AND is_correct=1");
    $correct = $correctRes ? (int)mysqli_fetch_assoc($correctRes)['cnt'] : 0;
    $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;
    $submittedAt = date('Y-m-d H:i:s');
    $upd = mysqli_prepare($conn, "UPDATE preboards_attempts SET status='submitted', score=?, correct_count=?, total_count=?, submitted_at=? WHERE preboards_attempt_id=? AND user_id=?");
    mysqli_stmt_bind_param($upd, 'diisii', $score, $correct, $total, $submittedAt, $attemptId, $userId);
    mysqli_stmt_execute($upd);
    mysqli_stmt_close($upd);
    require_once __DIR__ . '/includes/student_activity.php';
    student_activity_log_event($conn, (int) $userId, 'preboard_submitted', [
        'subject_id' => (int) $subjectId,
        'attempt_id' => (int) $attemptId,
        'page_key' => 'student_take_preboard',
        'page_title' => 'Preboard submitted',
        'meta' => ['set_id' => (int) $setId, 'score' => $score],
    ]);
    $_SESSION['preboard_result'] = ['set_id' => $setId, 'subject_id' => $subjectId, 'attempt_id' => $attemptId, 'score' => $score, 'correct' => $correct, 'total' => $total, 'answered' => $answered];
    header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&result=1');
    exit;
}

// ----- Result view -----
$showResult = isset($_GET['result']) && isset($_SESSION['preboard_result']) && (int)($_SESSION['preboard_result']['set_id'] ?? 0) === $setId;
$result = $showResult ? $_SESSION['preboard_result'] : null;
if ($showResult) unset($_SESSION['preboard_result']);

// Persistent review mode (does not rely on session)
$reviewMode = (isset($_GET['review']) && (int)$_GET['review'] === 1 && $attemptId > 0);
if ($reviewMode && $userId) {
    $stmt = mysqli_prepare($conn, "SELECT * FROM preboards_attempts WHERE preboards_attempt_id=? AND user_id=? AND preboards_set_id=? AND status='submitted' LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'iii', $attemptId, $userId, $setId);
    mysqli_stmt_execute($stmt);
    $att = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($att) {
        $showResult = true;
        $result = [
            'set_id' => $setId,
            'subject_id' => $subjectId,
            'attempt_id' => (int)$att['preboards_attempt_id'],
            'score' => (float)($att['score'] ?? 0),
            'correct' => (int)($att['correct_count'] ?? 0),
            'total' => (int)($att['total_count'] ?? 0),
        ];
    } else {
        $_SESSION['error'] = 'Review not available.';
        header('Location: student_preboards_view?preboards_subject_id=' . $subjectId);
        exit;
    }
}

// ----- Load or create attempt -----
$attempt = null;
$savedAnswers = [];
$remainingSeconds = 0;
// For result view: load review questions with answers from submitted attempt
$reviewQuestions = [];
$attemptHistory = [];
if ($showResult && $result && $userId) {
    // Load attempt history (all submitted attempts for this set)
    $histRes = mysqli_query($conn, "SELECT preboards_attempt_id, attempt_no, score, correct_count, total_count, submitted_at
      FROM preboards_attempts
      WHERE user_id=" . (int)$userId . " AND preboards_set_id=" . (int)$setId . " AND status='submitted'
      ORDER BY attempt_no DESC, preboards_attempt_id DESC");
    if ($histRes) {
        while ($hr = mysqli_fetch_assoc($histRes)) {
            $attemptHistory[] = $hr;
        }
    }

    $aid = (int)($result['attempt_id'] ?? 0);
    if ($aid > 0) {
        // Ensure attempt belongs to user and set
        $stmt = mysqli_prepare($conn, "SELECT preboards_attempt_id FROM preboards_attempts WHERE preboards_attempt_id=? AND user_id=? AND preboards_set_id=? AND status='submitted' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $aid, $userId, $setId);
        mysqli_stmt_execute($stmt);
        $ok = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($ok) {
            $qRes = mysqli_query($conn, "SELECT pq.*, pa.selected_answer, pa.is_correct
              FROM preboards_questions pq
              LEFT JOIN preboards_answers pa
                ON pa.preboards_question_id=pq.preboards_question_id
               AND pa.preboards_attempt_id=".(int)$aid."
              WHERE pq.preboards_set_id=".(int)$setId."
              ORDER BY pq.sort_order ASC, pq.preboards_question_id ASC");
            if ($qRes) { while ($r = mysqli_fetch_assoc($qRes)) $reviewQuestions[] = $r; }
        }
    }
}

if ($userId && $totalQuestions > 0 && !$showResult) {
    // If attempt_id missing, resume existing in_progress attempt for this set
    if ($attemptId <= 0) {
        $stmt = mysqli_prepare($conn, "SELECT preboards_attempt_id FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? AND status='in_progress' ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $userId, $setId);
        mysqli_stmt_execute($stmt);
        $resume = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($resume) {
            header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . (int)$resume['preboards_attempt_id']);
            exit;
        }
    }
    if ($attemptId > 0) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM preboards_attempts WHERE preboards_attempt_id=? AND user_id=? AND preboards_set_id=? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $attemptId, $userId, $setId);
        mysqli_stmt_execute($stmt);
        $attempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    }
    if (!$attempt) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $userId, $setId);
        mysqli_stmt_execute($stmt);
        $attempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
    }

    if ($attempt && $attempt['status'] === 'submitted') {
        // Allow retake only if there is an unused retake token.
        $tok = mysqli_prepare($conn, "SELECT preboards_retake_token_id FROM preboards_retake_tokens WHERE user_id=? AND preboards_set_id=? AND used_at IS NULL ORDER BY preboards_retake_token_id ASC LIMIT 1");
        mysqli_stmt_bind_param($tok, 'ii', $userId, $setId);
        mysqli_stmt_execute($tok);
        $tokenRow = mysqli_fetch_assoc(mysqli_stmt_get_result($tok));
        mysqli_stmt_close($tok);
        if (!$tokenRow) {
            header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . (int)$attempt['preboards_attempt_id'] . '&review=1');
            exit;
        }
        // token exists: create a new attempt (attempt_no = last + 1) and mark token used
        $lastNo = (int)($attempt['attempt_no'] ?? 1);
        $newNo = max(1, $lastNo + 1);
        $now = time();
        $startedAt = date('Y-m-d H:i:s', $now);
        $expiresAt = preboards_attempt_compute_expires_at($setRow, $now);
        mysqli_begin_transaction($conn);
        try {
            $useAt = date('Y-m-d H:i:s');
            $updTok = mysqli_prepare($conn, "UPDATE preboards_retake_tokens SET used_at=? WHERE preboards_retake_token_id=? AND user_id=? AND preboards_set_id=? AND used_at IS NULL");
            $tokId = (int)$tokenRow['preboards_retake_token_id'];
            mysqli_stmt_bind_param($updTok, 'siii', $useAt, $tokId, $userId, $setId);
            mysqli_stmt_execute($updTok);
            $affected = mysqli_stmt_affected_rows($updTok);
            mysqli_stmt_close($updTok);
            if ($affected < 1) {
                throw new Exception('Token already used');
            }

            $ins = mysqli_prepare($conn, "INSERT INTO preboards_attempts (user_id, preboards_set_id, attempt_no, started_at, expires_at, status) VALUES (?, ?, ?, ?, ?, 'in_progress')");
            mysqli_stmt_bind_param($ins, 'iiiss', $userId, $setId, $newNo, $startedAt, $expiresAt);
            mysqli_stmt_execute($ins);
            $newAttemptId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($ins);

            mysqli_commit($conn);
            require_once __DIR__ . '/includes/student_activity.php';
            student_activity_log_event($conn, (int) $userId, 'preboard_started', [
                'subject_id' => (int) $subjectId,
                'attempt_id' => (int) $newAttemptId,
                'page_key' => 'student_take_preboard',
                'page_title' => 'Preboard started',
                'meta' => ['set_id' => (int) $setId],
            ]);
            header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . $newAttemptId);
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $_SESSION['error'] = 'Could not start retake. Please try again.';
            header('Location: student_preboards_view?preboards_subject_id=' . $subjectId);
            exit;
        }
    }

    if (!$attempt) {
        $now = time();
        $startedAt = date('Y-m-d H:i:s', $now);
        $expiresAt = preboards_attempt_compute_expires_at($setRow, $now);
        // If set is locked and access was granted, consume the one-time grant atomically with attempt creation.
        $isOpenNow = preboards_set_is_open_for_students($setRow);
        if (!$isOpenNow) {
            mysqli_begin_transaction($conn);
            try {
                $useAt = date('Y-m-d H:i:s');
                $updAcc = mysqli_prepare($conn, "UPDATE preboards_set_access SET used_at=? WHERE user_id=? AND preboards_set_id=? AND used_at IS NULL AND revoked_at IS NULL");
                mysqli_stmt_bind_param($updAcc, 'sii', $useAt, $userId, $setId);
                mysqli_stmt_execute($updAcc);
                $accAffected = mysqli_stmt_affected_rows($updAcc);
                mysqli_stmt_close($updAcc);
                if ($accAffected < 1) {
                    throw new Exception('No unused access grant');
                }

                $stmt = mysqli_prepare($conn, "INSERT INTO preboards_attempts (user_id, preboards_set_id, attempt_no, started_at, expires_at, status) VALUES (?, ?, 1, ?, ?, 'in_progress')");
                mysqli_stmt_bind_param($stmt, 'iiss', $userId, $setId, $startedAt, $expiresAt);
                mysqli_stmt_execute($stmt);
                $attemptId = (int)mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);

                mysqli_commit($conn);
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $_SESSION['error'] = 'This set is currently locked.';
                header('Location: student_preboards_view?preboards_subject_id=' . $subjectId);
                exit;
            }
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO preboards_attempts (user_id, preboards_set_id, attempt_no, started_at, expires_at, status) VALUES (?, ?, 1, ?, ?, 'in_progress')");
            mysqli_stmt_bind_param($stmt, 'iiss', $userId, $setId, $startedAt, $expiresAt);
            mysqli_stmt_execute($stmt);
            $attemptId = (int)mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);
        }
        if ($attemptId > 0) {
            require_once __DIR__ . '/includes/student_activity.php';
            student_activity_log_event($conn, (int) $userId, 'preboard_started', [
                'subject_id' => (int) $subjectId,
                'attempt_id' => (int) $attemptId,
                'page_key' => 'student_take_preboard',
                'page_title' => 'Preboard started',
                'meta' => ['set_id' => (int) $setId],
            ]);
            header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&attempt_id=' . $attemptId);
            exit;
        }
    } else {
        $attemptId = (int)$attempt['preboards_attempt_id'];
        preboards_attempt_sync_expires_at($conn, $setRow, $attempt);
        $stmt = mysqli_prepare($conn, "SELECT * FROM preboards_attempts WHERE preboards_attempt_id=? AND user_id=? AND preboards_set_id=? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'iii', $attemptId, $userId, $setId);
        mysqli_stmt_execute($stmt);
        $attempt = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $remainingSeconds = preboards_remaining_seconds($attempt, $setRow, $timeLimitSeconds);
        // Auto-submit if time expired (server side)
        if ($remainingSeconds <= 0 && $attempt['status'] === 'in_progress') {
            $countRes = mysqli_query($conn, "SELECT COUNT(DISTINCT preboards_question_id) AS cnt FROM preboards_answers WHERE preboards_attempt_id=".(int)$attemptId);
            $answered = $countRes ? (int)mysqli_fetch_assoc($countRes)['cnt'] : 0;
            $correctRes = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM preboards_answers WHERE preboards_attempt_id=".(int)$attemptId." AND is_correct=1");
            $correct = $correctRes ? (int)mysqli_fetch_assoc($correctRes)['cnt'] : 0;
            $total = $totalQuestions;
            $score = $total > 0 ? round(($correct / $total) * 100, 2) : 0;
            $submittedAt = date('Y-m-d H:i:s');
            $upd = mysqli_prepare($conn, "UPDATE preboards_attempts SET status='submitted', score=?, correct_count=?, total_count=?, submitted_at=? WHERE preboards_attempt_id=? AND user_id=?");
            mysqli_stmt_bind_param($upd, 'diisii', $score, $correct, $total, $submittedAt, $attemptId, $userId);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            $_SESSION['preboard_result'] = ['set_id' => $setId, 'subject_id' => $subjectId, 'attempt_id' => $attemptId, 'score' => $score, 'correct' => $correct, 'total' => $total, 'answered' => $answered];
            header('Location: student_take_preboard?preboards_set_id=' . $setId . '&preboards_subject_id=' . $subjectId . '&result=1');
            exit;
        }
        $ar = mysqli_query($conn, "SELECT preboards_question_id, selected_answer FROM preboards_answers WHERE preboards_attempt_id=".(int)$attemptId);
        if ($ar) {
            while ($a = mysqli_fetch_assoc($ar)) {
                $savedAnswers[(int)$a['preboards_question_id']] = $a['selected_answer'];
            }
        }
    }
}

function get_preboard_choices($q) {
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

$pageTitle = 'Preboard - ' . ($setRow['subject_name'] ?? '') . ' Set ' . ($setRow['set_label'] ?? '');
$csrf = generateCSRFToken();
$backUrl = 'student_preboards_view?preboards_subject_id=' . $subjectId;
$timeLimitLabel = formatTimeLimitSeconds($timeLimitSeconds);
$preboardScheduleWindowLabel = '';
if (preboards_set_uses_schedule($setRow)) {
    $opensRaw = trim((string)($setRow['opens_at'] ?? ''));
    $closesRaw = trim((string)($setRow['closes_at'] ?? ''));
    if ($opensRaw !== '' && $closesRaw !== '') {
        $opensTs = strtotime($opensRaw);
        $closesTs = strtotime($closesRaw);
        if ($opensTs && $closesTs) {
            $preboardScheduleWindowLabel = date('M j, g:i A', $opensTs) . ' - ' . date('g:i A', $closesTs);
        }
    }
}
$preboardExamActive = (
    $totalQuestions > 0
    && $attemptId > 0
    && !$showResult
    && !$reviewMode
    && !empty($attempt)
    && ($attempt['status'] ?? '') === 'in_progress'
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    <?php
      // Reuse the exact exam UI styles from the quiz page for pixel-identical layout.
      // (Kept inline like student_take_quiz to avoid path/version drift.)
      include __DIR__ . '/includes/_exam_ui_styles_inline.php';
    ?>
  </style>
  <style>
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
      border: 1px solid #cbd5e1;
      padding: 0.4rem 0.55rem;
      vertical-align: top;
    }
    .exam-question-text thead th,
    .exam-choice-text thead th,
    .quiz-rich-text thead th {
      background: #f8fafc;
      font-weight: 700;
    }
    body.preboard-exam-locked #app-sidebar {
      pointer-events: none !important;
      user-select: none;
      opacity: 0.65;
    }
    body.preboard-exam-locked #app-sidebar .app-shell-nav-link,
    body.preboard-exam-locked #app-sidebar a,
    body.preboard-exam-locked #app-sidebar button {
      cursor: not-allowed !important;
    }
    html {
      scroll-behavior: auto !important;
    }
    .exam-layout {
      display: grid !important;
      grid-template-columns: minmax(0, 1fr) 280px !important;
      gap: 1.5rem !important;
      align-items: start !important;
      width: 100% !important;
      box-sizing: border-box !important;
    }
    @media (max-width: 900px) {
      .exam-layout {
        grid-template-columns: minmax(0, 1fr) !important;
      }
      .exam-sidebar {
        order: -1 !important;
      }
    }
    .exam-main,
    .exam-sidebar {
      min-width: 0 !important;
      max-width: 100% !important;
      width: 100% !important;
      position: static !important;
      top: auto !important;
      box-sizing: border-box !important;
    }
    .exam-question-card,
    .exam-sidebar-card,
    .exam-nav-card {
      background: #ffffff !important;
      border: 1px solid #e2e8f0 !important;
      border-radius: 16px !important;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
      overflow: hidden !important;
      box-sizing: border-box !important;
      max-width: 100% !important;
      transition: border-color 0.15s ease !important;
      transform: none !important;
    }
    .exam-nav-card {
      flex-direction: column !important;
      gap: 0.45rem !important;
      padding: 1.25rem 1.5rem !important;
    }
    .exam-timer-circle-wrap {
      width: auto !important;
      height: auto !important;
      margin: 0 !important;
      padding: 1rem 1rem 0.45rem !important;
      border-radius: 0 !important;
      box-shadow: none !important;
      background: transparent !important;
      transition: none !important;
      transform: none !important;
    }
    .exam-timer-circle-value {
      font-size: 1.85rem !important;
      letter-spacing: -0.02em !important;
      transition: none !important;
    }
    .exam-timer-circle-wrap.danger .exam-timer-circle-inner {
      animation: none !important;
    }
    .preboard-exam-watermark {
      z-index: 90 !important;
    }
    .exam-page-container-result {
      padding-top: 0 !important;
      margin-top: 0 !important;
    }
    .quiz-history-wrap {
      background: #ffffff !important;
      border: 1px solid #e2e8f0 !important;
      border-radius: 16px !important;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04) !important;
      overflow: hidden !important;
    }
    .quiz-history-toggle {
      width: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
      padding: 1.125rem 1.5rem;
      background: #ffffff;
      color: #0f172a;
      border: 0;
      font-size: 0.9375rem;
      font-weight: 700;
      cursor: pointer;
      text-align: left;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .quiz-history-toggle:hover {
      background: #f8fafc;
      color: #1F58C3;
    }
    .quiz-history-toggle i.bi-chevron-down {
      transition: transform 0.2s ease;
      flex-shrink: 0;
    }
    .quiz-history-wrap.open .quiz-history-toggle i.bi-chevron-down {
      transform: rotate(180deg);
    }
    .quiz-history-body {
      display: none;
    }
    .quiz-history-wrap.open .quiz-history-body {
      display: block;
    }
    .attempt-head-title {
      font-weight: 700;
      color: #0f172a;
      font-size: 0.875rem;
    }
    .attempt-meta-grid {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.75rem 1rem;
      font-size: 0.8125rem;
    }
    @media (max-width: 640px) {
      .attempt-meta-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    .attempt-meta-item {
      display: flex;
      flex-direction: column;
      gap: 0.15rem;
      min-width: 0;
    }
    .attempt-meta-label {
      color: #64748b;
      font-size: 0.6875rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.04em;
    }
    .attempt-meta-value {
      color: #0f172a;
      font-weight: 600;
      word-break: break-word;
    }
    .quiz-history-score-pass { color: #059669 !important; }
    .quiz-history-score-fail { color: #dc2626 !important; }
    .review-correct-choice {
      background: #f0fdf4 !important;
      border-color: #059669 !important;
    }
    .review-correct-label {
      color: #059669 !important;
      font-weight: 600 !important;
    } 
    .exam-choice:hover,
    .exam-choice:active,
    .exam-q-list a:hover {
      transform: none !important;
    }
    .exam-choices {
      gap: 0.55rem !important;
    }
    .exam-choice {
      position: relative !important;
      padding: 0.65rem 0.95rem !important;
      min-height: 2.65rem !important;
      gap: 0.7rem !important;
      border-radius: 10px !important;
      max-width: 100% !important;
      box-sizing: border-box !important;
      overflow-wrap: anywhere !important;
    }
    .exam-choice-letter {
      width: 1.75rem !important;
      height: 1.75rem !important;
      font-size: 0.8125rem !important;
    }
    .exam-choice-text {
      font-size: 0.875rem !important;
      line-height: 1.45 !important;
    }
    .exam-choice input[type="radio"] {
      position: absolute !important;
      inset: 0 !important;
      width: 100% !important;
      height: 100% !important;
      opacity: 0 !important;
      margin: 0 !important;
      padding: 0 !important;
      pointer-events: none !important;
      clip: auto !important;
    }
    .exam-choice.selected .exam-choice-letter {
      background: #059669 !important;
      color: #ffffff !important;
      border-color: #059669 !important;
    }
    .exam-choice .exam-choice-check {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      line-height: 1 !important;
    }
    .exam-choice .exam-choice-check i {
      display: inline-flex !important;
      align-items: center !important;
      justify-content: center !important;
      line-height: 1 !important;
      font-size: 1rem !important;
    }
    body.preboard-exam-locked #studentTopbarRoot {
      pointer-events: none !important;
      user-select: none;
      opacity: 0.92;
    }
    body.preboard-exam-locked #sidebar-backdrop {
      pointer-events: none !important;
    }
    .preboard-shell-locked-note {
      display: flex;
      align-items: center;
      gap: 0.45rem;
      margin: 0 1rem 0.75rem;
      padding: 0.55rem 0.85rem;
      border-radius: 0.65rem;
      border: 1px dashed rgba(248, 113, 113, 0.45);
      background: rgba(254, 242, 242, 0.75);
      color: #b91c1c;
      font-size: 0.78rem;
      font-weight: 700;
    }
    .preboard-motivation-banner {
      display: flex;
      align-items: center;
      gap: 0.65rem;
      margin: 0 1rem 1rem;
      padding: 0.8rem 1rem;
      border-radius: 0.85rem;
      border: 1px solid rgba(59, 130, 246, 0.28);
      background: linear-gradient(135deg, #eff6ff 0%, #f0f9ff 55%, #ecfeff 100%);
      color: #1e3a8a;
      font-size: 0.9rem;
      font-weight: 700;
      line-height: 1.45;
      box-shadow: 0 8px 24px -16px rgba(37, 99, 235, 0.45);
      transform: translateY(8px);
      opacity: 0;
      transition: opacity 0.35s ease, transform 0.35s ease;
    }
    .preboard-motivation-banner.is-visible {
      opacity: 1;
      transform: translateY(0);
    }
    .preboard-motivation-banner__icon {
      flex-shrink: 0;
      width: 2.25rem;
      height: 2.25rem;
      border-radius: 0.65rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(135deg, #2563eb, #0ea5e9);
      color: #fff;
      font-size: 1.1rem;
      box-shadow: 0 6px 16px -8px rgba(37, 99, 235, 0.65);
    }
    .preboard-motivation-banner--urgent {
      border-color: rgba(245, 158, 11, 0.45);
      background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
      color: #92400e;
    }
    .preboard-motivation-banner--urgent .preboard-motivation-banner__icon {
      background: linear-gradient(135deg, #d97706, #f59e0b);
    }
    .preboard-motivation-banner--final {
      border-color: rgba(16, 185, 129, 0.4);
      background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
      color: #065f46;
    }
    .preboard-motivation-banner--final .preboard-motivation-banner__icon {
      background: linear-gradient(135deg, #059669, #10b981);
    }
    html[data-student-theme="dark"] .preboard-motivation-banner {
      background: var(--student-primary-soft, rgba(59, 159, 217, 0.18));
      border-color: var(--student-border, rgba(148, 183, 255, 0.14));
      color: var(--student-text, #f4f7fb);
      box-shadow: var(--student-shadow-sm);
    }
    html[data-student-theme="dark"] .preboard-motivation-banner--urgent {
      background: rgba(245, 158, 11, 0.14);
      border-color: rgba(245, 158, 11, 0.35);
      color: #fbbf24;
    }
    html[data-student-theme="dark"] .preboard-motivation-banner--final {
      background: rgba(34, 197, 94, 0.14);
      border-color: rgba(34, 197, 94, 0.35);
      color: #4ade80;
    }
    html[data-student-theme="dark"] .review-correct-choice {
      background: rgba(34, 197, 94, 0.16) !important;
      border: 2px solid var(--exam-success) !important;
      box-shadow: 0 0 0 2px rgba(34, 197, 94, 0.25);
      color: var(--exam-text) !important;
    }
    html[data-student-theme="dark"] .quiz-history-toggle {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    .preboard-privacy-shield {
      position: fixed;
      inset: 0;
      z-index: 1350;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
      background: rgba(15, 23, 42, 0.92);
      backdrop-filter: blur(22px);
      -webkit-backdrop-filter: blur(22px);
    }
    .preboard-privacy-shield.is-active {
      display: flex;
    }
    .preboard-privacy-shield__card {
      max-width: 400px;
      width: 100%;
      text-align: center;
      padding: 1.75rem;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      color: #0f172a;
      box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2);
    }
    .preboard-privacy-shield__card i {
      display: block;
      font-size: 2.15rem;
      line-height: 1;
      color: #dc2626;
      margin-bottom: 0.75rem;
    }
    .preboard-privacy-shield__card h2 {
      margin: 0 0 0.45rem;
      font-size: 1.15rem;
      font-weight: 700;
      color: #0f172a;
    }
    .preboard-privacy-shield__card p {
      margin: 0;
      font-size: 0.875rem;
      line-height: 1.5;
      color: #64748b;
    }
    .preboard-exam-watermark {
      position: fixed;
      inset: 0;
      pointer-events: none;
      z-index: 6;
      overflow: hidden;
    }
    .preboard-exam-watermark span {
      position: absolute;
      font-weight: 800;
      color: rgba(15, 23, 42, 0.06);
      white-space: nowrap;
      user-select: none;
      font-size: clamp(0.95rem, 2.2vw, 1.35rem);
      transform: rotate(-22deg);
    }
    .preboard-exam-watermark span:nth-child(1) { left: 8%; top: 18%; }
    .preboard-exam-watermark span:nth-child(2) { left: 38%; top: 42%; }
    .preboard-exam-watermark span:nth-child(3) { left: 68%; top: 66%; }
    .preboard-exam-watermark span:nth-child(4) { left: 22%; top: 72%; }
    .preboard-exam-notice {
      display: flex;
      align-items: flex-start;
      gap: 0.65rem;
      margin: 0 1rem 1rem;
      padding: 0.75rem 1rem;
      border-radius: 0.75rem;
      border: 1px solid #fecaca;
      background: linear-gradient(135deg, #fff1f2 0%, #fef2f2 100%);
      color: #991b1b;
      font-size: 0.875rem;
      line-height: 1.45;
      font-weight: 600;
    }
    .preboard-exam-notice i {
      font-size: 1.1rem;
      margin-top: 0.1rem;
      flex-shrink: 0;
    }
    .preboard-exam-lock-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.35rem 0.7rem;
      border-radius: 999px;
      background: rgba(254, 226, 226, 0.22);
      border: 1px solid rgba(254, 202, 202, 0.55);
      color: #fecaca;
      font-size: 0.75rem;
      font-weight: 700;
      letter-spacing: 0.02em;
      text-transform: uppercase;
    }
    .quiz-submit-overlay.preboard-rules-overlay {
      z-index: 1450;
    }
    .quiz-submit-overlay.preboard-security-overlay {
      z-index: 1500;
    }
    .quiz-submit-card .preboard-security-list {
      text-align: left;
      margin: 0.75rem 0 0;
      padding-left: 1.1rem;
      color: rgba(226, 232, 240, 0.9);
      font-size: 0.875rem;
      line-height: 1.55;
    }
  </style>
  <style>
    .exam-btn-submit {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
      color: #ffffff !important;
      border: 0 !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25) !important;
    }
    .exam-btn-submit:hover:not(:disabled) {
      filter: brightness(1.04);
    }
  </style>
</head>
<body class="font-sans antialiased exam-protected student-shell-page<?php echo $preboardExamActive ? ' preboard-exam-locked' : ''; ?>">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="w-full ereview-shell-no-fade<?php echo $preboardExamActive ? ' preboard-exam-page-wrap' : ''; ?>" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <?php if (isset($_SESSION['error'])): ?>
      <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-2 text-red-800">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo h($_SESSION['error']); ?></span>
        <?php unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>

    <!-- Flat header matching student_take_quiz.php -->
    <section class="mb-6">
      <header style="display: grid; grid-template-columns: <?php echo $preboardExamActive ? 'minmax(0, 1fr)' : 'auto minmax(0, 1fr)'; ?>; column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: <?php echo $preboardExamActive ? '1' : '2'; ?>; grid-row: 1;">
          <?php echo h($setRow['subject_name']); ?><?php if ($preboardExamActive): ?> &middot; <span class="text-amber-600"><i class="bi bi-lock-fill" aria-hidden="true"></i> Exam locked</span><?php endif; ?>
        </span>
        <?php if (!$preboardExamActive): ?>
        <a href="<?php echo htmlspecialchars($backUrl); ?>" class="exam-leave-link" aria-label="Back">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <?php endif; ?>
        <div style="grid-column: <?php echo $preboardExamActive ? '1' : '2'; ?>; grid-row: 2; min-width: 0; display: inline-flex; align-items: flex-start; gap: 0.4rem; flex-wrap: wrap;">
          <h1 class="text-2xl sm:text-4xl font-extrabold m-0 tracking-tight inline-block" style="line-height: 1.12; background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">
            <?php echo h($setRow['title'] ?: ('Set ' . ($setRow['set_label'] ?? ''))); ?>
          </h1>
          <?php if ($preboardExamActive): ?>
          <span class="pb-rules-tip-wrap" style="position: relative; display: inline-flex; align-items: center; margin-top: 0.1rem;">
            <button type="button" class="pb-rules-tip-btn" id="pbRulesTipBtn" aria-label="Exam instructions" aria-expanded="false" aria-controls="pbRulesTipBox">?</button>
            <div class="pb-rules-tip-box" id="pbRulesTipBox" role="tooltip">
              <div style="font-size: 0.7rem; font-weight: 800; letter-spacing: 0.06em; text-transform: uppercase; color: #1F58C3; margin-bottom: 0.45rem; display: flex; align-items: center; gap: 0.35rem;">
                <i class="bi bi-shield-lock-fill" aria-hidden="true"></i> Exam Instructions
              </div>
              <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.35rem; font-size: 0.78rem; color: #475569; line-height: 1.45;">
                <li style="display: flex; align-items: flex-start; gap: 0.4rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Screenshots and screen recording are <strong>not allowed</strong>.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.4rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>You cannot go back or leave this page until you submit.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.4rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Switching tabs, windows, or apps is monitored.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.4rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Your timer keeps running &mdash; submit before time expires.</span></li>
              </ul>
            </div>
          </span>
          <?php endif; ?>
        </div>
        <p class="text-sm text-slate-500 mt-1 mb-0" style="grid-column: <?php echo $preboardExamActive ? '1' : '2'; ?>; grid-row: 3; display: flex; flex-wrap: wrap; align-items: center; gap: 0.25rem 0.55rem;">
          <?php if ($showResult && $result):
            $hdrScore = (float)($result['score'] ?? 0);
            $hdrPassed = $hdrScore >= 50;
            $hdrAttemptNo = 1;
            foreach ($attemptHistory as $ah) {
              if ((int)($ah['preboards_attempt_id'] ?? 0) === (int)($result['attempt_id'] ?? 0)) {
                $hdrAttemptNo = (int)($ah['attempt_no'] ?? 1);
                break;
              }
            }
          ?>
            <span style="display: inline-flex; align-items: center; gap: 0.35rem; font-weight: 700; color: <?php echo $hdrPassed ? '#059669' : '#dc2626'; ?>;"><i class="bi <?php echo $hdrPassed ? 'bi-check-circle-fill' : 'bi-x-circle-fill'; ?>" aria-hidden="true"></i> <?php echo number_format($hdrScore, 0); ?>%</span>
            <span aria-hidden="true" style="color: #cbd5e1;">&middot;</span>
            <span style="display: inline-flex; align-items: center; gap: 0.35rem;"><i class="bi bi-list-check text-[#1F58C3]" aria-hidden="true"></i> <?php echo (int)($result['correct'] ?? 0); ?> / <?php echo (int)($result['total'] ?? 0); ?> correct</span>
            <span aria-hidden="true" style="color: #cbd5e1;">&middot;</span>
            <span style="display: inline-flex; align-items: center; gap: 0.35rem;"><i class="bi bi-clock-history text-[#1F58C3]" aria-hidden="true"></i> Attempt #<?php echo $hdrAttemptNo; ?></span>
          <?php else: ?>
            <span style="display: inline-flex; align-items: center; gap: 0.3rem;"><i class="bi bi-list-ol text-[#1F58C3]" aria-hidden="true"></i> <?php echo (int)$totalQuestions; ?> <?php echo $totalQuestions === 1 ? 'question' : 'questions'; ?></span>
            <span aria-hidden="true" style="color: #cbd5e1;">&middot;</span>
            <span style="display: inline-flex; align-items: center; gap: 0.3rem;"><i class="bi bi-clock text-[#1F58C3]" aria-hidden="true"></i> <?php echo h($timeLimitLabel); ?><?php if ($preboardScheduleWindowLabel !== ''): ?> (<?php echo h($preboardScheduleWindowLabel); ?>)<?php endif; ?></span>
          <?php endif; ?>
        </p>
      </header>
    </section>

    <style>
      .pb-rules-tip-btn {
        position: relative;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.05rem;
        height: 1.05rem;
        margin: 0;
        padding: 0;
        border: 1px solid rgba(31, 88, 195, 0.42);
        border-radius: 999px;
        background: transparent;
        color: #1F58C3;
        font-size: 0.625rem;
        font-weight: 700;
        font-family: inherit;
        line-height: 1;
        cursor: help;
        flex-shrink: 0;
        transition: border-color 0.15s ease, background 0.15s ease;
      }
      .pb-rules-tip-btn:hover,
      .pb-rules-tip-btn:focus-visible,
      .pb-rules-tip-wrap.is-open .pb-rules-tip-btn {
        border-color: rgba(31, 88, 195, 0.75);
        background: rgba(31, 88, 195, 0.06);
        outline: none;
      }
      .pb-rules-tip-box {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: min(320px, 88vw);
        padding: 0.85rem 0.95rem;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        box-shadow: 0 14px 32px rgba(15, 23, 42, 0.16);
        z-index: 100040;
        text-align: left;
      }
      .pb-rules-tip-box.is-visible {
        display: block;
      }
    </style>
    <script>
      (function() {
        var btn = document.getElementById('pbRulesTipBtn');
        var box = document.getElementById('pbRulesTipBox');
        var wrap = btn ? btn.closest('.pb-rules-tip-wrap') : null;
        if (!btn || !box || !wrap) return;
        if (box.parentNode !== document.body) document.body.appendChild(box);
        var pinned = false;
        var hideTimer = null;
        function positionBox() {
          var r = btn.getBoundingClientRect();
          var w = Math.min(320, window.innerWidth * 0.88);
          var left = Math.min(Math.max(12, r.left), Math.max(12, window.innerWidth - w - 12));
          box.style.top = (r.bottom + 8) + 'px';
          box.style.left = left + 'px';
        }
        function showBox() {
          clearTimeout(hideTimer);
          positionBox();
          box.classList.add('is-visible');
          btn.setAttribute('aria-expanded', 'true');
        }
        function hideBox(force) {
          if (pinned && !force) return;
          clearTimeout(hideTimer);
          hideTimer = setTimeout(function() {
            if (pinned && !force) return;
            box.classList.remove('is-visible');
            btn.setAttribute('aria-expanded', 'false');
          }, force ? 0 : 120);
        }
        btn.addEventListener('mouseenter', showBox);
        btn.addEventListener('focus', showBox);
        btn.addEventListener('mouseleave', function() { hideBox(false); });
        btn.addEventListener('blur', function() { hideBox(false); });
        box.addEventListener('mouseenter', showBox);
        box.addEventListener('mouseleave', function() { hideBox(false); });
        btn.addEventListener('click', function(e) {
          e.stopPropagation();
          pinned = !pinned;
          wrap.classList.toggle('is-open', pinned);
          if (pinned) showBox();
          else hideBox(true);
        });
        document.addEventListener('click', function(e) {
          if (!wrap.contains(e.target) && !box.contains(e.target)) {
            pinned = false;
            wrap.classList.remove('is-open');
            hideBox(true);
          }
        });
        window.addEventListener('scroll', function() { if (box.classList.contains('is-visible')) positionBox(); }, true);
        window.addEventListener('resize', function() { if (box.classList.contains('is-visible')) positionBox(); });
      })();
    </script>

    <?php if ($showResult && $result): ?>
      <div class="exam-page-container exam-page-container-result">
        <div class="exam-result-inner">
          <?php if (!empty($attemptHistory)): ?>
          <div class="quiz-history-wrap w-full mb-5" id="quizHistoryWrap">
            <button type="button" class="quiz-history-toggle" id="quizHistoryToggle" aria-expanded="false">
              <span><i class="bi bi-clock-history mr-2 text-[#1F58C3]" aria-hidden="true"></i>Preboard History</span>
              <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="quiz-history-body" style="padding: 0 !important; border-top: 1px solid #e2e8f0;">
              <div style="display: flex; flex-direction: column;">
                <?php foreach ($attemptHistory as $idx => $h):
                  $hid = (int)($h['preboards_attempt_id'] ?? 0);
                  $hno = (int)($h['attempt_no'] ?? 1);
                  $hScore = (float)($h['score'] ?? 0);
                  $hScoreClass = $hScore >= 50 ? 'quiz-history-score-pass' : 'quiz-history-score-fail';
                  $hDateStr = !empty($h['submitted_at']) ? date('M j, Y g:i A', strtotime($h['submitted_at'])) : '-';
                  $isCurrent = ($hid === (int)($result['attempt_id'] ?? 0));
                ?>
                <div style="padding: 1rem 1.25rem; <?php echo $idx > 0 ? 'border-top: 1px solid #e2e8f0;' : ''; ?>">
                  <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.45rem;">
                    <div class="attempt-head-title">Attempt <?php echo $hno; ?></div>
                    <?php if (count($attemptHistory) > 1 && !$isCurrent): ?>
                      <a href="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo $subjectId; ?>&attempt_id=<?php echo $hid; ?>&review=1" class="text-xs font-semibold text-[#1F58C3] hover:underline no-underline">View attempt</a>
                    <?php elseif ($isCurrent && count($attemptHistory) > 1): ?>
                      <span class="text-xs font-semibold text-slate-500">Current</span>
                    <?php endif; ?>
                  </div>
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
                      <span class="attempt-meta-value"><?php echo (int)($h['correct_count'] ?? 0); ?> / <?php echo (int)($h['total_count'] ?? 0); ?></span>
                    </div>
                  </div>
                </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <script>
            (function() {
              var wrap = document.getElementById('quizHistoryWrap');
              var btn = document.getElementById('quizHistoryToggle');
              if (!wrap || !btn) return;
              btn.addEventListener('click', function() {
                var open = wrap.classList.toggle('open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
              });
            })();
          </script>
          <?php endif; ?>

          <div class="exam-question-card w-full mb-5" id="reviewAnswers">
            <h3 class="text-lg font-bold text-[#1e293b] mb-4"><i class="bi bi-journal-text text-[#1F58C3] mr-2" aria-hidden="true"></i>Review answers</h3>
            <?php if (!empty($reviewQuestions)): ?>
              <p class="text-[#64748b] text-sm mb-4">Review each question, your answer, and the correct answer below.</p>
              <div class="space-y-5">
                <?php foreach ($reviewQuestions as $i => $q): ?>
                  <?php
                    $choices = get_preboard_choices($q);
                    $sel = $q['selected_answer'] ?? '';
                    $correctAns = $q['correct_answer'] ?? '';
                    $isCorrect = !empty($q['is_correct']);
                  ?>
                  <div class="border rounded-xl p-5 <?php echo $isCorrect ? 'review-item-correct' : 'review-item-wrong'; ?>">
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
                          <span class="flex-shrink-0 w-7 h-7 rounded-full flex items-center justify-center text-sm font-bold review-choice-letter <?php echo $isCorrectChoice ? 'bg-[#059669] text-white' : ($isYourAnswer && !$isCorrect ? 'bg-[#dc2626] text-white' : 'bg-[#e2e8f0] text-[#64748b]'); ?>"><?php echo h($letter); ?></span>
                          <div class="text-[#1e293b] flex-1 quiz-rich-text"><?php echo renderQuizRichText($choiceText); ?></div>
                          <?php if ($isYourAnswer && $isCorrectChoice): ?>
                            <span class="ml-auto review-correct-label text-sm shrink-0"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Your answer &middot; Correct</span>
                          <?php elseif ($isCorrectChoice): ?>
                            <span class="ml-auto review-correct-label text-sm shrink-0"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Correct answer</span>
                          <?php elseif ($isYourAnswer): ?>
                            <span class="ml-auto text-[#dc2626] font-semibold text-sm shrink-0"><i class="bi bi-x-circle-fill" aria-hidden="true"></i> Your answer &middot; Wrong</span>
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
              <p class="text-sm text-slate-500 m-0">No review items available for this attempt.</p>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php elseif ($totalQuestions > 0 && $attemptId > 0): ?>
      <?php
        $answeredCount = 0;
        $questionIds = [];
        foreach ($questions as $qq) {
          $qid = (int)$qq['preboards_question_id'];
          $questionIds[] = $qid;
          if (isset($savedAnswers[$qid]) && $savedAnswers[$qid] !== '') $answeredCount++;
        }
        $allAnswered = ($totalQuestions > 0 && $answeredCount >= $totalQuestions);
        $remainingSeconds = (int)$remainingSeconds;
        $min = floor($remainingSeconds / 60);
        $sec = $remainingSeconds % 60;
        $timerDisplay = $remainingSeconds >= 3600
          ? sprintf('%d:%02d:%02d', floor($remainingSeconds / 3600), (int)($remainingSeconds / 60) % 60, $sec)
          : sprintf('%02d:%02d', $min, $sec);
      ?>
      <div class="exam-page-container">
      <div class="exam-layout exam-protected">
        <div class="exam-main">
      <?php foreach ($questions as $idx => $q): $num = $idx + 1; ?>
      <div class="exam-question-card" id="q<?php echo $num; ?>">
        <div class="exam-question-label">Question <?php echo $num; ?> of <?php echo $totalQuestions; ?></div>
        <div class="exam-question-text mb-6"><?php echo renderQuizRichText($q['question_text']); ?></div>
        <div class="exam-choices">
          <?php $choices = get_preboard_choices($q); foreach ($choices as $letter => $choiceText): ?>
            <?php $isSelected = (isset($savedAnswers[(int)$q['preboards_question_id']]) && $savedAnswers[(int)$q['preboards_question_id']] === $letter); ?>
            <label class="exam-choice <?php echo $isSelected ? 'selected' : ''; ?>">
              <input type="radio" name="answer_<?php echo (int)$q['preboards_question_id']; ?>" value="<?php echo $letter; ?>" class="sr-only" data-question-id="<?php echo (int)$q['preboards_question_id']; ?>"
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
        <form method="POST" id="submitForm" action="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo $subjectId; ?>" class="w-full">
          <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
          <input type="hidden" name="submit_preboard" value="1">
          <input type="hidden" name="attempt_id" value="<?php echo $attemptId; ?>">
          <button type="submit" id="submitQuizBtn" class="exam-btn-submit w-full justify-center" <?php echo $allAnswered ? '' : 'disabled'; ?>>
            <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
            Submit Answers
          </button>
        </form>
        <p class="text-xs text-[#64748b] m-0">No retake after submission.</p>
      </div>
        </div>

        <aside class="exam-sidebar">
          <div class="exam-sidebar-card mb-4">
            <div class="exam-sidebar-title text-center">Time remaining</div>
            <div class="exam-timer-circle-wrap" id="examTimerCircle" data-remaining="<?php echo $remainingSeconds; ?>" data-total="<?php echo (int)$timeLimitSeconds; ?>">
              <div class="exam-timer-circle-inner">
                <span class="exam-timer-circle-value" id="examTimerCircleValue"><?php echo $timerDisplay; ?></span>
                <span class="exam-timer-circle-label"><?php echo $remainingSeconds >= 3600 ? 'HH : MM : SS' : 'MM : SS'; ?></span>
              </div>
            </div>
            <p class="text-center text-xs text-[#64748b]" style="margin: 0; padding: 0 0.75rem 1rem;">
              <?php if ($preboardScheduleWindowLabel !== ''): ?>
                Window: <?php echo h($preboardScheduleWindowLabel); ?>
              <?php else: ?>
                Limit: <?php echo h(formatTimeLimitSeconds($timeLimitSeconds)); ?>
              <?php endif; ?>
            </p>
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
                  <?php $qIdForN = $questionIds[$n - 1] ?? 0; $answered = isset($savedAnswers[$qIdForN]) && $savedAnswers[$qIdForN] !== ''; ?>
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
      </div><!-- end exam-page-container -->

      <div class="exam-time-warning-toast" id="examTimeWarningToast" aria-live="assertive" role="alert"></div>

      <?php if ($preboardExamActive): ?>
      <div class="preboard-exam-watermark" id="preboardExamWatermark" aria-hidden="true">
        <span>LCRC eReview - Confidential</span>
        <span>LCRC eReview - Confidential</span>
        <span>LCRC eReview - Confidential</span>
        <span>LCRC eReview - Confidential</span>
      </div>
      <div class="quiz-submit-overlay preboard-rules-overlay show" id="preboardExamRulesOverlay" aria-live="assertive" aria-modal="true" role="dialog" style="z-index: 100050 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important; padding: 1rem !important;">
        <div style="position: relative; width: min(520px, 100%); background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2); overflow: hidden; text-align: left;">
          <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0;">
            <div style="min-width: 0;">
              <div style="font-size: 0.7rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;"><?php echo h($setRow['subject_name'] ?? 'PREBOARDS'); ?> &middot; SET <?php echo h($setRow['set_label'] ?? ''); ?></div>
              <h2 style="margin: 0.1rem 0 0; font-size: 1.1rem; font-weight: 700; color: #0f172a; line-height: 1.3;">Preboard Exam Rules</h2>
            </div>
          </div>
          <div style="padding: 1.15rem 1.25rem 1.25rem;">
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; font-size: 0.85rem; color: #475569; margin-bottom: 1rem;">
              <span style="display: inline-flex; align-items: center; gap: 0.4rem;"><i class="bi bi-list-ol text-[#1F58C3]" aria-hidden="true"></i> <?php echo (int)$totalQuestions; ?> <?php echo $totalQuestions === 1 ? 'question' : 'questions'; ?></span>
              <span style="display: inline-flex; align-items: center; gap: 0.4rem;"><i class="bi bi-clock text-[#1F58C3]" aria-hidden="true"></i> <?php echo h($timeLimitLabel); ?></span>
            </div>
            <div style="padding: 0.9rem 1rem; border-radius: 12px; border: 1px solid #e2e8f0; background: #f8fafc; margin-bottom: 1.25rem;">
              <div style="display: flex; align-items: center; gap: 0.45rem; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #1F58C3; margin-bottom: 0.6rem;">
                <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                <span>Instructions</span>
              </div>
              <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.45rem; font-size: 0.82rem; color: #475569;">
                <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Screenshots and screen recording are <strong>not allowed</strong>.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>You cannot go back or leave this page until you submit.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Switching tabs, windows, or apps is monitored.</span></li>
                <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Your timer keeps running &mdash; submit before time expires.</span></li>
              </ul>
            </div>
            <div style="display: flex; flex-wrap: wrap; justify-content: center; gap: 0.6rem;">
              <button type="button" id="preboardExamRulesContinue" class="px-6 py-2.5 rounded-lg text-sm font-semibold text-white inline-flex items-center justify-center gap-1.5 transition" style="min-width: 160px; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25); border: 0; cursor: pointer;">
                I understand
              </button>
            </div>
          </div>
        </div>
      </div>
      <div class="quiz-submit-overlay preboard-security-overlay" id="examSecurityOverlay" aria-live="assertive" aria-modal="true" role="alertdialog" style="z-index: 100060 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important; padding: 1rem !important;">
        <div class="quiz-submit-card" style="background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-radius: 16px !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important; max-width: 400px !important; width: 100% !important; padding: 1.75rem !important; text-align: center !important;">
          <div style="margin-bottom: 0.75rem; color: #dc2626; font-size: 2.15rem; line-height: 1;" aria-hidden="true">
            <i class="bi bi-shield-exclamation"></i>
          </div>
          <div class="quiz-submit-title" id="examSecurityTitle" style="color: #0f172a !important; font-size: 1.15rem !important; font-weight: 700 !important; margin-bottom: 0.45rem !important;">Security notice</div>
          <p class="quiz-submit-text" id="examSecurityMessage" style="color: #64748b !important; font-size: 0.875rem !important; line-height: 1.5 !important; margin: 0 0 1.25rem !important;">Screenshots and leaving the exam are not allowed during preboards.</p>
          <button type="button" id="examSecurityContinue" style="display: inline-flex; align-items: center; justify-content: center; gap: 0.45rem; min-width: 150px; padding: 0.65rem 1.5rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">
            Continue
          </button>
        </div>
      </div>
      <?php endif; ?>

      <?php if (!$preboardExamActive): ?>
      <!-- Leave confirm modal (only when exam is not active) -->
      <div class="quiz-confirm-overlay" id="examLeaveConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="examLeaveConfirmTitle" aria-describedby="examLeaveConfirmMessage" style="z-index: 100050 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important; padding: 1rem !important;">
        <div class="quiz-confirm-card" style="background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-radius: 16px !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important; max-width: 400px !important; width: 100% !important; padding: 1.75rem !important; text-align: center !important;">
          <div style="margin-bottom: 0.75rem; color: #d97706; font-size: 2.15rem; line-height: 1;" aria-hidden="true">
            <i class="bi bi-exclamation-circle"></i>
          </div>
          <div class="quiz-confirm-header" id="examLeaveConfirmTitle" style="color: #0f172a !important; font-size: 1.15rem !important; font-weight: 700 !important; margin-bottom: 0.45rem !important;">Leave preboard?</div>
          <div class="quiz-confirm-body" id="examLeaveConfirmMessage" style="color: #64748b !important; font-size: 0.875rem !important; line-height: 1.5 !important; margin: 0 0 1.25rem !important;">
            Are you sure you want to leave the preboard? Your progress will be saved and you can resume later.
          </div>
          <div class="quiz-confirm-actions" style="display: flex; gap: 0.65rem; justify-content: center;">
            <button type="button" class="quiz-confirm-btn quiz-confirm-btn-cancel" id="examLeaveConfirmCancel" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.875rem; font-weight: 600; cursor: pointer;">Stay</button>
            <button type="button" class="quiz-confirm-btn quiz-confirm-btn-primary" id="examLeaveConfirmLeave" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">Leave</button>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <script>
      (function() {
        ['preboardExamWatermark', 'preboardExamRulesOverlay', 'preboardPrivacyShield', 'examSecurityOverlay', 'examLeaveConfirmOverlay'].forEach(function(id) {
          var el = document.getElementById(id);
          if (el && el.parentNode !== document.body) document.body.appendChild(el);
        });
      })();
      (function() {
        var PREBOARD_EXAM_LOCKED = <?php echo $preboardExamActive ? 'true' : 'false'; ?>;
        var LEAVE_MSG = PREBOARD_EXAM_LOCKED
          ? 'You cannot leave during an active preboard exam. Submit your answers first.'
          : 'Are you sure you want to leave? Your progress is saved.';
        function setLeavingAllowed(allow) { window.__examLeavingAllowed = !!allow; }
        setLeavingAllowed(false);
        window.addEventListener('beforeunload', function(e) {
          if (window.__examLeavingAllowed) return;
          e.preventDefault();
          e.returnValue = LEAVE_MSG;
          return LEAVE_MSG;
        });

        var securityOverlay = document.getElementById('examSecurityOverlay');
        var securityTitle = document.getElementById('examSecurityTitle');
        var securityMessage = document.getElementById('examSecurityMessage');
        var securityContinue = document.getElementById('examSecurityContinue');
        var rulesOverlay = document.getElementById('preboardExamRulesOverlay');
        var rulesContinue = document.getElementById('preboardExamRulesContinue');
        var privacyShield = document.getElementById('preboardPrivacyShield');
        var motivationBanner = document.getElementById('preboardMotivationBanner');
        var motivationText = document.getElementById('preboardMotivationText');
        var motivationIcon = document.getElementById('preboardMotivationIcon');
        var motivationShown = {};
        function setPrivacyShield(on) {
          if (!privacyShield) return;
          privacyShield.classList.toggle('is-active', !!on);
          privacyShield.setAttribute('aria-hidden', on ? 'false' : 'true');
        }
        function showMotivation(key, text, tone, iconClass) {
          if (!PREBOARD_EXAM_LOCKED || motivationShown[key] || !motivationBanner || !motivationText) return;
          motivationShown[key] = true;
          motivationText.textContent = text;
          motivationBanner.classList.remove('preboard-motivation-banner--urgent', 'preboard-motivation-banner--final', 'is-visible');
          if (tone) motivationBanner.classList.add(tone);
          if (motivationIcon && iconClass) {
            motivationIcon.innerHTML = '<i class="bi ' + iconClass + '" aria-hidden="true"></i>';
          }
          requestAnimationFrame(function() { motivationBanner.classList.add('is-visible'); });
        }
        var securityMessages = {
          screenshot: {
            title: 'Screenshots are not allowed',
            message: 'Screen capture tools (including Snipping Tool) are not allowed. Exam content has been hidden. Return to the exam window to continue.'
          },
          visibility: {
            title: 'Stay on the exam page',
            message: 'You left the preboard exam window. Switching tabs or apps is not allowed while the timer is running.'
          },
          blur: {
            title: 'Stay focused on your exam',
            message: 'The exam window lost focus. Please remain on this page until you submit your preboard.'
          },
          navigation: {
            title: 'Navigation blocked',
            message: 'You cannot go back or leave during an active preboard exam. Submit your answers when you are finished.'
          },
          devtools: {
            title: 'Developer tools blocked',
            message: 'Developer tools are not allowed during the preboard exam.'
          },
          copy: {
            title: 'Copying is not allowed',
            message: 'Copying exam content is prohibited during preboards.'
          }
        };
        function showSecurityOverlay(reason) {
          if (!securityOverlay) return;
          var meta = securityMessages[reason] || securityMessages.visibility;
          if (securityTitle) securityTitle.textContent = meta.title;
          if (securityMessage) securityMessage.textContent = meta.message;
          securityOverlay.classList.add('show');
          window.__examTimerPaused = true;
          if (reason === 'screenshot' || reason === 'blur' || reason === 'visibility') {
            setPrivacyShield(true);
          }
        }
        function hideSecurityOverlay() {
          if (!securityOverlay) return;
          securityOverlay.classList.remove('show');
          if (!rulesOverlay || !rulesOverlay.classList.contains('show')) {
            window.__examTimerPaused = false;
          }
          if (document.hasFocus() && !document.hidden) {
            setPrivacyShield(false);
          }
        }
        function securityChecksEnabled() {
          return PREBOARD_EXAM_LOCKED && (!rulesOverlay || !rulesOverlay.classList.contains('show'));
        }
        if (securityContinue) securityContinue.addEventListener('click', hideSecurityOverlay);
        if (rulesContinue) {
          rulesContinue.addEventListener('click', function() {
            if (rulesOverlay) rulesOverlay.classList.remove('show');
            window.__examTimerPaused = false;
            showMotivation('start', 'You\'ve got this. Stay calm, read carefully, and treat this like CPA board exam day.', '', 'bi-stars');
          });
        }
        if (PREBOARD_EXAM_LOCKED) {
          window.__examTimerPaused = true;
          history.pushState({ preboardExamLock: true }, '', location.href);
          // Jump-to-question: scroll in-place (no hash history) so popstate lock is not triggered
          document.querySelectorAll('.exam-q-list a[href^="#"]').forEach(function(a) {
            a.addEventListener('click', function(e) {
              e.preventDefault();
              e.stopPropagation();
              var id = (a.getAttribute('href') || '').replace(/^#/, '');
              var el = id ? document.getElementById(id) : null;
              if (!el) return;
              var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
              var scroller = document.querySelector('#main.app-shell-main--student > .app-shell-main-scroll');
              if (scroller) {
                var sRect = scroller.getBoundingClientRect();
                var eRect = el.getBoundingClientRect();
                scroller.scrollTo({ top: Math.max(0, scroller.scrollTop + (eRect.top - sRect.top) - 16), behavior: reduce ? 'auto' : 'smooth' });
              } else {
                el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
              }
            });
          });
          window.addEventListener('popstate', function() {
            history.pushState({ preboardExamLock: true }, '', location.href);
            showSecurityOverlay('navigation');
          });
          document.addEventListener('click', function(e) {
            var link = e.target.closest('a');
            var btn = e.target.closest('button');
            if (link && link.closest('.exam-q-list')) return;
            if (link && link.getAttribute('href')) {
              var href = link.getAttribute('href');
              if (href.charAt(0) === '#') return;
              e.preventDefault();
              showSecurityOverlay('navigation');
              return;
            }
            if (btn && (btn.closest('#app-sidebar') || btn.closest('#studentTopbarRoot'))) {
              e.preventDefault();
              showSecurityOverlay('navigation');
            }
          }, true);
          document.addEventListener('visibilitychange', function() {
            if (!securityChecksEnabled()) return;
            if (document.hidden) {
              setPrivacyShield(true);
              showSecurityOverlay('visibility');
            } else if (document.hasFocus()) {
              setPrivacyShield(false);
            }
          });
          window.addEventListener('blur', function() {
            if (!securityChecksEnabled()) return;
            setPrivacyShield(true);
            showSecurityOverlay('blur');
          });
          window.addEventListener('focus', function() {
            if (!securityChecksEnabled()) return;
            if (!securityOverlay || !securityOverlay.classList.contains('show')) {
              setPrivacyShield(false);
            }
          });
          setInterval(function() {
            if (!securityChecksEnabled()) return;
            if (!document.hasFocus() || document.hidden) {
              setPrivacyShield(true);
            }
          }, 350);
          window.addEventListener('keydown', function(e) {
            var key = (e.key || '').toLowerCase();
            var ctrlLike = e.ctrlKey || e.metaKey;
            if (e.key === 'PrintScreen' || e.code === 'PrintScreen') {
              setPrivacyShield(true);
              showSecurityOverlay('screenshot');
              return;
            }
            if (ctrlLike && e.shiftKey && (key === 's' || key === '3' || key === '4' || key === '5')) {
              e.preventDefault();
              setPrivacyShield(true);
              showSecurityOverlay('screenshot');
              return;
            }
            if (e.shiftKey && e.metaKey && key === 's') {
              e.preventDefault();
              setPrivacyShield(true);
              showSecurityOverlay('screenshot');
              return;
            }
            var devToolsCombo = key === 'f12' || (ctrlLike && e.shiftKey && (key === 'i' || key === 'j' || key === 'c'));
            if (devToolsCombo) {
              e.preventDefault();
              showSecurityOverlay('devtools');
            }
          }, true);
          window.addEventListener('keyup', function(e) {
            if (e.key === 'PrintScreen' || e.code === 'PrintScreen') {
              setPrivacyShield(true);
              showSecurityOverlay('screenshot');
            }
          }, true);
          function detectDevToolsOnce() {
            var threshold = 160;
            var widthDiff = Math.abs((window.outerWidth || 0) - (window.innerWidth || 0));
            var heightDiff = Math.abs((window.outerHeight || 0) - (window.innerHeight || 0));
            if (widthDiff > threshold || heightDiff > threshold) {
              showSecurityOverlay('devtools');
            }
          }
          window.addEventListener('resize', detectDevToolsOnce);
        } else {
          // Leave confirmation (resume mode only)
          var leaveOverlay = document.getElementById('examLeaveConfirmOverlay');
          var leaveCancelBtn = document.getElementById('examLeaveConfirmCancel');
          var leaveLeaveBtn = document.getElementById('examLeaveConfirmLeave');
          var leaveUrl = '';
          function hideLeaveModal() { if (leaveOverlay) leaveOverlay.classList.remove('show'); }
          function showLeaveModal(url) { leaveUrl = url || ''; if (leaveOverlay) leaveOverlay.classList.add('show'); }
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
            if (leaveUrl) window.location.href = leaveUrl;
          });
          if (leaveOverlay) leaveOverlay.addEventListener('click', function(e) { if (e.target === leaveOverlay) hideLeaveModal(); });
          document.addEventListener('keydown', function(e) { if (e.key === 'Escape' && leaveOverlay && leaveOverlay.classList.contains('show')) hideLeaveModal(); });
        }

        var form = document.getElementById('submitForm');
        var submitBtn = document.getElementById('submitQuizBtn');
        if (form) {
          form.addEventListener('submit', function(e) {
            if (!form.dataset.submitting) {
              e.preventDefault();
              form.dataset.submitting = '1';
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
        }

        var circleTimer = document.getElementById('examTimerCircle');
        var circleTimerValue = document.getElementById('examTimerCircleValue');
        var circleProgress = document.getElementById('examTimerCircleProgress');
        if (!circleTimer || !circleTimerValue) return;

        var serverRemaining = parseInt(circleTimer.getAttribute('data-remaining'), 10);
        var totalSec = parseInt(circleTimer.getAttribute('data-total'), 10) || Math.max(1, serverRemaining);
        var circumference = 327;
        var expires = new Date(Date.now() + (isNaN(serverRemaining) ? 0 : serverRemaining) * 1000);
        var lastSyncAt = Date.now();
        var SYNC_INTERVAL_MS = 30000;
        var timeWarned = { 300: false, 600: false, 900: false, 60: false, 30: false, quarter: false };
        var timeWarningToast = document.getElementById('examTimeWarningToast');
        function showTimeWarning(text, isDanger) {
          if (!timeWarningToast) return;
          timeWarningToast.textContent = text;
          timeWarningToast.className = 'exam-time-warning-toast show ' + (isDanger ? 'danger' : 'warning');
          setTimeout(function() { timeWarningToast.classList.remove('show'); }, 5000);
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
          fd.append('attempt_id', <?php echo (int)$attemptId; ?>);
          fetch('preboards_ajax', { method: 'POST', body: fd })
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
          if (window.__examTimerPaused) { setTimeout(updateTimer, 500); return; }
          if (Date.now() - lastSyncAt >= SYNC_INTERVAL_MS) syncTimerFromServer();
          var rem = Math.max(0, Math.floor((expires - new Date()) / 1000));
          circleTimerValue.textContent = formatTime(rem);
          var pct = totalSec > 0 ? rem / totalSec : 0;
          if (circleProgress) circleProgress.setAttribute('stroke-dashoffset', circumference * (1 - pct));
          circleTimer.classList.remove('warning', 'danger');
          if (rem <= 60) circleTimer.classList.add('danger');
          else if (rem <= 300) circleTimer.classList.add('warning');
          if (rem === 300 && !timeWarned[300]) {
            timeWarned[300] = true;
            showTimeWarning('5 minutes remaining.', false);
            showMotivation('t5', 'Final stretch - keep it up! You\'re almost there.', 'preboard-motivation-banner--final', 'bi-lightning-charge-fill');
          }
          if (rem === 600 && !timeWarned[600]) {
            timeWarned[600] = true;
            showMotivation('t10', '10 minutes left. Stay steady and trust your review.', 'preboard-motivation-banner--urgent', 'bi-hourglass-split');
          }
          if (rem === 900 && !timeWarned[900]) {
            timeWarned[900] = true;
            showMotivation('t15', '15 minutes to go - pace yourself and stay focused.', '', 'bi-bullseye');
          }
          if (totalSec > 0 && rem <= Math.floor(totalSec * 0.25) && !timeWarned.quarter) {
            timeWarned.quarter = true;
            showMotivation('tq25', 'Last quarter of your time. Keep it up - finish strong!', 'preboard-motivation-banner--final', 'bi-trophy-fill');
          }
          if (rem === 60 && !timeWarned[60]) { timeWarned[60] = true; showTimeWarning('1 minute remaining!', true); showMotivation('t1', 'One minute left! Submit when you\'re ready - you\'ve got this.', 'preboard-motivation-banner--urgent', 'bi-flag-fill'); }
          if (rem === 30 && !timeWarned[30]) { timeWarned[30] = true; showTimeWarning('30 seconds left! Submit soon.', true); }
          if (rem <= 0) { setLeavingAllowed(true); form && form.submit(); return; }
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

        var csrf = '<?php echo addslashes($csrf); ?>';
        var attemptId = <?php echo (int)$attemptId; ?>;
        var progressEl = document.getElementById('progressText');
        var progressBar = document.getElementById('progressBar');
        var total = <?php echo (int)$totalQuestions; ?>;
        var answeredCountEl = document.getElementById('answeredCountNum');
        function updateProgressUi(answered) {
          if (progressBar) progressBar.style.width = Math.round((answered / total) * 100) + '%';
          if (progressEl) progressEl.textContent = answered + ' of ' + total + ' answered';
          if (answeredCountEl) answeredCountEl.textContent = answered;
          if (PREBOARD_EXAM_LOCKED && total > 0) {
            var pct = answered / total;
            if (pct >= 0.25 && pct < 0.5) showMotivation('p25', 'Good start - 25% answered. Keep going, future CPA!', '', 'bi-graph-up-arrow');
            if (pct >= 0.5 && pct < 0.75) showMotivation('p50', 'Halfway there! Stay sharp - every item counts.', '', 'bi-award-fill');
            if (pct >= 0.75 && pct < 1) showMotivation('p75', 'Almost done with all questions. Review if you have time.', 'preboard-motivation-banner--final', 'bi-emoji-smile-fill');
            if (pct >= 1) showMotivation('p100', 'All questions answered! Review once more, then submit confidently.', 'preboard-motivation-banner--final', 'bi-check-circle-fill');
          }
          if (submitBtn) {
            submitBtn.disabled = answered < total;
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
        function resetOuterScroll() {
          var mainEl = document.getElementById('main');
          if (mainEl && mainEl.scrollTop) mainEl.scrollTop = 0;
          if (window.scrollY) window.scrollTo(0, 0);
        }
        function countAnsweredPreboardDom() {
          var seen = {};
          document.querySelectorAll('input[name^="answer_"]:checked').forEach(function(inp) {
            var qid = inp.getAttribute('data-question-id');
            if (qid) seen[qid] = true;
          });
          return Object.keys(seen).length;
        }
        document.querySelectorAll('.exam-choice').forEach(function(label) {
          label.addEventListener('click', function(e) {
            var radio = label.querySelector('input[type="radio"][name^="answer_"]');
            if (!radio) return;
            e.preventDefault();
            resetOuterScroll();
            var qId = radio.getAttribute('data-question-id');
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
            updateProgressUi(countAnsweredPreboardDom());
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
            var fd = new FormData();
            fd.append('action', 'save_answer');
            fd.append('csrf_token', csrf);
            fd.append('attempt_id', attemptId);
            fd.append('question_id', qId);
            fd.append('selected_answer', val);
            fetch('preboards_ajax', { method: 'POST', body: fd })
              .then(function(r) { return r.json(); })
              .then(function(data) {
                if (data.ok && typeof data.answered_count !== 'undefined') {
                  updateProgressUi(data.answered_count);
                }
              });
          });
        });

        // Basic client-side protections (same as quiz)
        (function() {
          var examRoot = document.querySelector('.exam-layout') || document.body;
          if (!examRoot) return;
          function isInputLike(el) {
            if (!el) return false;
            var tag = el.tagName ? el.tagName.toLowerCase() : '';
            var type = (el.type || '').toLowerCase();
            return tag === 'input' || tag === 'textarea' || el.isContentEditable || type === 'text' || type === 'password';
          }
          examRoot.addEventListener('contextmenu', function(e) { if (!isInputLike(e.target)) e.preventDefault(); });
          examRoot.addEventListener('selectstart', function(e) { if (!isInputLike(e.target)) e.preventDefault(); });
          window.addEventListener('keydown', function(e) {
            var ctrlLike = e.ctrlKey || e.metaKey;
            var key = (e.key || '').toLowerCase();
            if (ctrlLike && ['c','x','s','p','u','a'].indexOf(key) !== -1 && !isInputLike(e.target)) {
              e.preventDefault();
              if (PREBOARD_EXAM_LOCKED && (key === 'c' || key === 'x' || key === 'p' || (key === 's' && e.shiftKey))) {
                if (key === 's' && e.shiftKey) setPrivacyShield(true);
                showSecurityOverlay(key === 's' && e.shiftKey ? 'screenshot' : 'copy');
              }
            }
          }, true);
        })();
      })();
      </script>
    <?php else: ?>
      <div class="rounded-2xl border border-[#1665A0]/15 bg-white shadow-lg p-8 text-center">
        <i class="bi bi-inbox text-5xl text-[#1665A0] mb-3"></i>
        <p class="text-lg font-semibold text-[#143D59] m-0">No questions in this set yet.</p>
        <a href="<?php echo h($backUrl); ?>" class="inline-flex items-center gap-2 mt-4 px-4 py-2 rounded-xl font-semibold bg-[#1665A0] text-white hover:bg-[#0f4d7a] transition">Back to sets</a>
      </div>
    <?php endif; ?>
  </div>
</main>
<?php
$studentActivityBoot = [
    'event_type' => 'page_view',
    'page_key' => 'student_take_preboard',
    'page_title' => 'Preboard',
    'subject_id' => (int) ($subjectId ?? 0),
    'attempt_id' => (int) ($attemptId ?? 0),
];
include __DIR__ . '/includes/student_activity_boot.php';
?>
</body>
</html>
