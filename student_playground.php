<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
require_once __DIR__ . '/includes/student_playground.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);
student_playground_enforce_enabled($conn);

$userId = (int) getCurrentUserId();
student_playground_ensure_schema($conn);
$csrf = generateCSRFToken();
$subjects = student_playground_subjects_with_counts($conn, $userId);
$daily = student_playground_daily_status($conn, $userId);
$stats = student_playground_user_stats($conn, $userId);
$recent = student_playground_recent_games($conn, $userId, 6);
$pageTitle = 'CPA Playground';

$modeLabels = [
    'quick_play' => 'Quick Play',
    'subject_challenge' => 'Subject Challenge',
    'mixed_challenge' => 'Mixed CPA',
    'daily_challenge' => 'Daily Challenge',
];

$subjectHint = 'Choose a subject';
if (!empty($subjects)) {
    $names = array_map(static function ($s) {
        return (string) ($s['subject_name'] ?? '');
    }, array_slice($subjects, 0, 5));
    $names = array_values(array_filter($names));
    if ($names) {
        $subjectHint = implode(' / ', $names);
        if (count($subjects) > 5) {
            $subjectHint .= '…';
        }
    }
}

$pgMusicUrl = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/') . '/assets/audio/thinking-time.mp3';
if ($pgMusicUrl === '/assets/audio/thinking-time.mp3' || strpos($pgMusicUrl, '//') === 0) {
    $pgMusicUrl = 'assets/audio/thinking-time.mp3';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require __DIR__ . '/includes/components/playground_styles.php'; ?>
  <link rel="stylesheet" href="assets/css/student-playground.css?v=27">
</head>
<body class="font-sans antialiased">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page pg-page pg-wrap min-h-full">
    <header class="pg-head dash-anim delay-1">
      <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">CPA PLAYGROUND</h1>
      <p class="text-sm sm:text-base text-slate-600 mt-1.5 mb-0">Pick a mode, set the exam time, then start a timed quiz challenge.</p>
    </header>

    <div class="pg-y8">
      <section class="pg-stats" aria-label="Your stats">
        <div class="pg-stat">
          <span class="pg-stat__lbl">Best streak</span>
          <span class="pg-stat__val" data-pg-stat="best_streak"><?php echo (int) $stats['best_streak']; ?></span>
        </div>
        <div class="pg-stat">
          <span class="pg-stat__lbl">Best score</span>
          <span class="pg-stat__val" data-pg-stat="best_score"><?php echo number_format((int) $stats['best_score']); ?></span>
        </div>
        <div class="pg-stat">
          <span class="pg-stat__lbl">Accuracy</span>
          <span class="pg-stat__val" data-pg-stat="avg_accuracy"><?php echo h(number_format((float) $stats['avg_accuracy'], 0)); ?>%</span>
        </div>
        <div class="pg-stat">
          <span class="pg-stat__lbl">Games</span>
          <span class="pg-stat__val" data-pg-stat="games_played"><?php echo (int) $stats['games_played']; ?></span>
        </div>
        <div class="pg-stat">
          <span class="pg-stat__lbl">Points</span>
          <span class="pg-stat__val pg-stat__val--gold" data-pg-stat="total_points"><?php echo number_format((int) $stats['total_points']); ?></span>
        </div>
      </section>

      <div class="pg-player" id="pg-player">
        <div class="pg-player-tools">
          <button type="button" class="pg-exit-chrome" id="pg-exit" hidden>Exit</button>
          <button type="button" class="pg-fs-btn" id="pg-fullscreen" aria-label="Full screen" title="Full screen">
            <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
          </button>
        </div>

        <section id="pg-setup" class="pg-canvas-center" aria-label="Game canvas">
          <div class="pg-name-wrap" id="pg-name-wrap" hidden>
            <input type="text" id="pg-game-name" class="pg-name-input" maxlength="16" placeholder="Username" aria-label="Username" autocomplete="off">
          </div>
          <div class="pg-duration" id="pg-time-wrap" role="group" aria-label="Total exam time">
            <input
              type="number"
              id="pg-time-value"
              class="pg-duration-value"
              min="1"
              max="180"
              step="1"
              value="10"
              inputmode="numeric"
              aria-label="Exam time"
            >
            <select id="pg-time-unit" class="pg-duration-unit" aria-label="Time unit">
              <option value="seconds">Seconds</option>
              <option value="minutes" selected>Minutes</option>
              <option value="hours">Hours</option>
            </select>
          </div>
          <p id="pg-setup-error" class="pg-setup-error hidden"></p>
          <button type="button" id="pg-start" class="pg-start-btn">Start</button>
        </section>

        <iframe id="pg-game-frame" class="pg-game-frame" hidden title="CPA Playground game" allow="fullscreen"></iframe>

        <input type="hidden" id="pg-mode" value="quick_play">
        <input type="hidden" id="pg-play-style" value="playground">
        <div id="pg-subject-wrap" hidden>
          <select id="pg-subject">
            <option value="0">Select subject…</option>
            <?php foreach ($subjects as $s): ?>
              <option value="<?php echo (int) $s['subject_id']; ?>"><?php echo h($s['subject_name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div id="pg-count-wrap" hidden>
          <?php foreach ([10, 20, 30, 50] as $n): ?>
            <label class="pg-opt"><input type="radio" name="qcount" value="<?php echo $n; ?>" <?php echo $n === 10 ? 'checked' : ''; ?> class="sr-only"> <span><?php echo $n; ?></span></label>
          <?php endforeach; ?>
        </div>
        <span id="pg-mode-chip" hidden>Quick Play</span>
      </div>

      <div class="pg-modes" role="listbox" aria-label="Game modes">
        <button type="button" class="pg-mode pg-mode-quick is-selected" data-pg-mode="quick_play" aria-selected="true">
          <i class="bi bi-lightning-charge pg-mode-icon" aria-hidden="true"></i>
          <span class="pg-mode-copy">
            <h3>Quick Play</h3>
            <p>10 questions · fast solo round</p>
          </span>
        </button>
        <button type="button" class="pg-mode pg-mode-daily" data-pg-mode="daily_challenge" aria-selected="false" <?php echo $daily['completed'] ? 'data-daily-done="1"' : ''; ?>>
          <i class="bi bi-calendar-check pg-mode-icon" aria-hidden="true"></i>
          <span class="pg-mode-copy">
            <h3>Daily Challenge</h3>
            <p>Today’s challenge · 5 questions</p>
          </span>
        </button>
        <button type="button" class="pg-mode pg-mode-subject" data-pg-mode="subject_challenge" aria-selected="false">
          <i class="bi bi-journal-bookmark pg-mode-icon" aria-hidden="true"></i>
          <span class="pg-mode-copy">
            <h3>Subject Challenge</h3>
            <p><?php echo h($subjectHint); ?></p>
          </span>
        </button>
        <button type="button" class="pg-mode pg-mode-mixed" data-pg-mode="mixed_challenge" aria-selected="false">
          <i class="bi bi-shuffle pg-mode-icon" aria-hidden="true"></i>
          <span class="pg-mode-copy">
            <h3>Mixed CPA</h3>
            <p>Random subjects you can access</p>
          </span>
        </button>
        <button type="button" class="pg-mode pg-mode-battle" data-pg-mode="battle" aria-selected="false">
          <i class="bi bi-controller pg-mode-icon" aria-hidden="true"></i>
          <span class="pg-mode-copy">
            <h3>CPA Battle</h3>
            <p>Multiplayer · challenge other reviewees</p>
          </span>
        </button>
      </div>
    </div>
  </div>

  <script>
    window.PG = {
      apiUrl: 'student_playground_api',
      csrf: <?php echo json_encode($csrf); ?>,
      dailyDone: <?php echo $daily['completed'] ? 'true' : 'false'; ?>,
      dailySessionId: <?php echo $daily['session_id'] ? (int) $daily['session_id'] : 'null'; ?>,
      musicUrl: <?php echo json_encode($pgMusicUrl); ?>
    };
  </script>
  <script>
    (function () {
      var player = document.getElementById('pg-player');
      var fsBtn = document.getElementById('pg-fullscreen');
      if (!player || !fsBtn) return;
      function syncFs() {
        var on = document.fullscreenElement === player;
        fsBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        fsBtn.title = on ? 'Exit full screen' : 'Full screen';
        try {
          if (frame && frame.contentDocument && frame.contentDocument.body) {
            frame.contentDocument.body.classList.toggle('pg-fs', on);
          }
        } catch (eFs) {}
      }
      var exitBtn = document.getElementById('pg-exit');
      var frame = document.getElementById('pg-game-frame');
      var stage = document.getElementById('pg-setup');
      var startBtn = document.getElementById('pg-start');
      if (exitBtn) {
        exitBtn.addEventListener('click', function () {
          if (frame) {
            frame.hidden = true;
            frame.removeAttribute('src');
          }
          if (stage) stage.hidden = false;
          exitBtn.hidden = true;
          player.classList.remove('is-playing');
          document.querySelectorAll('[data-pg-mode]').forEach(function (btn) {
            btn.disabled = false;
          });
          if (startBtn) {
            startBtn.disabled = false;
            startBtn.textContent = 'Start';
          }
        });
      }
      fsBtn.addEventListener('click', function () {
        if (document.fullscreenElement === player) {
          document.exitFullscreen();
        } else if (player.requestFullscreen) {
          player.requestFullscreen();
        }
      });
      document.addEventListener('fullscreenchange', syncFs);
      if (frame) frame.addEventListener('load', syncFs);
    })();
  </script>
  <script src="assets/js/student-playground.js?v=canvas-12"></script>
</body>
</html>
