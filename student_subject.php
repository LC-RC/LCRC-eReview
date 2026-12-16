<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/profile_avatar.php';
require_once __DIR__ . '/includes/quiz_helpers.php';
require_once __DIR__ . '/includes/vimeo_helpers.php';
require_once __DIR__ . '/includes/student_content_access.php';
require_once __DIR__ . '/includes/student_activity.php';
require_once __DIR__ . '/includes/content_sort_order.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);
content_sort_order_ensure_schema($conn);

$subjectId = sanitizeInt($_GET['subject_id'] ?? 0);
if ($subjectId <= 0) { header('Location: student_subjects'); exit; }

$userId = getCurrentUserId();
if (!sca_subject_has_any_access($conn, (int)$userId, $subjectId)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: student_subjects');
    exit;
}

// Session writes for this request are done; unlock so notification polls are not blocked.
if (function_exists('ereview_release_session_lock')) {
    ereview_release_session_lock();
}

$stmt = mysqli_prepare($conn, "SELECT * FROM subjects WHERE subject_id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $subjectId);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$subject = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);
if (!$subject) { header('Location: student_subjects'); exit; }

$stmt = mysqli_prepare($conn, "SELECT * FROM lessons WHERE subject_id=? ORDER BY " . content_sort_order_sql('', 'lesson_id'));
mysqli_stmt_bind_param($stmt, 'i', $subjectId);
mysqli_stmt_execute($stmt);
$lessons = mysqli_stmt_get_result($stmt);
mysqli_stmt_close($stmt);

$lessonsRows = [];
if ($lessons) {
    mysqli_data_seek($lessons, 0);
    while ($row = mysqli_fetch_assoc($lessons)) {
        $lessonsRows[] = $row;
    }
}

// Load stored lesson thumbnails (first non-empty per lesson) + first Vimeo video URL per lesson (for client-side oEmbed).
$thumbByLesson = [];
$vimeoOembedUrlByLesson = [];
$videoIdsByLesson = [];
$allSubjectVideoIds = [];
if (!empty($lessonsRows)) {
    $hasThumbnailUrlColumn = false;
    $thumbColRes = @mysqli_query($conn, "SHOW COLUMNS FROM lesson_videos LIKE 'thumbnail_url'");
    if ($thumbColRes && mysqli_num_rows($thumbColRes) > 0) {
        $hasThumbnailUrlColumn = true;
    }

    $lessonIds = [];
    foreach ($lessonsRows as $row) {
        $lessonIds[] = (int)($row['lesson_id'] ?? 0);
    }
    $lessonIds = array_values(array_unique(array_filter($lessonIds)));
    if (!empty($lessonIds)) {
        $in = implode(',', array_map('intval', $lessonIds));
        $thumbSelect = $hasThumbnailUrlColumn ? "thumbnail_url" : "NULL AS thumbnail_url";
        $tv = @mysqli_query($conn, "SELECT lesson_id, video_id, video_url, {$thumbSelect} FROM lesson_videos WHERE lesson_id IN ($in) ORDER BY lesson_id ASC, video_id ASC");
        if ($tv) {
            while ($tr = mysqli_fetch_assoc($tv)) {
                $lid = (int)($tr['lesson_id'] ?? 0);
                $vid = (int)($tr['video_id'] ?? 0);
                if ($lid <= 0) {
                    continue;
                }
                if ($vid > 0) {
                    if (!isset($videoIdsByLesson[$lid])) {
                        $videoIdsByLesson[$lid] = [];
                    }
                    $videoIdsByLesson[$lid][] = $vid;
                    $allSubjectVideoIds[] = $vid;
                }
                if (!isset($thumbByLesson[$lid])) {
                    $tu = trim((string)($tr['thumbnail_url'] ?? ''));
                    if ($tu !== '') {
                        $thumbByLesson[$lid] = $tu;
                    }
                }
                if (!isset($vimeoOembedUrlByLesson[$lid])) {
                    $vu = trim((string)($tr['video_url'] ?? ''));
                    if ($vu !== '' && stripos($vu, 'uploads/videos/') !== 0 && stripos($vu, 'uploads\\videos\\') !== 0) {
                        if (ereview_parse_vimeo_id($vu) !== null) {
                            $vimeoOembedUrlByLesson[$lid] = $vu;
                        }
                    }
                }
            }
        }
    }
}

$progressMap = student_activity_get_progress_map($conn, (int) $userId, $allSubjectVideoIds);

// Client-side Materials tab: search + sort (Alpine).
$lessonsForAlpine = [];
foreach ($lessonsRows as $l) {
    $lid = (int)($l['lesson_id'] ?? 0);
    $lessonOpen = sca_has_access($conn, (int)$userId, 'lesson', $lid);
    $vids = $videoIdsByLesson[$lid] ?? [];
    $videoCount = count($vids);
    $doneCount = 0;
    $startedCount = 0;
    $bestPct = 0.0;
    foreach ($vids as $vid) {
        $p = $progressMap[$vid] ?? null;
        if (!is_array($p)) {
            continue;
        }
        $pct = (float) ($p['percent'] ?? 0);
        $pos = (float) ($p['position_sec'] ?? 0);
        $bestPct = max($bestPct, $pct);
        if ($pct >= 95.0 || !empty($p['completed'])) {
            $doneCount++;
            $startedCount++;
        } elseif ($pct > 0 || $pos >= 5) {
            $startedCount++;
        }
    }
    if ($videoCount <= 0) {
        $watchStatus = 'no_videos';
        $watchLabel = 'No videos yet';
        $watchPct = 0;
    } elseif ($doneCount >= $videoCount) {
        $watchStatus = 'done';
        $watchLabel = 'Done watching';
        $watchPct = 100;
    } elseif ($startedCount > 0) {
        $watchStatus = 'in_progress';
        $watchLabel = $doneCount > 0
            ? ($doneCount . '/' . $videoCount . ' done')
            : 'In progress';
        $watchPct = (int) round(($doneCount / max(1, $videoCount)) * 100);
        if ($watchPct === 0 && $bestPct > 0) {
            $watchPct = max(5, (int) round($bestPct / max(1, $videoCount)));
        }
    } else {
        $watchStatus = 'not_started';
        $watchLabel = 'Not started';
        $watchPct = 0;
    }

    $lessonsForAlpine[] = [
        'id' => $lid,
        'title' => (string)($l['title'] ?? ''),
        'desc' => (string)($l['description'] ?? ''),
        'href' => $lessonOpen ? 'student_lesson_viewer?lesson_id=' . $lid . '&subject_id=' . (int)$subjectId : '#',
        'thumb' => (string)($thumbByLesson[$lid] ?? ''),
        'vimeoOembedUrl' => (string)($vimeoOembedUrlByLesson[$lid] ?? ''),
        'locked' => !$lessonOpen,
        'videoCount' => $videoCount,
        'doneCount' => $doneCount,
        'watchStatus' => $watchStatus,
        'watchLabel' => $watchLabel,
        'watchPct' => $watchPct,
    ];
}

$stmt = mysqli_prepare($conn, "SELECT * FROM quizzes WHERE subject_id=? ORDER BY " . content_sort_order_sql('', 'quiz_id'));
mysqli_stmt_bind_param($stmt, 'i', $subjectId);
mysqli_stmt_execute($stmt);
$quizzesAll = mysqli_stmt_get_result($stmt);
mysqli_stmt_close($stmt);

$normalizeQuizType = static function ($rawType) {
    return 'topical';
};

// Load attempt data for Quizzers tab (in_progress + last score per quiz) for current student
$userId = getCurrentUserId();
$attemptsByQuiz = [];
$lastScoreByQuiz = [];
$attemptCountByQuiz = [];
$lastAttemptDateByQuiz = [];
$lastTimeSpentByQuiz = [];
$bestScoreByQuiz = [];
$bestScoreDateByQuiz = [];
$quizIds = [];
mysqli_data_seek($quizzesAll, 0);
while ($row = mysqli_fetch_assoc($quizzesAll)) {
    $quizIds[] = (int) $row['quiz_id'];
}
mysqli_data_seek($quizzesAll, 0);
if ($userId) {
    if (!empty($quizIds)) {
        $ids = implode(',', array_map('intval', $quizIds));
        $ar = mysqli_query($conn, "SELECT attempt_id, quiz_id, status, score, correct_count, total_count, submitted_at, started_at FROM quiz_attempts WHERE user_id=".(int)$userId." AND quiz_id IN (".$ids.") ORDER BY attempt_id DESC");
        if ($ar) {
            while ($row = mysqli_fetch_assoc($ar)) {
                $qid = (int)$row['quiz_id'];
                if (!isset($lastAttemptDateByQuiz[$qid])) {
                    $lastAttemptDateByQuiz[$qid] = !empty($row['submitted_at']) ? $row['submitted_at'] : ($row['started_at'] ?? null);
                }
                if ($row['status'] === 'in_progress' && !isset($attemptsByQuiz[$qid])) {
                    $attemptsByQuiz[$qid] = (int)$row['attempt_id'];
                }
                if ($row['status'] === 'submitted') {
                    if (!isset($lastScoreByQuiz[$qid])) {
                        $lastScoreByQuiz[$qid] = ['score' => (float)($row['score'] ?? 0), 'correct' => (int)($row['correct_count'] ?? 0), 'total' => (int)($row['total_count'] ?? 0)];
                        $sub = strtotime($row['submitted_at'] ?? '0');
                        $start = strtotime($row['started_at'] ?? '0');
                        $lastTimeSpentByQuiz[$qid] = ($sub > 0 && $start > 0 && $sub >= $start) ? ($sub - $start) : 0;
                    }
                    $scorePct = (int)$row['total_count'] > 0 ? round(100 * (int)$row['correct_count'] / (int)$row['total_count']) : (float)($row['score'] ?? 0);
                    if (!isset($bestScoreByQuiz[$qid]) || $scorePct > $bestScoreByQuiz[$qid]) {
                        $bestScoreByQuiz[$qid] = $scorePct;
                        $bestScoreDateByQuiz[$qid] = !empty($row['submitted_at']) ? $row['submitted_at'] : ($row['started_at'] ?? null);
                    }
                }
                if (!isset($attemptCountByQuiz[$qid])) $attemptCountByQuiz[$qid] = 0;
                if ($row['status'] === 'submitted') $attemptCountByQuiz[$qid]++;
            }
        }
    }
}

// Quiz summary stats for this subject (total, passed, failed, average score)
$totalQuizzes = 0;
$quizzesPassed = 0;
$quizzesFailed = 0;
$quizzesInProgress = 0;
$quizzesNotTaken = 0;
$scoreSum = 0;
$scoreCount = 0;
$quizTypeCounts = ['topical' => 0];
mysqli_data_seek($quizzesAll, 0);
while ($q = mysqli_fetch_assoc($quizzesAll)) {
    $qType = $normalizeQuizType($q['quiz_type'] ?? '');
    $totalQuizzes++;
    $quizTypeCounts[$qType]++;
    $qid = (int)$q['quiz_id'];
    $lastScore = $lastScoreByQuiz[$qid] ?? null;
    if (!empty($attemptsByQuiz[$qid])) {
        $quizzesInProgress++;
    } elseif ($lastScore !== null && (int)($lastScore['total'] ?? 0) > 0) {
        $pct = round(100 * (int)($lastScore['correct'] ?? 0) / (int)$lastScore['total']);
        $scoreSum += $pct;
        $scoreCount++;
        if ($pct >= 50) $quizzesPassed++; else $quizzesFailed++;
    } else {
        $quizzesNotTaken++;
    }
}
mysqli_data_seek($quizzesAll, 0);
$averageScore = $scoreCount > 0 ? round($scoreSum / $scoreCount) : null;

// Question counts for all quizzes on this subject (one query).
$questionCountByQuiz = [];
$totalSubjectQuestions = 0;
if (!empty($quizIds)) {
    $idsForQc = implode(',', array_map('intval', $quizIds));
    $qcRes = mysqli_query(
        $conn,
        "SELECT quiz_id, COUNT(*) AS cnt FROM quiz_questions WHERE quiz_id IN ($idsForQc) GROUP BY quiz_id"
    );
    while ($qcRes && ($qcr = mysqli_fetch_assoc($qcRes))) {
        $cnt = (int) ($qcr['cnt'] ?? 0);
        $questionCountByQuiz[(int) $qcr['quiz_id']] = $cnt;
        $totalSubjectQuestions += $cnt;
    }
}

// Build quiz rows once so Quizzers can render as list or cards
$quizRows = [];
mysqli_data_seek($quizzesAll, 0);
while ($q = mysqli_fetch_assoc($quizzesAll)) {
    $qid = (int)$q['quiz_id'];
    $cnt = (int) ($questionCountByQuiz[$qid] ?? 0);

    $timeLimitSeconds = getQuizTimeLimitSeconds($q);
    $inProgressAttemptId = $attemptsByQuiz[$qid] ?? null;
    $lastScore = $lastScoreByQuiz[$qid] ?? null;
    $lastAttemptDate = $lastAttemptDateByQuiz[$qid] ?? null;
    $attemptCount = (int)($attemptCountByQuiz[$qid] ?? 0);
    $scorePct = $lastScore !== null && (int)($lastScore['total'] ?? 0) > 0 ? round(100 * (int)$lastScore['correct'] / (int)$lastScore['total']) : null;
    $passed = $scorePct !== null && $scorePct >= 50;
    $takeUrl = 'student_take_quiz?quiz_id=' . $qid . '&subject_id=' . (int)$subjectId;
    $viewResultUrl = 'student_take_quiz?quiz_id=' . $qid . '&subject_id=' . (int)$subjectId . '&view_result=1';
    $quizOpen = sca_has_access($conn, (int)$userId, 'quiz', $qid);
    $rowStatus = ($cnt <= 0) ? 'no_questions' : ($inProgressAttemptId ? 'in_progress' : ($passed ? 'passed' : 'need_retake'));
    $notTaken = ($cnt > 0 && !$inProgressAttemptId && $attemptCount === 0);
    if ($notTaken) $rowStatus = 'not_taken';
    $statusBadgeClass = $rowStatus === 'passed' ? 'passed' : ($rowStatus === 'need_retake' ? 'failed' : ($rowStatus === 'in_progress' ? 'in-progress' : 'not-started'));
    $statusLabel = $rowStatus === 'need_retake' ? 'Failed' : ($rowStatus === 'not_taken' ? 'Not started' : ucfirst(str_replace('_', ' ', $rowStatus)));
    $quizType = $normalizeQuizType($q['quiz_type'] ?? '');
    $quizTypeLabel = 'Topical';

    $quizRows[] = [
        'qid' => $qid,
        'title' => (string)($q['title'] ?? ''),
        'quiz_type' => $quizType,
        'quiz_type_label' => $quizTypeLabel,
        'count' => $cnt,
        'duration_seconds' => (int)$timeLimitSeconds,
        'duration' => formatTimeLimitSeconds($timeLimitSeconds),
        'in_progress_attempt_id' => $inProgressAttemptId ? (int)$inProgressAttemptId : null,
        'last_attempt_date' => $lastAttemptDate,
        'attempt_count' => $attemptCount,
        'score_pct' => $scorePct,
        'passed' => $passed,
        'take_url' => $quizOpen ? $takeUrl : '#',
        'view_result_url' => $quizOpen ? $viewResultUrl : '#',
        'locked' => !$quizOpen,
        'row_status' => $rowStatus,
        'status_badge_class' => $statusBadgeClass,
        'status_label' => $statusLabel,
    ];
}
mysqli_data_seek($quizzesAll, 0);

$subjectHeroCoverSrc = '';
$rawHeroCover = isset($subject['subject_cover']) ? trim((string)$subject['subject_cover']) : '';
if ($rawHeroCover !== '') {
    $subjectHeroCoverSrc = ereview_avatar_img_src($rawHeroCover);
}
$subjectHeroThemeMap = [
    'afar' => 'afar',
    'aud prob' => 'aud-prob',
    'aud theories' => 'aud-theories',
    'far' => 'far',
    'mas' => 'mas',
    'rfbt' => 'rfbt',
    'tax' => 'tax',
];
$__heroName = strtolower(trim((string)($subject['subject_name'] ?? '')));
$subjectHeroTheme = $subjectHeroThemeMap[$__heroName] ?? 'default';
if ($subjectHeroTheme === 'default') {
    $titleParts = explode(':', (string)($subject['subject_name'] ?? ''), 2);
    $pfx = strtolower(trim($titleParts[0] ?? ''));
    if ($pfx !== '' && isset($subjectHeroThemeMap[$pfx])) {
        $subjectHeroTheme = $subjectHeroThemeMap[$pfx];
    }
}
if ($subjectHeroTheme === 'default') {
    $__code = strtolower(trim((string)($subject['subject_code'] ?? '')));
    if ($__code !== '' && isset($subjectHeroThemeMap[$__code])) {
        $subjectHeroTheme = $subjectHeroThemeMap[$__code];
    }
}

$pageTitle = 'Subject - ' . $subject['subject_name'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require_once __DIR__ . '/includes/student_lock_styles.php'; ?>
  <style>
    .video-embed { aspect-ratio: 16/9; width: 100%; border: 0; border-radius: 8px; background: #000; }
    .separate-view.hidden { display: none !important; }

    /* Tab navigation: smooth hover and transition */
    .subject-tab-btn {
      transition: all 0.2s ease;
    }
    .subject-tab-btn:hover {
      transform: translateY(-1px);
    }
    .subject-tab-btn:active {
      transform: translateY(0);
    }

    /* Tab panel enter/leave */
    .tab-panel-enter { opacity: 0; transform: translateY(6px); }
    .tab-panel-enter-active { transition: opacity 0.25s ease, transform 0.25s ease; }
    .tab-panel-enter-to { opacity: 1; transform: translateY(0); }
    .tab-panel-leave { opacity: 1; transform: translateY(0); }
    .tab-panel-leave-active { transition: opacity 0.2s ease, transform 0.2s ease; }
    .tab-panel-leave-to { opacity: 0; transform: translateY(-4px); }

    /* Quizzers: search and filter */
    .quiz-search-input, .quiz-status-select {
      transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    }
    .quiz-search-input:focus, .quiz-status-select:focus {
      border-color: rgba(65, 84, 241, 0.6);
      box-shadow: 0 0 0 3px rgba(65, 84, 241, 0.15);
    }

    /* Quizzers list rows: hover lives on .qq-grid-row (grid layout, college_exams-inspired) */
    .quiz-action-btn {
      display: inline-flex; align-items: center; justify-content: center; gap: 0.375rem;
      min-width: 8.5rem; height: 2.25rem; padding: 0 1rem; font-size: 0.8125rem; font-weight: 600;
      border-radius: 0.5rem; text-decoration: none;
      transition: transform 0.18s ease, box-shadow 0.22s ease, background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease;
    }
    .quiz-action-btn:hover {
      transform: translateY(-2px) scale(1.02);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.75),
        0 12px 28px rgba(51, 147, 255, 0.6);
    }
    .quiz-action-btn:active {
      transform: translateY(0) scale(0.98);
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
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

    .quiz-action-btn:focus,
    .quiz-take-again-btn:focus,
    .quiz-resume-link:focus {
      outline: none;
      box-shadow:
        0 0 0 2px rgba(255, 255, 255, 1),
        0 0 0 4px rgba(51, 147, 255, 0.7);
    }
    /* Take Again / Take Quiz: force primary blue so button is always visible */
    .quiz-take-again-btn {
      background-color: #4154f1 !important;
      color: #fff !important;
    }
    .quiz-take-again-btn:hover {
      background-color: #2d3fc7 !important;
      color: #fff !important;
    }
    .quiz-action-placeholder { min-width: 8.5rem; height: 2.25rem; display: inline-flex; align-items: center; justify-content: center; }
    .quiz-score-badge {
      display: inline-flex; align-items: center; justify-content: center; min-width: 2.5rem;
      padding: 0.2rem 0.5rem; border-radius: 9999px; font-size: 0.8125rem; font-weight: 600;
      transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    /* Staggered fade-in for quiz rows when tab is shown */
    @keyframes quiz-row-fade-in {
      from { opacity: 0; transform: translateY(4px); }
      to { opacity: 1; transform: translateY(0); }
    }
    .quiz-table-row.quiz-row-visible {
      animation: quiz-row-fade-in 0.4s ease backwards;
    }

    /* Quizzers / Test Bank: dashboard-style card (same theme as dashboard) */
    .quizzers-section { margin-top: 1rem; }
    .quizzers-header { padding: 1rem 1.5rem; border-bottom: 1px solid rgba(22, 101, 160, 0.15); background: rgba(232, 242, 250, 0.5); display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
    .quizzers-header .quizzers-title { font-size: 1.25rem; font-weight: 700; color: #143D59; margin: 0 0 0.25rem 0; display: flex; align-items: center; gap: 0.5rem; }
    .quizzers-header .quizzers-subtitle { font-size: 0.875rem; color: rgba(20, 61, 89, 0.7); margin: 0; width: 100%; }
    /* Triple-bar header: subtitle must not force full-width column break */
    .quizzers-header.quizzers-header--triple .quizzers-header__lead .quizzers-subtitle {
      width: auto;
      max-width: 42rem;
      line-height: 1.45;
    }
    /* Quizzers list: outer scroll + shell alignment (matches .quiz-control-panel side margins) */
    .quizzers-section .quiz-table-view {
      padding: 0 1rem 0.25rem;
    }
    @media (min-width: 640px) {
      .quizzers-section .quiz-table-view {
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
    }
    .quizzers-section .quiz-table-scroll {
      overflow-x: auto;
      -webkit-overflow-scrolling: touch;
      border-radius: 0.75rem;
    }
    /* Matches college_exams dash-card + exam grid (tailored columns for subject quizzes) */
    .quizzers-section .quiz-table-shell.qq-list-shell {
      min-width: 920px;
      max-height: min(32rem, 62vh);
      border-radius: 0.75rem;
      border: 1px solid rgba(22, 101, 160, 0.18);
      background: linear-gradient(180deg, #f8fbff 0%, #ffffff 56%);
      box-shadow:
        0 10px 28px -22px rgba(20, 61, 89, 0.55),
        0 1px 0 rgba(255, 255, 255, 0.85) inset;
      overflow-x: hidden;
      overflow-y: auto;
      -webkit-overflow-scrolling: touch;
      -webkit-font-smoothing: antialiased;
      -moz-osx-font-smoothing: grayscale;
    }
    .quizzers-section .qq-grid-head {
      position: sticky;
      top: 0;
      z-index: 4;
      backdrop-filter: blur(6px);
    }
    .quizzers-section .quiz-table-pager {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.65rem 1rem;
      margin: 0.75rem 0 0.35rem;
      padding: 0 0.15rem;
    }
    .quizzers-section .quiz-table-pager__info {
      font-size: 0.8125rem;
      font-weight: 600;
      color: #475569;
    }
    .quizzers-section .quiz-table-pager__nav {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
    }
    .quizzers-section .quiz-pager-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.3rem;
      min-height: 2.15rem;
      padding: 0.35rem 0.75rem;
      border-radius: 0.55rem;
      border: 1px solid rgba(22, 101, 160, 0.2);
      background: #fff;
      color: #143d59;
      font-size: 0.8125rem;
      font-weight: 700;
      cursor: pointer;
      transition: background 0.15s ease, border-color 0.15s ease, opacity 0.15s ease;
    }
    .quizzers-section .quiz-pager-btn:hover:not(:disabled) {
      background: #e8f2fa;
      border-color: rgba(22, 101, 160, 0.35);
    }
    .quizzers-section .quiz-pager-btn:disabled {
      opacity: 0.45;
      cursor: not-allowed;
    }
    .quizzers-section .quiz-control-pagesize {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      flex-shrink: 0;
    }
    .quizzers-section .quiz-control-pagesize__label {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      color: #64748b;
      white-space: nowrap;
    }
    .quizzers-section .quiz-control-pagesize select {
      min-height: 2.35rem;
      padding: 0.4rem 1.75rem 0.4rem 0.65rem;
      border-radius: 0.65rem;
      border: 1px solid rgba(22, 101, 160, 0.22);
      background: #fff;
      color: #143d59;
      font-size: 0.8125rem;
      font-weight: 700;
      cursor: pointer;
    }
    html[data-student-theme="dark"] .quizzers-section .quiz-table-pager__info,
    html[data-student-theme="dark"] .quizzers-section .quiz-control-pagesize__label {
      color: var(--student-text-secondary, #9aa8c0);
    }
    html[data-student-theme="dark"] .quizzers-section .quiz-pager-btn,
    html[data-student-theme="dark"] .quizzers-section .quiz-control-pagesize select {
      background: var(--student-input-bg, rgba(15, 23, 42, 0.72));
      border-color: var(--student-border, rgba(148, 183, 255, 0.14));
      color: var(--student-text, #f4f7fb);
    }
    .quizzers-section .qq-grid-head,
    .quizzers-section .qq-grid-row {
      display: grid;
      grid-template-columns:
        minmax(10rem, 1.28fr)
        minmax(4.5rem, 0.42fr)
        minmax(6.25rem, 0.5fr)
        minmax(9.5rem, 0.88fr)
        minmax(7rem, 0.58fr)
        minmax(4rem, 0.32fr)
        minmax(10.5rem, 1fr);
      gap: 0.5rem 0.75rem;
      align-items: center;
    }
    .quizzers-section .qq-grid-head {
      padding: 0.72rem 1.1rem;
      border-bottom: 1px solid #dbe7f5;
      background: linear-gradient(180deg, #edf6ff 0%, #f7fbff 100%);
      font-size: 0.75rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #143d59;
    }
    .quizzers-section .qq-grid-head span:first-child {
      text-align: left;
    }
    .quizzers-section .qq-grid-head span:not(:first-child) {
      text-align: center;
    }
    .quizzers-section .qq-list-body .qq-grid-row {
      padding: 0.85rem 1.1rem;
      border-top: 1px solid #e8f0f8;
      transition: background-color 0.2s ease;
    }
    .quizzers-section .qq-list-body .qq-grid-row:first-child {
      border-top: none;
    }
    .quizzers-section .qq-list-body .qq-grid-row:hover {
      background: #f8fbff;
    }
    .quizzers-section .qq-cell--title .qq-title-line {
      display: block;
      font-weight: 800;
      color: #0f2f52;
      letter-spacing: 0.01em;
      line-height: 1.35;
      font-size: 0.9rem;
    }
    .quizzers-section .qq-type-tag {
      display: inline-flex;
      align-items: center;
      gap: 0.28rem;
      margin-top: 0.35rem;
      padding: 0.15rem 0.45rem;
      border-radius: 999px;
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.03em;
      text-transform: uppercase;
      border: 1px solid #dbe7f5;
      background: #fff;
      color: #0f3960;
    }
    .quizzers-section .qq-type-tag--topical {
      border-color: rgba(124, 58, 237, 0.35);
      color: #5b21b6;
      background: rgba(245, 243, 255, 0.65);
    }
    .quizzers-section .qq-type-tag--randomized {
      border-color: rgba(14, 165, 233, 0.45);
      color: #0369a1;
      background: rgba(240, 249, 255, 0.75);
    }
    .quizzers-section .qq-muted {
      font-size: 0.84rem;
      font-weight: 600;
      color: #475569;
    }
    /* Center column content under centered headers (duration, last attempt, status, attempts, action) */
    .quizzers-section .qq-cell--title {
      text-align: left;
      align-self: center;
    }
    .quizzers-section .qq-cell--questions,
    .quizzers-section .qq-cell--duration,
    .quizzers-section .qq-cell--attempt,
    .quizzers-section .qq-cell--status,
    .quizzers-section .qq-cell--attempts {
      display: flex;
      justify-content: center;
      align-items: center;
      align-self: center;
      text-align: center;
      min-width: 0;
      font-variant-numeric: tabular-nums;
    }
    .quizzers-section .qq-qcount {
      display: inline-flex;
      min-width: 2rem;
      justify-content: center;
      padding: 0.2rem 0.55rem;
      border-radius: 0.5rem;
      font-size: 0.8125rem;
      font-weight: 800;
      font-variant-numeric: tabular-nums;
      background: rgba(22, 101, 160, 0.12);
      color: #143d59;
    }
    .quizzers-section .quiz-counter-chip--questions {
      border-color: rgba(22, 101, 160, 0.35);
      background: rgba(22, 101, 160, 0.1);
    }
    .quizzers-section .quiz-counter-chip--questions b {
      color: #1665A0;
    }
    .quizzers-section .qq-cell--duration {
      flex-wrap: wrap;
      gap: 0.28rem;
    }
    .quizzers-section .qq-inline-ico {
      display: inline-flex;
      margin-right: 0;
      color: #1665a0;
      opacity: 0.88;
      flex-shrink: 0;
    }
    .quizzers-section .qq-date-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.34rem;
      padding: 0.2rem 0.52rem;
      border-radius: 0.55rem;
      border: 1px solid #cde2f4;
      background: #f6fbff;
      color: #0f3960;
      font-size: 0.74rem;
      font-weight: 700;
      white-space: nowrap;
      line-height: 1.2;
      max-width: 100%;
    }
    .quizzers-section .qq-date-chip.qq-date-chip--muted {
      border-color: #e2e8f0;
      background: #f8fafc;
      color: #64748b;
      font-weight: 700;
    }
    .quizzers-section .qq-last-stack {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.22rem;
      min-width: 0;
      width: 100%;
      max-width: 100%;
    }
    .quizzers-section .qq-last-date {
      font-size: 0.69rem;
      font-weight: 700;
      color: #64748b;
    }
    .quizzers-section .qq-grid-row .quiz-score-badge-lg {
      font-size: 0.78rem;
      padding: 0.22rem 0.48rem;
      min-width: 2.35rem;
    }
    .quizzers-section .qq-grid-row .quiz-status-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.32rem;
      padding: 0.2rem 0.55rem;
      border-radius: 9999px;
      font-size: 0.72rem;
      font-weight: 700;
      border: 1px solid transparent;
    }
    .quizzers-section .qq-grid-row .quiz-status-badge.passed {
      color: #065f46;
      background: #ecfdf5;
      border-color: #a7f3d0;
    }
    .quizzers-section .qq-grid-row .quiz-status-badge.failed {
      color: #b91c1c;
      background: #fef2f2;
      border-color: #fecaca;
    }
    .quizzers-section .qq-grid-row .quiz-status-badge.in-progress {
      color: #1d4ed8;
      background: #eff6ff;
      border-color: #bfdbfe;
    }
    .quizzers-section .qq-grid-row .quiz-status-badge.not-started {
      color: #64748b;
      background: #f8fafc;
      border-color: #e2e8f0;
    }
    .quizzers-section .qq-cell--status .quiz-status-badge {
      flex-shrink: 0;
    }
    .quizzers-section .qq-cell--action {
      display: flex;
      justify-content: center;
      align-items: center;
      padding-right: 0.15rem;
    }
    .quizzers-section .qq-action-cluster {
      display: flex;
      flex-wrap: nowrap;
      justify-content: center;
      align-items: center;
      gap: 0.45rem;
    }
    .quizzers-section .qq-grid-row .quiz-btn {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.44rem 0.82rem;
      border-radius: 0.6rem;
      font-size: 0.8rem;
      font-weight: 800;
      border: 1px solid #cde2f4;
      transition: transform 0.18s ease, box-shadow 0.2s ease, background-color 0.18s ease, border-color 0.18s ease;
      box-shadow: 0 6px 18px -16px rgba(20, 61, 89, 0.55);
    }
    .quizzers-section .qq-grid-row .quiz-btn:hover {
      transform: translateY(-1px);
    }
    .quizzers-section .qq-grid-row .quiz-btn-primary,
    .quizzers-section .qq-grid-row .quiz-take-again-btn {
      background: linear-gradient(135deg, #1665a0 0%, #0d4f80 100%) !important;
      color: #fff !important;
      border-color: #1665a0 !important;
      box-shadow: 0 10px 20px -16px rgba(13, 79, 128, 0.95);
    }
    .quizzers-section .qq-grid-row .quiz-btn-primary:hover,
    .quizzers-section .qq-grid-row .quiz-take-again-btn:hover {
      background: linear-gradient(135deg, #145a8f 0%, #0b436c 100%) !important;
      border-color: #145a8f !important;
    }
    .quizzers-section .qq-grid-row .quiz-btn-outline {
      background: #fff;
      color: #1665a0;
      border-color: #cde2f4;
    }
    .quizzers-section .qq-grid-row .quiz-btn-outline:hover {
      background: #f4f9fe;
      border-color: #8fc0e8;
      color: #0a4f7e;
    }
    .quizzers-section .qq-grid-row .quiz-btn-amber {
      border-color: rgba(245, 158, 11, 0.55);
      background: linear-gradient(180deg, #fffbeb 0%, #fef3c7 100%);
      color: #b45309;
    }
    .quizzers-section .qq-empty-state {
      color: #64748b;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      padding: 2.25rem 1.25rem;
    }
    .quizzers-section .qq-empty-state i {
      color: #1665a0;
      background: #eef6ff;
      border: 1px solid #cde2f4;
      border-radius: 9999px;
      padding: 0.7rem;
      font-size: 1.1rem;
      margin-bottom: 0.65rem;
    }
    @media (max-width: 900px) {
      .quizzers-section .quiz-table-scroll {
        overflow-x: visible;
      }
      .quizzers-section .quiz-table-shell.qq-list-shell {
        min-width: 0 !important;
      }
      .quizzers-section .qq-grid-head {
        display: none !important;
      }
      .quizzers-section .qq-grid-row {
        display: grid !important;
        grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        gap: 0.65rem 0.85rem !important;
        padding: 0.95rem 0.9rem !important;
        align-items: start !important;
      }
      .quizzers-section .qq-cell {
        display: flex !important;
        flex-direction: column !important;
        align-items: flex-start !important;
        justify-content: flex-start !important;
        gap: 0.18rem !important;
        padding: 0 !important;
        min-width: 0 !important;
        text-align: left !important;
      }
      .quizzers-section .qq-cell--title,
      .quizzers-section .qq-cell--action {
        grid-column: 1 / -1 !important;
      }
      .quizzers-section .qq-cell--title {
        padding-bottom: 0.35rem !important;
        border-bottom: 1px solid #f1f5f9;
      }
      .quizzers-section .qq-cell--action {
        padding-top: 0.35rem !important;
      }
      .quizzers-section .qq-cell::before {
        display: block;
        font-size: 0.64rem;
        font-weight: 800;
        text-transform: uppercase;
        color: #94a3b8;
        letter-spacing: 0.06em;
        margin: 0 !important;
      }
      .quizzers-section .qq-cell--title::before { content: "Quiz title"; }
      .quizzers-section .qq-cell--questions::before { content: "Questions"; }
      .quizzers-section .qq-cell--duration::before { content: "Duration"; }
      .quizzers-section .qq-cell--attempt::before { content: "Last attempt"; }
      .quizzers-section .qq-cell--status::before { content: "Status"; }
      .quizzers-section .qq-cell--attempts::before { content: "Attempts"; }
      .quizzers-section .qq-cell--action::before { display: none; }
      .quizzers-section .qq-last-stack {
        align-items: flex-start;
      }
    }
    .quiz-filter-pills { overflow-wrap: anywhere; }

    /* Quizzers - unified control panel (search + sort + apply | status + counters), separate from list/cards */
    .quizzers-section .quiz-control-panel {
      margin: 0.65rem 1rem 0.85rem;
      padding: 0.95rem 1rem 1rem;
      border-radius: 0.75rem;
      border: 1px solid rgba(22, 101, 160, 0.11);
      background: #fff;
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 10px 32px -18px rgba(20, 61, 89, 0.14);
    }
    @media (min-width: 640px) {
      .quizzers-section .quiz-control-panel {
        margin-left: 1.5rem;
        margin-right: 1.5rem;
        padding: 1.05rem 1.15rem 1.05rem;
      }
    }
    .quizzers-section .quiz-control-panel__row {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.6rem 0.85rem;
    }
    .quizzers-section .quiz-control-panel__row + .quiz-control-panel__row {
      margin-top: 0.95rem;
      padding-top: 0.95rem;
      border-top: 1px solid rgba(15, 23, 42, 0.06);
    }
    .quizzers-section .quiz-control-panel__row--top {
      justify-content: space-between;
    }
    .quizzers-section .quiz-control-search {
      position: relative;
      flex: 1 1 220px;
      min-width: 0;
    }
    .quizzers-section .quiz-control-search .quiz-title-filter-input {
      width: 100%;
      border-radius: 0.62rem;
      border: 1px solid rgba(148, 163, 184, 0.42);
      background: #f8fafc;
      padding: 0.56rem 0.85rem 0.56rem 2.45rem;
      font-size: 0.875rem;
      font-weight: 500;
      color: #0f172a;
      transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease;
    }
    .quizzers-section .quiz-control-search .quiz-title-filter-input::placeholder {
      color: rgba(100, 116, 139, 0.75);
    }
    .quizzers-section .quiz-control-search .quiz-title-filter-input:hover {
      border-color: rgba(22, 101, 160, 0.25);
      background: #fff;
    }
    .quizzers-section .quiz-control-search .quiz-title-filter-input:focus {
      outline: none;
      border-color: #1665A0;
      background: #fff;
      box-shadow: 0 0 0 3px rgba(22, 101, 160, 0.11);
    }
    .quizzers-section .quiz-control-search > .bi {
      position: absolute;
      left: 0.78rem;
      top: 50%;
      transform: translateY(-50%);
      color: rgba(100, 116, 139, 0.85);
      font-size: 0.95rem;
      pointer-events: none;
    }
    .quizzers-section .quiz-control-actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.45rem;
      flex-shrink: 0;
    }
    .quizzers-section .quiz-control-sort {
      min-width: 9.75rem;
      border-radius: 0.62rem;
      border: 1px solid rgba(148, 163, 184, 0.42);
      background: #fff;
      padding: 0.5rem 0.6rem;
      font-size: 0.8125rem;
      font-weight: 600;
      color: #334155;
      cursor: pointer;
      transition: border-color 0.18s ease, box-shadow 0.18s ease;
    }
    .quizzers-section .quiz-control-sort:focus {
      outline: none;
      border-color: #1665A0;
      box-shadow: 0 0 0 3px rgba(22, 101, 160, 0.1);
    }
    .quizzers-section .quiz-control-apply {
      display: inline-flex;
      align-items: center;
      gap: 0.32rem;
      padding: 0.5rem 0.95rem;
      border-radius: 0.62rem;
      border: 1px solid #124a73;
      background: #1665A0;
      color: #fff;
      font-size: 0.8125rem;
      font-weight: 700;
      cursor: pointer;
      box-shadow: 0 6px 18px -10px rgba(22, 101, 160, 0.55);
      transition: background 0.18s ease, transform 0.18s ease, border-color 0.18s ease;
    }
    .quizzers-section .quiz-control-apply:hover {
      background: #143D59;
      border-color: #0f2d44;
      transform: translateY(-1px);
    }
    .quizzers-section .quiz-control-panel__row--bottom {
      justify-content: space-between;
      align-items: flex-end;
      gap: 0.85rem 1.1rem;
    }
    .quizzers-section .quiz-control-status {
      flex: 1 1 220px;
      min-width: 0;
    }
    .quizzers-section .quiz-control-panel__hint {
      display: block;
      font-size: 0.625rem;
      font-weight: 700;
      letter-spacing: 0.12em;
      text-transform: uppercase;
      color: rgba(100, 116, 139, 0.88);
      margin: 0 0 0.4rem 0;
    }
    .quizzers-section .quiz-filter-pills--modern {
      display: flex;
      flex-wrap: wrap;
      gap: 0.38rem;
    }
    .quizzers-section button.quiz-status-filter-pill {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      min-height: 2.35rem;
      padding: 0.38rem 0.85rem;
      border-radius: 9999px;
      font-size: 0.78rem;
      font-weight: 600;
      cursor: pointer;
      border: 1px solid #e2e8f0;
      background: #fff;
      color: #64748b;
      transition: border-color 0.16s ease, color 0.16s ease, background 0.16s ease, transform 0.16s ease;
    }
    .quizzers-section button.quiz-status-filter-pill i {
      font-size: 0.95rem;
      opacity: 0.88;
    }
    .quizzers-section button.quiz-status-filter-pill:hover {
      border-color: #cbd5e1;
      color: #334155;
      transform: translateY(-1px);
    }
    .quizzers-section button.quiz-status-filter-pill.is-active {
      background: #1665A0;
      color: #fff;
      border-color: #1665A0;
    }
    .quizzers-section button.quiz-status-filter-pill.is-active:hover {
      color: #fff;
      background: #143D59;
      border-color: #143D59;
    }
    .quizzers-section button.quiz-filter-pill--passed:not(.is-active) {
      border-color: rgba(167, 243, 208, 0.85);
      background: #f0fdf4;
      color: #15803d;
    }
    .quizzers-section button.quiz-filter-pill--failed:not(.is-active) {
      border-color: rgba(254, 202, 202, 0.9);
      background: #fef2f2;
      color: #b91c1c;
    }
    .quizzers-section button.quiz-filter-pill--progress:not(.is-active) {
      border-color: rgba(253, 230, 138, 0.9);
      background: #fffbeb;
      color: #a16207;
    }
    .quizzers-section button.quiz-filter-pill--notstarted:not(.is-active) {
      border-color: #e2e8f0;
      background: #f8fafc;
      color: #64748b;
    }
    .quizzers-section .quiz-control-counters {
      display: flex;
      flex-wrap: wrap;
      justify-content: flex-end;
      gap: 0.38rem;
      max-width: 100%;
    }
    .quizzers-section .quiz-counter-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.28rem;
      padding: 0.32rem 0.5rem;
      border-radius: 0.5rem;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      font-size: 0.72rem;
      font-weight: 600;
      color: #475569;
      white-space: nowrap;
    }
    .quizzers-section .quiz-counter-chip i {
      font-size: 0.88rem;
      color: #1665A0;
      opacity: 0.88;
    }
    .quizzers-section .quiz-counter-chip b {
      font-weight: 800;
      color: #0f172a;
      margin-left: 0.12rem;
    }
    @media (max-width: 768px) {
      .quizzers-section .quiz-control-panel__row--bottom {
        flex-direction: column;
        align-items: stretch;
      }
      .quizzers-section .quiz-control-counters {
        justify-content: flex-start;
      }
    }
    @media (prefers-reduced-motion: reduce) {
      .quizzers-section button.quiz-status-filter-pill:hover,
      .quizzers-section .quiz-control-apply:hover,
      .quizzers-section .quiz-card.quiz-card-item:hover {
        transform: none;
      }
    }

    /* Quizzers: main Randomized / Topical switch (header center) */
    .quizzers-type-switch {
      display: inline-flex;
      align-items: stretch;
      padding: 0.22rem;
      border-radius: 9999px;
      background: linear-gradient(145deg, rgba(255, 255, 255, 0.98) 0%, rgba(232, 242, 250, 0.92) 100%);
      border: 1px solid rgba(22, 101, 160, 0.18);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.95) inset,
        0 4px 14px rgba(20, 61, 89, 0.08),
        0 1px 3px rgba(20, 61, 89, 0.05);
      gap: 0.15rem;
    }
    .quizzers-type-switch__btn {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      padding: 0.45rem 0.95rem;
      border: none;
      border-radius: 9999px;
      font-size: 0.8125rem;
      font-weight: 700;
      letter-spacing: 0.02em;
      cursor: pointer;
      transition:
        color 0.22s ease,
        background 0.22s ease,
        box-shadow 0.22s ease,
        transform 0.2s cubic-bezier(0.22, 1, 0.36, 1);
      color: rgba(20, 61, 89, 0.52);
      background: transparent;
      white-space: nowrap;
    }
    .quizzers-type-switch__btn:hover:not(.is-active) {
      color: #1665A0;
      background: rgba(232, 242, 250, 0.85);
      transform: translateY(-1px);
      box-shadow: 0 4px 12px rgba(51, 147, 255, 0.18);
    }
    .quizzers-type-switch__btn:active:not(.is-active) {
      transform: translateY(0);
    }
    .quizzers-type-switch__btn.is-active {
      color: #fff;
      background: linear-gradient(145deg, #1e7cc8 0%, #1665A0 52%, #124a73 100%);
      box-shadow:
        0 2px 10px rgba(22, 101, 160, 0.38),
        0 0 0 1px rgba(255, 255, 255, 0.12) inset;
    }
    .quizzers-type-switch__btn.is-active--topical {
      background: linear-gradient(145deg, #7c3aed 0%, #6d28d9 52%, #5b21b6 100%);
      box-shadow:
        0 2px 10px rgba(109, 40, 217, 0.35),
        0 0 0 1px rgba(255, 255, 255, 0.12) inset;
    }
    .quizzers-type-switch__btn i {
      font-size: 1rem;
      opacity: 0.92;
    }
    /* Left | center type | right view - grid from sm up so typical tablets/laptops stay horizontal */
    .quizzers-header.quizzers-header--triple {
      display: flex;
      flex-direction: column;
      align-items: stretch;
      gap: 0.875rem;
      flex-wrap: nowrap;
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.72) 0%, rgba(232, 242, 250, 0.65) 55%, rgba(240, 247, 252, 0.88) 100%);
      border-bottom: 1px solid rgba(22, 101, 160, 0.14);
      box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.95);
    }
    @media (min-width: 640px) {
      .quizzers-header.quizzers-header--triple {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        grid-template-rows: auto;
        align-items: center;
        column-gap: 1rem;
        row-gap: 0.75rem;
        padding-top: 1.125rem;
        padding-bottom: 1.125rem;
      }
      .quizzers-header.quizzers-header--triple .quizzers-header__lead {
        grid-column: 1;
        justify-self: start;
        align-self: center;
        min-width: 0;
        text-align: left;
      }
      .quizzers-header.quizzers-header--triple .quizzers-header__type {
        grid-column: 2;
        justify-self: center;
        align-self: center;
        width: auto;
        max-width: 100%;
      }
      .quizzers-header.quizzers-header--triple .quizzers-header__view {
        grid-column: 3;
        justify-self: end;
        align-self: center;
        width: auto;
        margin-left: auto;
      }
    }
    @media (max-width: 639.98px) {
      .quizzers-header.quizzers-header--triple .quizzers-header__lead { order: 1; }
      .quizzers-header.quizzers-header--triple .quizzers-header__type {
        order: 2;
        justify-content: center;
        width: 100%;
      }
      .quizzers-header.quizzers-header--triple .quizzers-header__view {
        order: 3;
        width: 100%;
        justify-content: center;
      }
    }

    .quizzers-header__view .materials-view-toggle__label {
      color: rgba(20, 61, 89, 0.42);
      font-weight: 800;
    }
    .quizzers-header__view .materials-view-seg {
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.98) inset,
        0 4px 14px rgba(20, 61, 89, 0.07);
    }

    /* Quiz list/cards subtle fade when switching type (opacity-only avoids subpixel "blur" from scaled layers) */
    .quiz-quizzers-page-body {
      padding: 0.45rem 0 1.1rem;
      transition: opacity 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .quiz-quizzers-page-body.is-fading {
      opacity: 0;
      pointer-events: none;
    }
    @media (prefers-reduced-motion: reduce) {
      .quiz-quizzers-page-body,
      .quiz-quizzers-page-body.is-fading {
        transition: opacity 0.12s ease;
        transform: none !important;
      }
      .quizzers-type-switch__btn {
        transition: none;
      }
      .quizzers-type-switch__btn:hover:not(.is-active) {
        transform: none;
      }
    }

    /* No matches (search / status / type) - full-width flex so card is truly centered */
    .quizzers-section .quiz-quizzers-filter-empty {
      box-sizing: border-box;
      width: 100%;
      max-width: 100%;
      padding: 0.5rem 1rem 1.25rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
    }
    @media (min-width: 640px) {
      .quizzers-section .quiz-quizzers-filter-empty {
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
    }
    .quizzers-section .quiz-quizzers-filter-empty[hidden] {
      display: none !important;
    }
    .quizzers-section .quiz-quizzers-filter-empty.is-visible {
      display: flex !important;
      animation: quizQuizzersFilterEmptyIn 0.55s cubic-bezier(0.22, 1, 0.36, 1) both;
    }
    @keyframes quizQuizzersFilterEmptyIn {
      from {
        opacity: 0;
        transform: translateY(14px) scale(0.98);
      }
      to {
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }
    .quizzers-section .quiz-quizzers-filter-empty__card {
      box-sizing: border-box;
      width: 100%;
      max-width: 26rem;
      margin: 0;
      padding: 1.65rem 1.4rem 1.5rem;
      border-radius: 1rem;
      border: 1px solid rgba(22, 101, 160, 0.18);
      background: linear-gradient(165deg, #ffffff 0%, rgba(232, 242, 250, 0.65) 48%, rgba(241, 245, 249, 0.5) 100%);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 18px 42px -30px rgba(20, 61, 89, 0.28),
        0 4px 14px rgba(15, 23, 42, 0.06);
      text-align: center;
      align-self: center;
    }
    .quizzers-section .quiz-quizzers-filter-empty__icon-wrap {
      width: 3.25rem;
      height: 3.25rem;
      margin: 0 auto 1rem;
      display: flex;
      align-items: center;
      justify-content: center;
      border-radius: 1rem;
      background: linear-gradient(145deg, rgba(22, 101, 160, 0.12) 0%, rgba(124, 58, 237, 0.1) 100%);
      border: 1px solid rgba(22, 101, 160, 0.2);
      color: #1665a0;
      font-size: 1.35rem;
      animation: quizQuizzersEmptyIconFloat 2.8s ease-in-out infinite;
    }
    @keyframes quizQuizzersEmptyIconFloat {
      0%, 100% { transform: translateY(0); }
      50% { transform: translateY(-5px); }
    }
    .quizzers-section .quiz-quizzers-filter-empty__title {
      margin: 0 0 0.45rem;
      font-size: 1.0625rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      color: #0f2f52;
      line-height: 1.35;
      text-align: center;
      text-wrap: balance;
    }
    .quizzers-section .quiz-quizzers-filter-empty__text {
      margin: 0 0 1.15rem;
      font-size: 0.875rem;
      line-height: 1.55;
      color: #64748b;
      font-weight: 500;
      text-align: center;
      text-wrap: balance;
    }
    .quizzers-section .quiz-quizzers-filter-empty__btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      padding: 0.52rem 1.15rem;
      border-radius: 0.65rem;
      font-size: 0.8125rem;
      font-weight: 700;
      cursor: pointer;
      border: 1px solid rgba(22, 101, 160, 0.35);
      background: linear-gradient(180deg, #ffffff 0%, #f4f9fe 100%);
      color: #143d59;
      box-shadow: 0 6px 18px -14px rgba(22, 101, 160, 0.55);
      transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.2s ease, background 0.18s ease;
    }
    .quizzers-section .quiz-quizzers-filter-empty__btn:hover {
      transform: translateY(-1px);
      border-color: #1665a0;
      background: #fff;
      box-shadow: 0 10px 26px -18px rgba(22, 101, 160, 0.65);
    }
    @media (prefers-reduced-motion: reduce) {
      .quizzers-section .quiz-quizzers-filter-empty.is-visible {
        animation: none;
        opacity: 1;
        transform: none;
      }
      .quizzers-section .quiz-quizzers-filter-empty__icon-wrap {
        animation: none;
      }
      .quizzers-section .quiz-quizzers-filter-empty__btn:hover {
        transform: none;
      }
    }

    .quiz-last-score-label { font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #94a3b8; }
    .quiz-score-badge-lg { display: inline-flex; align-items: center; justify-content: center; min-width: 3rem; padding: 0.35rem 0.65rem; border-radius: 9999px; font-size: 0.875rem; font-weight: 700; transition: transform 0.2s ease, box-shadow 0.2s ease; }
    .quiz-score-badge-lg.pass {
      background: #dcfce7;
      color: #15803d;
      box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.35);
    }
    .quiz-score-badge-lg.fail {
      background: #fee2e2;
      color: #b91c1c;
      box-shadow: 0 0 0 1px rgba(239, 68, 68, 0.4);
    }
    .quiz-status-badge { display: inline-flex; align-items: center; padding: 0.4rem 0.75rem; border-radius: 9999px; font-size: 0.8125rem; font-weight: 700; }
    .quiz-status-badge.passed { background: #dcfce7; color: #15803d; }
    .quiz-status-badge.failed { background: #fee2e2; color: #b91c1c; }
    .quiz-status-badge.in-progress { background: #fef9c3; color: #a16207; }
    .quiz-status-badge.not-started { background: #f1f5f9; color: #64748b; }
    .quiz-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      padding: 0.5rem 1rem;
      border-radius: 10px;
      font-size: 0.8125rem;
      font-weight: 600;
      text-decoration: none;
      transition: transform 0.18s ease, box-shadow 0.22s ease;
    }
    .quiz-btn:hover {
      transform: translateY(-2px);
      box-shadow:
        0 0 0 1px rgba(51, 147, 255, 0.8),
        0 10px 24px rgba(51, 147, 255, 0.6);
    }
    .quiz-btn-primary { background: #1665A0; color: #fff; border: none; }
    .quiz-btn-primary:hover { background: #143D59; color: #fff; }
    .quiz-take-again-btn.quiz-btn { background-color: #1665A0 !important; color: #fff !important; }
    .quiz-take-again-btn.quiz-btn:hover { background-color: #143D59 !important; color: #fff !important; }
    .quiz-btn-outline { background: #fff; color: #475569; border: 2px solid #e2e8f0; }
    .quiz-btn-outline:hover { background: #f8fafc; border-color: #94a3b8; color: #1e293b; }
    .quiz-btn-amber { background: #f59e0b; color: #fff; border: none; }
    .quiz-btn-amber:hover { background: #d97706; color: #fff; }
    .quiz-empty-state { padding: 3rem 1.5rem; text-align: center; background: linear-gradient(to bottom, rgba(240, 247, 252, 0.5), transparent); }
    .quiz-empty-state .quiz-empty-icon { font-size: 3.5rem; color: rgba(22, 101, 160, 0.4); margin-bottom: 1rem; display: block; }
    .quiz-empty-state .quiz-empty-msg { font-size: 1rem; font-weight: 600; color: #143D59; margin: 0; }
    @media (max-width: 768px) {
      .quizzers-section .quizzers-header { padding: 1rem 1rem; }
      .quizzers-section .quizzers-title { font-size: 1.125rem; }
      .quizzers-section .quizzers-subtitle { font-size: 0.8125rem; }
    }
    @media (max-width: 480px) {
      .quiz-btn { padding: 0.375rem 0.75rem; font-size: 0.75rem; }
    }
    /* Row enter/leave when filtering (smooth expand/collapse) */
    .quiz-row-enter { opacity: 0; transform: translateX(-8px); }
    .quiz-row-enter-active { transition: opacity 0.3s ease, transform 0.3s ease; }
    .quiz-row-enter-to { opacity: 1; transform: translateX(0); }
    .quiz-row-leave { opacity: 1; transform: translateX(0); }
    .quiz-row-leave-active { transition: opacity 0.25s ease, transform 0.25s ease; }
    .quiz-row-leave-to { opacity: 0; transform: translateX(8px); }

    /* Materials: view toggle (cards / list) */
    .materials-view-toggle {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      flex-shrink: 0;
    }
    .materials-view-toggle__label {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: rgba(20, 61, 89, 0.45);
      display: none;
    }
    @media (min-width: 640px) {
      .materials-view-toggle__label {
        display: block;
      }
    }
    .materials-view-seg {
      display: inline-flex;
      padding: 0.2rem;
      border-radius: 0.875rem;
      background: rgba(255, 255, 255, 0.85);
      border: 1px solid rgba(22, 101, 160, 0.18);
      box-shadow: 0 1px 3px rgba(20, 61, 89, 0.06);
    }
    .materials-view-seg button {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.45rem 0.75rem;
      border: none;
      border-radius: 0.65rem;
      font-size: 0.8125rem;
      font-weight: 700;
      color: rgba(20, 61, 89, 0.55);
      background: transparent;
      cursor: pointer;
      transition: color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
    }
    .materials-view-seg button:hover {
      color: #1665A0;
      background: rgba(232, 242, 250, 0.9);
    }
    .materials-view-seg button.is-active {
      color: #fff;
      background: linear-gradient(145deg, #1e7cc8 0%, #1665A0 55%, #124a73 100%);
      box-shadow: 0 2px 10px rgba(22, 101, 160, 0.35);
    }
    .materials-view-seg button i {
      font-size: 1rem;
      opacity: 0.95;
    }
    .materials-view-seg button:hover:not(.is-active) i {
      opacity: 1;
    }

    /* Materials: lesson cards */
    .lesson-cards-wrap {
      padding: 1rem 1rem 1.25rem;
    }
    @media (min-width: 640px) {
      .lesson-cards-wrap {
        padding: 1.25rem 1.5rem 1.5rem;
      }
    }
    .lesson-cards-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
      gap: 1rem 1.125rem;
    }
    .lesson-card {
      position: relative;
      display: flex;
      flex-direction: column;
      min-height: 100%;
      padding: 0;
      border-radius: 1rem;
      text-decoration: none;
      color: inherit;
      background: linear-gradient(165deg, #ffffff 0%, #f5f9fd 55%, #eef5fb 100%);
      border: 1px solid rgba(22, 101, 160, 0.14);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.95) inset,
        0 4px 16px rgba(20, 61, 89, 0.07),
        0 1px 3px rgba(20, 61, 89, 0.05);
      transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
      overflow: hidden;
    }
    .lesson-card::before {
      content: "";
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: linear-gradient(90deg, #1665A0, #3393ff, #1665A0);
      opacity: 0.85;
      transform: scaleX(0.35);
      transform-origin: left;
      transition: transform 0.28s ease;
    }
    .lesson-card:hover {
      transform: translateY(-4px);
      border-color: rgba(22, 101, 160, 0.32);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 12px 32px rgba(22, 101, 160, 0.14),
        0 4px 12px rgba(20, 61, 89, 0.08);
    }
    .lesson-card:hover::before {
      transform: scaleX(1);
    }
    .lesson-card:focus-visible {
      outline: 2px solid #1665A0;
      outline-offset: 3px;
    }
    .lesson-card__media {
      position: relative;
      aspect-ratio: 16 / 9;
      background: linear-gradient(145deg, #143d59 0%, #1665a0 50%, #0c2742 100%);
      overflow: hidden;
    }
    .lesson-card__thumb-img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      transform: scale(1.01);
      transition: transform 0.35s ease;
    }
    .lesson-card:hover .lesson-card__thumb-img {
      transform: scale(1.05);
    }
    .lesson-card__media-fallback {
      position: absolute;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(155deg, rgba(20, 61, 89, 0.92) 0%, rgba(22, 101, 160, 0.75) 100%);
      color: rgba(255, 255, 255, 0.35);
      font-size: 2.5rem;
    }
    .lesson-card__media-scrim {
      position: absolute;
      inset: 0;
      pointer-events: none;
      background: linear-gradient(
        180deg,
        rgba(15, 41, 62, 0.62) 0%,
        rgba(15, 41, 62, 0.2) 42%,
        transparent 72%
      );
    }
    .lesson-card__media-bar {
      position: absolute;
      left: 0;
      right: 0;
      top: 0;
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.75rem 0.75rem 0.5rem;
      z-index: 2;
    }
    .lesson-card__badge {
      flex-shrink: 0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 2.25rem;
      height: 2.25rem;
      padding: 0 0.5rem;
      border-radius: 0.75rem;
      font-size: 0.8125rem;
      font-weight: 800;
      letter-spacing: 0.04em;
      color: #1665A0;
      background: linear-gradient(180deg, #e8f2fa 0%, #dceaf5 100%);
      border: 1px solid rgba(22, 101, 160, 0.2);
      box-shadow: 0 1px 2px rgba(20, 61, 89, 0.06);
    }
    .lesson-card__media .lesson-card__badge {
      color: #1665A0;
      background: rgba(255, 255, 255, 0.96);
      border: 1px solid rgba(255, 255, 255, 0.45);
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.22);
    }
    .lesson-card__icon {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.875rem;
      color: #fff;
      background: linear-gradient(145deg, #1e7cc8 0%, #1665A0 50%, #124a73 100%);
      box-shadow: 0 4px 12px rgba(22, 101, 160, 0.35);
      font-size: 1.125rem;
    }
    .lesson-card__media .lesson-card__icon {
      color: #fff;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.28);
      backdrop-filter: blur(8px);
      -webkit-backdrop-filter: blur(8px);
      box-shadow: 0 4px 14px rgba(15, 23, 42, 0.25);
    }
    .lesson-card__body {
      display: flex;
      flex-direction: column;
      flex: 1;
      min-height: 0;
      padding: 1rem 1rem 1.125rem;
    }
    .lesson-watch-badge {
      position: absolute;
      left: 0.75rem;
      bottom: 0.75rem;
      z-index: 3;
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      padding: 0.28rem 0.55rem;
      border-radius: 999px;
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.02em;
      line-height: 1.1;
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18);
      pointer-events: none;
    }
    .lesson-watch-badge--done {
      color: #065f46;
      background: #d1fae5;
      border: 1px solid #6ee7b7;
    }
    .lesson-watch-badge--progress {
      color: #9a3412;
      background: #ffedd5;
      border: 1px solid #fdba74;
    }
    .lesson-watch-badge--new {
      color: #1e3a5f;
      background: rgba(255, 255, 255, 0.95);
      border: 1px solid rgba(22, 101, 160, 0.25);
    }
    .lesson-list__action .lesson-watch-badge {
      position: static;
      box-shadow: none;
    }
    .lesson-watch-bar {
      margin: 0.45rem 0 0.15rem;
    }
    .lesson-watch-bar--list {
      margin-top: 0.4rem;
      max-width: 14rem;
    }
    .lesson-watch-bar__track {
      height: 0.35rem;
      border-radius: 999px;
      background: rgba(22, 101, 160, 0.12);
      overflow: hidden;
    }
    .lesson-watch-bar__fill {
      height: 100%;
      width: 0;
      border-radius: inherit;
      background: linear-gradient(90deg, #1665A0, #3b9fd9);
      transition: width 0.25s ease;
    }
    .lesson-watch-bar__fill.is-done {
      background: linear-gradient(90deg, #059669, #34d399);
    }
    .lesson-watch-bar__meta {
      display: block;
      margin-top: 0.25rem;
      font-size: 0.7rem;
      color: rgba(20, 61, 89, 0.65);
      font-weight: 600;
    }
.lesson-card__title {
      margin: 0;
      font-size: 0.98rem;
      font-weight: 700;
      line-height: 1.4;
      color: #143D59;
      display: -webkit-box;
      -webkit-line-clamp: 3;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .lesson-card__meta {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      margin-top: auto;
      padding-top: 0.875rem;
      border-top: 1px solid rgba(22, 101, 160, 0.1);
    }
    .lesson-card__hint {
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: rgba(20, 61, 89, 0.45);
    }
    .lesson-card__cta {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.8125rem;
      font-weight: 700;
      color: #1665A0;
    }
    .lesson-card:hover .lesson-card__cta {
      color: #0f4d7a;
    }
    .lesson-card:hover .lesson-card__cta i {
      transform: translateX(3px);
    }
    .lesson-card__cta i {
      font-size: 0.95rem;
      transition: transform 0.2s ease;
    }
    .lesson-empty-state {
      grid-column: 1 / -1;
      text-align: center;
      padding: 2.5rem 1.5rem;
      border-radius: 1rem;
      border: 1px dashed rgba(22, 101, 160, 0.25);
      background: rgba(232, 242, 250, 0.45);
      color: rgba(20, 61, 89, 0.65);
      font-size: 0.9375rem;
      font-weight: 500;
      line-height: 1.5;
    }
    .lesson-empty-state i {
      display: block;
      font-size: 2.25rem;
      color: rgba(22, 101, 160, 0.35);
      margin-bottom: 0.75rem;
    }

    /* Materials: modern list view */
    .lesson-list-wrap {
      padding: 0.75rem 1rem 1.25rem;
    }
    @media (min-width: 640px) {
      .lesson-list-wrap {
        padding: 1rem 1.5rem 1.5rem;
      }
    }
    .lesson-list {
      list-style: none;
      margin: 0;
      padding: 0;
      border-radius: 1rem;
      overflow: hidden;
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.95) 0%, rgba(245, 249, 253, 0.98) 100%);
      border: 1px solid rgba(22, 101, 160, 0.12);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 4px 20px rgba(20, 61, 89, 0.06);
    }
    .lesson-list__item {
      border-bottom: 1px solid rgba(22, 101, 160, 0.08);
    }
    .lesson-list__item:last-child {
      border-bottom: none;
    }
    .lesson-list__link {
      display: flex;
      align-items: stretch;
      gap: 0.75rem 1rem;
      padding: 0.875rem 1rem;
      text-decoration: none;
      color: inherit;
      transition: background 0.2s ease, box-shadow 0.2s ease;
    }
    @media (min-width: 640px) {
      .lesson-list__link {
        padding: 1rem 1.125rem;
        gap: 1rem 1.25rem;
      }
    }
    .lesson-list__link:hover {
      background: linear-gradient(90deg, rgba(232, 242, 250, 0.65) 0%, rgba(255, 255, 255, 0.4) 100%);
      box-shadow: inset 3px 0 0 #1665A0;
    }
    .lesson-list__link:focus-visible {
      outline: 2px solid #1665A0;
      outline-offset: -2px;
    }
    .lesson-list__thumb-wrap {
      flex-shrink: 0;
      position: relative;
      width: 5rem;
      aspect-ratio: 16 / 9;
      border-radius: 0.5rem;
      overflow: hidden;
      align-self: center;
      background: linear-gradient(145deg, #143d59 0%, #1665a0 100%);
      border: 1px solid rgba(22, 101, 160, 0.22);
      box-shadow: 0 2px 8px rgba(20, 61, 89, 0.1);
    }
    .lesson-list__thumb {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
    }
    .lesson-list__thumb-fallback {
      position: absolute;
      inset: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      color: rgba(255, 255, 255, 0.45);
      font-size: 1.2rem;
    }
    .lesson-list__idx {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.875rem;
      font-size: 0.8125rem;
      font-weight: 800;
      color: #1665A0;
      background: linear-gradient(180deg, #e8f2fa 0%, #dceaf5 100%);
      border: 1px solid rgba(22, 101, 160, 0.2);
      box-shadow: 0 1px 3px rgba(20, 61, 89, 0.06);
    }
    .lesson-list__body {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      justify-content: center;
      gap: 0.2rem;
    }
    .lesson-list__title {
      margin: 0;
      font-size: 0.9375rem;
      font-weight: 700;
      line-height: 1.45;
      color: #143D59;
    }
    @media (min-width: 640px) {
      .lesson-list__title {
        font-size: 1rem;
      }
    }
    .lesson-list__sub {
      font-size: 0.75rem;
      font-weight: 600;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      color: rgba(20, 61, 89, 0.42);
    }
    .lesson-list__action {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      align-self: center;
    }
    .lesson-list__pill {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      padding: 0.4rem 0.75rem;
      border-radius: 9999px;
      font-size: 0.75rem;
      font-weight: 700;
      color: #1665A0;
      background: rgba(232, 242, 250, 0.95);
      border: 1px solid rgba(22, 101, 160, 0.2);
      transition: transform 0.2s ease, background 0.2s ease, color 0.2s ease;
    }
    .lesson-list__link:hover .lesson-list__pill {
      background: #1665A0;
      color: #fff;
      border-color: transparent;
      transform: translateX(2px);
    }
    .lesson-list__pill i {
      font-size: 1.1rem;
      transition: transform 0.2s ease;
    }
    .lesson-list__link:hover .lesson-list__pill i {
      transform: translateX(3px);
    }

    /* Test Bank: card/list views (mirrors materials UI) */
    .testbank-wrap {
      padding: 1rem 1rem 1.25rem;
    }
    @media (min-width: 640px) {
      .testbank-wrap {
        padding: 1.25rem 1.5rem 1.5rem;
      }
    }
    .testbank-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
      gap: 1rem 1.125rem;
    }
    .testbank-card {
      position: relative;
      display: flex;
      flex-direction: column;
      min-height: 100%;
      padding: 1rem 1rem 1.125rem;
      border-radius: 1rem;
      text-decoration: none;
      color: inherit;
      background: linear-gradient(165deg, #ffffff 0%, #f5f9fd 55%, #eef5fb 100%);
      border: 1px solid rgba(22, 101, 160, 0.14);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 0.95) inset,
        0 4px 16px rgba(20, 61, 89, 0.07),
        0 1px 3px rgba(20, 61, 89, 0.05);
      transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
      overflow: hidden;
    }
    .testbank-card::before {
      content: "";
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: linear-gradient(90deg, #1665A0, #3393ff, #1665A0);
      opacity: 0.85;
      transform: scaleX(0.35);
      transform-origin: left;
      transition: transform 0.28s ease;
    }
    .testbank-card:hover {
      transform: translateY(-4px);
      border-color: rgba(22, 101, 160, 0.32);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 12px 32px rgba(22, 101, 160, 0.14),
        0 4px 12px rgba(20, 61, 89, 0.08);
    }
    .testbank-card:hover::before { transform: scaleX(1); }
    .testbank-card:focus-visible { outline: 2px solid #1665A0; outline-offset: 3px; }
    .testbank-card__top {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 0.75rem;
      margin-bottom: 0.625rem;
    }
    .testbank-card__badge {
      flex-shrink: 0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 2.25rem;
      height: 2.25rem;
      padding: 0 0.5rem;
      border-radius: 0.75rem;
      font-size: 0.8125rem;
      font-weight: 800;
      letter-spacing: 0.04em;
      color: #1665A0;
      background: linear-gradient(180deg, #e8f2fa 0%, #dceaf5 100%);
      border: 1px solid rgba(22, 101, 160, 0.2);
      box-shadow: 0 1px 2px rgba(20, 61, 89, 0.06);
    }
    .testbank-card__icon {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.875rem;
      color: #fff;
      background: linear-gradient(145deg, #1e7cc8 0%, #1665A0 50%, #124a73 100%);
      box-shadow: 0 4px 12px rgba(22, 101, 160, 0.35);
      font-size: 1.125rem;
    }
    .testbank-card__title {
      margin: 0;
      font-size: 0.98rem;
      font-weight: 700;
      line-height: 1.4;
      color: #143D59;
      display: -webkit-box;
      -webkit-line-clamp: 3;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .testbank-card__meta {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      margin-top: auto;
      padding-top: 0.875rem;
      border-top: 1px solid rgba(22, 101, 160, 0.1);
    }
    .testbank-card__hint {
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: rgba(20, 61, 89, 0.45);
    }
    .testbank-card__cta {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.8125rem;
      font-weight: 700;
      color: #1665A0;
    }
    .testbank-card:hover .testbank-card__cta { color: #0f4d7a; }
    .testbank-card:hover .testbank-card__cta i { transform: translateX(3px); }
    .testbank-card__cta i { font-size: 0.95rem; transition: transform 0.2s ease; }
    .testbank-list-wrap { padding: 0.75rem 1rem 1.25rem; }
    @media (min-width: 640px) {
      .testbank-list-wrap { padding: 1rem 1.5rem 1.5rem; }
    }
    .testbank-empty-state {
      text-align: center;
      padding: 2.5rem 1.5rem;
      border-radius: 1rem;
      border: 1px dashed rgba(22, 101, 160, 0.25);
      background: rgba(232, 242, 250, 0.45);
      color: rgba(20, 61, 89, 0.65);
      font-size: 0.9375rem;
      font-weight: 500;
      line-height: 1.5;
    }
    .testbank-empty-state i {
      display: block;
      font-size: 2.25rem;
      color: rgba(22, 101, 160, 0.35);
      margin-bottom: 0.75rem;
    }

    /* Quizzers card grid - same horizontal gutter as .quiz-table-view / control panel */
    .quizzers-section .quiz-cards-view {
      padding: 0 1rem 0.25rem;
    }
    @media (min-width: 640px) {
      .quizzers-section .quiz-cards-view {
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
    }
    .quizzers-section .quiz-cards-wrap {
      padding: 0.4rem 0 1.35rem;
    }
    .quizzers-section .quiz-cards-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr));
      gap: 1rem 1.125rem;
      align-items: stretch;
    }
    .quizzers-section .quiz-card.quiz-card-item {
      position: relative;
      display: flex;
      flex-direction: column;
      min-height: 100%;
      padding: 1.05rem 1.1rem 1rem;
      border-radius: 0.875rem;
      text-decoration: none;
      color: inherit;
      background: #fff;
      border: 1px solid rgba(148, 163, 184, 0.28);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 14px 36px -26px rgba(15, 23, 42, 0.18),
        0 2px 8px rgba(15, 23, 42, 0.04);
      transition:
        transform 0.22s cubic-bezier(0.22, 1, 0.36, 1),
        box-shadow 0.22s ease,
        border-color 0.2s ease;
      overflow: hidden;
    }
    .quizzers-section .quiz-card.quiz-card-item::before {
      content: "";
      position: absolute;
      inset: 0 0 auto 0;
      height: 4px;
      border-radius: 0.875rem 0.875rem 0 0;
      background: linear-gradient(90deg, #1665A0 0%, #3393ff 50%, #124a73 100%);
      opacity: 0.92;
      transform: scaleX(0.28);
      transform-origin: left;
      transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
    }
    .quizzers-section .quiz-card.quiz-card-item[data-quiz-type="topical"]::before {
      background: linear-gradient(90deg, #1665A0 0%, #7c3aed 55%, #1665A0 100%);
    }
    .quizzers-section .quiz-card.quiz-card-item[data-quiz-type="randomized"]::before {
      background: linear-gradient(90deg, #0ea5e9 0%, #1665A0 50%, #0369a1 100%);
    }
    .quizzers-section .quiz-card.quiz-card-item:hover {
      transform: translateY(-4px);
      border-color: rgba(22, 101, 160, 0.35);
      box-shadow:
        0 1px 0 rgba(255, 255, 255, 1) inset,
        0 22px 44px -28px rgba(22, 101, 160, 0.35),
        0 8px 20px rgba(15, 23, 42, 0.07);
    }
    .quizzers-section .quiz-card.quiz-card-item:hover::before {
      transform: scaleX(1);
    }
    .quizzers-section .quiz-card__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 0.65rem;
      margin-bottom: 0.65rem;
      padding-bottom: 0.55rem;
      border-bottom: 1px solid rgba(226, 232, 240, 0.95);
    }
    .quizzers-section .quiz-card__title {
      margin: 0;
      flex: 1;
      min-width: 0;
      font-size: 1.02rem;
      font-weight: 700;
      line-height: 1.38;
      letter-spacing: -0.02em;
      color: #0f172a;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .quizzers-section .quiz-card__head .quiz-status-badge {
      flex-shrink: 0;
      font-size: 0.72rem;
      padding: 0.32rem 0.6rem;
      max-width: 42%;
      text-align: center;
      line-height: 1.25;
    }
    .quizzers-section .quiz-card__meta {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 0.5rem;
      margin-bottom: 0.85rem;
    }
    .quizzers-section .quiz-card__chip {
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.2rem;
      min-height: 3.35rem;
      padding: 0.45rem 0.35rem;
      border-radius: 0.625rem;
      border: 1px solid rgba(226, 232, 240, 0.95);
      background: linear-gradient(180deg, #f8fafc 0%, #f1f5f9 100%);
      text-align: center;
    }
    .quizzers-section .quiz-card__chip--type {
      border-color: rgba(22, 101, 160, 0.2);
      background: linear-gradient(180deg, rgba(232, 242, 250, 0.65) 0%, rgba(241, 245, 249, 0.9) 100%);
    }
    .quizzers-section .quiz-card__k {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.25rem;
      font-size: 0.6rem;
      font-weight: 700;
      letter-spacing: 0.07em;
      text-transform: uppercase;
      color: #64748b;
      margin: 0;
    }
    .quizzers-section .quiz-card__k i {
      font-size: 0.85rem;
      color: #1665A0;
      opacity: 0.85;
    }
    .quizzers-section .quiz-card__v {
      display: block;
      font-size: 0.8125rem;
      font-weight: 700;
      color: #1e293b;
      line-height: 1.25;
      font-variant-numeric: tabular-nums;
    }
    .quizzers-section .quiz-card__actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: flex-end;
      gap: 0.5rem;
      margin-top: auto;
      padding-top: 0.75rem;
    }
    .quizzers-section .quiz-card__actions .quiz-btn {
      border-radius: 0.625rem;
    }
    .quizzers-section .quiz-card-empty {
      grid-column: 1 / -1;
      text-align: center;
      padding: 2.75rem 1.5rem;
      border-radius: 0.875rem;
      border: 1px dashed rgba(22, 101, 160, 0.28);
      background: linear-gradient(165deg, rgba(248, 250, 252, 0.95) 0%, rgba(232, 242, 250, 0.5) 100%);
      color: #475569;
      font-size: 0.9375rem;
      font-weight: 600;
      line-height: 1.55;
    }
    .quizzers-section .quiz-card-empty i {
      display: block;
      font-size: 2.35rem;
      color: rgba(22, 101, 160, 0.38);
      margin-bottom: 0.85rem;
    }
</style>
<style>
  .student-shell-page { background: transparent; min-height: 100%; }
  html[data-student-theme="light"] .student-shell-page {
    background: linear-gradient(180deg, #eef5fc 0%, #e4f0fa 45%, #ebf4fc 100%);
  }
  .student-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    border-radius: 1rem;
    border: 1px solid rgba(255, 255, 255, 0.16);
    background:
      radial-gradient(ellipse 70% 80% at 100% 0%, rgba(242, 176, 30, 0.18), transparent 55%),
      radial-gradient(ellipse 55% 70% at 0% 100%, rgba(59, 159, 217, 0.22), transparent 50%),
      linear-gradient(135deg, rgba(18, 42, 72, 0.96) 0%, rgba(14, 28, 48, 0.97) 48%, rgba(10, 18, 32, 0.98) 100%);
    box-shadow:
      0 18px 40px -22px rgba(8, 26, 46, 0.7),
      inset 0 1px 0 rgba(255, 255, 255, 0.12);
    min-height: 0;
    transition: box-shadow 0.4s cubic-bezier(0.22, 1, 0.36, 1), transform 0.4s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.3s ease;
  }
  .student-hero.student-hero--brand {
    backdrop-filter: blur(14px) saturate(140%);
  }
  .student-hero--has-cover {
    background: #0f2744;
  }
  .student-hero--has-cover:hover {
    border-color: rgba(255, 255, 255, 0.32);
    box-shadow:
      0 22px 48px -24px rgba(15, 23, 42, 0.55),
      0 0 0 1px rgba(255, 255, 255, 0.1) inset;
    transform: translateY(-2px);
  }
  .student-hero__media {
    position: absolute;
    inset: 0;
    z-index: 0;
    pointer-events: none;
  }
  .student-hero__img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    transform: scale(1.045);
    transition: transform 0.65s cubic-bezier(0.22, 1, 0.36, 1);
  }
  .student-hero--has-cover:hover .student-hero__img {
    transform: scale(1.07);
  }
  .student-hero__veil {
    position: absolute;
    inset: 0;
    z-index: 1;
    pointer-events: none;
    background: linear-gradient(
      105deg,
      rgba(10, 28, 48, 0.82) 0%,
      rgba(18, 52, 82, 0.48) 52%,
      rgba(22, 101, 160, 0.22) 100%
    );
  }
  .student-hero[data-subject-theme="afar"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(59, 7, 100, 0.82) 0%, rgba(88, 28, 135, 0.45) 50%, rgba(192, 38, 211, 0.2) 100%);
  }
  .student-hero[data-subject-theme="aud-prob"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(8, 47, 73, 0.85) 0%, rgba(14, 116, 144, 0.42) 55%, rgba(6, 182, 212, 0.18) 100%);
  }
  .student-hero[data-subject-theme="aud-theories"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(30, 41, 59, 0.88) 0%, rgba(51, 65, 85, 0.5) 52%, rgba(100, 116, 139, 0.22) 100%);
  }
  .student-hero[data-subject-theme="far"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(88, 28, 28, 0.78) 0%, rgba(127, 29, 29, 0.42) 52%, rgba(251, 113, 133, 0.2) 100%);
  }
  .student-hero[data-subject-theme="mas"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(20, 45, 35, 0.82) 0%, rgba(34, 84, 61, 0.48) 52%, rgba(134, 239, 172, 0.14) 100%);
  }
  .student-hero[data-subject-theme="rfbt"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(60, 15, 15, 0.85) 0%, rgba(91, 20, 20, 0.48) 52%, rgba(185, 28, 28, 0.2) 100%);
  }
  .student-hero[data-subject-theme="tax"] .student-hero__veil {
    background: linear-gradient(105deg, rgba(67, 42, 14, 0.82) 0%, rgba(120, 53, 15, 0.45) 52%, rgba(245, 158, 11, 0.2) 100%);
  }
  .student-hero__body {
    position: relative;
    z-index: 2;
    display: flex;
    flex-direction: column;
    align-items: stretch;
    justify-content: flex-start;
    gap: 1rem;
    width: 100%;
    min-width: 0;
  }
  .student-hero__nav {
    flex-shrink: 0;
  }
  .student-hero__main {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 1rem;
    width: 100%;
    min-width: 0;
  }
  @media (min-width: 768px) {
    .student-hero__main {
      flex-direction: row;
      align-items: flex-end;
      justify-content: space-between;
      gap: 1.25rem 1.5rem;
    }
  }
  .student-hero__identity {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    min-width: 0;
    flex: 1;
  }
  .student-hero .hero-title-wrap h1 {
    font-size: clamp(1.65rem, 3.5vw, 2.15rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.15;
    margin: 0;
  }
  .student-hero .hero-title-wrap p {
    margin: 0.4rem 0 0;
    font-size: 0.9rem;
    line-height: 1.45;
    color: rgba(226, 236, 248, 0.82);
    max-width: 36rem;
  }
  .student-hero__meta {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.45rem;
    width: 100%;
    max-width: 14.5rem;
    padding: 0.55rem;
    border-radius: 0.9rem;
    background: rgba(7, 14, 28, 0.35);
    border: 1px solid rgba(255, 255, 255, 0.14);
    backdrop-filter: blur(10px);
  }
  .student-hero__meta-item {
    display: flex;
    flex-direction: column;
    gap: 0.12rem;
    min-width: 0;
    padding: 0.45rem 0.55rem;
    border-radius: 0.65rem;
    background: rgba(255, 255, 255, 0.06);
    border: 1px solid rgba(255, 255, 255, 0.08);
  }
  .student-hero__meta-label {
    font-size: 0.62rem;
    font-weight: 750;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: rgba(186, 214, 255, 0.72);
  }
  .student-hero__meta-value {
    font-size: 1.05rem;
    font-weight: 800;
    color: #fff;
    font-variant-numeric: tabular-nums;
    line-height: 1.2;
    word-break: break-word;
  }
  .student-hero__meta-value--sm {
    font-size: 0.88rem;
    font-weight: 750;
  }
  .student-hero .btn-back-subjects {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.5rem 1rem;
    border-radius: 9999px;
    font-weight: 600;
    font-size: 0.875rem;
    letter-spacing: 0.02em;
    color: rgba(255, 255, 255, 0.95);
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.32);
    box-shadow: 0 1px 0 rgba(255, 255, 255, 0.2) inset, 0 6px 20px rgba(0, 0, 0, 0.12);
    text-decoration: none;
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    transition: transform 0.25s cubic-bezier(0.22, 1, 0.36, 1), box-shadow 0.25s ease, border-color 0.25s ease,
      background 0.25s ease, color 0.2s ease;
  }
  @media (min-width: 640px) {
    .student-hero .btn-back-subjects {
      padding: 0.5625rem 1.125rem;
      font-size: 0.9375rem;
    }
  }
  .student-hero .btn-back-subjects:hover {
    color: #fff;
    background: rgba(255, 255, 255, 0.24);
    border-color: rgba(255, 255, 255, 0.45);
    box-shadow: 0 1px 0 rgba(255, 255, 255, 0.28) inset, 0 10px 28px rgba(0, 0, 0, 0.16);
    transform: translateY(-1px);
  }
  .student-hero .btn-back-subjects:active {
    transform: translateY(0);
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.14);
  }
  .student-hero .btn-back-subjects i {
    font-size: 1.05rem;
    opacity: 0.92;
  }
  .student-hero--has-cover:hover .btn-back-subjects {
    border-color: rgba(255, 255, 255, 0.38);
  }
  .student-hero__icon-chip {
    display: flex;
    height: 3.15rem;
    width: 3.15rem;
    align-items: center;
    justify-content: center;
    border-radius: 0.95rem;
    background: linear-gradient(145deg, rgba(59, 159, 217, 0.45) 0%, rgba(22, 101, 160, 0.55) 100%);
    border: 1px solid rgba(255, 255, 255, 0.28);
    box-shadow: 0 10px 22px -12px rgba(0, 0, 0, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.22);
    transition: transform 0.4s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.3s ease, box-shadow 0.3s ease, background 0.3s ease;
    flex-shrink: 0;
  }
  @media (min-width: 640px) {
    .student-hero__icon-chip {
      height: 3.5rem;
      width: 3.5rem;
    }
  }
  .student-hero--has-cover:hover .student-hero__icon-chip {
    transform: scale(1.06) rotate(-2deg);
    box-shadow: 0 8px 22px rgba(0, 0, 0, 0.18);
  }
  .student-hero[data-subject-theme="afar"] .student-hero__icon-chip {
    background: rgba(168, 85, 247, 0.28);
    border-color: rgba(244, 114, 182, 0.45);
    color: #fce7f3;
  }
  .student-hero[data-subject-theme="aud-prob"] .student-hero__icon-chip {
    background: rgba(14, 165, 233, 0.22);
    border-color: rgba(34, 211, 238, 0.4);
    color: #e0f2fe;
  }
  .student-hero[data-subject-theme="aud-theories"] .student-hero__icon-chip {
    background: rgba(148, 163, 184, 0.22);
    border-color: rgba(203, 213, 225, 0.45);
    color: #f1f5f9;
  }
  .student-hero[data-subject-theme="far"] .student-hero__icon-chip {
    background: rgba(251, 113, 133, 0.22);
    border-color: rgba(254, 202, 202, 0.5);
    color: #fff1f2;
  }
  .student-hero[data-subject-theme="mas"] .student-hero__icon-chip {
    background: rgba(74, 222, 128, 0.18);
    border-color: rgba(134, 239, 172, 0.4);
    color: #ecfccb;
  }
  .student-hero[data-subject-theme="rfbt"] .student-hero__icon-chip {
    background: rgba(185, 28, 28, 0.28);
    border-color: rgba(252, 165, 165, 0.42);
    color: #fee2e2;
  }
  .student-hero[data-subject-theme="tax"] .student-hero__icon-chip {
    background: rgba(245, 158, 11, 0.24);
    border-color: rgba(253, 230, 138, 0.5);
    color: #fffbeb;
  }
  .student-hero h1 {
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25), 0 2px 16px rgba(0, 0, 0, 0.18);
  }
  .student-hero .hero-title-wrap p {
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.22);
  }
  .student-hero--has-cover:hover .student-hero__meta {
    border-color: rgba(255, 255, 255, 0.22);
    background: rgba(7, 14, 28, 0.42);
  }
  @media (prefers-reduced-motion: reduce) {
    .student-hero--has-cover:hover {
      transform: none;
    }
    .student-hero__img,
    .student-hero--has-cover:hover .student-hero__img {
      transform: scale(1.03);
      transition: none;
    }
    .student-hero--has-cover:hover .student-hero__icon-chip {
      transform: none;
    }
    .student-hero .btn-back-subjects:hover {
      transform: none;
    }
  }
  .dash-anim { opacity: 0; transform: translateY(10px); animation: dashFadeUp .55s ease-out forwards; }
  .delay-1 { animation-delay: .05s; } .delay-2 { animation-delay: .12s; } .delay-3 { animation-delay: .18s; }
  @keyframes dashFadeUp { to { opacity: 1; transform: translateY(0); } }
  .student-subject-page .rounded-2xl { border-radius: 0.75rem !important; }
  .student-subject-page .rounded-xl { border-radius: 0.625rem !important; }
  .student-subject-page .rounded-lg { border-radius: 0.5rem !important; }
  /* Light content protection - non-intrusive */
  .student-protected {
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
  }
  .student-protected ::selection {
    background: transparent;
  }

    .sr-only {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
    }

    /* Materials: search + sort toolbar */
    .materials-toolbar {
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      padding: 0.75rem 1rem 1rem;
      border-top: 1px solid rgba(22, 101, 160, 0.08);
      background: linear-gradient(180deg, rgba(255, 255, 255, 0.65) 0%, rgba(240, 247, 252, 0.5) 100%);
    }
    @media (min-width: 640px) {
      .materials-toolbar {
        flex-direction: row;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        padding: 0.875rem 1.5rem 1.125rem;
      }
    }
    .materials-search-wrap {
      position: relative;
      flex: 1;
      min-width: 0;
      max-width: 100%;
    }
    @media (min-width: 640px) {
      .materials-search-wrap {
        max-width: 22rem;
      }
    }
    .materials-search-wrap .materials-search-icon {
      position: absolute;
      left: 0.85rem;
      top: 50%;
      transform: translateY(-50%);
      color: rgba(20, 61, 89, 0.38);
      font-size: 1rem;
      pointer-events: none;
    }
    .materials-search-input {
      width: 100%;
      padding: 0.55rem 2.5rem 0.55rem 2.45rem;
      border-radius: 0.75rem;
      border: 1px solid rgba(22, 101, 160, 0.2);
      background: #fff;
      font-size: 0.9375rem;
      color: #143D59;
      box-shadow: 0 1px 2px rgba(20, 61, 89, 0.04);
      transition: border-color 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    }
    .materials-search-input::placeholder {
      color: rgba(20, 61, 89, 0.42);
    }
    .materials-search-input:hover {
      border-color: rgba(22, 101, 160, 0.32);
    }
    .materials-search-input:focus {
      outline: none;
      border-color: rgba(22, 101, 160, 0.55);
      box-shadow: 0 0 0 3px rgba(22, 101, 160, 0.14);
    }
    .materials-search-clear {
      position: absolute;
      right: 0.4rem;
      top: 50%;
      transform: translateY(-50%);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.85rem;
      height: 1.85rem;
      border: none;
      border-radius: 0.5rem;
      background: rgba(20, 61, 89, 0.06);
      color: rgba(20, 61, 89, 0.55);
      cursor: pointer;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .materials-search-clear:hover {
      background: rgba(22, 101, 160, 0.12);
      color: #1665A0;
    }
    .materials-sort-group {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      flex-shrink: 0;
    }
    .materials-sort-group__label {
      font-size: 0.7rem;
      font-weight: 700;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: rgba(20, 61, 89, 0.45);
      white-space: nowrap;
    }
    .materials-sort-select {
      min-width: 10.5rem;
      padding: 0.5rem 2rem 0.5rem 0.65rem;
      border-radius: 0.75rem;
      border: 1px solid rgba(22, 101, 160, 0.2);
      background-color: #fff;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='%23143D59' viewBox='0 0 16 16'%3E%3Cpath d='M8 11L3 6h10l-5 5z'/%3E%3C/svg%3E");
      background-repeat: no-repeat;
      background-position: right 0.6rem center;
      background-size: 0.7rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #143D59;
      cursor: pointer;
      appearance: none;
      -webkit-appearance: none;
      box-shadow: 0 1px 2px rgba(20, 61, 89, 0.05);
      transition: border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .materials-sort-select:hover {
      border-color: rgba(22, 101, 160, 0.35);
    }
    .materials-sort-select:focus {
      outline: none;
      border-color: rgba(22, 101, 160, 0.55);
      box-shadow: 0 0 0 3px rgba(22, 101, 160, 0.14);
    }
    .materials-results-hint {
      font-size: 0.75rem;
      color: rgba(20, 61, 89, 0.5);
      padding: 0 1rem 0.5rem;
      margin: 0;
    }
    @media (min-width: 640px) {
      .materials-results-hint {
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
    }
    .lesson-no-match {
      margin: 0 1rem 1.25rem;
      padding: 1.75rem 1.25rem;
      text-align: center;
      border-radius: 0.875rem;
      border: 1px dashed rgba(22, 101, 160, 0.25);
      background: rgba(232, 242, 250, 0.45);
      color: rgba(20, 61, 89, 0.75);
      font-size: 0.9375rem;
      font-weight: 600;
    }
    .lesson-no-match i {
      display: block;
      font-size: 1.75rem;
      margin-bottom: 0.5rem;
      opacity: 0.55;
      color: #1665A0;
    }
    @media (min-width: 640px) {
      .lesson-no-match {
        margin-left: 1.5rem;
        margin-right: 1.5rem;
      }
    }
</style>
<script>
window.__EREVIEW_SUBJECT_PAGE__ = <?php echo json_encode(['lessons' => $lessonsForAlpine], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
</script>
<script>
document.addEventListener('alpine:init', function() {
  Alpine.data('subjectPage', function() {
    return {
      activeTab: 'materials',
      materialsView: 'cards',
      materialsLessons: [],
      materialsSearch: '',
      materialsSort: 'lesson_asc',
      quizzersTypePage: 'topical',
      quizzersContentFade: false,
      testBankView: 'cards',
      switchQuizzersTypePage: function () {
        var self = this;
        this.quizzersContentFade = true;
        window.setTimeout(function () {
          self.quizzersTypePage = 'topical';
          window.location.hash = '#quizzers-topical';
          try {
            document.dispatchEvent(new CustomEvent('ereview-quizzers-type', { detail: { type: 'topical' }, bubbles: true }));
          } catch (e) {}
          window.requestAnimationFrame(function () {
            self.quizzersContentFade = false;
          });
        }, 120);
      },
      persistPref: function(key, value) {
        try {
          localStorage.setItem(key, value);
        } catch (e) {}
      },
      /**
       * Replace vumbnail / missing thumbs with Vimeo CDN URLs via oEmbed (browser fetch; works when third-party proxy shows a lock image).
       */
      hydrateVimeoThumbs: function() {
        var lessons = this.materialsLessons || [];
        var queue = lessons.filter(function(l) {
          var pageUrl = (l.vimeoOembedUrl || '').trim();
          if (!pageUrl) return false;
          var t = (l.thumb || '');
          if (t.indexOf('vimeocdn.com') !== -1 && t.indexOf('vumbnail.com') === -1) return false;
          return true;
        });
        if (queue.length === 0) return;
        var concurrency = 4;
        var i = 0;
        function runOne() {
          if (i >= queue.length) return Promise.resolve();
          var lesson = queue[i++];
          var embedUrl = 'https://vimeo.com/api/oembed.json?url=' + encodeURIComponent(lesson.vimeoOembedUrl) + '&width=1280';
          return fetch(embedUrl, { mode: 'cors', credentials: 'omit' })
            .then(function(r) { return r.ok ? r.json() : Promise.reject(new Error('oembed')); })
            .then(function(data) {
              if (data && data.thumbnail_url) {
                var u = String(data.thumbnail_url).replace(/^http:\/\//i, 'https://');
                lesson.thumb = u;
              }
            })
            .catch(function() {})
            .then(function() { return runOne(); });
        }
        var starters = [];
        for (var k = 0; k < Math.min(concurrency, queue.length); k++) {
          starters.push(runOne());
        }
        return Promise.all(starters);
      },
      get materialsFiltered() {
        var list = this.materialsLessons.slice();
        var q = (this.materialsSearch || '').trim().toLowerCase();
        if (q) {
          list = list.filter(function(l) {
            var t = (l.title || '').toLowerCase();
            var d = (l.desc || '').toLowerCase();
            return t.indexOf(q) !== -1 || d.indexOf(q) !== -1;
          });
        }
        var sort = this.materialsSort;
        if (sort === 'title_asc') {
          list.sort(function(a, b) {
            return (a.title || '').localeCompare(b.title || '', undefined, { sensitivity: 'base' });
          });
        } else if (sort === 'title_desc') {
          list.sort(function(a, b) {
            return (b.title || '').localeCompare(a.title || '', undefined, { sensitivity: 'base' });
          });
        } else if (sort === 'lesson_desc') {
          list.sort(function(a, b) { return b.id - a.id; });
        } else {
          list.sort(function(a, b) { return a.id - b.id; });
        }
        return list;
      },
      init: function() {
        try {
          if (window.__EREVIEW_SUBJECT_PAGE__ && Array.isArray(window.__EREVIEW_SUBJECT_PAGE__.lessons)) {
            this.materialsLessons = window.__EREVIEW_SUBJECT_PAGE__.lessons.slice();
          }
        } catch (e) {}
        var h = window.location.hash;
        if (h === '#quizzers') this.activeTab = 'quizzers';
        else if (h === '#quizzers-topical' || h === '#quizzers-randomized') { this.activeTab = 'quizzers'; this.quizzersTypePage = 'topical'; }
        else if (h === '#materials') this.activeTab = 'materials';
        else if (h === '#testbank') this.activeTab = 'testbank';
        try {
          var v = localStorage.getItem('ereview_materials_view');
          if (v === 'list' || v === 'cards') this.materialsView = v;
        } catch (e) {}
        try {
          var tv = localStorage.getItem('ereview_testbank_view');
          if (tv === 'list' || tv === 'cards') this.testBankView = tv;
        } catch (e) {}
        try {
          var ms = localStorage.getItem('ereview_materials_sort');
          if (ms === 'lesson_asc' || ms === 'lesson_desc' || ms === 'title_asc' || ms === 'title_desc') {
            this.materialsSort = ms;
          }
        } catch (e) {}
        var self = this;
        setTimeout(function() { self.hydrateVimeoThumbs(); }, 0);
        setTimeout(function() {
          try {
            document.dispatchEvent(new CustomEvent('ereview-quizzers-type', { detail: { type: self.quizzersTypePage }, bubbles: true }));
          } catch (e) {}
        }, 0);
      }
    };
  });
});
</script>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    @media (max-width: 640px) {
      .student-subject-page .student-dashboard-page { padding-left: 0.75rem; padding-right: 0.75rem; }
      .student-subject-page header h1 { font-size: 1.5rem !important; line-height: 1.18 !important; word-break: break-word; }
      .subject-folder-tabs {
        display: flex;
        flex-wrap: nowrap;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        scrollbar-width: none;
        gap: 0.25rem;
      }
      .subject-folder-tab {
        white-space: nowrap;
        flex: 0 0 auto;
        padding: 0.65rem 0.9rem !important;
        font-size: 0.82rem !important;
      }
      .subject-folder-panel {
        padding: 1rem 0.85rem !important;
        border-radius: 0 14px 14px 14px !important;
      }
      .subject-materials-toolbar,
      .qq-toolbar,
      .testbank-toolbar {
        gap: 0.55rem !important;
      }
      .subject-materials-search,
      .qq-search,
      .testbank-search {
        flex: 1 1 100% !important;
        min-width: 0 !important;
        max-width: 100% !important;
      }
      .lesson-list__link {
        display: grid !important;
        grid-template-columns: auto minmax(0, 1fr) !important;
        align-items: start !important;
        gap: 0.45rem 0.85rem !important;
        padding: 0.9rem 0.65rem !important;
      }
      .lesson-list__idx {
        display: none !important;
      }
      .lesson-list__thumb-wrap {
        width: 5.5rem !important;
        align-self: start !important;
        margin-top: 0.15rem;
      }
      .lesson-list__body {
        min-width: 0 !important;
      }
      .lesson-list__title {
        font-size: 0.92rem !important;
        line-height: 1.3 !important;
      }
      .lesson-list__meta {
        grid-column: 2 !important;
        justify-content: flex-start !important;
        margin-left: 0 !important;
        padding-top: 0.1rem;
      }
      .quiz-confirm-overlay {
        padding: 1rem !important;
      }
      .quiz-confirm-card {
        max-width: calc(100vw - 2rem) !important;
        padding: 1.35rem 1.15rem !important;
      }
    }
  </style>
</head>
<body class="font-sans antialiased student-protected student-subject-page student-shell-page" x-data="subjectPage">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
  <section class="dash-anim delay-1" style="margin-bottom: 1.75rem;">
    <?php
      $subjectHeroLessonCount = count($lessonsRows);
      $subjectHeroQuizCount = count($quizIds);
      $rawSubjName = trim((string)($subject['subject_name'] ?? ''));
      $snLower = strtolower($rawSubjName);
      $fullTitleMap = [
          'far' => 'Financial Accounting and Reporting',
          'afar' => 'Advanced Financial Accounting and Reporting',
          'aud prob' => 'Auditing Problems',
          'aud theories' => 'Auditing Theory',
          'tax' => 'Taxation',
          'rfbt' => 'Regulatory Framework for Business Transactions',
          'mas' => 'Management Advisory Services',
      ];
      $subjectFullTitle = $fullTitleMap[$snLower] ?? $rawSubjName;
      $subjectAcronym = strlen($rawSubjName) <= 12 ? strtoupper($rawSubjName) : strtoupper(substr($rawSubjName, 0, 4));

      $rawHeroDesc = trim((string)($subject['description'] ?? ''));
      if ($rawHeroDesc !== '' && preg_match('/^(?:.*?)(?:\s*[—–]\s*|\s*---+\s*)(.+)$/u', $rawHeroDesc, $dm)) {
          $subjectHeroDesc = ucfirst(trim($dm[1]));
      } else {
          $subjectHeroDesc = $rawHeroDesc !== '' ? ucfirst($rawHeroDesc) : 'Lessons, quizzes, and test bank for this subject.';
      }
    ?>
    <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
      <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;"><?php echo h($subjectAcronym); ?></span>
      <a href="student_subjects" class="inline-flex items-center justify-center rounded-full border border-slate-200 bg-white text-[#143D59] hover:border-[#1F58C3] hover:text-[#1F58C3] transition shrink-0 no-underline" style="grid-column: 1; grid-row: 2; width: 2.5rem; height: 2.5rem;" aria-label="Back to Subjects" title="Back to Subjects">
        <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
      </a>
      <div style="grid-column: 2; grid-row: 2; min-width: 0;">
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent; line-height: 1.12;"><?php echo h($subjectFullTitle); ?></h1>
      </div>
      <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0" style="grid-column: 2; grid-row: 3;"><?php echo h($subjectHeroDesc); ?></p>
    </header>
  </section>

  <!-- Folder Tabs (active tab persisted via URL hash so refresh keeps same tab) -->
  <style>
    .subject-folder-tabs {
      display: flex;
      overflow: auto;
      align-items: flex-end;
      gap: 0.35rem;
      margin: 0 0 -1px 0;
      padding: 0;
      position: relative;
      z-index: 3;
    }
    .subject-folder-tab {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.68rem 1.35rem;
      border-radius: 0.85rem 0.85rem 0 0;
      border: 1px solid #e2e8f0;
      border-bottom-color: #e2e8f0;
      background: #f1f5f9;
      color: #64748b;
      font-size: 0.9rem;
      font-weight: 700;
      cursor: pointer;
      transition: background 0.16s ease, color 0.16s ease, border-color 0.16s ease;
    }
    .subject-folder-tab:hover:not(.is-active) {
      background: #e8eef5;
      color: #143D59;
    }
    .subject-folder-tab.is-active {
      background: #ffffff;
      color: #1F58C3;
      border-color: #e2e8f0;
      border-bottom: 2px solid #ffffff;
      margin-bottom: -1px;
      position: relative;
      z-index: 4;
    }
    .subject-folder-panel,
    body.app-shell--student .subject-folder-panel,
    body.app-shell--student .materials-section.subject-folder-panel,
    body.app-shell--student .quizzers-section.subject-folder-panel {
      position: relative;
      z-index: 2;
      margin-top: 0 !important;
      background: #ffffff !important;
      background-image: none !important;
      border: 1px solid #e2e8f0 !important;
      border-left: 1px solid #e2e8f0 !important;
      border-radius: 0 1rem 1rem 1rem !important;
      border-top-left-radius: 0 !important;
      box-shadow: 0 8px 24px -16px rgba(15, 23, 42, 0.16) !important;
    }
    .subject-folder-panel .quizzers-header,
    .subject-folder-panel > div:first-child {
      background: #ffffff !important;
      background-image: none !important;
      border-bottom: 1px solid #e2e8f0 !important;
    }

    /* Unified compact 36px pill controls (Search, View, Sort) matching the navbar */
    .subject-folder-panel .materials-search-input,
    .subject-folder-panel .quiz-title-filter-input {
      height: 36px !important;
      min-height: 36px !important;
      border-radius: 999px !important;
      background: #ffffff !important;
      border: 1px solid #d1d5db !important;
      box-shadow: none !important;
      font-size: 0.8125rem !important;
      padding-top: 0 !important;
      padding-bottom: 0 !important;
      padding-right: 0.9rem !important;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .subject-folder-panel .materials-search-input:focus,
    .subject-folder-panel .quiz-title-filter-input:focus {
      border-color: #F59E0B !important;
      box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15) !important;
      outline: none !important;
    }
    .subject-folder-panel .materials-sort-select,
    .subject-folder-panel .quiz-sort-select {
      height: 36px !important;
      min-height: 36px !important;
      border-radius: 999px !important;
      background-color: #ffffff !important;
      border: 1px solid #d1d5db !important;
      box-shadow: none !important;
      font-size: 0.8125rem !important;
      font-weight: 600 !important;
      color: #334155 !important;
      padding: 0 2rem 0 0.9rem !important;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .subject-folder-panel .materials-sort-select:focus,
    .subject-folder-panel .quiz-sort-select:focus {
      border-color: #F59E0B !important;
      box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.15) !important;
      outline: none !important;
    }
    .subject-folder-panel .materials-view-seg {
      height: 36px !important;
      min-height: 36px !important;
      padding: 2px !important;
      border-radius: 999px !important;
      background: #ffffff !important;
      border: 1px solid #d1d5db !important;
      box-shadow: none !important;
      display: inline-flex !important;
      align-items: center !important;
    }
    .subject-folder-panel .materials-view-seg button {
      height: 30px !important;
      min-height: 30px !important;
      padding: 0 0.75rem !important;
      border-radius: 999px !important;
      background: transparent !important;
      color: #64748b !important;
      font-size: 0.8125rem !important;
      font-weight: 700 !important;
      line-height: 1 !important;
      box-shadow: none !important;
      transition: color 0.15s ease, background 0.15s ease;
    }
    .subject-folder-panel .materials-view-seg button:not(.is-active):hover {
      background: transparent !important;
      color: #1F58C3 !important;
    }
    .subject-folder-panel .materials-view-seg button.is-active {
      background: linear-gradient(90deg, #F59E0B 0%, #D97706 100%) !important;
      color: #ffffff !important;
    }
    .subject-folder-panel .materials-view-toggle__label,
    .subject-folder-panel .materials-sort-group__label {
      font-size: 0.72rem !important;
      font-weight: 700 !important;
      letter-spacing: 0.05em !important;
      color: #64748b !important;
    }

    /* Flat Materials list inside the folder (no inner card, clean divider lines, neutral numbers) */
    .subject-folder-panel .lesson-list-wrap {
      padding: 0 !important;
    }
    .subject-folder-panel .lesson-list {
      border: 0 !important;
      border-radius: 0 !important;
      box-shadow: none !important;
      background: transparent !important;
      margin: 0 !important;
    }
    .subject-folder-panel .lesson-list__item {
      border: 0 !important;
    }
    .subject-folder-panel .lesson-list__item + .lesson-list__item {
      border-top: 1px solid #e2e8f0 !important;
    }
    .subject-folder-panel .lesson-list__link {
      cursor: pointer;
      padding: 1rem 1.5rem !important;
      background: transparent !important;
      transition: background 0.15s ease;
    }
    .subject-folder-panel .lesson-list__link:hover {
      background: #f8fafc !important;
    }
    .subject-folder-panel .lesson-list__link:hover .lesson-list__title {
      color: #1F58C3 !important;
    }
    .subject-folder-panel .lesson-list__idx {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      color: #64748b !important;
      font-weight: 700 !important;
      width: auto !important;
      min-width: 1.5rem !important;
      height: auto !important;
    }

    /* Centered landing-page-style play button on lesson card thumbnails */
    .subject-folder-panel .lesson-card__play-center {
      position: absolute;
      inset: 0;
      z-index: 3;
      display: flex;
      align-items: center;
      justify-content: center;
      pointer-events: none;
    }
    .subject-folder-panel .lesson-card__play-center > span {
      width: 3.5rem;
      height: 3.5rem;
      border-radius: 9999px;
      background: rgba(255, 255, 255, 0.95);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 10px 24px rgba(0, 0, 0, 0.2);
      transition: transform 0.3s ease;
    }
    .subject-folder-panel .lesson-card__play-center i {
      font-size: 1.6rem;
      color: #F59E0B;
      margin-left: 2px;
      line-height: 1;
    }
    .subject-folder-panel .lesson-card:hover .lesson-card__play-center > span {
      transform: scale(1.08);
    }

    /* Clean status text on the right side of Materials list view (no pill) */
    .subject-folder-panel .lesson-list__status-text {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      white-space: nowrap;
      color: #64748b;
    }
    .subject-folder-panel .lesson-list__status-text.is-done {
      color: #059669;
    }
    .subject-folder-panel .lesson-list__status-text.is-progress {
      color: #d97706;
    }
    .subject-folder-panel .lesson-list__status-text.is-new {
      color: #64748b;
    }

    /* Plain pure white lesson & testbank cards (no background tint) */
    .subject-folder-panel .lesson-card,
    .subject-folder-panel .lesson-card__body,
    .subject-folder-panel .lesson-card__foot,
    .subject-folder-panel .testbank-card {
      background: #ffffff !important;
    }
    .subject-folder-panel .testbank-card::before {
      display: none !important;
    }
    /* More breathing room above the muted horizontal divider on both tab cards */
    .subject-folder-panel .lesson-card__foot,
    .subject-folder-panel .testbank-card__meta {
      margin-top: 1.15rem !important;
      padding-top: 0.85rem !important;
    }

    /* Flatten Quizzes header & content directly onto the folder panel (matching Materials) */
    .subject-folder-panel .quiz-control-panel {
      margin: 0 !important;
      padding: 1rem 1.5rem !important;
      background: #ffffff !important;
      border: 0 !important;
      border-bottom: 1px solid #e2e8f0 !important;
      border-radius: 0 !important;
      box-shadow: none !important;
    }
    .subject-folder-panel .quiz-control-panel__row--bottom {
      margin-top: 0.75rem !important;
      padding-top: 0.75rem !important;
      border-top: 1px solid #f1f5f9 !important;
      background: transparent !important;
    }
    .subject-folder-panel .quizzers-table-wrap,
    .subject-folder-panel .quiz-cards-wrap {
      margin: 0 !important;
      background: #ffffff !important;
      border: 0 !important;
      border-radius: 0 !important;
      box-shadow: none !important;
    }

    /* Quizzes Filter dropdown next to Search bar */
    .subject-folder-panel .quiz-filter-trigger {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      height: 36px;
      padding: 0 0.85rem;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
      font-size: 0.8rem;
      font-weight: 600;
      cursor: pointer;
      transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }
    .subject-folder-panel .quiz-filter-trigger:hover {
      border-color: #94a3b8;
      color: #1F58C3;
    }
    .subject-folder-panel .quiz-filter-trigger__caret {
      font-size: 0.7rem;
      transition: transform 0.15s ease;
    }
    .subject-folder-panel .quiz-filter-trigger__caret.is-open {
      transform: rotate(180deg);
    }
    .subject-folder-panel .quiz-filter-menu {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      z-index: 40;
      min-width: 196px;
      padding: 0.4rem;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
      display: flex;
      flex-direction: column;
      gap: 0.25rem;
    }
    .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill {
      display: flex;
      align-items: center;
      justify-content: space-between;
      width: 100%;
      height: 34px;
      padding: 0 0.7rem !important;
      border-radius: 8px !important;
      border: 0 !important;
      background: transparent !important;
      color: #334155 !important;
      font-size: 0.8rem !important;
      font-weight: 600 !important;
      line-height: 1 !important;
      cursor: pointer;
      transition: background 0.12s ease, color 0.12s ease;
    }
    .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill:hover {
      background: #f8fafc !important;
      color: #1F58C3 !important;
    }
    .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill.is-active {
      background: #1F58C3 !important;
      color: #ffffff !important;
    }
    .subject-folder-panel .quiz-filter-menu .quiz-status-count {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 1.35rem;
      height: 1.25rem;
      padding: 0 0.35rem;
      border-radius: 6px;
      background: #f1f5f9;
      color: #334155;
      font-size: 0.72rem;
      font-weight: 700;
      line-height: 1;
    }
    .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill.is-active .quiz-status-count {
      background: rgba(255, 255, 255, 0.22);
      color: #ffffff;
    }
    .subject-folder-panel .quiz-meta-chip {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      height: 36px;
      padding: 0 0.8rem;
      border-radius: 9999px;
      border: 1px solid #e2e8f0;
      background: #f8fafc;
      color: #64748b;
      font-size: 0.78rem;
      font-weight: 600;
    }
    .subject-folder-panel .quiz-meta-chip b {
      color: #0f172a;
      font-weight: 700;
    }

    /* Breathing room above Quizzes table + vertically centered row cells */
    .subject-folder-panel .quiz-quizzers-page-body {
      padding-top: 1.25rem !important;
    }
    .subject-folder-panel .quiz-table-pager {
      margin: 0 !important;
    }
    .subject-folder-panel .qq-grid-row {
      align-items: center !important;
      padding-top: 0.95rem !important;
      padding-bottom: 0.95rem !important;
      min-height: 0 !important;
    }
    .subject-folder-panel .qq-cell {
      display: flex !important;
      align-items: center !important;
    }
    /* Plain text values inside Quizzes table rows (no pills/backgrounds) */
    .subject-folder-panel .qq-grid-row .qq-qcount,
    .subject-folder-panel .qq-grid-row .qq-date-chip,
    .subject-folder-panel .qq-grid-row .qq-attempt-empty,
    .subject-folder-panel .qq-grid-row .quiz-score-badge-lg,
    .subject-folder-panel .qq-grid-row .quiz-status-badge {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      padding: 0 !important;
      border-radius: 0 !important;
      min-width: 0 !important;
      height: auto !important;
    }
    /* Primary gold for Take quiz / Take again; blue for Resume / secondary actions */
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-primary,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-take-again-btn,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-primary,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-take-again-btn {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
      border-color: transparent !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25) !important;
    }
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-primary:hover,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-take-again-btn:hover,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-primary:hover,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-take-again-btn:hover {
      background: linear-gradient(135deg, #d97706 0%, #b45309 100%) !important;
      color: #ffffff !important;
    }
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-amber,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-resume-link,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-outline,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-amber,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-resume-link,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-outline {
      background: #1F58C3 !important;
      border-color: transparent !important;
      color: #ffffff !important;
      box-shadow: 0 2px 8px rgba(31, 88, 195, 0.22) !important;
    }
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-amber:hover,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-resume-link:hover,
    .quizzers-section.subject-folder-panel .qq-grid-row .quiz-btn-outline:hover,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-amber:hover,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-resume-link:hover,
    .quizzers-section.subject-folder-panel .quiz-card .quiz-btn-outline:hover {
      background: #17469e !important;
      color: #ffffff !important;
    }
    .subject-folder-panel .quiz-filter-menu--right {
      left: auto !important;
      right: 0 !important;
    }
    /* Consistent View toggle spacing across Materials, Quizzes, and Tests */
    .subject-folder-panel .materials-view-toggle {
      display: inline-flex !important;
      align-items: center !important;
      gap: 0.5rem !important;
    }
    .subject-folder-panel .materials-view-seg {
      display: inline-flex !important;
      align-items: center !important;
      gap: 0.25rem !important;
      padding: 2px !important;
    }
    .subject-folder-panel .materials-view-seg button {
      display: inline-flex !important;
      align-items: center !important;
      gap: 0.35rem !important;
      padding: 0 0.75rem !important;
    }

    /* Hide table/cards when filter yields 0 results; flat empty state */
    .subject-folder-panel .quiz-quizzers-page-body.is-empty-filter .quiz-table-view,
    .subject-folder-panel .quiz-quizzers-page-body.is-empty-filter .quiz-cards-view {
      display: none !important;
    }
    .subject-folder-panel .quiz-quizzers-filter-empty {
      padding: 2.5rem 1.5rem !important;
      background: transparent !important;
    }
    .subject-folder-panel .quiz-quizzers-filter-empty__card {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      padding: 0 !important;
    }
    .subject-folder-panel .quiz-quizzers-filter-empty__icon-wrap {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
      width: auto !important;
      height: auto !important;
      margin-bottom: 0.75rem !important;
    }
    html[data-student-theme="dark"] .subject-folder-tab {
      background: #182236 !important;
      color: #b4c3d8 !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
    }
    html[data-student-theme="dark"] .subject-folder-tab.is-active {
      background: #121a2a !important;
      color: #93c5fd !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
      border-bottom-color: #121a2a !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel,
    html[data-student-theme="dark"] body.app-shell--student .subject-folder-panel,
    html[data-student-theme="dark"] body.app-shell--student .materials-section.subject-folder-panel,
    html[data-student-theme="dark"] body.app-shell--student .quizzers-section.subject-folder-panel,
    html[data-student-theme="dark"] .subject-folder-panel .quizzers-header,
    html[data-student-theme="dark"] .subject-folder-panel > div:first-child,
    html[data-student-theme="dark"] .quizzers-section .quiz-control-panel,
    html[data-student-theme="dark"] .quizzers-section .quiz-table-shell.qq-list-shell {
      background: #121a2a !important;
      background-image: none !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .materials-search-input,
    html[data-student-theme="dark"] .subject-folder-panel .quiz-title-filter-input,
    html[data-student-theme="dark"] .subject-folder-panel .materials-sort-select,
    html[data-student-theme="dark"] .subject-folder-panel .quiz-sort-select,
    html[data-student-theme="dark"] .quizzers-section .quiz-pager-btn,
    html[data-student-theme="dark"] .quizzers-section .quiz-control-pagesize select {
      background: #0c1220 !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
    }
    html[data-student-theme="dark"] .quizzers-section .qq-grid-head,
    html[data-student-theme="dark"] .quizzers-section .qq-grid-row,
    html[data-student-theme="dark"] .quizzers-section .qq-cell--title,
    html[data-student-theme="dark"] .quizzers-section .quiz-table-pager__info {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .quizzers-section .qq-muted,
    html[data-student-theme="dark"] .quizzers-section .quiz-control-panel__hint {
      color: #93a4be !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card,
    html[data-student-theme="dark"] .subject-folder-panel .testbank-card {
      background: #182236 !important;
      background-image: none !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__body,
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__foot {
      background: #182236 !important;
      background-image: none !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu,
    html[data-student-theme="dark"] .subject-folder-panel .quizzers-table-wrap,
    html[data-student-theme="dark"] .subject-folder-panel .quiz-cards-wrap,
    html[data-student-theme="dark"] .quizzers-section .quiz-table-pager {
      background: #121a2a !important;
      background-image: none !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__title,
    html[data-student-theme="dark"] .subject-folder-panel .testbank-card__title {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__hint,
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__meta,
    html[data-student-theme="dark"] .subject-folder-panel .lesson-watch-bar__meta,
    html[data-student-theme="dark"] .subject-folder-panel .lesson-list__status-text {
      color: #93a4be !important;
      border-color: rgba(148, 183, 255, 0.14) !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__cta {
      color: #93c5fd !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-trigger,
    html[data-student-theme="dark"] .subject-folder-panel .quiz-meta-chip,
    html[data-student-theme="dark"] .subject-folder-panel .materials-view-seg {
      background: #0c1220 !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill {
      color: #f1f5fb !important;
      background: transparent !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill:hover {
      background: #182236 !important;
      color: #93c5fd !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu .quiz-status-count {
      background: #0c1220 !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill.is-active {
      background: #1F58C3 !important;
      color: #ffffff !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .quiz-filter-menu .quiz-status-filter-pill.is-active .quiz-status-count {
      background: rgba(255, 255, 255, 0.22) !important;
      color: #ffffff !important;
    }
    html[data-student-theme="dark"] .subject-folder-panel .lesson-list__idx,
    html[data-student-theme="dark"] .subject-folder-panel .lesson-card__badge,
    html[data-student-theme="dark"] .quizzers-section .qq-qcount {
      background: transparent !important;
      border: 0 !important;
      box-shadow: none !important;
    }
  </style>
  <nav class="subject-folder-tabs dash-anim delay-2" role="tablist">
    <button type="button" role="tab" :aria-selected="activeTab === 'materials'" @click="activeTab = 'materials'; window.location.hash = '#materials'" :class="activeTab === 'materials' ? 'is-active' : ''" class="subject-folder-tab">
      <i class="bi bi-collection-play shrink-0" aria-hidden="true"></i>
      <span>Materials</span>
    </button>
    <button type="button" role="tab" :aria-selected="activeTab === 'quizzers'" @click="activeTab = 'quizzers'; window.location.hash = '#quizzers-topical'" :class="activeTab === 'quizzers' ? 'is-active' : ''" class="subject-folder-tab">
      <i class="bi bi-question-circle shrink-0" aria-hidden="true"></i>
      <span>Quizzes</span>
    </button>
    <button type="button" role="tab" :aria-selected="activeTab === 'testbank'" @click="activeTab = 'testbank'; window.location.hash = '#testbank'" :class="activeTab === 'testbank' ? 'is-active' : ''" class="subject-folder-tab">
      <i class="bi bi-folder2-open shrink-0" aria-hidden="true"></i>
      <span>Practice Tests</span>
    </button>
  </nav>

  <!-- Tab: Materials (lessons - card or list view; click to open viewer) -->
  <div x-show="activeTab === 'materials'" x-cloak class="materials-section subject-folder-panel dash-anim delay-2 overflow-visible mb-5">
    <?php if (empty($lessonsRows)): ?>
      <div class="lesson-cards-wrap">
        <div class="lesson-empty-state" role="status">
          <i class="bi bi-inbox" aria-hidden="true"></i>
          No lessons yet. Your instructor may add lessons and materials later.
        </div>
      </div>
    <?php else: ?>
      <div class="px-4 sm:px-6 py-4 border-b border-slate-200" style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;" role="search">
        <div class="materials-search-wrap" style="flex: 1 1 240px; max-width: 24rem;">
          <i class="bi bi-search materials-search-icon" aria-hidden="true"></i>
          <label for="materials-search-input" class="sr-only">Search lessons</label>
          <input
            id="materials-search-input"
            type="search"
            class="materials-search-input"
            placeholder="Search by lesson title..."
            autocomplete="off"
            x-model.debounce.300ms="materialsSearch"
          >
        </div>
        <div style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 1rem;">
          <div class="materials-view-toggle" role="group" aria-label="Lesson layout">
            <span class="materials-view-toggle__label">View</span>
            <div class="materials-view-seg">
              <button type="button"
                @click="materialsView = 'cards'; persistPref('ereview_materials_view', 'cards')"
                :class="materialsView === 'cards' ? 'is-active' : ''"
                :aria-pressed="materialsView === 'cards'"
                aria-label="Card view">
                <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span class="hidden sm:inline">Cards</span>
              </button>
              <button type="button"
                @click="materialsView = 'list'; persistPref('ereview_materials_view', 'list')"
                :class="materialsView === 'list' ? 'is-active' : ''"
                :aria-pressed="materialsView === 'list'"
                aria-label="List view">
                <i class="bi bi-list-ul" aria-hidden="true"></i><span class="hidden sm:inline">List</span>
              </button>
            </div>
          </div>
          <div class="materials-sort-group" x-data="{ sortOpen: false }" @click.outside="sortOpen = false" style="position: relative;">
            <span class="materials-sort-group__label" id="materials-sort-lbl">Sort</span>
            <button type="button"
                    class="quiz-filter-trigger"
                    @click="sortOpen = !sortOpen"
                    :aria-expanded="sortOpen"
                    aria-haspopup="true"
                    aria-labelledby="materials-sort-lbl">
              <span x-text="materialsSort === 'lesson_asc' ? 'Oldest first' : (materialsSort === 'lesson_desc' ? 'Newest first' : (materialsSort === 'title_asc' ? 'Title A-Z' : 'Title Z-A'))"></span>
              <i class="bi bi-chevron-down quiz-filter-trigger__caret" :class="sortOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="quiz-filter-menu quiz-filter-menu--right"
                 x-show="sortOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 role="menu">
              <button type="button" class="quiz-status-filter-pill" :class="materialsSort === 'lesson_asc' ? 'is-active' : ''" @click="materialsSort = 'lesson_asc'; persistPref('ereview_materials_sort', 'lesson_asc'); sortOpen = false"><span>Oldest first</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="materialsSort === 'lesson_desc' ? 'is-active' : ''" @click="materialsSort = 'lesson_desc'; persistPref('ereview_materials_sort', 'lesson_desc'); sortOpen = false"><span>Newest first</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="materialsSort === 'title_asc' ? 'is-active' : ''" @click="materialsSort = 'title_asc'; persistPref('ereview_materials_sort', 'title_asc'); sortOpen = false"><span>Title A-Z</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="materialsSort === 'title_desc' ? 'is-active' : ''" @click="materialsSort = 'title_desc'; persistPref('ereview_materials_sort', 'title_desc'); sortOpen = false"><span>Title Z-A</span></button>
            </div>
          </div>
        </div>
      </div>
      <div x-show="materialsView === 'cards'" x-cloak class="lesson-cards-wrap">
        <div class="lesson-cards-grid" role="list">
          <template x-for="(lesson, idx) in materialsFiltered" :key="lesson.id">
            <a :href="lesson.locked ? '#' : lesson.href" @click="lesson.locked && $event.preventDefault()" class="lesson-card" :class="lesson.locked ? 'lms-locked-card' : ''" role="listitem">
              <span class="lms-lock-overlay lms-lock-badge" x-show="lesson.locked"><i class="bi bi-lock-fill"></i> Locked</span>
              <div class="lesson-card__media">
                <img class="lesson-card__thumb-img" x-show="lesson.thumb" x-bind:src="lesson.thumb || null" alt="" loading="lazy" decoding="async" width="640" height="360" />
                <div class="lesson-card__media-fallback" x-show="!lesson.thumb" aria-hidden="true"><i class="bi bi-play-circle"></i></div>
                <div class="lesson-card__media-scrim" aria-hidden="true"></div>
                <div class="lesson-card__media-bar">
                  <span class="lesson-card__badge" aria-hidden="true" x-text="idx + 1"></span>
                </div>
                <span class="lesson-card__play-center" aria-hidden="true">
                  <span><i class="bi bi-play-fill"></i></span>
                </span>
              </div>
              <div class="lesson-card__body">
                <h3 class="lesson-card__title" x-text="lesson.title"></h3>
                <div class="lesson-watch-bar" x-show="!lesson.locked && lesson.videoCount > 0" x-cloak>
                  <div class="lesson-watch-bar__track">
                    <div class="lesson-watch-bar__fill"
                         :class="lesson.watchStatus === 'done' ? 'is-done' : ''"
                         :style="'width:' + (lesson.watchPct || 0) + '%'"></div>
                  </div>
                  <span class="lesson-watch-bar__meta" x-text="(lesson.doneCount || 0) + '/' + (lesson.videoCount || 0) + ' videos done'"></span>
                </div>
                <div class="lesson-card__meta">
                  <span class="lesson-card__hint" x-text="lesson.watchStatus === 'done' ? 'Done watching' : (lesson.watchStatus === 'in_progress' ? 'Continue watching' : 'Lesson')"></span>
                  <span class="lesson-card__cta"><span x-text="lesson.watchStatus === 'in_progress' ? 'Resume' : 'Open'"></span> <i class="bi bi-arrow-right-short" aria-hidden="true"></i></span>
                </div>
              </div>
            </a>
          </template>
        </div>
      </div>
      <div x-show="materialsView === 'list'" x-cloak class="lesson-list-wrap">
        <ul class="lesson-list" role="list">
          <template x-for="(lesson, idx) in materialsFiltered" :key="lesson.id">
            <li class="lesson-list__item" role="listitem">
              <a :href="lesson.locked ? '#' : lesson.href" @click="lesson.locked && $event.preventDefault()" class="lesson-list__link" :class="lesson.locked ? 'lms-locked-card' : ''" :title="lesson.locked ? 'Locked' : 'Open'">
                <span class="lms-lock-badge" x-show="lesson.locked" style="margin-left:auto;"><i class="bi bi-lock-fill"></i> Locked</span>
                <span class="lesson-list__idx" aria-hidden="true" x-text="idx + 1"></span>
                <div class="lesson-list__thumb-wrap">
                  <img class="lesson-list__thumb" x-show="lesson.thumb" x-bind:src="lesson.thumb || null" alt="" loading="lazy" decoding="async" width="160" height="90" />
                  <span class="lesson-list__thumb-fallback" x-show="!lesson.thumb" aria-hidden="true"><i class="bi bi-play-fill"></i></span>
                </div>
                <div class="lesson-list__body">
                  <h3 class="lesson-list__title" x-text="lesson.title"></h3>
                  <div class="lesson-watch-bar lesson-watch-bar--list" x-show="!lesson.locked && lesson.videoCount > 0" x-cloak style="margin-top:0.35rem; margin-bottom:0.3rem;">
                    <div class="lesson-watch-bar__track">
                      <div class="lesson-watch-bar__fill"
                           :class="lesson.watchStatus === 'done' ? 'is-done' : ''"
                           :style="'width:' + (lesson.watchPct || 0) + '%'"></div>
                    </div>
                  </div>
                  <span class="lesson-list__sub"
                        x-text="lesson.locked ? 'Locked' : (
                          lesson.videoCount > 0 ? (lesson.doneCount || 0) + '/' + (lesson.videoCount || 0) + ' ' + (lesson.videoCount === 1 ? 'video' : 'videos') :
                          'No videos yet'
                        )"></span>
                </div>
                <span class="lesson-list__action">
                  <span class="lesson-list__status-text"
                        x-show="!lesson.locked && lesson.watchStatus && lesson.watchStatus !== 'no_videos'"
                        :class="{
                          'is-done': lesson.watchStatus === 'done',
                          'is-progress': lesson.watchStatus === 'in_progress',
                          'is-new': lesson.watchStatus === 'not_started'
                        }"
                        x-text="lesson.watchStatus === 'done' ? 'Done watching' : (lesson.watchStatus === 'in_progress' ? 'In progress' : 'Not started')"></span>
                </span></a>
            </li>
          </template>
        </ul>
      </div>
      <div class="lesson-no-match" role="status" x-show="materialsFiltered.length === 0 && materialsLessons.length > 0" x-cloak>
        <i class="bi bi-search" aria-hidden="true"></i>
        No lessons match your search. Try different keywords or clear the search box.
      </div>
    <?php endif; ?>
  </div>

  <!-- Tab: Quizzers (dashboard style with summary + table) -->
  <div x-show="activeTab === 'quizzers'" x-cloak
       x-transition:enter="tab-panel-enter-active"
       x-transition:enter-start="tab-panel-enter"
       x-transition:enter-end="tab-panel-enter-to"
       x-transition:leave="tab-panel-leave-active"
       x-transition:leave-start="tab-panel-leave"
       x-transition:leave-end="tab-panel-leave-to"
       class="quizzers-section subject-folder-panel dash-anim delay-2 overflow-visible mb-5">
    <div class="quiz-control-panel" aria-label="Quiz search, sort, and filters">
      <div class="quiz-control-panel__row quiz-control-panel__row--top" style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem;">
        <div style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 0.6rem; flex: 1 1 280px;">
          <div class="materials-search-wrap" style="flex: 1 1 220px; max-width: 24rem;">
            <i class="bi bi-search materials-search-icon" aria-hidden="true"></i>
            <label for="quizTitleFilter" class="sr-only">Search quizzes by title</label>
            <input
              type="search"
              id="quizTitleFilter"
              class="materials-search-input quiz-title-filter-input"
              placeholder="Search by quiz title..."
              autocomplete="off"
            >
          </div>
          <div class="quiz-filter-dropdown" x-data="{ filterOpen: false }" @click.outside="filterOpen = false" style="position: relative;">
            <button type="button"
                    class="quiz-filter-trigger"
                    @click="filterOpen = !filterOpen"
                    :aria-expanded="filterOpen"
                    aria-haspopup="true">
              <i class="bi bi-funnel" aria-hidden="true"></i>
              <span>Filter</span>
              <i class="bi bi-chevron-down quiz-filter-trigger__caret" :class="filterOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="quiz-filter-menu quiz-filter-pills quiz-filter-pills--modern"
                 x-show="filterOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 role="menu"
                 aria-label="Filter quizzes by status">
              <button type="button" class="quiz-status-filter-pill quiz-filter-pill--all is-active" data-status="" @click="filterOpen = false">
                <span>All</span><b class="quiz-status-count"><?php echo (int)$totalQuizzes; ?></b>
              </button>
              <button type="button" class="quiz-status-filter-pill quiz-filter-pill--passed" data-status="passed" @click="filterOpen = false">
                <span>Passed</span><b class="quiz-status-count"><?php echo (int)$quizzesPassed; ?></b>
              </button>
              <button type="button" class="quiz-status-filter-pill quiz-filter-pill--failed" data-status="need_retake" @click="filterOpen = false">
                <span>Failed</span><b class="quiz-status-count"><?php echo (int)$quizzesFailed; ?></b>
              </button>
              <button type="button" class="quiz-status-filter-pill quiz-filter-pill--progress" data-status="in_progress" @click="filterOpen = false">
                <span>In Progress</span><b class="quiz-status-count"><?php echo (int)$quizzesInProgress; ?></b>
              </button>
              <button type="button" class="quiz-status-filter-pill quiz-filter-pill--notstarted" data-status="not_taken" @click="filterOpen = false">
                <span>Not Started</span><b class="quiz-status-count"><?php echo (int)$quizzesNotTaken; ?></b>
              </button>
            </div>
          </div>
          <span class="quiz-meta-chip shrink-0">Avg<b><?php echo $averageScore !== null ? (int)$averageScore . '%' : '-'; ?></b></span>
        </div>
        <div style="display: flex; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 1rem;">
          <div class="materials-sort-group" x-data="{ showOpen: false, showVal: '10' }" @click.outside="showOpen = false" style="position: relative;">
            <span class="materials-sort-group__label">Show</span>
            <select id="quizPageSizeSelect" class="sr-only" tabindex="-1" aria-hidden="true" title="Rows per page">
              <option value="5">5</option>
              <option value="10" selected>10</option>
              <option value="25">25</option>
              <option value="0">All</option>
            </select>
            <button type="button"
                    class="quiz-filter-trigger"
                    @click="showOpen = !showOpen"
                    :aria-expanded="showOpen"
                    aria-haspopup="true">
              <span x-text="showVal === '0' ? 'All' : showVal"></span>
              <i class="bi bi-chevron-down quiz-filter-trigger__caret" :class="showOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="quiz-filter-menu quiz-filter-menu--right"
                 style="min-width: 110px;"
                 x-show="showOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 role="menu">
              <button type="button" class="quiz-status-filter-pill" :class="showVal === '5' ? 'is-active' : ''" @click="showVal = '5'; showOpen = false; var s = document.getElementById('quizPageSizeSelect'); if(s){ s.value = '5'; s.dispatchEvent(new Event('change')); }"><span>5</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="showVal === '10' ? 'is-active' : ''" @click="showVal = '10'; showOpen = false; var s = document.getElementById('quizPageSizeSelect'); if(s){ s.value = '10'; s.dispatchEvent(new Event('change')); }"><span>10</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="showVal === '25' ? 'is-active' : ''" @click="showVal = '25'; showOpen = false; var s = document.getElementById('quizPageSizeSelect'); if(s){ s.value = '25'; s.dispatchEvent(new Event('change')); }"><span>25</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="showVal === '0' ? 'is-active' : ''" @click="showVal = '0'; showOpen = false; var s = document.getElementById('quizPageSizeSelect'); if(s){ s.value = '0'; s.dispatchEvent(new Event('change')); }"><span>All</span></button>
            </div>
          </div>
          <div class="materials-sort-group" x-data="{ sortOpen: false, sortVal: 'default', sortLabel: 'Default order' }" @click.outside="sortOpen = false" style="position: relative;">
            <span class="materials-sort-group__label">Sort</span>
            <select id="quizSortSelect" class="sr-only" tabindex="-1" aria-hidden="true" title="Sort order">
              <option value="default">Default order</option>
              <option value="newest">Newest first</option>
              <option value="oldest">Oldest first</option>
              <option value="title_asc">Title A-Z</option>
              <option value="title_desc">Title Z-A</option>
              <option value="duration_asc">Short duration first</option>
              <option value="duration_desc">Long duration first</option>
            </select>
            <button type="button"
                    class="quiz-filter-trigger"
                    @click="sortOpen = !sortOpen"
                    :aria-expanded="sortOpen"
                    aria-haspopup="true">
              <span x-text="sortLabel"></span>
              <i class="bi bi-chevron-down quiz-filter-trigger__caret" :class="sortOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="quiz-filter-menu quiz-filter-menu--right"
                 x-show="sortOpen"
                 x-cloak
                 x-transition.opacity.duration.150ms
                 role="menu">
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'default' ? 'is-active' : ''" @click="sortVal = 'default'; sortLabel = 'Default order'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'default'; s.dispatchEvent(new Event('change')); }"><span>Default order</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'newest' ? 'is-active' : ''" @click="sortVal = 'newest'; sortLabel = 'Newest first'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'newest'; s.dispatchEvent(new Event('change')); }"><span>Newest first</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'oldest' ? 'is-active' : ''" @click="sortVal = 'oldest'; sortLabel = 'Oldest first'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'oldest'; s.dispatchEvent(new Event('change')); }"><span>Oldest first</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'title_asc' ? 'is-active' : ''" @click="sortVal = 'title_asc'; sortLabel = 'Title A-Z'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'title_asc'; s.dispatchEvent(new Event('change')); }"><span>Title A-Z</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'title_desc' ? 'is-active' : ''" @click="sortVal = 'title_desc'; sortLabel = 'Title Z-A'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'title_desc'; s.dispatchEvent(new Event('change')); }"><span>Title Z-A</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'duration_asc' ? 'is-active' : ''" @click="sortVal = 'duration_asc'; sortLabel = 'Short duration first'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'duration_asc'; s.dispatchEvent(new Event('change')); }"><span>Short duration first</span></button>
              <button type="button" class="quiz-status-filter-pill" :class="sortVal === 'duration_desc' ? 'is-active' : ''" @click="sortVal = 'duration_desc'; sortLabel = 'Long duration first'; sortOpen = false; var s = document.getElementById('quizSortSelect'); if(s){ s.value = 'duration_desc'; s.dispatchEvent(new Event('change')); }"><span>Long duration first</span></button>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="quiz-quizzers-page-body" :class="{ 'is-fading': quizzersContentFade }" data-has-quizzes="<?php echo !empty($quizRows) ? '1' : '0'; ?>">
    <div class="quiz-table-view">
      <div class="quiz-table-scroll">
        <div class="quiz-table-shell qq-list-shell">
          <?php if (empty($quizRows)): ?>
          <div class="qq-empty-state" role="status">
            <i class="bi bi-journal-x" aria-hidden="true"></i>
            <p class="m-0 font-semibold text-slate-600">No quizzes available yet.</p>
            <p class="m-0 mt-1 text-sm text-slate-500">Check back later or ask your instructor.</p>
          </div>
          <?php else: ?>
          <div class="qq-grid-head" role="row">
            <span>Quiz title</span>
            <span>Questions</span>
            <span>Duration</span>
            <span>Last attempt</span>
            <span>Status</span>
            <span>Attempts</span>
            <span>Action</span>
          </div>
          <div class="qq-list-body">
          <?php foreach ($quizRows as $qr): ?>
            <?php $qtype = 'topical'; ?>
            <div class="qq-grid-row quiz-table-row" role="row" data-qid="<?php echo (int)$qr['qid']; ?>" data-duration-sec="<?php echo (int)($qr['duration_seconds'] ?? 0); ?>" data-status="<?php echo h($qr['row_status']); ?>" data-title="<?php echo h(function_exists('mb_strtolower') ? mb_strtolower((string)$qr['title'], 'UTF-8') : strtolower((string)$qr['title'])); ?>" data-quiz-type="<?php echo h($qr['quiz_type']); ?>">
              <div class="qq-cell qq-cell--title" role="cell">
                <span class="qq-title-line"><?php echo h($qr['title']); ?></span>
              </div>
              <div class="qq-cell qq-cell--questions" role="cell" title="<?php echo (int)$qr['count']; ?> question(s) in this quiz">
                <span class="qq-qcount"><?php echo (int)$qr['count']; ?></span>
              </div>
              <div class="qq-cell qq-cell--duration qq-muted" role="cell">
                <span class="qq-inline-ico" aria-hidden="true"></span><?php echo h($qr['duration']); ?>
              </div>
              <div class="qq-cell qq-cell--attempt" role="cell">
                <?php if (!empty($qr['last_attempt_date'])): ?>
                  <div class="qq-last-stack">
                    <?php if ($qr['score_pct'] !== null): ?>
                      <span class="quiz-score-badge-lg <?php echo !empty($qr['passed']) ? 'pass' : 'fail'; ?>"><?php echo (int)$qr['score_pct']; ?>%</span>
                    <?php endif; ?>
                    <span class="qq-date-chip"><?php echo date('M j, Y', strtotime((string)$qr['last_attempt_date'])); ?></span>
                  </div>
                <?php else: ?>
                  <span class="qq-date-chip qq-date-chip--muted"><i class="bi bi-calendar-x" aria-hidden="true"></i> No attempt yet</span>
                <?php endif; ?>
              </div>
              <div class="qq-cell qq-cell--status" role="cell">
                <span class="quiz-status-badge <?php echo h($qr['status_badge_class']); ?>"><?php echo h($qr['status_label']); ?></span>
              </div>
              <div class="qq-cell qq-cell--attempts qq-muted" role="cell"><?php echo (int)$qr['attempt_count']; ?></div>
              <div class="qq-cell qq-cell--action" role="cell">
                <div class="qq-action-cluster">
                <?php if (!empty($qr['locked'])): ?>
                  <span class="lms-lock-badge"><i class="bi bi-lock-fill"></i> Locked</span>
                <?php elseif ((int)$qr['count'] <= 0): ?>
                  <span class="text-slate-400 text-xs font-semibold">Unavailable</span>
                <?php elseif (!empty($qr['in_progress_attempt_id'])): ?>
                  <a href="<?php echo h($qr['take_url']); ?>&attempt_id=<?php echo (int)$qr['in_progress_attempt_id']; ?>" class="quiz-btn quiz-btn-amber quiz-resume-link shrink-0"><i class="bi bi-play-fill"></i> Resume</a>
                <?php else: ?>
                  <?php if ((int)$qr['attempt_count'] > 0): ?>
                    <a href="<?php echo h($qr['view_result_url']); ?>" class="quiz-btn quiz-btn-outline shrink-0"><i class="bi bi-eye"></i> View result</a>
                  <?php endif; ?>
                  <?php if (!empty($qr['passed'])): ?>
                    <a href="<?php echo h($qr['take_url']); ?>&retake=1" class="quiz-btn quiz-btn-primary quiz-take-again-btn shrink-0"><i class="bi bi-arrow-repeat"></i> Take again</a>
                  <?php else: ?>
                    <a href="<?php echo h($qr['take_url']); ?>" class="quiz-btn quiz-btn-primary quiz-take-again-btn shrink-0"><i class="bi bi-play-fill"></i> <?php echo (int)$qr['attempt_count'] > 0 ? 'Take again' : 'Take quiz'; ?></a>
                  <?php endif; ?>
                <?php endif; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
          </div>
          <div class="quiz-table-pager" id="quizTablePager" aria-label="Quiz list pagination" style="justify-content: center; gap: 0.75rem; border-top: 1px solid #e2e8f0; background: #ffffff; padding: 0.75rem 1rem;">
            <button type="button" class="quiz-pager-btn" id="quizPagerPrev" disabled>
              <i class="bi bi-chevron-left" aria-hidden="true"></i> Prev
            </button>
            <span class="quiz-table-pager__info" id="quizTablePagerInfo" style="padding: 0 0.35rem;">Page 1 of 1</span>
            <button type="button" class="quiz-pager-btn" id="quizPagerNext" disabled>
              Next <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php if (!empty($quizRows)): ?>
    <div id="quizQuizzersFilterEmpty" class="quiz-quizzers-filter-empty" hidden role="status" aria-live="polite">
      <div class="quiz-quizzers-filter-empty__card">
        <div class="quiz-quizzers-filter-empty__icon-wrap" aria-hidden="true">
          <i class="bi bi-search"></i>
        </div>
        <h3 class="quiz-quizzers-filter-empty__title">No quizzes match your search or filters</h3>
        <p class="quiz-quizzers-filter-empty__text">Adjust your keywords or reset the status filters to see more topical quizzes.</p>
      </div>
    </div>
    <?php endif; ?>
    </div>
  </div>

  <!-- Tab: Test Bank (card/list view; files shown only when entry is opened) -->
  <div x-show="activeTab === 'testbank'" x-cloak
       x-transition:enter="tab-panel-enter-active"
       x-transition:enter-start="tab-panel-enter"
       x-transition:enter-end="tab-panel-enter-to"
       x-transition:leave="tab-panel-leave-active"
       x-transition:leave-start="tab-panel-leave"
       x-transition:leave-end="tab-panel-leave-to"
       class="quizzers-section subject-folder-panel dash-anim delay-3 overflow-hidden mb-5">
    <div class="quizzers-header flex items-center justify-end">
      <?php
        $testBankRows = [];
        $testBankList = @mysqli_query(
          $conn,
          "SELECT id, title FROM test_bank WHERE subject_id=" . (int)$subjectId . " ORDER BY id DESC"
        );
        if ($testBankList) {
          while ($row = mysqli_fetch_assoc($testBankList)) {
            $testBankRows[] = $row;
          }
        }
      ?>
      <?php if (!empty($testBankRows)): ?>
      <div class="materials-view-toggle" role="group" aria-label="Test bank layout">
        <span class="materials-view-toggle__label">View</span>
        <div class="materials-view-seg">
          <button type="button"
            @click="testBankView = 'cards'; persistPref('ereview_testbank_view', 'cards')"
            :class="testBankView === 'cards' ? 'is-active' : ''"
            :aria-pressed="testBankView === 'cards'"
            aria-label="Card view">
            <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i><span class="hidden sm:inline">Cards</span>
          </button>
          <button type="button"
            @click="testBankView = 'list'; persistPref('ereview_testbank_view', 'list')"
            :class="testBankView === 'list' ? 'is-active' : ''"
            :aria-pressed="testBankView === 'list'"
            aria-label="List view">
            <i class="bi bi-list-ul" aria-hidden="true"></i><span class="hidden sm:inline">List</span>
          </button>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <?php if (!empty($testBankRows)): ?>
    <div x-show="testBankView === 'cards'" x-cloak class="testbank-wrap">
      <div class="testbank-grid" role="list">
        <?php
          $tbOrdinal = 0;
          foreach ($testBankRows as $tb):
            $tbOrdinal++;
            $tbId = (int)$tb['id'];
            $tbTitle = h($tb['title']);
        ?>
          <a href="student_test_bank_viewer?id=<?php echo $tbId; ?>&subject_id=<?php echo (int)$subjectId; ?>" class="testbank-card" role="listitem">
            <div class="testbank-card__top">
              <span class="testbank-card__badge" aria-hidden="true"><?php echo (int)$tbOrdinal; ?></span>
            </div>
            <h3 class="testbank-card__title"><?php echo $tbTitle; ?></h3>
            <div class="testbank-card__meta" style="justify-content: flex-end;">
              <span class="testbank-card__cta">Open <i class="bi bi-arrow-right-short" aria-hidden="true"></i></span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
    <div x-show="testBankView === 'list'" x-cloak class="testbank-list-wrap">
      <ul class="lesson-list" role="list">
        <?php
          $tbOrdinal = 0;
          foreach ($testBankRows as $tb):
            $tbOrdinal++;
            $tbId = (int)$tb['id'];
            $tbTitle = h($tb['title']);
        ?>
        <li class="lesson-list__item" role="listitem">
          <a href="student_test_bank_viewer?id=<?php echo $tbId; ?>&subject_id=<?php echo (int)$subjectId; ?>" class="lesson-list__link" title="Open">
            <span class="lesson-list__idx" aria-hidden="true"><?php echo (int)$tbOrdinal; ?></span>
            <div class="lesson-list__body">
              <h3 class="lesson-list__title"><?php echo $tbTitle; ?></h3>
            </div>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php else: ?>
      <div class="testbank-wrap">
        <div class="testbank-empty-state">
          <i class="bi bi-folder2-open" aria-hidden="true"></i>
          No test bank materials yet. Your instructor may add practice questions and answers later.
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- App modal: Resume quiz (clean white modal matching login/logout) -->
  <div class="quiz-confirm-overlay" id="quizResumeConfirmOverlay" role="dialog" aria-modal="true" aria-labelledby="quizResumeConfirmTitle" aria-describedby="quizResumeConfirmMessage" style="z-index: 100050 !important; background: rgba(15, 23, 42, 0.45) !important; backdrop-filter: blur(4px) !important;">
    <div class="quiz-confirm-card" style="background: #ffffff !important; border: 1px solid #e2e8f0 !important; border-radius: 16px !important; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2) !important; max-width: 400px !important; width: 100% !important; padding: 1.75rem !important; text-align: center !important;">
      <div style="margin-bottom: 0.75rem; color: #1F58C3; font-size: 2.15rem; line-height: 1;" aria-hidden="true">
        <i class="bi bi-play-circle"></i>
      </div>
      <div class="quiz-confirm-header" id="quizResumeConfirmTitle" style="color: #0f172a !important; font-size: 1.15rem !important; font-weight: 700 !important; margin-bottom: 0.45rem !important;">Resume quiz</div>
      <div class="quiz-confirm-body" id="quizResumeConfirmMessage" style="color: #64748b !important; font-size: 0.875rem !important; line-height: 1.5 !important; margin: 0 0 1.25rem !important;">
        You're resuming your quiz. Your progress is saved. Continue to quiz?
      </div>
      <div class="quiz-confirm-actions" style="display: flex; gap: 0.65rem; justify-content: center;">
        <button type="button" class="quiz-confirm-btn quiz-confirm-btn-cancel" id="quizResumeConfirmCancel" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.875rem; font-weight: 600; cursor: pointer;">Cancel</button>
        <button type="button" class="quiz-confirm-btn quiz-confirm-btn-primary" id="quizResumeConfirmContinue" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">Resume</button>
      </div>
    </div>
  </div>

  <!-- Handout Viewer Modal (Alpine store driven from openHandoutViewer()) -->
  <div x-show="$store.handoutViewer && $store.handoutViewer.open" x-cloak class="fixed inset-0 z-[1100] flex items-center justify-center p-4" @keydown.escape.window="$store.handoutViewer && ($store.handoutViewer.open = false)">
    <div class="absolute inset-0 bg-black/50" @click="$store.handoutViewer && ($store.handoutViewer.open = false)"></div>
    <div class="relative bg-white rounded-xl shadow-modal w-full max-w-5xl max-h-[90vh] overflow-hidden flex flex-col" @click.stop>
      <div class="p-4 border-b border-gray-200 flex justify-between items-center">
        <h2 class="text-xl font-bold text-gray-800 m-0" x-text="($store.handoutViewer && $store.handoutViewer.title) || 'Handout'"></h2>
        <button type="button" @click="$store.handoutViewer && ($store.handoutViewer.open = false, $store.handoutViewer.id = '')" class="p-2 rounded-lg text-gray-500 hover:bg-gray-100" aria-label="Close"><i class="bi bi-x-lg"></i></button>
      </div>
      <div class="flex-1 min-h-0 relative" style="aspect-ratio: 4/3;">
        <iframe x-show="$store.handoutViewer && $store.handoutViewer.id" :src="($store.handoutViewer && $store.handoutViewer.id) ? ('handout_viewer?handout_id=' + $store.handoutViewer.id) : ''" class="absolute inset-0 w-full h-full border-0 rounded-b-xl" allowfullscreen></iframe>
      </div>
    </div>
  </div>

  <script>
  // Global student-side protection: disable right-click and common shortcuts (except in inputs)
  (function() {
    function isInputLike(el) {
      if (!el) return false;
      var tag = (el.tagName || '').toLowerCase();
      var type = (el.type || '').toLowerCase();
      return tag === 'input' || tag === 'textarea' || el.isContentEditable || type === 'text' || type === 'password';
    }
    document.addEventListener('contextmenu', function(e) {
      if (!isInputLike(e.target)) e.preventDefault();
    });
    document.addEventListener('selectstart', function(e) {
      if (!isInputLike(e.target)) e.preventDefault();
    });
    window.addEventListener('keydown', function(e) {
      var ctrlLike = e.ctrlKey || e.metaKey;
      var key = (e.key || '').toLowerCase();
      if (ctrlLike && ['c','x','s','p','u','a'].indexOf(key) !== -1 && !isInputLike(e.target)) {
        e.preventDefault();
      }
    }, true);
  })();

    document.addEventListener('alpine:init', function() {
      Alpine.store('handoutViewer', { open: false, id: '', title: '' });
    });
    window.openHandoutViewer = function(handoutId, title) {
      if (!handoutId) return;
      if (typeof Alpine !== 'undefined' && Alpine.store && Alpine.store('handoutViewer')) {
        Alpine.store('handoutViewer').open = true;
        Alpine.store('handoutViewer').id = String(handoutId);
        Alpine.store('handoutViewer').title = title || 'Handout Preview';
      }
    };

  </script>
  <script>
  // Quizzers: search by title + status filters + sort + page size (topical only)
  (function() {
    var input = document.getElementById('quizTitleFilter');
    var pills = document.querySelectorAll('.quiz-status-filter-pill');
    var sortSelect = document.getElementById('quizSortSelect');
    var pageSizeSelect = document.getElementById('quizPageSizeSelect');
    var pagerInfo = document.getElementById('quizTablePagerInfo');
    var pagerPrev = document.getElementById('quizPagerPrev');
    var pagerNext = document.getElementById('quizPagerNext');
    var activeStatus = '';
    var activeQuizType = 'topical';
    var currentPage = 1;
    var SORT_STORAGE_KEY = 'ereview_quizzers_sort';
    var PAGE_SIZE_KEY = 'ereview_quizzers_page_size';
    var defaultRowQids = [];
    var defaultCardQids = [];
    var allowedSort = {
      default: 1,
      newest: 1,
      oldest: 1,
      title_asc: 1,
      title_desc: 1,
      duration_asc: 1,
      duration_desc: 1
    };

    if (!input && pills.length === 0) return;

    function syncQuizTypeFromHash() {
      var h = window.location.hash || '';
      if (h === '#quizzers-topical' || h === '#quizzers-randomized') {
        activeQuizType = 'topical';
      }
    }

    function captureDefaultOrder() {
      defaultRowQids = Array.prototype.map.call(
        document.querySelectorAll('.qq-list-body .quiz-table-row'),
        function (r) { return r.getAttribute('data-qid') || ''; }
      );
      defaultCardQids = Array.prototype.map.call(
        document.querySelectorAll('.quiz-cards-grid .quiz-card-item'),
        function (c) { return c.getAttribute('data-qid') || ''; }
      );
    }

    function reorderTableByQids(orderedQids) {
      var body = document.querySelector('.qq-list-body');
      if (!body) return;
      var map = {};
      var tail = [];
      Array.prototype.forEach.call(body.children, function (child) {
        if (child.classList && child.classList.contains('quiz-table-row')) {
          map[child.getAttribute('data-qid') || ''] = child;
        } else {
          tail.push(child);
        }
      });
      orderedQids.forEach(function (qid) {
        if (qid && map[qid]) body.appendChild(map[qid]);
      });
      tail.forEach(function (node) { body.appendChild(node); });
    }

    function reorderCardsByQids(orderedQids) {
      var grid = document.querySelector('.quiz-cards-grid');
      if (!grid) return;
      var map = {};
      var tail = [];
      Array.prototype.forEach.call(grid.children, function (child) {
        if (child.classList && child.classList.contains('quiz-card-item')) {
          map[child.getAttribute('data-qid') || ''] = child;
        } else {
          tail.push(child);
        }
      });
      orderedQids.forEach(function (qid) {
        if (qid && map[qid]) grid.appendChild(map[qid]);
      });
      tail.forEach(function (node) { grid.appendChild(node); });
    }

    function cmpQid(a, b) {
      return parseInt(a.getAttribute('data-qid') || '0', 10) - parseInt(b.getAttribute('data-qid') || '0', 10);
    }

    function cmpRows(mode, a, b) {
      if (mode === 'newest') {
        return parseInt(b.getAttribute('data-qid') || '0', 10) - parseInt(a.getAttribute('data-qid') || '0', 10);
      }
      if (mode === 'oldest') {
        return parseInt(a.getAttribute('data-qid') || '0', 10) - parseInt(b.getAttribute('data-qid') || '0', 10);
      }
      var ta = (a.getAttribute('data-title') || '').toLowerCase();
      var tb = (b.getAttribute('data-title') || '').toLowerCase();
      if (mode === 'title_asc') {
        if (ta !== tb) return ta < tb ? -1 : 1;
        return cmpQid(a, b);
      }
      if (mode === 'title_desc') {
        if (ta !== tb) return ta > tb ? -1 : 1;
        return cmpQid(a, b);
      }
      if (mode === 'duration_asc') {
        var da = parseInt(a.getAttribute('data-duration-sec') || '0', 10);
        var db = parseInt(b.getAttribute('data-duration-sec') || '0', 10);
        if (da !== db) return da - db;
        return cmpQid(a, b);
      }
      if (mode === 'duration_desc') {
        var d1 = parseInt(a.getAttribute('data-duration-sec') || '0', 10);
        var d2 = parseInt(b.getAttribute('data-duration-sec') || '0', 10);
        if (d1 !== d2) return d2 - d1;
        return cmpQid(a, b);
      }
      return 0;
    }

    function applyQuizSort() {
      if (!sortSelect) return;
      var mode = sortSelect.value || 'default';
      if (mode === 'default') {
        reorderTableByQids(defaultRowQids);
        reorderCardsByQids(defaultCardQids);
        return;
      }
      var rows = Array.prototype.slice.call(document.querySelectorAll('.qq-list-body .quiz-table-row'));
      rows.sort(function (a, b) { return cmpRows(mode, a, b); });
      reorderTableByQids(rows.map(function (r) { return r.getAttribute('data-qid') || ''; }));
      var cards = Array.prototype.slice.call(document.querySelectorAll('.quiz-cards-grid .quiz-card-item'));
      cards.sort(function (a, b) { return cmpRows(mode, a, b); });
      reorderCardsByQids(cards.map(function (c) { return c.getAttribute('data-qid') || ''; }));
    }

    function getPageSize() {
      if (!pageSizeSelect) return 10;
      var n = parseInt(pageSizeSelect.value, 10);
      if (isNaN(n) || n < 0) return 10;
      return n;
    }

    function matchesQuizItem(el, termNorm) {
      var text = (el.getAttribute('data-title') || '').toLowerCase();
      var rowStatus = (el.getAttribute('data-status') || '').toLowerCase();
      var rowQuizType = (el.getAttribute('data-quiz-type') || 'topical').toLowerCase();
      var matchesTitle = !termNorm || text.indexOf(termNorm) !== -1;
      var matchesStatus = !activeStatus || rowStatus === activeStatus;
      var matchesType = rowQuizType === activeQuizType;
      return matchesTitle && matchesStatus && matchesType;
    }

    function applyFilters() {
      var termNorm = input ? String(input.value || '').toLowerCase().trim().replace(/\s+/g, ' ') : '';
      var pageSize = getPageSize();
      var matchedRows = [];
      var matchedCards = [];

      document.querySelectorAll('.qq-list-body .quiz-table-row').forEach(function(row) {
        if (matchesQuizItem(row, termNorm)) matchedRows.push(row);
        else row.style.display = 'none';
      });
      document.querySelectorAll('.quiz-cards-grid .quiz-card-item').forEach(function(card) {
        if (matchesQuizItem(card, termNorm)) matchedCards.push(card);
        else card.style.display = 'none';
      });

      var total = matchedRows.length || matchedCards.length;
      var totalPages = pageSize > 0 ? Math.max(1, Math.ceil(total / pageSize)) : 1;
      if (currentPage > totalPages) currentPage = totalPages;
      if (currentPage < 1) currentPage = 1;

      var start = pageSize > 0 ? (currentPage - 1) * pageSize : 0;
      var end = pageSize > 0 ? start + pageSize : total;

      matchedRows.forEach(function(row, idx) {
        row.style.display = (idx >= start && idx < end) ? '' : 'none';
      });
      matchedCards.forEach(function(card, idx) {
        card.style.display = (idx >= start && idx < end) ? '' : 'none';
      });

      updatePagerUi(total, start, end, totalPages);
      updateFilterEmptyState(total);
    }

    function updatePagerUi(total, start, end, totalPages) {
      if (pagerInfo) {
        if (total === 0) {
          pagerInfo.textContent = 'Page 0 of 0';
        } else {
          pagerInfo.textContent = 'Page ' + currentPage + ' of ' + totalPages;
        }
      }
      if (pagerPrev) pagerPrev.disabled = currentPage <= 1 || total === 0;
      if (pagerNext) pagerNext.disabled = currentPage >= totalPages || total === 0;
    }

    function updateFilterEmptyState(matchedTotal) {
      var el = document.getElementById('quizQuizzersFilterEmpty');
      var pageBody = document.querySelector('.quiz-quizzers-page-body');
      if (!el || !pageBody || pageBody.getAttribute('data-has-quizzes') !== '1') {
        if (el) {
          el.hidden = true;
          el.classList.remove('is-visible');
          el.setAttribute('aria-hidden', 'true');
        }
        return;
      }
      var total = typeof matchedTotal === 'number' ? matchedTotal : 0;
      if (total === 0) {
        pageBody.classList.add('is-empty-filter');
        el.hidden = false;
        el.classList.add('is-visible');
        el.setAttribute('aria-hidden', 'false');
      } else {
        pageBody.classList.remove('is-empty-filter');
        el.classList.remove('is-visible');
        el.hidden = true;
        el.setAttribute('aria-hidden', 'true');
      }
    }

    function initQuizzersUi() {
      syncQuizTypeFromHash();
      captureDefaultOrder();
      try {
        var savedSort = localStorage.getItem(SORT_STORAGE_KEY);
        if (savedSort && allowedSort[savedSort] && sortSelect) {
          sortSelect.value = savedSort;
        }
        var savedSize = localStorage.getItem(PAGE_SIZE_KEY);
        if (savedSize != null && pageSizeSelect) {
          var opt = pageSizeSelect.querySelector('option[value="' + savedSize + '"]');
          if (opt) pageSizeSelect.value = savedSize;
        }
      } catch (e) {}
      currentPage = 1;
      applyQuizSort();
      applyFilters();
    }

    if (input) {
      input.addEventListener('input', function() {
        currentPage = 1;
        applyFilters();
      });
      input.addEventListener('keydown', function(e) {
        if ((e.key || '') === 'Enter') {
          e.preventDefault();
          currentPage = 1;
          applyFilters();
        }
      });
    }

    if (pageSizeSelect) {
      pageSizeSelect.addEventListener('change', function() {
        try {
          localStorage.setItem(PAGE_SIZE_KEY, pageSizeSelect.value || '10');
        } catch (e3) {}
        currentPage = 1;
        applyFilters();
      });
    }

    if (pagerPrev) {
      pagerPrev.addEventListener('click', function() {
        if (currentPage > 1) {
          currentPage -= 1;
          applyFilters();
        }
      });
    }
    if (pagerNext) {
      pagerNext.addEventListener('click', function() {
        currentPage += 1;
        applyFilters();
      });
    }

    pills.forEach(function(btn) {
      btn.addEventListener('click', function() {
        pills.forEach(function(p) { p.classList.remove('is-active'); });
        btn.classList.add('is-active');
        activeStatus = (btn.getAttribute('data-status') || '').toLowerCase();
        currentPage = 1;
        applyFilters();
      });
    });

    document.addEventListener('ereview-quizzers-type', function(ev) {
      var d = ev && ev.detail ? ev.detail : {};
      activeQuizType = 'topical';
      applyFilters();
    });

    window.addEventListener('hashchange', function() {
      syncQuizTypeFromHash();
      applyFilters();
    });

    syncQuizTypeFromHash();

    if (sortSelect) {
      sortSelect.addEventListener('change', function () {
        try {
          localStorage.setItem(SORT_STORAGE_KEY, sortSelect.value || 'default');
        } catch (e2) {}
        currentPage = 1;
        applyQuizSort();
        applyFilters();
      });
    }

    document.addEventListener('alpine:initialized', initQuizzersUi);
    initQuizzersUi();

    var clearFiltersBtn = document.getElementById('quizQuizzersClearFiltersBtn');
    if (clearFiltersBtn) {
      clearFiltersBtn.addEventListener('click', function() {
        if (input) input.value = '';
        activeStatus = '';
        currentPage = 1;
        pills.forEach(function(p) { p.classList.remove('is-active'); });
        var allPill = document.querySelector('.quiz-status-filter-pill[data-status=""]');
        if (allPill) allPill.classList.add('is-active');
        applyFilters();
      });
    }
  })();
  </script>
  <script>
  (function() {
    var overlay = document.getElementById('quizResumeConfirmOverlay');
    var cancelBtn = document.getElementById('quizResumeConfirmCancel');
    var continueBtn = document.getElementById('quizResumeConfirmContinue');
    var resumeUrl = '';
    function hide() {
      if (overlay) overlay.classList.remove('show');
    }
    function show(url) {
      resumeUrl = url || '';
      if (overlay) overlay.classList.add('show');
    }
    document.addEventListener('click', function(e) {
      var link = e.target.closest('a.quiz-resume-link');
      if (!link || !link.href) return;
      e.preventDefault();
      show(link.href);
    });
    if (cancelBtn) cancelBtn.addEventListener('click', hide);
    if (continueBtn) continueBtn.addEventListener('click', function() {
      hide();
      if (resumeUrl) window.location.href = resumeUrl;
    });
    if (overlay) overlay.addEventListener('click', function(e) {
      if (e.target === overlay) hide();
    });
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && overlay && overlay.classList.contains('show')) hide();
    });
  })();
  </script>
  </div>
</main>
</div>

<!-- Start Quiz Modal (replaces intermediate Start Exam page) -->
<?php $startQuizCsrf = function_exists('generateCSRFToken') ? generateCSRFToken() : ''; ?>
<div id="startQuizModal" style="display: none; position: fixed; inset: 0; z-index: 100050; align-items: center; justify-content: center; padding: 1rem;" role="dialog" aria-modal="true" aria-labelledby="startQuizModalTitle">
  <div id="startQuizBackdrop" style="position: absolute; inset: 0; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(2px);"></div>
  <div style="position: relative; z-index: 1; width: min(520px, 100%); background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2); overflow: hidden;">
    <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0;">
      <div style="min-width: 0;">
        <div style="font-size: 0.7rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;"><?php echo h($subjectAcronym); ?></div>
        <h2 id="startQuizModalTitle" style="margin: 0.1rem 0 0; font-size: 1.1rem; font-weight: 700; color: #0f172a; line-height: 1.3;">Start Quiz</h2>
      </div>
      <button type="button" id="startQuizCloseBtn" style="border: 0; background: transparent; font-size: 1.5rem; line-height: 1; color: #64748b; cursor: pointer; padding: 0.25rem;" aria-label="Close">&times;</button>
    </div>
    <div style="padding: 1.15rem 1.25rem 1.25rem;">
      <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; font-size: 0.85rem; color: #475569; margin-bottom: 1rem;">
        <span style="display: inline-flex; align-items: center; gap: 0.4rem;"><i class="bi bi-list-ol text-[#1F58C3]" aria-hidden="true"></i> <span id="startQuizModalCount">0 questions</span></span>
        <span style="display: inline-flex; align-items: center; gap: 0.4rem;"><i class="bi bi-clock text-[#1F58C3]" aria-hidden="true"></i> <span id="startQuizModalDuration">30 mins</span></span>
      </div>
      <div style="padding: 0.9rem 1rem; border-radius: 12px; border: 1px solid #e2e8f0; background: #f8fafc; margin-bottom: 1.25rem;">
        <div style="display: flex; align-items: center; gap: 0.45rem; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #1F58C3; margin-bottom: 0.6rem;">
          <i class="bi bi-lightbulb-fill" aria-hidden="true"></i>
          <span>Instructions</span>
        </div>
        <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.45rem; font-size: 0.82rem; color: #475569;">
          <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>All questions are shown on one page. <strong>Scroll down</strong> to answer each one before submitting.</span></li>
          <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>Answers are saved automatically. You can leave and resume later.</span></li>
          <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span>When time runs out, the quiz will be submitted automatically.</span></li>
        </ul>
      </div>
      <form id="startQuizModalForm" method="POST" action="" style="display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.6rem; margin: 0;">
        <input type="hidden" name="csrf_token" value="<?php echo h($startQuizCsrf); ?>">
        <input type="hidden" name="start_attempt" value="1">
        <button type="button" id="startQuizCancelBtn" class="px-4 py-2 rounded-lg text-sm font-semibold border border-slate-300 text-slate-700 hover:bg-slate-50 transition" style="cursor: pointer;">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold text-white inline-flex items-center gap-1.5 transition" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25); border: 0; cursor: pointer;">
          <i class="bi bi-play-circle-fill" aria-hidden="true"></i> Start Exam
        </button>
      </form>
    </div>
  </div>
</div>
<script>
(function() {
  var modal = document.getElementById('startQuizModal');
  var resumeOverlay = document.getElementById('quizResumeConfirmOverlay');
  if (resumeOverlay && resumeOverlay.parentElement !== document.body) {
    document.body.appendChild(resumeOverlay);
  }
  var backdrop = document.getElementById('startQuizBackdrop');
  var closeBtn = document.getElementById('startQuizCloseBtn');
  var cancelBtn = document.getElementById('startQuizCancelBtn');
  var titleEl = document.getElementById('startQuizModalTitle');
  var countEl = document.getElementById('startQuizModalCount');
  var durEl = document.getElementById('startQuizModalDuration');
  var formEl = document.getElementById('startQuizModalForm');
  if (!modal || !formEl) return;

  function openModal(data) {
    if (titleEl) titleEl.textContent = data.title || 'Start Quiz';
    if (countEl) countEl.textContent = data.count || '0 questions';
    if (durEl) durEl.textContent = data.duration || '30 mins';
    formEl.action = data.action || 'student_take_quiz';
    modal.style.display = 'flex';
  }
  function closeModal() {
    modal.style.display = 'none';
  }

  document.addEventListener('click', function(e) {
    var btn = e.target.closest('.quiz-take-again-btn');
    if (!btn) return;
    e.preventDefault();
    var href = btn.getAttribute('href') || '';
    var row = btn.closest('.quiz-table-row');
    var card = btn.closest('.quiz-card-item');
    var title = 'Start Quiz';
    var qCount = '0 questions';
    var dur = '30 mins';
    if (row) {
      var t = row.querySelector('.qq-title-line');
      var q = row.querySelector('.qq-qcount');
      var d = row.querySelector('.qq-cell--duration');
      if (t) title = t.textContent.trim();
      if (q) { var n = parseInt(q.textContent.trim(), 10) || 0; qCount = n + (n === 1 ? ' question' : ' questions'); }
      if (d) dur = d.textContent.trim();
    } else if (card) {
      var ct = card.querySelector('.quiz-card__title');
      if (ct) title = ct.textContent.trim();
      var chips = card.querySelectorAll('.quiz-card__chip');
      chips.forEach(function(ch) {
        var k = (ch.querySelector('.quiz-card__k') || {}).textContent || '';
        var v = (ch.querySelector('.quiz-card__v') || {}).textContent || '';
        if (k.toLowerCase().indexOf('question') !== -1) {
          var n = parseInt(v.trim(), 10) || 0;
          qCount = n + (n === 1 ? ' question' : ' questions');
        } else if (k.toLowerCase().indexOf('duration') !== -1) {
          dur = v.trim();
        }
      });
    }
    openModal({ title: title, count: qCount, duration: dur, action: href });
  });

  if (backdrop) backdrop.addEventListener('click', closeModal);
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape' && modal.style.display === 'flex') closeModal();
  });
})();
</script>
</body>
</html>
