<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
require_once __DIR__ . '/includes/student_playground_battle.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);
student_playground_enforce_enabled($conn);
student_playground_battle_ensure_schema($conn);

$userId = (int) getCurrentUserId();
$pgPreview = isset($_GET['preview']) && (string) $_GET['preview'] === '1';
$pgEmbed = isset($_GET['embed']) && (string) $_GET['embed'] === '1';
if ($pgPreview) {
    $game = ['room_code' => 'PREVIEW'];
    $csrf = generateCSRFToken();
    $pageTitle = 'CPA Battle — Live';
    goto pg_battle_play_render;
}
$code = student_playground_battle_normalize_code((string) ($_GET['room'] ?? ''));
$game = $code !== '' ? student_playground_battle_game_by_code($conn, $code) : null;
if (!$game) {
    header('Location: student_playground_battle');
    exit;
}
$player = student_playground_battle_player_get($conn, (int) $game['game_id'], $userId);
if (!$player || ($player['status'] ?? '') === 'left') {
    header('Location: student_playground_battle?room=' . rawurlencode((string) $game['room_code']));
    exit;
}

$status = (string) ($game['status'] ?? '');
$embedQs = $pgEmbed ? '&embed=1' : '';
if ($status === 'lobby') {
    header('Location: student_playground_battle_lobby?room=' . rawurlencode((string) $game['room_code']) . $embedQs);
    exit;
}
if ($status === 'finished' && !$pgEmbed) {
    header('Location: student_playground_battle_result?room=' . rawurlencode((string) $game['room_code']));
    exit;
}
if ($status === 'cancelled') {
    header('Location: student_playground_battle');
    exit;
}

$csrf = generateCSRFToken();
$pageTitle = 'CPA Battle — Live';
$pgEmbed = isset($_GET['embed']) && (string) $_GET['embed'] === '1';
pg_battle_play_render:
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require __DIR__ . '/includes/components/playground_styles.php'; ?>
  <link rel="stylesheet" href="assets/css/student-playground.css?v=26">
