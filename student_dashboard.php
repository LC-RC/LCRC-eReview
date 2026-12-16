<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/profile_avatar.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');
sca_enforce_student_session($conn);
$pageTitle = 'Student Dashboard';
$csrf = generateCSRFToken();

$hasWeeklyGoalCol = false;
$wgCol = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'weekly_activity_goal'");
if ($wgCol && mysqli_fetch_assoc($wgCol)) {
    $hasWeeklyGoalCol = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['weekly_activity_goal_save'])) {
    $uidPost = getCurrentUserId();
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['error'] = 'Invalid request. Please try again.';
    } elseif ($hasWeeklyGoalCol && $uidPost) {
        $g = max(0, min(50, (int)($_POST['weekly_activity_goal'] ?? 0)));
        $st = mysqli_prepare($conn, 'UPDATE users SET weekly_activity_goal = ? WHERE user_id = ? LIMIT 1');
        if ($st) {
            mysqli_stmt_bind_param($st, 'ii', $g, $uidPost);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            $_SESSION['success'] = $g > 0 ? 'Weekly goal saved.' : 'Weekly goal cleared.';
        }
    }
    header('Location: student_dashboard');
    exit;
}

$lastLoginAt = null;
$uid = getCurrentUserId();
$weeklyActivityGoal = 0;
if ($hasWeeklyGoalCol && $uid) {
    $wgRes = @mysqli_query($conn, 'SELECT weekly_activity_goal AS g FROM users WHERE user_id = ' . (int)$uid . ' LIMIT 1');
    if ($wgRes && ($wgr = mysqli_fetch_assoc($wgRes))) {
        $weeklyActivityGoal = max(0, min(50, (int)($wgr['g'] ?? 0)));
    }
}
$dashboardAvatarPath = '';
$dashboardUseDefaultAvatar = 1;
$dashboardAvatarInitial = ereview_avatar_initial($_SESSION['full_name'] ?? 'U');
$dashboardAccessEndTs = null;
$dashboardAccessStartTs = null;
$dashboardAccessDaysLeft = null;
$dashboardAccessLabel = '';
$dashboardAccessStartLabel = '';
$dashboardAccessRelative = '';
$dashboardAccessState = '';
$dashboardAccessProgressPct = null;

$tableExists = static function (mysqli $conn, string $table): bool {
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($safe === '') return false;
    $res = @mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
    return $res && mysqli_num_rows($res) > 0;
};

try {
    $hasProfilePicture = false;
    $hasDefaultAvatar = false;
    $cp1 = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'profile_picture'");
    if ($cp1 && mysqli_fetch_assoc($cp1)) $hasProfilePicture = true;
    $cp2 = @mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'use_default_avatar'");
    if ($cp2 && mysqli_fetch_assoc($cp2)) $hasDefaultAvatar = true;

    $select = 'SELECT last_login_at, access_start, access_end';
    if ($hasProfilePicture) $select .= ', profile_picture';
    if ($hasDefaultAvatar) $select .= ', use_default_avatar';
    $select .= ' FROM users WHERE user_id = ? LIMIT 1';

    $stmt = mysqli_prepare($conn, $select);
    $info = null;
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $uid);
        if (mysqli_stmt_execute($stmt)) {
            $res = mysqli_stmt_get_result($stmt);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            if ($row) {
                $info = $row;
                $lastLoginAt = !empty($row['last_login_at']) ? (string)$row['last_login_at'] : null;
                $dashboardAvatarPath = ereview_avatar_public_path($row['profile_picture'] ?? '');
                if ($hasDefaultAvatar) {
                    $dashboardUseDefaultAvatar = !empty($row['use_default_avatar']) ? 1 : 0;
                }
                $dashboardAccessStartTs = !empty($row['access_start']) ? strtotime((string)$row['access_start']) : null;
                $dashboardAccessEndTs = !empty($row['access_end']) ? strtotime((string)$row['access_end']) : null;
            }
        }
        mysqli_stmt_close($stmt);
    }
} catch (mysqli_sql_exception $e) {
    $info = null;
}

// Consume flash while session is still writable, then unlock before heavy aggregates.
$flashOk = !empty($_SESSION['success']) ? (string) $_SESSION['success'] : '';
$flashErr = !empty($_SESSION['error']) ? (string) $_SESSION['error'] : '';
unset($_SESSION['success'], $_SESSION['error']);
if (function_exists('ereview_release_session_lock')) {
    ereview_release_session_lock();
}

require_once __DIR__ . '/includes/student_dashboard_aggregate.php';
$dash = ereview_student_dashboard_aggregate($conn, $uid, $tableExists, $info, $weeklyActivityGoal);
foreach ($dash as $_k => $_v) {
    ${$_k} = $_v;
}

if ($dashboardAccessEndTs) {
    $nowTs = time();
    $secsLeft = (int)$dashboardAccessEndTs - (int)$nowTs;
    if ($secsLeft <= 0) {
        $dashboardAccessState = 'expired';
        $dashboardAccessRelative = 'Access ended';
    } else {
        $daysFloat = $secsLeft / 86400;
        $daysLeft = (int)ceil($daysFloat);
        $dashboardAccessDaysLeft = $daysLeft;
        $dashboardAccessRelative = $daysLeft <= 1
            ? 'Ends in less than 24 hours'
            : ('Ends in ' . $daysLeft . ' days');
        $dashboardAccessState = $daysLeft <= 1 ? 'urgent' : ($daysLeft <= 7 ? 'soon' : 'active');
    }
    if ($dashboardAccessStartTs && $dashboardAccessEndTs > $dashboardAccessStartTs) {
        $progress = ((int)$nowTs - (int)$dashboardAccessStartTs) / ((int)$dashboardAccessEndTs - (int)$dashboardAccessStartTs);
        $dashboardAccessProgressPct = (int)round(max(0, min(1, $progress)) * 100);
    }
    $dashboardAccessStartLabel = $dashboardAccessStartTs
        ? date('M j, Y', (int)$dashboardAccessStartTs)
        : 'Start';
    $dashboardAccessLabel = date('M j, Y g:i A', (int)$dashboardAccessEndTs) . ' PHT';
}