</head>
<body class="font-sans antialiased pg-theme pg-game-mode<?php echo $pgEmbed ? ' pg-embed' : ''; ?>">
  <?php if (!$pgEmbed): ?>
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>
  <?php endif; ?>

  <div class="student-dashboard-page pg-page pg-play-page pg-battle-play-page min-h-full">
    <div class="pg-arena">
      <header class="pg-hud">
        <div class="pg-hud-left">
          <div class="pg-hud-brand"><span class="ico">🎮</span><span>CPA Battle</span></div>
          <div class="pg-exam-timer" id="pg-battle-q-timer" data-state="normal">
            <div class="pg-exam-timer-label" id="pg-battle-timer-label">QUESTION TIME</div>
            <div class="pg-exam-timer-value" id="pg-battle-timer">--</div>
          </div>
          <span class="pg-q-inline" id="pg-battle-progress">Q — / —</span>
          <span class="pg-subject-pill" id="pg-battle-subject">—</span>
        </div>
        <div class="pg-hud-center">
          <div class="pg-hud-chip score"><span>⭐</span><span class="chip-lbl">Score</span><strong id="pg-battle-score">0</strong></div>
          <div class="pg-hud-chip streak"><span>🔥</span><span class="chip-lbl">Streak</span><strong id="pg-battle-streak">0</strong></div>
        </div>
        <div class="pg-hud-right">
          <div class="pg-audio-controls">
            <button type="button" class="pg-sound-btn" id="pg-music-toggle">🎵 Music</button>
            <button type="button" class="pg-sound-btn" id="pg-sfx-toggle">🔔 SFX</button>
            <button type="button" class="pg-sound-btn" id="pg-mute-toggle">🔊</button>
          </div>
        </div>
      </header>

      <div class="pg-nav-row">
        <nav class="pg-nav" id="pg-battle-nav" aria-label="Question navigator"></nav>
      </div>

      <div class="pg-battle-layout">
        <div class="pg-battle-main-col">
          <div class="pg-battle-countdown" id="pg-battle-countdown" hidden>
            <div class="pg-battle-countdown-num" id="pg-battle-countdown-num">3</div>
            <p>Get ready…</p>
          </div>

          <section class="pg-stage" id="pg-battle-stage">
            <div class="pg-q-panel">
              <div class="pg-q-text quiz-rich-text" id="pg-battle-question">Waiting for host…</div>
            </div>
            <div class="pg-choices" id="pg-battle-choices"></div>
            <div class="pg-battle-locked" id="pg-battle-locked" hidden>
              <strong>✓ Answer Locked</strong>
              <p>Waiting for the next question…</p>
            </div>
            <div class="pg-reveal pg-reveal-flash" id="pg-battle-reveal" hidden>
              <span class="pg-reveal-icon" id="pg-battle-reveal-icon"></span>
              <p class="pg-reveal-title" id="pg-battle-reveal-title">ANSWER REVEALED</p>
              <p class="pg-reveal-sub" id="pg-battle-reveal-sub"></p>
              <div class="pg-reveal-metrics" id="pg-battle-reveal-metrics"></div>
            </div>
          </section>
        </div>

        <aside class="pg-battle-board" aria-label="Live ranking">
          <h2>🏆 Live Ranking</h2>
          <ol id="pg-battle-rank-list" class="pg-battle-rank-list"></ol>
          <p class="pg-rec-hint" id="pg-battle-total-left" hidden>Total time remaining: —</p>
        </aside>
      </div>
    </div>
  </div>

  <div class="pg-modal" id="pg-result-modal" hidden>
    <div class="pg-modal-card pg-result-card" role="dialog" aria-modal="true" aria-labelledby="pg-result-title">
      <div class="pg-result-head">
        <span class="pg-result-head__icon"><i class="bi bi-trophy" aria-hidden="true"></i></span>
        <div>
          <p class="pg-result-kicker" id="pg-result-kicker">CPA Battle</p>
          <h2 id="pg-result-title">Game complete</h2>
        </div>
      </div>
      <div class="pg-result-grid">
        <div class="pg-result-tile">
          <span class="pg-result-tile__icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></span>
          <div class="pg-result-tile__count" id="pg-result-score">0 / 0</div>
          <div class="pg-result-tile__label">Correct</div>
        </div>
        <div class="pg-result-tile">
          <span class="pg-result-tile__icon"><i class="bi bi-bullseye" aria-hidden="true"></i></span>
          <div class="pg-result-tile__count" id="pg-result-acc">0%</div>
          <div class="pg-result-tile__label">Accuracy</div>
        </div>
        <div class="pg-result-tile">
          <span class="pg-result-tile__icon"><i class="bi bi-star" aria-hidden="true"></i></span>
          <div class="pg-result-tile__count" id="pg-result-points">0</div>
          <div class="pg-result-tile__label">Points</div>
        </div>
        <div class="pg-result-tile">
          <span class="pg-result-tile__icon" id="pg-result-extra-icon"><i class="bi bi-award" aria-hidden="true"></i></span>
          <div class="pg-result-tile__count" id="pg-result-extra">—</div>
          <div class="pg-result-tile__label" id="pg-result-extra-label">Rank</div>
        </div>
      </div>
      <div class="pg-modal-actions">
        <button type="button" class="pg-next-btn" id="pg-result-again">Play again</button>
        <button type="button" class="pg-btn-secondary" id="pg-result-exit">Exit</button>
      </div>
    </div>
  </div>

  <script>
    window.PG_BATTLE = {
      apiUrl: 'student_playground_battle_api',
      csrf: <?php echo json_encode($csrf); ?>,
      roomCode: <?php echo json_encode((string) $game['room_code']); ?>,
      musicUrl: 'assets/audio/thinking-time.mp3',
      view: 'play',
      preview: <?php echo !empty($pgPreview) ? 'true' : 'false'; ?>,
      embed: <?php echo $pgEmbed ? 'true' : 'false'; ?>
    };
  </script>
  <script src="assets/js/student-playground-battle.js?v=canvas-8"></script>
</body>
</html>