$chartJsLocal = __DIR__ . '/assets/vendor/chart.js/4.4.1/chart.umd.min.js';
$chartJsLocalWeb = 'assets/vendor/chart.js/4.4.1/chart.umd.min.js';
$chartJsUseLocal = is_file($chartJsLocal);
$chartJsSriCdn = 'sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4';
$dashBase = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
$dashboardPrefetchJson = isset($_GET['dashboard_prefetch']) && $_GET['dashboard_prefetch'] !== '0';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
</head>
<body class="font-sans antialiased dash-page dash-page--loading<?php echo $dashboardPrefetchJson ? ' dash-async-fetch' : ''; ?>" data-dashboard-data-url="<?php echo h($dashBase); ?>/api/student/dashboard_data">
  <?php $appShellHideStudentAccessTopbar = true; ?>
  <?php include 'student_sidebar.php'; ?>
  <div class="student-dashboard-page min-h-full pb-8" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <section class="student-hero student-hero--brand dash-anim delay-1 relative overflow-hidden mb-6">
      <div class="dash-hero-spot" aria-hidden="true"></div>
      <div class="dash-hero-watermark" aria-hidden="true">
        <img src="image%20assets/lcrc-logo-reg-white.png" alt="" class="dash-hero-watermark__img" decoding="async">
      </div>
      <div class="relative z-10 text-white student-hero__inner">
        <div class="dash-hero-masthead">
          <div class="dash-hero-top">
            <div class="dash-hero-avatar-col">
              <div class="dash-hero-avatar-ring" aria-hidden="true">
                <?php if ($dashboardAvatarPath !== '' && !$dashboardUseDefaultAvatar): ?>
                  <img src="<?php echo h($dashboardAvatarPath); ?>" alt="Your profile photo" class="dash-hero-avatar-img" width="160" height="160" loading="eager" decoding="async">
                <?php else: ?>
                  <span class="dash-hero-avatar-initial"><?php echo h($dashboardAvatarInitial); ?></span>
                <?php endif; ?>
              </div>
            </div>
            <div class="dash-hero-copy-col min-w-0">
              <div class="dash-hero-greeting"><?php echo h($greeting); ?>,</div>
              <h1 class="dash-hero-title m-0 font-extrabold leading-tight tracking-tight">
                <?php echo h($_SESSION['full_name']); ?>
              </h1>
              <div class="hero-chip-row mt-3.5 flex flex-wrap gap-2" aria-label="Quick streaks">
                <?php if ((int)$daysActiveStreak >= 2): ?>
                  <span class="hero-chip hero-chip--streak"><i class="bi bi-fire hero-chip__flame" aria-hidden="true"></i> <?php echo (int)$daysActiveStreak; ?> day streak</span>
                <?php endif; ?>
                <?php if (count($last5Scores) > 0): ?>
                  <span class="hero-chip hero-chip--score"><i class="bi bi-<?php echo $last5Trend === 'up' ? 'graph-up-arrow' : ($last5Trend === 'down' ? 'graph-down-arrow' : 'dash'); ?>" aria-hidden="true"></i> Avg <?php echo (int)$last5Avg; ?>%</span>
                <?php endif; ?>
              </div>
            </div>
        </div>
      </div>
    </section>

    <?php if ($flashOk !== ''): ?>
    <div class="dash-flash dash-anim delay-2 mb-4 px-4 py-3 rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-900" role="status">
      <?php echo h($flashOk); ?>
    </div>
    <?php endif; ?>

    <section id="dash-insights" class="dash-insights-section">
      <div class="dash-insights-grid">
        <div class="dash-insights-primary min-w-0">
          <div class="dash-kpi-grid dash-kpi-strip dash-kpi-grid--two-col mb-6" role="list">
            <a href="student_subjects" class="dash-kpi-card dash-kpi-card--subjects dash-anim delay-2" role="listitem" title="Open catalog" aria-label="Subjects: <?php echo (int)$subjectsCount; ?> — Open catalog">
          <span class="dash-kpi-card__icon" aria-hidden="true"><i class="bi bi-journal-bookmark"></i></span>
          <span class="dash-kpi-card__body">
            <span class="dash-kpi-card__label">Subjects</span>
            <span class="dash-kpi-card__value"><?php echo (int)$subjectsCount; ?></span>
          </span>
        </a>
            <a href="student_subjects" class="dash-kpi-card dash-kpi-card--lessons dash-anim delay-2" role="listitem" title="Continue learning" aria-label="Lessons: <?php echo (int)$lessonsCount; ?> — Continue learning">
          <span class="dash-kpi-card__icon" aria-hidden="true"><i class="bi bi-play-circle"></i></span>
          <span class="dash-kpi-card__body">
            <span class="dash-kpi-card__label">Lessons</span>
            <span class="dash-kpi-card__value"><?php echo (int)$lessonsCount; ?></span>
          </span>
        </a>
            <a href="student_subjects" class="dash-kpi-card dash-kpi-card--quizzes dash-anim delay-3" role="listitem" title="View quizzes" aria-label="Quizzes done: <?php echo (int)$quizSubmittedCount; ?> — View quizzes">
          <span class="dash-kpi-card__icon" aria-hidden="true"><i class="bi bi-check2-circle"></i></span>
          <span class="dash-kpi-card__body">
            <span class="dash-kpi-card__label">Quizzes done</span>
            <span class="dash-kpi-card__value"><?php echo (int)$quizSubmittedCount; ?></span>
          </span>
        </a>
            <a href="student_preboards" class="dash-kpi-card dash-kpi-card--preboards dash-anim delay-3" role="listitem" title="Open preboards" aria-label="Preboards done: <?php echo (int)$preboardsSubmittedCount; ?> — Open preboards">
          <span class="dash-kpi-card__icon" aria-hidden="true"><i class="bi bi-clipboard-check"></i></span>
          <span class="dash-kpi-card__body">
            <span class="dash-kpi-card__label">Preboards done</span>
            <span class="dash-kpi-card__value"><?php echo (int)$preboardsSubmittedCount; ?></span>
          </span>
        </a>
      </div>

          <article class="dash-card dash-anim delay-3 p-5 mb-6 my-progress-card" data-progress-observe aria-labelledby="dash-my-progress-heading">
            <h1 class="insight-snapshot__heading m-0 mb-4" id="dash-my-progress-heading">My progress</h1>
            <?php if (!empty($allSubjectsProgress)): ?>
            <div class="my-progress-list" role="list">
              <?php
                $badgePalettes = [
                    ['bg' => '#eff6ff', 'fg' => '#1d4ed8', 'border' => '#bfdbfe'],
                    ['bg' => '#fef3c7', 'fg' => '#b45309', 'border' => '#fde68a'],
                    ['bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0'],
                    ['bg' => '#f5f3ff', 'fg' => '#6d28d9', 'border' => '#ddd6fe'],
                    ['bg' => '#fff1f2', 'fg' => '#be123c', 'border' => '#fecdd3'],
                    ['bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd'],
                ];
                foreach ($allSubjectsProgress as $sIdx => $sp):
                  $spId = (int)($sp['subject_id'] ?? 0);
                  $spName = (string)($sp['subject_name'] ?? '');
                  $spPct = max(0, min(100, (int)($sp['progress_pct'] ?? 0)));
                  $spDone = (int)($sp['quiz_done'] ?? 0);
                  $spTotal = (int)($sp['quiz_total'] ?? 0);
                  $spNameLower = strtolower(trim($spName));
                  if ($spNameLower === 'aud prob' || str_contains($spNameLower, 'auditing problem')) {
                      $initials = 'AUD P';
                  } elseif ($spNameLower === 'aud theories' || str_contains($spNameLower, 'auditing theor')) {
                      $initials = 'AUD T';
                  } elseif (str_contains($spNameLower, 'advanced financial')) {
                      $initials = 'AFAR';
                  } elseif (str_contains($spNameLower, 'financial accounting')) {
                      $initials = 'FAR';
                  } elseif (str_contains($spNameLower, 'audit')) {
                      $initials = 'AUD';
                  } elseif (str_contains($spNameLower, 'tax')) {
                      $initials = 'TAX';
                  } elseif (str_contains($spNameLower, 'regulatory framework') || str_contains($spNameLower, 'business transactions')) {
                      $initials = 'RFBT';
                  } elseif (str_contains($spNameLower, 'management advisory')) {
                      $initials = 'MAS';
                  } elseif (strlen(trim($spName)) <= 6) {
                      $initials = strtoupper(trim($spName));
                  } else {
                      $initials = strtoupper(substr(trim($spName), 0, 4));
                  }
                  $pal = $badgePalettes[$sIdx % count($badgePalettes)];
                  $spTooltip = $spTotal > 0 ? ($spDone . ' of ' . $spTotal . ' quizzes completed') : 'No quizzes yet';
              ?>
              <a href="student_subject?subject_id=<?php echo $spId; ?>" class="my-progress-row" role="listitem" title="<?php echo h($spTooltip); ?>">
                <span class="my-progress-row__badge" style="background: <?php echo $pal['bg']; ?>; color: <?php echo $pal['fg']; ?>; border-color: <?php echo $pal['border']; ?>;" aria-hidden="true"><?php echo h($initials); ?></span>
                <span class="my-progress-row__main">
                  <span class="my-progress-row__top">
                    <span class="my-progress-row__name"><?php echo h($spName); ?></span>
                    <span class="my-progress-row__pct"><?php echo $spPct; ?>%</span>
                  </span>
                  <span class="my-progress-row__track" role="progressbar" aria-valuenow="<?php echo $spPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="<?php echo h($spName . ' progress'); ?>">
                    <span class="my-progress-row__fill" style="width: <?php echo $spPct; ?>%;"></span>
                  </span>
                </span>
                <span class="my-progress-row__chev" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
              </a>
              <?php endforeach; ?>
              </div>
            <?php else: ?>
            <p class="m-0 text-sm text-slate-500">No active subjects available yet.</p>
              <?php endif; ?>

            <div class="my-progress-summary">
              <div class="my-progress-summary-grid" role="list">
                <div class="my-progress-summary-item" role="listitem" title="Average of quiz coverage and preboard set coverage">
                  <div class="my-progress-summary__head">
                    <span class="my-progress-summary__label"><i class="bi bi-stars" aria-hidden="true"></i> Overall progress</span>
                    <span class="my-progress-summary__pct" data-progress-pct="<?php echo (int)$learningProgressPct; ?>"><?php echo (int)$learningProgressPct; ?>%</span>
              </div>
                  <div class="my-progress-row__track mt-2" role="progressbar" aria-valuenow="<?php echo (int)$learningProgressPct; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Overall learning progress">
                    <span class="my-progress-row__fill" style="width: <?php echo (int)$learningProgressPct; ?>%;"></span>
              </div>
                  <p class="my-progress-summary__hint m-0 mt-1.5">Quiz &amp; preboard avg</p>
            </div>

                <a href="student_subjects" class="my-progress-summary-item my-progress-summary-item--link" role="listitem" title="Browse subjects &amp; quizzes">
                  <div class="my-progress-summary__head">
                    <span class="my-progress-summary__label"><i class="bi bi-patch-check" aria-hidden="true"></i> Quiz coverage</span>
                    <span class="my-progress-summary__pct" data-progress-pct="<?php echo (int)$quizCoverage; ?>"><?php echo (int)$quizCoverage; ?>%</span>
          </div>
                  <div class="my-progress-row__track mt-2" role="progressbar" aria-valuenow="<?php echo (int)$quizCoverage; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Quiz coverage">
                    <span class="my-progress-row__fill" style="width: <?php echo (int)$quizCoverage; ?>%;"></span>
            </div>
                  <p class="my-progress-summary__hint m-0 mt-1.5"><?php echo (int)$quizzesSubmittedDistinct; ?> of <?php echo (int)$quizzesCount; ?> active quiz<?php echo $quizzesCount === 1 ? '' : 'zes'; ?></p>
                </a>

                <a href="student_preboards" class="my-progress-summary-item my-progress-summary-item--link" role="listitem" title="Open preboards library">
                  <div class="my-progress-summary__head">
                    <span class="my-progress-summary__label"><i class="bi bi-clipboard2-pulse" aria-hidden="true"></i> Preboards coverage</span>
                    <span class="my-progress-summary__pct" data-progress-pct="<?php echo (int)$preboardCoverage; ?>"><?php echo (int)$preboardCoverage; ?>%</span>
              </div>
                  <div class="my-progress-row__track mt-2" role="progressbar" aria-valuenow="<?php echo (int)$preboardCoverage; ?>" aria-valuemin="0" aria-valuemax="100" aria-label="Preboards coverage">
                    <span class="my-progress-row__fill" style="width: <?php echo (int)$preboardCoverage; ?>%;"></span>
              </div>
                  <p class="my-progress-summary__hint m-0 mt-1.5"><?php echo (int)$preboardsSetsSubmittedDistinct; ?> of <?php echo (int)$preboardsSetsCount; ?> active set<?php echo $preboardsSetsCount === 1 ? '' : 's'; ?></p>
                </a>
            </div>
              <div class="mt-3 flex justify-end">
                <button type="button" class="progress-metrics-help-btn dash-progress-intro__help" data-dash-metrics-open aria-controls="dashMetricsExplainModal" aria-expanded="false">How we calculate these</button>
            </div>
          </div>
          </article>

        <article class="dash-card dash-anim delay-3 p-5 study-activity-card study-activity-card--dense<?php echo !$activityChartEmpty ? ' study-activity-card--has-chart' : ''; ?>">
          <div class="insight-snapshot">
            <h1 class="insight-snapshot__heading m-0" id="insight-snapshot-heading">Performance snapshot</h1>
            </div>
          <div class="chart-shell mt-3 min-h-[280px] relative rounded-xl border border-[#e8f2fa] bg-gradient-to-b from-[#fbfdff] to-white overflow-hidden">
            <?php if ($activityChartEmpty): ?>
            <div class="chart-empty flex flex-col items-center justify-center text-center px-6 py-12 min-h-[280px]">
              <span class="chart-empty-icon"><i class="bi bi-bar-chart-line"></i></span>
              <p class="m-0 text-base font-bold text-[#143D59]">No activity in the last 8 weeks yet</p>
              <p class="m-0 mt-2 text-sm text-slate-600 max-w-md">Start your first quiz from any subject. Submissions will populate this chart and your streaks.</p>
              <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                <a href="student_subjects" class="dash-empty-cta dash-empty-cta--blue"><i class="bi bi-journal-bookmark" aria-hidden="true"></i> Go to Subjects</a>
                <a href="student_preboards" class="dash-empty-cta dash-empty-cta--gold"><i class="bi bi-clipboard-check" aria-hidden="true"></i> Try a Preboard Set</a>
              </div>
            </div>
            <?php else: ?>
            <div class="p-2 min-h-[280px] h-[min(320px,50vh)]">
              <canvas id="dashboardStudyChart" aria-label="Student activity trend" aria-describedby="dashActivitySrTable"></canvas>
            </div>
            <div id="dashActivitySrTable" class="sr-only">
              <table>
                <caption>Weekly quiz and preboard submission counts (last eight ISO weeks)</caption>
                <thead><tr><th scope="col">Week</th><th scope="col">Quiz submissions</th><th scope="col">Preboard submissions</th><th scope="col">Total</th></tr></thead>
                <tbody>
                  <?php foreach ($weeklyLabels as $__wk => $__lbl):
                      $qz = (int)($weeklyQuizAct[$__wk] ?? 0);
                      $pr = (int)($weeklyPreAct[$__wk] ?? 0);
                      $tot = $qz + $pr;
                  ?>
                  <tr>
                    <th scope="row"><?php echo h((string)$__lbl); ?></th>
                    <td><?php echo $qz; ?></td>
                    <td><?php echo $pr; ?></td>
                    <td><?php echo $tot; ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php endif; ?>
          </div>
          <?php if (!$activityChartEmpty): ?>
          <p class="text-xs text-slate-500 m-0 mt-2 text-center">Tap a week on the chart to list quiz and preboard submissions.</p>
          <?php endif; ?>
        </article>
        </div>

        <div id="dash-focus" class="dash-insights-focus min-w-0">
          <?php if (!empty($dashboardAccessEndTs)): ?>
          <div class="dash-hero-access-card dash-hero-access-card--focus dash-hero-access-card--<?php echo h((string)($dashboardAccessState ?? 'active')); ?>"
            data-access-start-ts="<?php echo (int)($dashboardAccessStartTs ?: 0); ?>"
            data-access-end-ts="<?php echo (int)$dashboardAccessEndTs; ?>">
            <div class="dash-hero-access-card__relative"><?php echo h((string)($dashboardAccessRelative ?? '')); ?></div>
            <div class="dash-hero-access-card__date"><?php echo h((string)($dashboardAccessLabel ?? '')); ?></div>
            <div class="dash-hero-access-timeline" aria-hidden="true">
              <div class="dash-hero-access-timeline__track">
                <div class="dash-hero-access-timeline__fill"
                  id="dashHeroAccessTimelineFill"
                  style="width: <?php echo (int)($dashboardAccessProgressPct ?? 0); ?>%"></div>
        </div>
              <div class="dash-hero-access-timeline__labels">
                <span class="dash-hero-access-timeline__start"><?php echo h((string)($dashboardAccessStartLabel ?? '')); ?></span>
                <span class="dash-hero-access-timeline__percent" id="dashHeroAccessTimelinePct"><?php echo (int)($dashboardAccessProgressPct ?? 0); ?>% used</span>
                <span class="dash-hero-access-timeline__end"><?php echo h(date('M j, Y', (int)$dashboardAccessEndTs)); ?></span>
          </div>
              </div>
            <?php if (isset($dashboardAccessDaysLeft) && $dashboardAccessDaysLeft !== null && $dashboardAccessDaysLeft > 0): ?>
            <div class="dash-hero-access-card__hint">Renew early to avoid interruptions.</div>
            <?php elseif (($dashboardAccessState ?? '') === 'expired'): ?>
            <div class="dash-hero-access-card__hint">Contact your administrator for renewal.</div>
                <?php endif; ?>
              </div>
          <?php endif; ?>
          <aside class="dash-focus-desktop dash-card dash-anim delay-4 overflow-hidden h-fit" aria-labelledby="dash-focus-panel-heading">
            <header class="dash-focus-head dash-focus-head--simple px-5 py-4 border-b border-[#e2e8f0]">
              <div class="dash-focus-head__text">
                <h3 class="dash-focus-head__title m-0" id="dash-focus-panel-heading">In-progress tasks</h3>
              </div>
            </header>
            <?php require __DIR__ . '/includes/components/student_dashboard_focus_panel.php'; ?>
          </aside>

          <?php if (count($subjectStudyHints) > 0): ?>
          <article class="dash-card dash-anim delay-4 p-5">
            <div class="insight-subjects">
              <h1 class="insight-snapshot__heading m-0 mb-3">Pick up where you left off</h1>
              <ul class="insight-subject-list m-0 p-0 list-none space-y-2">
                <?php foreach ($subjectStudyHints as $hint):
                    $sid = (int)($hint['subject_id'] ?? 0);
                    $cov = (int)($hint['coverage'] ?? 0);
                    $quiet = !empty($hint['quiet_month']);
                ?>
                <li class="insight-subject-row">
                  <a href="student_subject?subject_id=<?php echo $sid; ?>" class="block rounded-lg border border-[#e2eef9] bg-white px-3 py-2 no-underline transition hover:border-[#cbd5e1] hover:bg-[#f8fafc]" title="Open subject">
                    <span class="insight-subject-name font-bold text-[#143D59] text-sm truncate block"><?php echo h((string)($hint['subject_name'] ?? '')); ?></span>
                    <span class="text-xs text-slate-500 block mt-0.5"><?php echo (int)($hint['quiz_done'] ?? 0); ?>/<?php echo (int)($hint['quiz_total'] ?? 0); ?> quizzes · <?php echo $cov; ?>% coverage<?php if ($quiet): ?> · <strong class="text-amber-700">No quiz this month</strong><?php endif; ?></span>
                  </a>
                </li>
                <?php endforeach; ?>
              </ul>
            </div>
          </article>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <div id="dashWeekModal" class="dash-week-modal" hidden>
      <div class="dash-week-modal__backdrop" data-dash-week-close tabindex="-1"></div>
      <div class="dash-week-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="dashWeekModalTitle">
        <div class="dash-week-modal__head">
          <h3 id="dashWeekModalTitle" class="dash-week-modal__title m-0">Week activity</h3>
          <button type="button" class="dash-week-modal__x" data-dash-week-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
        </div>
        <p id="dashWeekModalSub" class="dash-week-modal__sub m-0 text-sm text-slate-600"></p>
        <div id="dashWeekModalBody" class="dash-week-modal__body mt-3"></div>
      </div>
    </div>

    <div id="dashMetricsExplainModal" class="dash-week-modal" hidden>
      <div class="dash-week-modal__backdrop" data-dash-metrics-close tabindex="-1"></div>
      <div class="dash-week-modal__dialog" style="width: min(520px, 100%); padding: 0;" role="dialog" aria-modal="true" aria-labelledby="dashMetricsExplainTitle" tabindex="-1">
        <div style="display: flex; align-items: center; justify-content: space-between; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0;">
          <div style="min-width: 0;">
            <div style="font-size: 0.7rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;">Progress Metrics</div>
            <h3 id="dashMetricsExplainTitle" style="margin: 0.1rem 0 0; font-size: 1.1rem; font-weight: 700; color: #0f172a; line-height: 1.3;">How we calculate these</h3>
          </div>
          <button type="button" data-dash-metrics-close style="border: 0; background: transparent; font-size: 1.5rem; line-height: 1; color: #64748b; cursor: pointer; padding: 0.25rem;" aria-label="Close">&times;</button>
        </div>
        <div style="padding: 1.15rem 1.25rem 1.25rem; overflow-y: auto;">
          <div style="padding: 0.9rem 1rem; border-radius: 12px; border: 1px solid #e2e8f0; background: #f8fafc; margin-bottom: 1.25rem;">
            <div style="display: flex; align-items: center; gap: 0.45rem; font-size: 0.75rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #1F58C3; margin-bottom: 0.6rem;">
              <i class="bi bi-lightbulb-fill" aria-hidden="true"></i>
              <span>Breakdown</span>
            </div>
            <ul style="list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 0.55rem; font-size: 0.82rem; color: #475569; line-height: 1.5;">
              <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span><strong style="color: #0f172a;">Quiz coverage</strong> is the share of active quizzes you have submitted at least once, capped at 100%.</span></li>
              <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span><strong style="color: #0f172a;">Preboard set coverage</strong> is the share of active preboard sets you have submitted at least once.</span></li>
              <li style="display: flex; align-items: flex-start; gap: 0.5rem;"><i class="bi bi-check-circle-fill text-emerald-500" style="margin-top: 2px; flex-shrink: 0;" aria-hidden="true"></i><span><strong style="color: #0f172a;">Overall learning progress</strong> averages both when available, and refreshes each time you load your dashboard.</span></li>
            </ul>
          </div>
          <div style="display: flex; justify-content: center;">
            <button type="button" data-dash-metrics-close class="px-6 py-2 rounded-lg text-sm font-semibold text-white inline-flex items-center justify-center transition" style="min-width: 140px; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25); border: 0; cursor: pointer;">
              Got it
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>
</main>

<style>
.student-dashboard-page { background: transparent; }
html[data-student-theme="light"] .student-dashboard-page {
  background: linear-gradient(180deg, #eef5fc 0%, #e4f0fa 45%, #ebf4fc 100%);
}
/* Brand hero - keep content off the edges */
.student-hero.student-hero--brand {
  border-radius: 1rem;
  padding: 1.75rem 1.5rem !important;
}
@media (min-width: 640px) {
  .student-hero.student-hero--brand {
    padding: 2rem 2rem !important;
  }
}
@media (min-width: 1024px) {
  .student-hero.student-hero--brand {
    padding: 2.15rem 2.35rem !important;
  }
}
.student-hero.student-hero--brand .student-hero__inner {
  display: block;
  width: 100%;
}
.dash-hero-masthead {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 1.25rem;
}
.dash-hero-top {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 1.25rem;
}
@media (min-width: 640px) {
  .dash-hero-top {
    flex-direction: row;
    align-items: center;
    text-align: left;
    gap: 1.5rem;
  }
}
@media (min-width: 1024px) {
  .dash-hero-top { gap: 1.85rem; }
}
.dash-hero-avatar-col {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  flex-shrink: 0;
}
@media (min-width: 640px) {
  .dash-hero-avatar-col {
    margin-left: 0.75rem;
  }
}
.dash-hero-avatar-ring {
  width: clamp(6.5rem, 15vw, 8.25rem);
  height: clamp(6.5rem, 15vw, 8.25rem);
  border-radius: 9999px;
  padding: 3px;
  background: linear-gradient(145deg, rgba(125, 211, 252, 0.55) 0%, rgba(59, 159, 217, 0.35) 50%, rgba(255, 255, 255, 0.2) 100%);
  box-shadow:
    0 0 0 1px rgba(255, 255, 255, 0.22),
    0 14px 28px -10px rgba(0, 0, 0, 0.45),
    inset 0 1px 0 rgba(255, 255, 255, 0.35);
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}
.dash-hero-avatar-img {
  width: 100%;
  height: 100%;
  border-radius: 9999px;
  object-fit: cover;
  display: block;
}
.dash-hero-avatar-initial {
  width: 100%;
  height: 100%;
  border-radius: 9999px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: clamp(2.25rem, 6vw, 3rem);
  font-weight: 800;
  color: #0c4a6e;
  background: linear-gradient(180deg, #e0f2fe 0%, #bae6fd 100%);
}
.dash-hero-copy-col { flex: 1; min-width: 0; }
.dash-hero-greeting {
  font-size: 1.1rem;
  font-weight: 600;
  line-height: 1.3;
  color: rgba(255, 255, 255, 0.78);
  margin-bottom: 0.2rem;
}
.dash-hero-title {
  font-size: clamp(1.85rem, 3.2vw, 2.55rem);
  line-height: 1.12;
  color: #ffffff;
  margin: 0 0 0.75rem !important;
  text-shadow: 0 1px 2px rgba(15, 40, 70, 0.25);
}
.dash-hero-access-col {
  width: 100%;
  display: flex;
  justify-content: center;
}
@media (min-width: 640px) {
  .dash-hero-access-col {
    width: auto;
    margin-left: auto;
    justify-content: flex-end;
    align-self: flex-start;
  }
}
.dash-hero-access-card {
  width: min(100%, 20.5rem);
  padding: 1.15rem 1.2rem 1.2rem;
  border-radius: 1rem;
  border: 1px solid rgba(255, 255, 255, 0.18);
  background:
    radial-gradient(ellipse 80% 60% at 100% 0%, rgba(242, 176, 30, 0.12), transparent 55%),
    rgba(8, 16, 32, 0.42);
  box-shadow:
    0 16px 32px -22px rgba(0, 0, 0, 0.55),
    inset 0 1px 0 rgba(255, 255, 255, 0.12);
  backdrop-filter: blur(12px) saturate(140%);
  text-align: left;
}
.dash-hero-access-card__title {
  display: inline-flex;
  align-items: center;
  gap: 0.42rem;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.09em;
  text-transform: uppercase;
  color: rgba(240, 249, 255, 0.92);
}
.dash-hero-access-card__hourglass {
  width: 1.05rem;
  height: 1.05rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 9999px;
  background: rgba(255,255,255,0.16);
  border: 1px solid rgba(255,255,255,0.26);
  animation: dashHeroHourglassSpin 1.8s linear infinite;
}
.dash-hero-access-card__hourglass i {
  font-size: 0.72rem;
}
@keyframes dashHeroHourglassSpin {
  0% { transform: rotate(0deg); opacity: 0.95; }
  100% { transform: rotate(360deg); opacity: 1; }
}
.dash-hero-access-card__relative {
  margin-top: 0.32rem;
  font-size: 1rem;
  font-weight: 900;
  letter-spacing: -0.02em;
  color: #fff;
  line-height: 1.25;
}
.dash-hero-access-card__date {
  margin-top: 0.2rem;
  font-size: 0.78rem;
  font-weight: 700;
  color: rgba(224, 242, 254, 0.95);
}
.dash-hero-access-timeline {
  margin-top: 0.7rem;
}
.dash-hero-access-timeline__track {
  position: relative;
  width: 100%;
  height: 0.42rem;
  border-radius: 9999px;
  background: rgba(255,255,255,0.22);
  overflow: hidden;
  border: 1px solid rgba(255,255,255,0.2);
}
.dash-hero-access-timeline__fill {
  position: relative;
  height: 100%;
  border-radius: inherit;
  background: linear-gradient(90deg, #3b9fd9 0%, #7dd3fc 45%, #f2b01e 100%);
  transition: width 0.65s cubic-bezier(0.22, 1, 0.36, 1);
}
.dash-hero-access-timeline__fill::after {
  content: "";
  position: absolute;
  top: 0;
  bottom: 0;
  width: 1.75rem;
  right: -0.9rem;
  background: linear-gradient(90deg, rgba(255,255,255,0.0), rgba(255,255,255,0.58), rgba(255,255,255,0.0));
  animation: dashHeroTimelineShimmer 2.2s linear infinite;
}
@keyframes dashHeroTimelineShimmer {
  from { transform: translateX(-8px); opacity: 0.35; }
  50% { opacity: 0.75; }
  to { transform: translateX(8px); opacity: 0.35; }
}
.dash-hero-access-timeline__labels {
  margin-top: 0.34rem;
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.66rem;
  font-weight: 700;
  color: rgba(241, 245, 249, 0.92);
}
.dash-hero-access-timeline__start { text-align: left; }
.dash-hero-access-timeline__percent { text-align: center; white-space: nowrap; }
.dash-hero-access-timeline__end { text-align: right; }
.dash-hero-access-card__hint {
  margin-top: 0.65rem;
  font-size: 0.72rem;
  font-weight: 700;
  color: rgba(255,255,255,0.86);
}
.dash-hero-access-card--urgent {
  border-color: rgba(251, 191, 36, 0.72);
  background: linear-gradient(145deg, rgba(245, 158, 11, 0.28) 0%, rgba(217, 119, 6, 0.18) 100%);
}
.dash-hero-access-card--soon {
  border-color: rgba(125, 211, 252, 0.65);
  background: linear-gradient(145deg, rgba(56, 189, 248, 0.24) 0%, rgba(14, 116, 144, 0.14) 100%);
}
.dash-hero-access-card--expired {
  border-color: rgba(252, 165, 165, 0.75);
  background: linear-gradient(145deg, rgba(239, 68, 68, 0.24) 0%, rgba(153, 27, 27, 0.16) 100%);
}
.dash-hero-access-card--expired .dash-hero-access-timeline__fill {
  background: linear-gradient(90deg, rgba(252, 165, 165, 0.65), rgba(239, 68, 68, 0.82));
}
.hero-btn {
  border-radius: 9999px;
  transition: transform .2s ease, box-shadow .2s ease, background-color .2s ease;
}
.hero-btn:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 22px -20px rgba(14, 64, 105, .95);
}
.dash-hero-lede {
  color: rgba(226, 236, 248, 0.82);
}
.student-dashboard-page .section-title.dash-section-title {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  margin: 0.35rem 0 1.25rem;
  padding: 0.5rem 0.85rem 0.5rem 0.75rem;
  border: 1px solid var(--student-border, #b9daf2);
  border-radius: 0.65rem;
  border-left: 3px solid var(--student-primary, #1665A0);
  background: linear-gradient(105deg, var(--student-primary-soft, rgba(22, 101, 160, 0.09)) 0%, var(--student-glass, #ffffff) 42%, var(--student-surface-2, #f8fbff) 100%);
  box-shadow: var(--student-shadow-sm, 0 2px 12px -7px rgba(20, 61, 89, 0.2)), inset 0 1px 0 rgba(255, 255, 255, 0.08);
  color: var(--student-text, #0a2540);
  font-size: 1.02rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: 1.25;
  scroll-margin-top: 5.5rem;
}
.student-dashboard-page .section-title.dash-section-title--insights {
  border-left-color: #14b8a6;
  background: linear-gradient(105deg, rgba(20, 184, 166, 0.14) 0%, var(--student-glass, #ffffff) 42%, var(--student-surface-2, #f8fbff) 100%);
}
.student-dashboard-page .dash-section-title__icon {
  flex-shrink: 0;
  width: 2.05rem;
  height: 2.05rem;
  border-radius: 0.5rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 0.95rem;
  color: #fff;
  background: linear-gradient(145deg, #1665A0 0%, #1d84d4 100%);
  box-shadow: 0 4px 12px -6px rgba(22, 101, 160, 0.5);
}
.student-dashboard-page .dash-section-title--insights .dash-section-title__icon {
  background: linear-gradient(145deg, #0f766e 0%, #14b8a6 100%);
  box-shadow: 0 4px 12px -6px rgba(15, 118, 110, 0.45);
}
.student-dashboard-page .dash-section-title__text {
  flex: 1;
  min-width: 0;
}
@media (min-width: 640px) {
  .student-dashboard-page .section-title.dash-section-title {
    font-size: 1.0625rem;
    padding: 0.55rem 0.95rem 0.55rem 0.85rem;
  }
  .student-dashboard-page .dash-section-title__icon {
    width: 2.2rem;
    height: 2.2rem;
    font-size: 1rem;
  }
}
.dash-card {
  border-radius: .75rem;
  border: 1px solid var(--student-border, rgba(22,101,160,.18));
  background: var(--student-glass, linear-gradient(180deg, #f8fbff 0%, #ffffff 60%));
  box-shadow: var(--student-shadow, 0 10px 28px -22px rgba(20,61,89,.55));
  transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease, background-color .22s ease;
}
.dash-card:hover {
  transform: translateY(-2px);
  border-color: var(--student-border-strong, rgba(22,101,160,.32));
  box-shadow: var(--student-shadow-lg, 0 20px 34px -24px rgba(20,61,89,.35));
}
/* Learning Overview - modern clickable KPI tiles */
.dash-overview__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  justify-content: space-between;
  gap: 0.65rem 1.25rem;
  margin-bottom: 1.15rem;
}
.dash-overview__lede {
  margin: 0;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--student-text-secondary, #64748b);
}
.dash-kpi-grid.dash-kpi-strip {
  display: grid;
  grid-template-columns: 1fr;
  gap: 0.85rem;
}
@media (min-width: 640px) {
  .dash-kpi-grid.dash-kpi-strip {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1rem;
  }
}
@media (min-width: 1100px) {
  .dash-kpi-grid.dash-kpi-strip {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 1.1rem;
  }
}
.dash-kpi-card {
  --kpi-accent: #1665A0;
  --kpi-accent-soft: rgba(22, 101, 160, 0.12);
  --kpi-accent-glow: rgba(22, 101, 160, 0.28);
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 0.9rem;
  min-height: 7.25rem;
  padding: 1.15rem 1.2rem 1.05rem;
  border-radius: 1rem;
  border: 1px solid rgba(22, 101, 160, 0.14);
  background:
    radial-gradient(ellipse 90% 80% at 100% 0%, var(--kpi-accent-soft), transparent 55%),
    linear-gradient(165deg, #ffffff 0%, #f7fbff 55%, #f2f8fd 100%);
  box-shadow:
    0 10px 28px -22px rgba(20, 61, 89, 0.45),
    inset 0 1px 0 rgba(255, 255, 255, 0.9);
  text-decoration: none;
  color: inherit;
  overflow: hidden;
  isolation: isolate;
  transition:
    transform 0.22s cubic-bezier(0.22, 1, 0.36, 1),
    border-color 0.2s ease,
    box-shadow 0.22s ease,
    background 0.22s ease;
}
.dash-kpi-card::after {
  content: '';
  position: absolute;
  inset: auto -20% -40% auto;
  width: 7rem;
  height: 7rem;
  border-radius: 9999px;
  background: radial-gradient(circle, var(--kpi-accent-soft), transparent 68%);
  pointer-events: none;
  z-index: 0;
}
.dash-kpi-card--subjects { --kpi-accent: #1665A0; --kpi-accent-soft: rgba(22, 101, 160, 0.14); --kpi-accent-glow: rgba(22, 101, 160, 0.3); }
.dash-kpi-card--lessons { --kpi-accent: #0e7490; --kpi-accent-soft: rgba(14, 116, 144, 0.14); --kpi-accent-glow: rgba(14, 116, 144, 0.28); }
.dash-kpi-card--quizzes { --kpi-accent: #047857; --kpi-accent-soft: rgba(4, 120, 87, 0.12); --kpi-accent-glow: rgba(4, 120, 87, 0.26); }
.dash-kpi-card--preboards { --kpi-accent: #b45309; --kpi-accent-soft: rgba(242, 176, 30, 0.18); --kpi-accent-glow: rgba(180, 83, 9, 0.22); }
.dash-kpi-card__icon {
  position: relative;
  z-index: 1;
  flex-shrink: 0;
  width: 2.85rem;
  height: 2.85rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 0.85rem;
  background: linear-gradient(145deg, var(--kpi-accent) 0%, color-mix(in srgb, var(--kpi-accent) 70%, #0f2740) 100%);
  color: #fff;
  font-size: 1.2rem;
  border: 1px solid rgba(255, 255, 255, 0.22);
  box-shadow:
    0 12px 22px -12px var(--kpi-accent-glow),
    inset 0 1px 0 rgba(255, 255, 255, 0.28);
  transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
}
.dash-kpi-card__body {
  position: relative;
  z-index: 1;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
  min-width: 0;
  flex: 1;
}
.dash-kpi-card__label {
  font-size: 0.72rem;
  font-weight: 750;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--student-text-muted, #64748b);
}
.dash-kpi-card__value {
  font-size: clamp(1.85rem, 2.4vw, 2.2rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  line-height: 1.05;
  color: var(--student-text, #143D59);
  font-variant-numeric: tabular-nums;
  transition: color 0.2s ease, transform 0.22s ease;
}
.dash-kpi-card__cta {
  margin-top: 0.45rem;
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--kpi-accent);
}
.dash-kpi-card__cta i {
  font-size: 0.85rem;
  transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}
.dash-kpi-card:hover {
  transform: translateY(-4px);
  border-color: color-mix(in srgb, var(--kpi-accent) 45%, transparent);
  box-shadow:
    0 20px 40px -24px var(--kpi-accent-glow),
    0 10px 24px -20px rgba(20, 61, 89, 0.35),
    inset 0 1px 0 rgba(255, 255, 255, 0.95);
}
.dash-kpi-card:hover .dash-kpi-card__icon {
  transform: scale(1.06) rotate(-3deg);
}
.dash-kpi-card:hover .dash-kpi-card__value {
  color: var(--kpi-accent);
  transform: translateY(-1px);
}
.dash-kpi-card:hover .dash-kpi-card__cta i {
  transform: translateX(4px);
}
.dash-kpi-card:focus-visible {
  outline: 2px solid color-mix(in srgb, var(--kpi-accent) 65%, #7dd3fc);
  outline-offset: 3px;
}
.metric-box {
  padding: .5rem .65rem;
  border-radius: .55rem;
  border: 1px solid #d6e8f7;
  background: #f8fbff;
}
.metric-label { margin: 0; font-size: .66rem; color: #64748b; text-transform: uppercase; font-weight: 700; }
.metric-value { margin: .15rem 0 0; font-size: .95rem; color: #1665A0; font-weight: 800; }
.progress-track {
  height: .65rem; border-radius: 9999px; background: #e8f2fa; overflow: hidden; border: 1px solid #d4e6f6;
}
.progress-fill {
  height: 100%;
  border-radius: 9999px;
  background: linear-gradient(90deg, #1665A0 0%, #38bdf8 55%, #3b82c4 100%);
  background-size: 200% 100%;
  width: 0;
  box-shadow: inset 0 1px 0 rgba(255,255,255,0.25);
  transition: width 1.05s cubic-bezier(0.22, 1, 0.34, 1);
  animation: progressFillShimmer 2.2s ease-in-out infinite;
}
@keyframes progressFillShimmer {
  0%, 100% { background-position: 0% 50%; }
  50% { background-position: 100% 50%; }
}
.progress-fill--cyan {
  background: linear-gradient(90deg, #0e7490 0%, #22d3ee 50%, #06b6d4 100%);
  background-size: 200% 100%;
}
.progress-fill--amber {
  background: linear-gradient(90deg, #b45309 0%, #fbbf24 50%, #f59e0b 100%);
  background-size: 200% 100%;
}
.progress-track--lg { height: .78rem; }
.progress-detail-summary:hover {
  background: rgba(248, 251, 255, 0.85);
}
.progress-indicators-card .progress-detail {
  border: 1px solid #d6e8f7;
  border-radius: .62rem;
  background: #fbfdff;
  padding: 0;
  overflow: hidden;
}
.progress-detail-summary {
  list-style: none;
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(4.5rem, 5.75rem) 1.5rem;
  align-items: center;
  column-gap: 0.5rem;
  padding: .65rem .85rem;
  cursor: pointer;
  font-weight: 700;
  color: #143D59;
  user-select: none;
}
.progress-detail-summary::-webkit-details-marker { display: none; }
.progress-detail-label {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  font-size: .82rem;
  min-width: 0;
  text-align: left;
}
.progress-detail-label i { color: #1665A0; flex-shrink: 0; }
.progress-detail-pct {
  font-size: 1.05rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  text-align: center;
  justify-self: stretch;
  letter-spacing: -0.02em;
  transition: transform 0.35s cubic-bezier(0.22, 1, 0.36, 1), color 0.2s ease;
}
.progress-detail[open] .progress-detail-pct {
  color: #0f4f7f;
  transform: scale(1.04);
}
.progress-detail-chevron {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  color: #64748b;
}
.progress-detail-chevron i {
  font-size: 1rem;
  transition: transform 0.25s ease;
}
.progress-detail[open] .progress-detail-chevron i { transform: rotate(90deg); }
.progress-detail-hint {
  margin: 0;
  padding: 0 .85rem .65rem;
  font-size: .72rem;
  line-height: 1.45;
  color: #64748b;
}
.progress-detail-actions {
  padding: 0 .85rem .65rem;
  display: flex;
  flex-wrap: wrap;
  gap: .5rem .75rem;
}
.progress-inline-link {
  font-size: .72rem;
  font-weight: 700;
  color: #1665A0;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: .3rem;
}
.progress-inline-link:hover { text-decoration: underline; }
.focus-card {
  border: 1px solid #d6e8f7;
  border-radius: .62rem;
  background: #f8fbff;
  padding: .75rem .8rem;
}
.focus-card--soft { background: linear-gradient(180deg, #ffffff 0%, #f4f9fe 100%); }
.focus-card.is-primary {
  border-color: #9ec8e9;
  background: linear-gradient(145deg, #1665A0 0%, #145a8f 85%);
}
.focus-title { margin: 0 0 .2rem; font-size: .75rem; font-weight: 800; color: #143D59; text-transform: uppercase; letter-spacing: .02em; }
.focus-copy { margin: 0; font-size: .77rem; color: #475569; line-height: 1.45; }
.focus-card.is-primary .focus-title, .focus-card.is-primary .focus-copy { color: #fff; }
.focus-badge {
  flex-shrink: 0;
  min-width: 1.5rem;
  height: 1.5rem;
  padding: 0 .4rem;
  border-radius: 9999px;
  background: rgba(255,255,255,.22);
  border: 1px solid rgba(255,255,255,.35);
  font-size: .72rem;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: #fff;
}
.focus-subheading {
  font-size: .66rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: .04em;
  color: #64748b;
  margin-top: .65rem !important;
}
.focus-card--soft .focus-title { color: #143D59; }
.focus-card--soft .focus-copy { color: #475569; }
.focus-action-list {
  list-style: none;
  margin: .5rem 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: .45rem;
}
.focus-action-list--compact { gap: .35rem; }
.focus-action-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: .5rem;
  padding: .45rem .5rem;
  border-radius: .45rem;
  background: rgba(255,255,255,.12);
  border: 1px solid rgba(255,255,255,.2);
}
.focus-card--soft .focus-action-item {
  background: #f8fbff;
  border-color: #d6e8f7;
}
.focus-action-meta { min-width: 0; }
.focus-action-title {
  display: block;
  font-size: .78rem;
  font-weight: 700;
  color: #fff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.focus-card--soft .focus-action-title { color: #143D59; }
.focus-action-sub {
  display: block;
  font-size: .68rem;
  color: rgba(255,255,255,.85);
  margin-top: .1rem;
}
.focus-card--soft .focus-action-sub { color: #64748b; }
.focus-resume-btn {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  gap: .25rem;
  padding: .35rem .55rem;
  border-radius: .45rem;
  font-size: .68rem;
  font-weight: 800;
  text-decoration: none;
  background: #fff;
  color: #145a8f;
  border: 1px solid rgba(255,255,255,.65);
  transition: transform .15s ease, box-shadow .15s ease;
}
.focus-resume-btn:hover { transform: translateY(-1px); box-shadow: 0 4px 12px -6px rgba(0,0,0,.35); }
.focus-resume-btn--amber {
  background: linear-gradient(180deg, #fff7ed 0%, #ffedd5 100%);
  color: #9a3412;
  border-color: #fdba74;
}
.focus-empty { padding: .25rem 0 0; }
.focus-empty-copy { font-size: .75rem; color: rgba(255,255,255,.88) !important; }
.focus-empty-link {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  margin-top: .45rem;
  font-size: .72rem;
  font-weight: 800;
  color: #fff !important;
  text-decoration: underline;
  text-underline-offset: 2px;
}
.focus-library-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .4rem;
  margin-top: .55rem;
  padding: .45rem .6rem;
  border-radius: .5rem;
  border: 1px solid #cde2f4;
  background: #fff;
  font-size: .75rem;
  font-weight: 800;
  color: #1665A0;
  text-decoration: none;
  transition: background .15s ease, border-color .15s ease;
}
.focus-library-btn:hover { background: #f0f7fc; border-color: #9ec8e9; }
.focus-stat-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: .5rem;
  margin-top: .55rem;
}
.focus-stat-pill {
  border-radius: .5rem;
  border: 1px solid #d6e8f7;
  background: #f8fbff;
  padding: .45rem .5rem;
  text-align: center;
}
.focus-stat-num { display: block; font-size: 1.15rem; font-weight: 800; color: #1665A0; line-height: 1.1; }
.focus-stat-lbl { font-size: .62rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
.focus-detail-actions {
  display: flex;
  flex-wrap: wrap;
  gap: .5rem .65rem;
  margin-top: .55rem;
}
.focus-inline-link {
  font-size: .72rem;
  font-weight: 700;
  color: #1665A0;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: .3rem;
}
.focus-inline-link:hover { text-decoration: underline; }
.focus-deadline-banner {
  border-radius: .62rem;
  border: 1px solid rgba(251, 191, 36, 0.55);
  background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
  padding: .65rem .75rem;
  margin-bottom: .5rem;
}
.focus-deadline-label { font-size: .62rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #92400e; }
.focus-deadline-title { font-size: .85rem; font-weight: 800; color: #78350f; }
.focus-deadline-sub { font-size: .72rem; color: #a16207; }
.focus-deadline-btn {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  margin-top: .45rem;
  padding: .35rem .65rem;
  border-radius: .45rem;
  font-size: .72rem;
  font-weight: 800;
  text-decoration: none;
  background: #1665A0;
  color: #fff;
}
.focus-access-inline {
  border-radius: .62rem;
  border: 1px solid #d6e8f7;
  background: #f8fbff;
  padding: .65rem .75rem;
  margin-bottom: .5rem;
}
.focus-access-inline-label { font-size: .62rem; font-weight: 800; text-transform: uppercase; letter-spacing: .05em; color: #64748b; }
.focus-access-inline-copy { font-size: .78rem; color: #334155; }
.focus-access-inline-pct { font-size: .85rem; font-weight: 800; color: #1665A0; }
.focus-access-inline-track { height: .45rem; border-radius: 9999px; background: #e8f2fa; border: 1px solid #cde2f4; overflow: hidden; }
.focus-access-inline-fill { height: 100%; border-radius: 9999px; background: linear-gradient(90deg, #1665A0, #3b82c4); }
.focus-access-inline-ics {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  margin-top: .45rem;
  font-size: .7rem;
  font-weight: 700;
  color: #1665A0;
}
.dash-insights-section { margin-bottom: 1.5rem; }
.dash-insights-grid {
  display: grid;
  gap: 1.5rem;
  grid-template-columns: 1fr;
  grid-template-areas:
    "primary"
    "secondary"
    "focus";
}
@media (min-width: 1280px) {
  .dash-insights-grid {
    grid-template-columns: minmax(0, 1fr) 300px;
    grid-template-areas:
      "primary focus"
      "secondary focus";
    align-items: start;
  }
}
.dash-insights-primary { grid-area: primary; }
.dash-insights-secondary { grid-area: secondary; }
.dash-insights-focus { grid-area: focus; }
.dash-focus-head {
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  background: linear-gradient(120deg, #f0f7fc 0%, #ffffff 72%);
}
.dash-focus-head__icon {
  flex-shrink: 0;
  width: 2.5rem;
  height: 2.5rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 0.6rem;
  background: linear-gradient(145deg, #eef2ff 0%, #e0e7ff 100%);
  color: #4338ca;
  font-size: 1.1rem;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.85), 0 2px 10px -5px rgba(67, 56, 202, 0.28);
}
.dash-focus-head__icon--sm {
  width: 2.1rem;
  height: 2.1rem;
  font-size: 0.95rem;
}
.dash-focus-head__text {
  min-width: 0;
  flex: 1;
}
.dash-focus-head__title {
  font-size: 1rem;
  font-weight: 800;
  color: #143D59;
  letter-spacing: -0.02em;
  line-height: 1.25;
}
.dash-focus-head__title--mobile {
  font-size: 0.9rem;
}
.dash-focus-head__sub {
  font-size: 0.8125rem;
  color: #64748b;
  font-weight: 600;
  line-height: 1.4;
}
.dash-focus-head__sub--mobile {
  font-size: 0.68rem;
  font-weight: 700;
}
.dash-focus-mobile-summary {
  list-style: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: .75rem;
  padding: .85rem 1rem;
  background: linear-gradient(180deg, #f4f9fe 0%, #fff 100%);
}
.dash-focus-mobile-summary::-webkit-details-marker { display: none; }
.dash-focus-mobile-summary-main { display: flex; align-items: center; gap: .65rem; min-width: 0; }
.dash-focus-mobile-chev { transition: transform .2s ease; }
.dash-focus-mobile[open] .dash-focus-mobile-chev { transform: rotate(180deg); }
.dash-focus-mobile-summary:focus-visible {
  outline: 2px solid #1665A0;
  outline-offset: -2px;
  border-radius: 0.35rem;
}
.hero-chip {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  padding: .4rem .7rem;
  border-radius: 9999px;
  font-size: .75rem;
  font-weight: 700;
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.16);
  color: rgba(244, 247, 251, 0.95);
  backdrop-filter: blur(6px);
}
.hero-chip i { opacity: 0.9; color: #7dd3fc; }
.hero-chip--streak {
  font-weight: 800;
  color: #fef08a;
  background: linear-gradient(135deg, rgba(245, 158, 11, 0.34) 0%, rgba(217, 119, 6, 0.36) 100%);
  border: 1px solid rgba(251, 191, 36, 0.78);
  box-shadow: 0 0 14px rgba(245, 158, 11, 0.48), inset 0 1px 0 rgba(255, 255, 255, 0.28);
  text-shadow: 0 0 10px rgba(245, 158, 11, 0.55);
}
.hero-chip--streak .hero-chip__flame {
  display: inline-block;
  color: #fde047;
  font-size: 0.95rem;
  transform-origin: center bottom;
  filter: drop-shadow(0 0 6px rgba(251, 191, 36, 0.95));
  animation: heroFlamePulse 1.35s ease-in-out infinite;
}
@keyframes heroFlamePulse {
  0%, 100% {
    transform: scale(1) rotate(-4deg) translateY(0);
    color: #fde047;
    filter: drop-shadow(0 0 6px rgba(251, 191, 36, 0.9));
  }
  35% {
    transform: scale(1.22) rotate(5deg) translateY(-1.5px);
    color: #fef9c3;
    filter: drop-shadow(0 0 11px rgba(253, 224, 71, 1));
  }
  65% {
    transform: scale(1.1) rotate(-3deg) translateY(-0.5px);
    color: #fbbf24;
    filter: drop-shadow(0 0 8px rgba(245, 158, 11, 0.95));
  }
}
@media (prefers-reduced-motion: reduce) {
  .hero-chip--streak .hero-chip__flame { animation: none; }
}
.hero-chip--goal {
  background: rgba(242, 176, 30, 0.16);
  color: #fde68a;
  border-color: rgba(242, 176, 30, 0.32);
}
.hero-chip--goal i { color: #fbbf24; }
.hero-chip--score {
  background: rgba(59, 159, 217, 0.16);
  border-color: rgba(59, 159, 217, 0.3);
}
.hero-chip--score i { color: #93c5fd; }
.insight-snapshot__heading {
  font-size: 1.02rem;
  font-weight: 800;
  color: #143D59;
  letter-spacing: -0.02em;
}
.insight-snapshot-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(5.85rem, 1fr));
  gap: 0.85rem;
}
.insight-snap-tile {
  border-radius: 0.65rem;
  border: 1px solid #d6e8f7;
  background: linear-gradient(180deg, #ffffff 0%, #f4f9fe 100%);
  padding: 0.55rem 0.6rem 0.5rem;
  text-align: center;
  min-width: 0;
}
.insight-snap-tile__val {
  display: block;
  font-size: 1.45rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  line-height: 1.1;
  color: #143D59;
  letter-spacing: -0.03em;
}
.insight-snap-tile__val--sm { font-size: 1.12rem; }
.insight-snap-tile__lbl {
  display: block;
  margin-top: 0.2rem;
  font-size: 0.58rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #64748b;
  line-height: 1.25;
}
.insight-snap-tile__hint {
  font-weight: 600;
  text-transform: none;
  letter-spacing: 0;
  opacity: 0.88;
}
.insight-snap-tile--accent {
  border-color: #9ec8e9;
  background: linear-gradient(180deg, #f0f7fc 0%, #e8f2fa 100%);
}
.insight-snap-tile--accent .insight-snap-tile__val { color: #1665A0; }
.insight-snap-tile--goal {
  border-color: #fde68a;
  background: linear-gradient(180deg, #fffbeb 0%, #fef3c7 100%);
}
.insight-snap-tile--goal .insight-snap-tile__val { color: #92400e; }
.insight-snap-tile--goal .insight-snap-tile__lbl { color: #a16207; }
.insight-recents {
  border: 1px solid #e2eef9;
  border-radius: 0.65rem;
  background: #fbfdff;
  padding: 0.55rem 0.65rem 0.45rem;
}
.insight-recents__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-bottom: 0.35rem;
}
.insight-recents__title {
  font-size: 0.62rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: #64748b;
}
.insight-recents__trend {
  font-size: 0.68rem;
  font-weight: 800;
  padding: 0.12rem 0.45rem;
  border-radius: 9999px;
  border: 1px solid #e2e8f0;
  background: #fff;
  color: #475569;
}
.insight-recents__trend--up { color: #047857; border-color: #a7f3d0; background: #ecfdf5; }
.insight-recents__trend--down { color: #b45309; border-color: #fde68a; background: #fffbeb; }
.insight-recents__trend--flat { color: #475569; }
.insight-recents__spark {
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 5px;
  min-height: 48px;
  padding: 0.15rem 0 0.1rem;
}
.insight-recents__single { padding-top: 0.15rem; }
.insight-recents__single-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.75rem;
  margin-bottom: 0.45rem;
}
.insight-recents__single-label {
  font-size: 0.78rem;
  font-weight: 700;
  color: #475569;
}
.insight-recents__single-pct {
  font-size: 1.35rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  color: #1665A0;
  letter-spacing: -0.03em;
}
.insight-recents__meter {
  height: 0.65rem;
  border-radius: 9999px;
  background: #e8f2fa;
  border: 1px solid #cde2f4;
  overflow: hidden;
}
.insight-recents__meter-fill {
  display: block;
  height: 100%;
  border-radius: 9999px;
  background: linear-gradient(90deg, #1665A0 0%, #38bdf8 100%);
  min-width: 0;
  transition: width 0.5s cubic-bezier(0.22, 1, 0.36, 1);
}
.insight-spark__bar {
  width: 8px;
  border-radius: 4px 4px 2px 2px;
  background: linear-gradient(180deg, #1665A0, #38bdf8);
  min-height: 12px;
}
.insight-wowline {
  display: flex;
  align-items: center;
  gap: 0.35rem;
  font-weight: 600;
}
.insight-wowline i { font-size: 1rem; opacity: 0.9; }
.insight-wowline--up { color: #047857; }
.insight-wowline--down { color: #b45309; }
.insight-wowline--flat { color: #64748b; }
.insight-goal-select { min-width: 8rem; }
.insight-goal-btn { cursor: pointer; }
.insight-subject-name { text-decoration: none; }
.insight-subject-go { text-decoration: none; }
.chart-empty-icon { font-size: 2rem; color: #1665A0; opacity: .35; margin-bottom: .25rem; }
.chart-empty-cta { text-decoration: none; }
.dash-week-modal {
  position: fixed;
  inset: 0;
  z-index: 100050;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}
.dash-week-modal[hidden] { display: none !important; }
.dash-week-modal__backdrop {
  position: absolute;
  inset: 0;
  background: rgba(15, 23, 42, 0.45);
  backdrop-filter: blur(4px);
}
.dash-week-modal__dialog {
  position: relative;
  width: min(100%, 480px);
  max-height: min(80vh, 520px);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  border-radius: 16px;
  border: 1px solid #e2e8f0;
  background: #ffffff;
  box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2);
  padding: 1.15rem 1.25rem;
}
.dash-week-modal__head { display: flex; align-items: flex-start; justify-content: space-between; gap: .75rem; }
.dash-week-modal__title { font-size: 1.05rem; font-weight: 800; color: #143D59; }
.dash-week-modal__x {
  border: 0;
  background: #f1f5f9;
  border-radius: .45rem;
  width: 2rem;
  height: 2rem;
  cursor: pointer;
  color: #475569;
}
.dash-week-modal__body { overflow-y: auto; flex: 1; min-height: 0; }
.dash-week-modal__row {
  display: flex;
  flex-direction: column;
  gap: .15rem;
  padding: .55rem .65rem;
  border-radius: .5rem;
  border: 1px solid #e8f2fa;
  background: #fff;
  margin-bottom: .45rem;
}
.dash-week-modal__row a { font-weight: 800; color: #1665A0; text-decoration: none; font-size: .85rem; }
.dash-week-modal__row a:hover { text-decoration: underline; }
.dash-week-modal__meta { font-size: .72rem; color: #64748b; font-weight: 600; }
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
.progress-metrics-help-btn {
  border: 0;
  background: none;
  padding: 0;
  font-size: .72rem;
  font-weight: 800;
  color: #1665A0;
  text-decoration: underline;
  text-underline-offset: 2px;
  cursor: pointer;
}
.progress-metrics-help-btn:hover { color: #0f4f7f; }
.student-dashboard-page .dash-progress-landmark .section-title.dash-section-title {
  margin-bottom: 0.4rem;
}
.student-dashboard-page .dash-progress-intro {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem 0.85rem;
  margin: 0 0 0.65rem;
}
.student-dashboard-page .dash-progress-intro__sub {
  flex: 1 1 12rem;
  min-width: 0;
  font-size: 0.72rem;
  color: #64748b;
  font-weight: 600;
  line-height: 1.45;
  max-width: 28rem;
}
.student-dashboard-page .dash-progress-intro .dash-progress-intro__help {
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.35rem 0.6rem;
  border-radius: 0.45rem;
  background: #fff;
  border: 1px solid #cfe8f8;
  text-decoration: none;
  font-size: 0.72rem;
  font-weight: 800;
  color: #1665A0;
  line-height: 1.2;
}
.student-dashboard-page .progress-indicators-card .dash-progress-intro {
  margin-bottom: 0.8rem;
}
.student-dashboard-page .dash-progress-intro .dash-progress-intro__help:hover {
  background: #f0f7fc;
  color: #0f4f7f;
  border-color: #8fc0e8;
}
.student-dashboard-page .dash-progress-intro .dash-progress-intro__help:focus-visible {
  outline: 2px solid #1665A0;
  outline-offset: 2px;
}
@media (max-width: 480px) {
  .student-dashboard-page .dash-progress-intro {
    flex-direction: column;
    align-items: stretch;
  }
  .student-dashboard-page .dash-progress-intro .dash-progress-intro__help {
    align-self: flex-end;
  }
}
@keyframes dashShimmer {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}
.dash-page--loading .dash-kpi-grid .dash-kpi-card {
  position: relative;
  pointer-events: none;
}
.dash-page--loading .dash-kpi-grid .dash-kpi-card > * {
  visibility: hidden;
}
.dash-page--loading .dash-kpi-grid .dash-kpi-card::before {
  content: '';
  position: absolute;
  inset: 0.65rem;
  border-radius: .7rem;
  background: linear-gradient(90deg, #e8f2fa 0%, #f4f9fe 45%, #e8f2fa 90%);
  background-size: 200% 100%;
  animation: dashShimmer 1.15s ease-in-out infinite;
  pointer-events: none;
  z-index: 2;
}
.dash-page--loading .study-activity-card--has-chart .chart-shell {
  position: relative;
}
.dash-page--loading .study-activity-card--has-chart .chart-shell::after {
  content: '';
  position: absolute;
  inset: 0.5rem;
  border-radius: .65rem;
  background: linear-gradient(90deg, #e8f2fa 0%, #f8fbff 50%, #e8f2fa 100%);
  background-size: 200% 100%;
  animation: dashShimmer 1.15s ease-in-out infinite;
  pointer-events: none;
  z-index: 1;
}
.dash-page--loading .study-activity-card--has-chart .chart-shell .p-2 {
  opacity: 0.35;
}
.dash-anim { opacity: 0; transform: translateY(10px); animation: dashFadeUp .55s ease-out forwards; }
.delay-1 { animation-delay: .05s; } .delay-2 { animation-delay: .12s; } .delay-3 { animation-delay: .18s; } .delay-4 { animation-delay: .24s; } .delay-5 { animation-delay: .3s; }
@keyframes dashFadeUp { to { opacity: 1; transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) {
  .dash-anim { opacity: 1; transform: none; animation: none; }
  .dash-card, .dash-kpi-card, .hero-btn { transition: none !important; }
  .dash-page--loading .dash-kpi-grid .dash-kpi-card::before,
  .dash-page--loading .study-activity-card--has-chart .chart-shell::after { animation: none; background-position: 0 0; }
  .dash-kpi-card:hover { transform: none; }
  .dash-kpi-card:hover .dash-kpi-card__icon,
  .dash-kpi-card:hover .dash-kpi-card__value,
  .dash-kpi-card:hover .dash-kpi-card__cta i { transform: none; }
  .progress-fill { animation: none !important; transition-duration: 0.01ms !important; }
  .progress-detail-pct { transition: none !important; }
  .progress-detail[open] .progress-detail-pct { transform: none; }
}
html[data-student-theme="dark"] .dash-focus-head,
html[data-student-theme="dark"] .dash-week-modal__dialog {
  background: #121a2a !important;
  border-color: rgba(148, 183, 255, 0.18) !important;
  color: #f1f5fb !important;
}
html[data-student-theme="dark"] .dash-focus-head__title,
html[data-student-theme="dark"] .focus-card--soft .focus-action-title {
  color: #f1f5fb !important;
}
html[data-student-theme="dark"] .student-dashboard-page a.bg-white {
  background: #182236 !important;
  color: #f1f5fb !important;
  border-color: rgba(148, 183, 255, 0.18) !important;
}
html[data-student-theme="dark"] .student-dashboard-page .insight-snapshot__heading,
html[data-student-theme="dark"] .student-dashboard-page .my-progress-row__name {
  color: #f1f5fb !important;
}
html[data-student-theme="dark"] .student-dashboard-page .my-progress-row {
  background: #182236 !important;
  background-image: none !important;
  border-color: rgba(148, 183, 255, 0.18) !important;
  color: #f1f5fb !important;
}
html[data-student-theme="dark"] .student-dashboard-page .my-progress-row__pct,
html[data-student-theme="dark"] .student-dashboard-page .my-progress-row__chev,
html[data-student-theme="dark"] .student-dashboard-page .dash-progress-intro__sub {
  color: #93a4be !important;
}
html[data-student-theme="dark"] .student-dashboard-page .my-progress-row__track {
  background: rgba(255, 255, 255, 0.08) !important;
}
html[data-student-theme="dark"] .focus-flat-list,
html[data-student-theme="dark"] .focus-flat-section {
  background: #121a2a !important;
  color: #f1f5fb !important;
  border-color: rgba(148, 183, 255, 0.16) !important;
}
html[data-student-theme="dark"] .focus-flat-item-title {
  color: #f1f5fb !important;
}
html[data-student-theme="dark"] .focus-flat-kicker,
html[data-student-theme="dark"] .focus-flat-item-sub,
html[data-student-theme="dark"] .focus-flat-empty {
  color: #93a4be !important;
}
html[data-student-theme="dark"] .focus-flat-row-link:hover .focus-flat-item-title {
  color: #93c5fd !important;
}
</style>
<?php if ($chartJsUseLocal): ?>
<script src="<?php echo h($dashBase . '/' . $chartJsLocalWeb); ?>?v=<?php echo (int)@filemtime($chartJsLocal); ?>"></script>
<?php else: ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="<?php echo h($chartJsSriCdn); ?>" crossorigin="anonymous"></script>
<?php endif; ?>
<script>
(function() {
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function wireRecentQuizMeter() {
    var fill = document.querySelector('.insight-recents__meter-fill[data-recent-quiz-width]');
    if (!fill) return;
    var target = Math.max(0, Math.min(100, parseInt(fill.getAttribute('data-recent-quiz-width') || '0', 10) || 0));
    if (reduceMotion) {
      fill.style.width = target + '%';
      return;
    }
    fill.style.width = '0%';
    requestAnimationFrame(function() {
      requestAnimationFrame(function() {
        fill.style.width = target + '%';
      });
    });
  }

  function wireProgressDetails() {
    var root = document.querySelector('[data-progress-observe]');
    if (!root) return;

    function parsePct(el) {
      if (!el) return 0;
      var d = el.getAttribute('data-progress-pct');
      if (d !== null && d !== '') return Math.max(0, Math.min(100, parseInt(d, 10) || 0));
      return 0;
    }

    function setPctLabel(el, n) {
      if (!el) return;
      el.textContent = Math.round(n) + '%';
    }

    function resetFill(detail) {
      var fill = detail.querySelector('.progress-fill');
      if (!fill) return;
      fill.style.transition = 'none';
      fill.style.width = '0%';
    }

    function playFill(detail) {
      var fill = detail.querySelector('.progress-fill');
      if (!fill) return;
      var w = fill.getAttribute('data-progress-width');
      var pct = Math.max(0, Math.min(100, parseInt(w, 10) || 0));
      fill.style.transition = 'none';
      fill.style.width = '0%';
      void fill.offsetWidth;
      fill.style.removeProperty('transition');
      requestAnimationFrame(function() {
        fill.style.width = pct + '%';
      });
    }

    function playNumber(pctEl, target) {
      if (!pctEl) return;
      if (reduceMotion) {
        setPctLabel(pctEl, target);
        return;
      }
      var start = performance.now();
      var dur = 520;
      setPctLabel(pctEl, 0);
      function frame(now) {
        var t = Math.min(1, (now - start) / dur);
        var eased = 1 - Math.pow(1 - t, 3);
        setPctLabel(pctEl, target * eased);
        if (t < 1) requestAnimationFrame(frame);
      }
      requestAnimationFrame(frame);
    }

    root.querySelectorAll('.progress-detail').forEach(function(detail) {
      var pctEl = detail.querySelector('.progress-detail-pct');
      var targetPct = parsePct(pctEl);
      if (!detail.open) resetFill(detail);
      detail.addEventListener('toggle', function() {
        if (!detail.open) {
          resetFill(detail);
          setPctLabel(pctEl, targetPct);
          return;
        }
        playNumber(pctEl, targetPct);
        playFill(detail);
      });
    });
  }
  wireProgressDetails();
  wireRecentQuizMeter();

  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, function (ch) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
    });
  }

  var weekDrill = <?php echo json_encode($weekDrillForJs, JSON_UNESCAPED_UNICODE); ?>;
  var modal = document.getElementById('dashWeekModal');
  if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);
  var modalSub = document.getElementById('dashWeekModalSub');
  var modalBody = document.getElementById('dashWeekModalBody');
  function closeWeekModal() {
    if (modal) modal.hidden = true;
  }
  function openWeekModal(idx) {
    if (!modal || !modalSub || !modalBody || !weekDrill || !weekDrill[idx]) return;
    var w = weekDrill[idx];
    modal.hidden = false;
    document.getElementById('dashWeekModalTitle').textContent = w.label || 'Week';
    var items = w.items || [];
    var total = items.length;
    modalSub.textContent = total ? (total + ' submission' + (total === 1 ? '' : 's') + ' this week.') : 'No submissions this week.';
    if (!total) {
      modalBody.innerHTML = '<p class="text-sm text-slate-600 m-0">Try a quiz or preboard set - activity will show here.</p>';
      return;
    }
    modalBody.innerHTML = items.map(function(it) {
      var kind = it.kind === 'preboard' ? 'Preboard' : 'Quiz';
      var sc = it.score != null ? ' · Score ' + Math.round(Number(it.score)) + '%' : '';
      var at = it.at ? new Date(it.at.replace(' ', 'T')).toLocaleString() : '';
      var href = String(it.href || '#');
      return '<div class="dash-week-modal__row">' +
        '<span class="dash-week-modal__meta">' + esc(kind + sc + (at ? ' · ' + at : '')) + '</span>' +
        '<a href="' + href + '">' + esc(it.title) + '</a>' +
        '<span class="dash-week-modal__meta">' + esc(it.sub) + '</span></div>';
    }).join('');
  }
  if (modal) {
    modal.querySelectorAll('[data-dash-week-close]').forEach(function(el) {
      el.addEventListener('click', closeWeekModal);
    });
  }

  function clearDashPageLoading() {
    if (document.body) document.body.classList.remove('dash-page--loading');
  }
  setTimeout(clearDashPageLoading, 12000);

  var metricsModal = document.getElementById('dashMetricsExplainModal');
  if (metricsModal && metricsModal.parentNode !== document.body) document.body.appendChild(metricsModal);
  var metricsOpenBtn = document.querySelector('[data-dash-metrics-open]');
  function closeMetricsModal() {
    if (!metricsModal) return;
    metricsModal.hidden = true;
    if (metricsOpenBtn) metricsOpenBtn.setAttribute('aria-expanded', 'false');
  }
  function openMetricsModal() {
    if (!metricsModal) return;
    metricsModal.hidden = false;
    if (metricsOpenBtn) metricsOpenBtn.setAttribute('aria-expanded', 'true');
    var dlg = metricsModal.querySelector('.dash-week-modal__dialog');
    if (dlg && dlg.focus) try { dlg.focus(); } catch (e) {}
  }
  if (metricsModal) {
    metricsModal.querySelectorAll('[data-dash-metrics-close]').forEach(function(el) {
      el.addEventListener('click', closeMetricsModal);
    });
  }
  if (metricsOpenBtn) {
    metricsOpenBtn.addEventListener('click', function() { openMetricsModal(); });
  }
  document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape' || !metricsModal || metricsModal.hidden) return;
    closeMetricsModal();
  });

  var canvas = document.getElementById('dashboardStudyChart');
  if (!canvas || typeof Chart === 'undefined') {
    clearDashPageLoading();
  } else {
    var ctx = canvas.getContext('2d');
    var labels = <?php echo json_encode(array_values($weeklyLabels)); ?>;
    var quizData = <?php echo json_encode(array_values($weeklyQuizAct)); ?>;
    var preData = <?php echo json_encode(array_values($weeklyPreAct)); ?>;
    var weekGoal = <?php echo (int)$weeklyActivityGoal; ?>;
    var datasets = [
      {
        label: 'Quiz submissions',
        data: quizData,
        backgroundColor: 'rgba(22, 101, 160, 0.82)',
        borderRadius: 0,
        borderSkipped: false
      },
      {
        label: 'Preboard submissions',
        data: preData,
        backgroundColor: 'rgba(245, 158, 11, 0.88)',
        borderRadius: 0,
        borderSkipped: false
      }
    ];
    new Chart(ctx, {
      type: 'bar',
      data: { labels: labels, datasets: datasets },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        onClick: function(evt, els) {
          if (!els || !els.length) return;
          var i = els[0].index;
          if (typeof i === 'number') openWeekModal(i);
        },
        plugins: {
          legend: {
            display: true,
            position: 'bottom',
            labels: { boxWidth: 12, padding: 16, font: { size: 11, weight: '600' }, color: '#475569' }
          },
          tooltip: {
            callbacks: {
              footer: function(items) {
                if (!items || !items.length) return '';
                var t = 0;
                items.forEach(function(it) {
                  t += (it.parsed && typeof it.parsed.y === 'number') ? it.parsed.y : 0;
                });
                return 'Week total: ' + t + ' · Click bar for list';
              }
            }
          }
        },
        scales: {
          x: {
            stacked: true,
            grid: { display: false },
            ticks: { color: '#64748b', font: { size: 11 } }
          },
          y: {
            stacked: true,
            beginAtZero: true,
            ticks: { precision: 0, color: '#64748b', font: { size: 11 } },
            grid: { color: 'rgba(22, 101, 160, 0.1)' }
          }
        }
      }
    });
    canvas.style.cursor = 'pointer';
    requestAnimationFrame(function() {
      requestAnimationFrame(clearDashPageLoading);
    });
  }

  if (document.body && document.body.classList.contains('dash-async-fetch')) {
    var du = document.body.getAttribute('data-dashboard-data-url');
    if (du) {
      fetch(du, { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(function() {});
    }
  }

  (function initHeroAccessTimeline() {
    var card = document.querySelector('.dash-hero-access-card[data-access-end-ts]');
    var fill = document.getElementById('dashHeroAccessTimelineFill');
    var pct = document.getElementById('dashHeroAccessTimelinePct');
    if (!card || !fill || !pct) return;
    var startTs = parseInt(card.getAttribute('data-access-start-ts') || '0', 10);
    var endTs = parseInt(card.getAttribute('data-access-end-ts') || '0', 10);
    if (!endTs || !Number.isFinite(endTs)) return;

    function update() {
      var now = Math.floor(Date.now() / 1000);
      var progress = 0;
      if (startTs > 0 && endTs > startTs) {
        progress = ((now - startTs) / (endTs - startTs)) * 100;
      } else if (endTs > 0) {
        var defaultWindow = 30 * 86400;
        progress = ((defaultWindow - (endTs - now)) / defaultWindow) * 100;
      }
      if (!Number.isFinite(progress)) progress = 0;
      progress = Math.max(0, Math.min(100, progress));
      var val = Math.round(progress);
      fill.style.width = val + '%';
      pct.textContent = val + '% used';
    }

    update();
    setInterval(update, 60000);
  })();

  (function initDashHeroSpotlight() {
    var hero = document.querySelector('.student-hero.student-hero--brand');
    if (!hero) return;
    var spot = hero.querySelector('.dash-hero-spot');
    if (!spot) return;
    hero.addEventListener('mousemove', function (e) {
      var r = hero.getBoundingClientRect();
      spot.style.setProperty('--spot-x', ((e.clientX - r.left) / r.width) * 100 + '%');
      spot.style.setProperty('--spot-y', ((e.clientY - r.top) / r.height) * 100 + '%');
      spot.classList.add('is-active');
    });
    hero.addEventListener('mouseleave', function () {
      spot.classList.remove('is-active');
    });
  })();
})();
</script>
</body>
</html>
