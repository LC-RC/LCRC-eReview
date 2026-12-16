<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');
require_once __DIR__ . '/includes/preboards_migrate.php';
require_once __DIR__ . '/includes/preboards_helpers.php';
require_once __DIR__ . '/includes/notification_helpers.php';
require_once __DIR__ . '/includes/quiz_helpers.php';

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$id = sanitizeInt($_GET['preboards_subject_id'] ?? 0);
if ($id <= 0) {
  $_SESSION['error'] = 'Invalid preboards subject.';
  header('Location: student_preboards');
  exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM preboards_subjects WHERE preboards_subject_id=? AND status='active' LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$subject = $res ? mysqli_fetch_assoc($res) : null;
mysqli_stmt_close($stmt);

if (!$subject) {
  $_SESSION['error'] = 'Preboards subject not found or inactive.';
  header('Location: student_preboards');
  exit;
}

$userId = getCurrentUserId();
if (!sca_preboard_subject_has_any_access($conn, (int)$userId, $id)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: student_preboards');
    exit;
}
$csrf = generateCSRFToken();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $userId) {
  $token = $_POST['csrf_token'] ?? '';
  if (!verifyCSRFToken($token)) {
    $_SESSION['error'] = 'Invalid request. Please try again.';
    header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
    exit;
  }
  $action = $_POST['action'] ?? '';
  $setIdPost = sanitizeInt($_POST['preboards_set_id'] ?? 0);
  if ($setIdPost > 0) {
    // Ensure set belongs to this subject
    $chk = mysqli_prepare($conn, "SELECT preboards_set_id FROM preboards_sets WHERE preboards_set_id=? AND preboards_subject_id=? LIMIT 1");
    mysqli_stmt_bind_param($chk, 'ii', $setIdPost, $id);
    mysqli_stmt_execute($chk);
    $ok = mysqli_fetch_assoc(mysqli_stmt_get_result($chk));
    mysqli_stmt_close($chk);
    if (!$ok) {
      $_SESSION['error'] = 'Invalid set.';
      header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
      exit;
    }

    if ($action === 'request_open' || $action === 'request_retake') {
      $type = $action === 'request_open' ? 'open' : 'retake';
      $setStmt = mysqli_prepare($conn, "SELECT * FROM preboards_sets WHERE preboards_set_id=? AND preboards_subject_id=? LIMIT 1");
      mysqli_stmt_bind_param($setStmt, 'ii', $setIdPost, $id);
      mysqli_stmt_execute($setStmt);
      $setRowReq = mysqli_fetch_assoc(mysqli_stmt_get_result($setStmt));
      mysqli_stmt_close($setStmt);
      if (!$setRowReq) {
        $_SESSION['error'] = 'Invalid set.';
        header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
        exit;
      }
      if (!sca_preboard_set_granted($conn, (int)$userId, $setIdPost, (int)$id)) {
        $_SESSION['error'] = 'You do not have access to this set.';
        header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
        exit;
      }

      if ($type === 'open') {
        if (preboards_set_is_open_for_students($setRowReq)) {
          $_SESSION['error'] = 'This set is already open.';
          header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
          exit;
        }
        $accChk = mysqli_prepare($conn, "SELECT preboards_set_access_id FROM preboards_set_access WHERE user_id=? AND preboards_set_id=? AND used_at IS NULL AND revoked_at IS NULL LIMIT 1");
        mysqli_stmt_bind_param($accChk, 'ii', $userId, $setIdPost);
        mysqli_stmt_execute($accChk);
        $hasUnusedGrant = (bool)mysqli_fetch_assoc(mysqli_stmt_get_result($accChk));
        mysqli_stmt_close($accChk);
        if ($hasUnusedGrant) {
          $_SESSION['message'] = 'You already have approved access for this set.';
          header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
          exit;
        }
        $attChk = mysqli_prepare($conn, "SELECT status FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
        mysqli_stmt_bind_param($attChk, 'ii', $userId, $setIdPost);
        mysqli_stmt_execute($attChk);
        $lastAttReq = mysqli_fetch_assoc(mysqli_stmt_get_result($attChk));
        mysqli_stmt_close($attChk);
        if ($lastAttReq && ($lastAttReq['status'] ?? '') === 'in_progress') {
          $_SESSION['error'] = 'You already have an attempt in progress for this set.';
          header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
          exit;
        }
      } else {
        $attChk = mysqli_prepare($conn, "SELECT status FROM preboards_attempts WHERE user_id=? AND preboards_set_id=? ORDER BY attempt_no DESC, preboards_attempt_id DESC LIMIT 1");
        mysqli_stmt_bind_param($attChk, 'ii', $userId, $setIdPost);
        mysqli_stmt_execute($attChk);
        $lastAttReq = mysqli_fetch_assoc(mysqli_stmt_get_result($attChk));
        mysqli_stmt_close($attChk);
        if (!$lastAttReq || ($lastAttReq['status'] ?? '') !== 'submitted') {
          $_SESSION['error'] = 'You can only request a retake after completing this set.';
          header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
          exit;
        }
      }

      // Avoid duplicate pending requests for same type
      $dup = mysqli_prepare($conn, "SELECT preboards_request_id FROM preboards_requests WHERE user_id=? AND preboards_set_id=? AND request_type=? AND status='pending' LIMIT 1");
      mysqli_stmt_bind_param($dup, 'iis', $userId, $setIdPost, $type);
      mysqli_stmt_execute($dup);
      $dupRow = mysqli_fetch_assoc(mysqli_stmt_get_result($dup));
      mysqli_stmt_close($dup);
      if ($dupRow) {
        $_SESSION['message'] = 'Request already pending.';
      } else {
        $ins = mysqli_prepare($conn, "INSERT INTO preboards_requests (user_id, preboards_set_id, request_type, status) VALUES (?, ?, ?, 'pending')");
        mysqli_stmt_bind_param($ins, 'iis', $userId, $setIdPost, $type);
        mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
        notifications_create_admin_preboards_request_notifications(
            $conn,
            (int) $userId,
            (int) $id,
            (string) ($subject['subject_name'] ?? 'Preboards'),
            (string) ($setRowReq['set_label'] ?? ''),
            $type
        );
        $_SESSION['message'] = 'Request submitted. An admin will be notified.';
      }
      header('Location: student_preboards_view?preboards_subject_id=' . (int)$id);
      exit;
    }
  }
}

$sets = mysqli_query($conn, "SELECT s.preboards_set_id, s.set_label, s.title, s.time_limit_seconds, s.is_open, s.use_schedule, s.opens_at, s.closes_at,
  (SELECT COUNT(*) FROM preboards_questions q WHERE q.preboards_set_id=s.preboards_set_id) AS questions_cnt
  FROM preboards_sets s WHERE s.preboards_subject_id=" . (int)$id . " ORDER BY s.sort_order ASC, s.set_label ASC");

$attemptsBySet = [];
if ($userId) {
  // pick latest attempt per set (highest attempt_no)
  $ar = mysqli_query($conn, "SELECT a.preboards_set_id, a.status, a.score, a.correct_count, a.total_count, a.preboards_attempt_id
    FROM preboards_attempts a
    INNER JOIN (
      SELECT preboards_set_id, MAX(attempt_no) AS max_no
      FROM preboards_attempts
      WHERE user_id=" . (int)$userId . "
      GROUP BY preboards_set_id
    ) x ON x.preboards_set_id=a.preboards_set_id AND x.max_no=a.attempt_no
    WHERE a.user_id=" . (int)$userId);
  if ($ar) {
    while ($row = mysqli_fetch_assoc($ar)) {
      $sid = (int)$row['preboards_set_id'];
      $attemptsBySet[$sid] = $row;
    }
  }
}

$accessBySet = [];
$pendingOpenReqBySet = [];
$pendingRetakeReqBySet = [];
$retakeReadyBySet = [];
if ($userId) {
  // One-time access grants (unused and not revoked)
  $acc = mysqli_query($conn, "SELECT preboards_set_id FROM preboards_set_access WHERE user_id=" . (int)$userId . " AND used_at IS NULL AND revoked_at IS NULL");
  if ($acc) { while ($r = mysqli_fetch_assoc($acc)) { $accessBySet[(int)$r['preboards_set_id']] = true; } }
  $pr = mysqli_query($conn, "SELECT preboards_set_id, request_type FROM preboards_requests WHERE user_id=" . (int)$userId . " AND status='pending'");
  if ($pr) {
    while ($r = mysqli_fetch_assoc($pr)) {
      $sid = (int)$r['preboards_set_id'];
      if (($r['request_type'] ?? '') === 'open') $pendingOpenReqBySet[$sid] = true;
      if (($r['request_type'] ?? '') === 'retake') $pendingRetakeReqBySet[$sid] = true;
    }
  }
  $rr = mysqli_query($conn, "SELECT preboards_set_id FROM preboards_retake_tokens WHERE user_id=" . (int)$userId . " AND used_at IS NULL");
  if ($rr) { while ($r = mysqli_fetch_assoc($rr)) { $retakeReadyBySet[(int)$r['preboards_set_id']] = true; } }
}

$pageTitle = 'Preboards - ' . ($subject['subject_name'] ?? 'Subject');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require_once __DIR__ . '/includes/student_lock_styles.php'; ?>
  <style>
    .student-dashboard-page { background: transparent; }
    html[data-student-theme="light"] .student-dashboard-page {
      background: linear-gradient(180deg, #eef5fc 0%, #e4f0fa 45%, #ebf4fc 100%);
    }
    .pb-sets-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 1.1rem;
    }
    @media (min-width: 768px) {
      .pb-sets-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (min-width: 1200px) {
      .pb-sets-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 1.25rem; }
    }
    .pb-set-card {
      position: relative;
      display: flex;
      flex-direction: column;
      min-height: 100%;
      border-radius: 16px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
      overflow: hidden;
      transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
    }
    .pb-set-card::before { display: none; }
    .pb-set-card:hover {
      transform: translateY(-2px);
      border-color: #cbd5e1;
      box-shadow: 0 8px 20px rgba(15, 23, 42, 0.07);
    }
    .pb-set-card__body {
      padding: 1.25rem 1.35rem 1.05rem;
      display: flex;
      flex-direction: column;
      gap: 0.75rem;
      flex: 1;
    }
    .pb-set-card__head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 0.75rem;
    }
    .pb-set-card__identity {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      min-width: 0;
    }
    .pb-set-card__icon {
      width: 2.5rem;
      height: 2.5rem;
      flex-shrink: 0;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      border-radius: 10px;
      background: #f1f5f9;
      color: #1F58C3;
      font-size: 1.05rem;
      border: 1px solid #e2e8f0;
      box-shadow: none;
    }
    .pb-set-card__title {
      margin: 0;
      font-size: 1.08rem;
      font-weight: 700;
      letter-spacing: -0.015em;
      color: #0f172a;
      line-height: 1.25;
    }
    .pb-set-card__eyebrow {
      margin: 0.2rem 0 0;
      font-size: 0.76rem;
      font-weight: 600;
      color: #64748b;
    }
    .pb-set-card__status {
      display: inline-flex;
      align-items: center;
      gap: 0.3rem;
      flex-shrink: 0;
      padding: 0.28rem 0.6rem;
      border-radius: 9999px;
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.04em;
      border: 1px solid transparent;
    }
    .pb-set-card__status--open {
      color: #047857;
      background: rgba(4, 120, 87, 0.1);
      border-color: rgba(4, 120, 87, 0.18);
    }
    .pb-set-card__status--upcoming {
      color: #0369a1;
      background: rgba(3, 105, 161, 0.1);
      border-color: rgba(3, 105, 161, 0.18);
    }
    .pb-set-card__status--closed,
    .pb-set-card__status--locked {
      color: #b45309;
      background: rgba(245, 158, 11, 0.12);
      border-color: rgba(180, 83, 9, 0.18);
    }
    .pb-set-card__meta {
      margin: 0;
      font-size: 0.84rem;
      line-height: 1.5;
      font-weight: 500;
      color: var(--student-text-secondary, #475569);
    }
    .pb-set-card__chips {
      display: flex;
      flex-wrap: wrap;
      gap: 0.45rem;
    }
    .pb-set-card__chip {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      padding: 0.3rem 0.6rem;
      border-radius: 0.55rem;
      font-size: 0.72rem;
      font-weight: 700;
      color: #143D59;
      background: rgba(22, 101, 160, 0.08);
      border: 1px solid rgba(22, 101, 160, 0.12);
    }
    .pb-set-card__chip i { color: #1665A0; }
    .pb-set-card__note {
      margin: 0;
      font-size: 0.75rem;
      font-weight: 650;
      color: #047857;
      display: flex;
      align-items: flex-start;
      gap: 0.35rem;
    }
    .pb-set-card__foot {
      margin-top: auto;
      padding: 0.95rem 1.25rem 1.1rem;
      border-top: 1px solid rgba(22, 101, 160, 0.1);
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      background: rgba(255, 255, 255, 0.55);
    }
    .pb-set-card__progress {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
      font-size: 0.8rem;
      font-weight: 700;
      color: var(--student-text-secondary, #475569);
      min-width: 0;
    }
    .pb-set-card__progress--done { color: #047857; }
    .pb-set-card__progress--warn { color: #b45309; }
    .pb-set-card__actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: flex-end;
      gap: 0.45rem;
    }
    .pb-set-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      min-height: 2.35rem;
      padding: 0.45rem 0.85rem;
      border-radius: 0.7rem;
      border: 1px solid transparent;
      font-size: 0.8rem;
      font-weight: 750;
      text-decoration: none;
      cursor: pointer;
      transition: transform 0.15s ease, background 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .pb-set-btn:hover { transform: translateY(-1px); }
    .pb-set-btn--primary {
      color: #fff;
      background: linear-gradient(145deg, #1665A0, #143D59);
      box-shadow: 0 10px 18px -12px rgba(22, 101, 160, 0.55);
    }
    .pb-set-btn--primary:hover { filter: brightness(1.05); }
    .pb-set-btn--amber {
      color: #fff;
      background: linear-gradient(145deg, #f59e0b, #d97706);
      box-shadow: 0 10px 18px -12px rgba(217, 119, 6, 0.5);
    }
    .pb-set-btn--ghost {
      color: #1F58C3;
      background: #eff6ff;
      border-color: #bfdbfe;
    }
    html[data-student-theme="dark"] .pb-set-btn--ghost {
      color:rgb(100, 150, 243);
      background:rgba(74, 104, 145, 0.1);
      border-color: #bfdbfe;
    }
    .pb-set-btn--ghost:hover {
      background: #dbeafe;
      border-color: #93c5fd;
    }
    .pb-set-btn--muted {
      color: #64748b;
      background: rgba(148, 163, 184, 0.12);
      border-color: rgba(148, 163, 184, 0.22);
      cursor: default;
      transform: none !important;
    }
    .pb-sets-empty {
      grid-column: 1 / -1;
      border-radius: 1rem;
      border: 1px solid rgba(22, 101, 160, 0.14);
      background: linear-gradient(165deg, #fff 0%, #f7fbff 100%);
      padding: 2.75rem 1.5rem;
      text-align: center;
      color: #475569;
    }
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    .pb-sub-back-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 40px;
      height: 40px;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #475569;
      text-decoration: none;
      flex-shrink: 0;
      transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }
    .pb-sub-back-btn:hover { border-color: #1F58C3; color: #1F58C3; background: #f8fafc; }
    .pb-sub-title {
      background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    .pb-set-btn--primary,
    .pb-set-btn--amber {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%) !important;
      color: #ffffff !important;
      border: 0 !important;
      box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25) !important;
    }
    @media (max-width: 640px) {
      .student-dashboard-page { padding-left: 0.75rem !important; padding-right: 0.75rem !important; }
      .student-dashboard-page header h1 { font-size: 1.45rem !important; line-height: 1.18 !important; word-break: break-word; }
      .pb-set-card__body { padding: 1rem !important; }
      .pb-set-card__foot { padding: 0.85rem 1rem !important; }
    }
    html[data-student-theme="dark"] .pb-set-card,
    html[data-student-theme="dark"] .pb-set-card__body,
    html[data-student-theme="dark"] .pb-set-card__foot,
    html[data-student-theme="dark"] .pb-sets-empty {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .pb-set-card__title { color: #f1f5fb !important; }
    html[data-student-theme="dark"] .pb-set-card__eyebrow,
    html[data-student-theme="dark"] .pb-set-card__meta { color: #93a4be !important; }
    html[data-student-theme="dark"] .pb-set-card__chip {
      background: #121a2a !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
    }
    html[data-student-theme="dark"] .pb-set-card__icon,
    html[data-student-theme="dark"] .pb-sub-back-btn {
      background: #121a2a !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
    }
  </style>
</head>
<body class="font-sans antialiased preboards-view-page">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full pb-8" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <section class="mb-6">
      <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">PREBOARDS</span>
        <a href="student_preboards" class="pb-sub-back-btn" style="grid-column: 1; grid-row: 2;" aria-label="Back to Preboards" title="Back to Preboards">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <div style="grid-column: 2; grid-row: 2; min-width: 0;">
          <h1 class="pb-sub-title text-3xl sm:text-4xl font-extrabold m-0 tracking-tight inline-block" style="line-height: 1.12;"><?php echo h($subject['subject_name']); ?></h1>
        </div>
        <p class="text-sm sm:text-base text-slate-500 mt-1 mb-0" style="grid-column: 2; grid-row: 3;"><?php echo h($subject['description'] ?: 'Preboards preparation for this subject.'); ?></p>
      </header>
    </section>

    <?php if (isset($_SESSION['error'])): ?>
      <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-2 text-red-800 dash-anim delay-1">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo h($_SESSION['error']); ?></span>
        <?php unset($_SESSION['error']); ?>
      </div>
    <?php endif; ?>
    <?php if (isset($_SESSION['message'])): ?>
      <?php $pbSuccessMsg = (string)$_SESSION['message']; unset($_SESSION['message']); ?>
      <div id="pbSuccessModal" class="fixed inset-0 flex items-center justify-center p-4" style="z-index: 100050; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
        <div class="absolute inset-0" onclick="closePbSuccessModal()"></div>
        <div class="relative bg-white rounded-2xl w-full text-center" style="max-width: 380px; padding: 1.75rem; border: 1px solid #e2e8f0; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2);" role="dialog" aria-modal="true" aria-labelledby="pbSuccessModalTitle">
          <div style="margin-bottom: 0.75rem; color: #16a34a; font-size: 2.25rem; line-height: 1;" aria-hidden="true">
            <i class="bi bi-check-circle"></i>
          </div>
          <h2 id="pbSuccessModalTitle" style="margin: 0 0 0.45rem; font-size: 1.15rem; font-weight: 700; color: #0f172a;">Success</h2>
          <p style="margin: 0 0 1.25rem; font-size: 0.875rem; line-height: 1.5; color: #64748b;"><?php echo h($pbSuccessMsg); ?></p>
          <div style="display: flex; justify-content: center;">
            <button type="button" onclick="closePbSuccessModal()" style="min-width: 140px; padding: 0.65rem 1.5rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">OK</button>
          </div>
        </div>
      </div>
      <script>
        (function() {
          var sm = document.getElementById('pbSuccessModal');
          if (sm && sm.parentNode !== document.body) document.body.appendChild(sm);
        })();
        function closePbSuccessModal() {
          var sm = document.getElementById('pbSuccessModal');
          if (sm) sm.remove();
        }
        document.addEventListener('keydown', function(e) {
          if (e.key === 'Escape') closePbSuccessModal();
        });
      </script>
    <?php endif; ?>

    <section aria-label="Preboard sets" class="dash-anim delay-2">
      <div class="pb-sets-grid">
        <?php
        $hasSets = false;
        if ($sets) {
          while ($set = mysqli_fetch_assoc($sets)) {
            $hasSets = true;
            $setId = (int)$set['preboards_set_id'];
            $qCount = (int)($set['questions_cnt'] ?? 0);
            $att = $attemptsBySet[$setId] ?? null;
            $submitted = $att && ($att['status'] ?? '') === 'submitted';
            $inProgress = $att && ($att['status'] ?? '') === 'in_progress';
            $attemptId = $att ? (int)($att['preboards_attempt_id'] ?? 0) : 0;
            $hasGrant = isset($accessBySet[$setId]);
            $scaGranted = sca_preboard_set_granted($conn, (int)$userId, $setId, (int)$id);
            $hasAccess = sca_preboard_set_can_enter($conn, (int)$userId, $setId, (int)$id, $set, $hasGrant);
            $accessMeta = preboards_set_access_meta($set, true);
            $effectiveOpen = preboards_set_is_open_for_students($set);
            $durationSecs = preboards_set_effective_time_limit_seconds($set);
            $durationLabel = formatTimeLimitSeconds($durationSecs);
            $statusKey = (string)($accessMeta['key'] ?? 'locked');
            $statusIcon = match ($statusKey) {
                'open' => 'bi-unlock',
                'upcoming' => 'bi-calendar-event',
                'closed' => 'bi-calendar-x',
                default => 'bi-lock-fill',
            };
            $statusMod = match ($statusKey) {
                'open' => 'open',
                'upcoming' => 'upcoming',
                'closed' => 'closed',
                default => 'locked',
            };
            $openPending = isset($pendingOpenReqBySet[$setId]);
            $retakePending = isset($pendingRetakeReqBySet[$setId]);
            $retakeReady = isset($retakeReadyBySet[$setId]);
            $scorePct = number_format((float)($att['score'] ?? 0), 0);
            $correctCnt = (int)($att['correct_count'] ?? 0);
            $totalCnt = (int)($att['total_count'] ?? 0);
        ?>
        <article class="pb-set-card<?php echo !$scaGranted ? ' lms-locked-card' : ''; ?>">
          <?php if (!$scaGranted): ?><span class="lms-lock-overlay lms-lock-badge"><i class="bi bi-lock-fill"></i> No access</span><?php endif; ?>
          <div class="pb-set-card__body" style="padding: 1.1rem 1.25rem 0.9rem; gap: 0.45rem;">
            <div class="pb-set-card__head" style="align-items: center;">
              <div class="min-w-0">
                <h2 class="pb-set-card__title">Set <?php echo h($set['set_label']); ?></h2>
                <p class="pb-set-card__eyebrow"><?php echo h($set['title'] ?: 'Preboard'); ?></p>
              </div>
              <?php if ($scaGranted): ?>
                <span class="pb-set-card__status pb-set-card__status--<?php echo h($statusMod); ?>">
                  <i class="bi <?php echo h($statusIcon); ?>" aria-hidden="true"></i>
                  <?php echo h($accessMeta['label']); ?>
                </span>
              <?php endif; ?>
            </div>

            <p class="text-xs font-medium text-slate-500 m-0">
              <?php echo $qCount; ?> question<?php echo $qCount === 1 ? '' : 's'; ?> &middot; <?php echo h($durationLabel); ?><?php if ($submitted): ?> &middot; <span style="color: <?php echo ((float)$scorePct >= 50) ? '#059669' : '#dc2626'; ?>; font-weight: 700;"><?php echo h($scorePct); ?>% (<?php echo $correctCnt; ?>/<?php echo $totalCnt; ?>)</span><?php endif; ?>
            </p>
            <?php if ($scaGranted && $hasGrant && !$effectiveOpen): ?>
              <p class="text-xs font-semibold text-emerald-700 m-0"><i class="bi bi-check-circle-fill mr-1" aria-hidden="true"></i>Admin approved your access for one attempt.</p>
            <?php endif; ?>
          </div>

          <div class="pb-set-card__foot" style="padding: 0.75rem 1.25rem; background: #ffffff; border-top: 1px solid #f1f5f9; justify-content: flex-end;">
            <?php if ($submitted): ?>
              <div class="pb-set-card__actions">
                <a href="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo (int)$id; ?>&attempt_id=<?php echo $attemptId; ?>&review=1" class="pb-set-btn pb-set-btn--primary">
                  <i class="bi bi-journal-text" aria-hidden="true"></i> Review
                </a>
                <?php if ($retakeReady): ?>
                  <a href="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo (int)$id; ?>" class="pb-set-btn pb-set-btn--amber">
                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Retake
                  </a>
                <?php elseif ($retakePending): ?>
                  <span class="pb-set-btn pb-set-btn--muted">Retake pending</span>
                <?php else: ?>
                  <button type="button" class="pb-set-btn pb-set-btn--ghost"
                    data-set-id="<?php echo $setId; ?>"
                    data-set-label="<?php echo h($set['set_label']); ?>"
                    onclick="openRetakeModal(this)">
                    <i class="bi bi-send" aria-hidden="true"></i> Request retake
                  </button>
                <?php endif; ?>
              </div>
            <?php elseif (!$scaGranted): ?>
              <span class="pb-set-btn pb-set-btn--muted">Contact admin</span>
            <?php elseif (!$hasAccess): ?>
              <?php if ($openPending): ?>
                <span class="pb-set-btn pb-set-btn--muted">Request pending</span>
              <?php else: ?>
                <form method="POST" action="student_preboards_view?preboards_subject_id=<?php echo (int)$id; ?>" class="m-0">
                  <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="action" value="request_open">
                  <input type="hidden" name="preboards_set_id" value="<?php echo $setId; ?>">
                  <button type="submit" class="pb-set-btn pb-set-btn--primary">
                    <i class="bi bi-send" aria-hidden="true"></i> Request access
                  </button>
                </form>
              <?php endif; ?>
            <?php elseif ($inProgress && $attemptId > 0): ?>
              <?php if ($retakeReady): ?>
                <a href="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo (int)$id; ?>" class="pb-set-btn pb-set-btn--amber">
                  <i class="bi bi-arrow-repeat" aria-hidden="true"></i> Retake
                </a>
              <?php elseif ($retakePending): ?>
                <span class="pb-set-btn pb-set-btn--muted">Retake pending</span>
              <?php else: ?>
                <button type="button" class="pb-set-btn pb-set-btn--ghost"
                  data-set-id="<?php echo $setId; ?>"
                  data-set-label="<?php echo h($set['set_label']); ?>"
                  onclick="openRetakeModal(this)">
                  <i class="bi bi-send" aria-hidden="true"></i> Request retake
                </button>
              <?php endif; ?>
            <?php elseif ($qCount > 0): ?>
              <a href="student_take_preboard?preboards_set_id=<?php echo $setId; ?>&preboards_subject_id=<?php echo (int)$id; ?>" class="pb-set-btn pb-set-btn--amber">
                Take set <i class="bi bi-arrow-right" aria-hidden="true"></i>
              </a>
            <?php else: ?>
              <span class="pb-set-btn pb-set-btn--muted">Unavailable</span>
            <?php endif; ?>
          </div>
        </article>
        <?php
          }
        }
        ?>
        <?php if (!$hasSets): ?>
          <div class="pb-sets-empty">
            <i class="bi bi-inbox text-4xl text-[#1665A0] mb-2 block" aria-hidden="true"></i>
            <p class="text-lg font-semibold m-0 text-[#143D59]">No sets available yet.</p>
            <p class="text-sm mt-1 mb-0">Check back later. Your admin may add sets (A, B, C, D) for this subject.</p>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <!-- Retake request modal -->
  <div id="retakeModal" class="fixed inset-0 hidden items-center justify-center p-4" style="z-index: 100050; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);">
    <div class="absolute inset-0" onclick="closeRetakeModal()"></div>
    <div class="relative bg-white rounded-2xl w-full text-center" style="max-width: 400px; padding: 1.75rem; border: 1px solid #e2e8f0; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.2);" role="dialog" aria-modal="true" aria-labelledby="retakeModalTitle">
      <div style="margin-bottom: 0.75rem; color: #d97706; font-size: 2.15rem; line-height: 1;" aria-hidden="true">
        <i class="bi bi-arrow-repeat"></i>
      </div>
      <h2 id="retakeModalTitle" style="margin: 0 0 0.45rem; font-size: 1.15rem; font-weight: 700; color: #0f172a;">Request retake?</h2>
      <p style="margin: 0 0 1.25rem; font-size: 0.875rem; line-height: 1.5; color: #64748b;">
        Your admin needs to approve before you can retake <strong style="color: #0f172a;">Set <span id="retakeModalSetLabel"></span></strong>.
      </p>
      <form method="POST" action="student_preboards_view?preboards_subject_id=<?php echo (int)$id; ?>" class="m-0">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
        <input type="hidden" name="action" value="request_retake">
        <input type="hidden" name="preboards_set_id" id="retakeModalSetId" value="0">
        <div style="display: flex; gap: 0.65rem; justify-content: center;">
          <button type="button" onclick="closeRetakeModal()" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 0.875rem; font-weight: 600; cursor: pointer;">Cancel</button>
          <button type="submit" style="flex: 1; padding: 0.65rem 1rem; border-radius: 10px; border: 0; background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); color: #ffffff; font-size: 0.875rem; font-weight: 600; cursor: pointer; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">Request</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    (function() {
      var m = document.getElementById('retakeModal');
      if (m && m.parentNode !== document.body) {
        document.body.appendChild(m);
      }
    })();
    function openRetakeModal(btn) {
      var modal = document.getElementById('retakeModal');
      var idEl = document.getElementById('retakeModalSetId');
      var labelEl = document.getElementById('retakeModalSetLabel');
      if (!modal || !idEl || !labelEl || !btn) return;
      idEl.value = btn.getAttribute('data-set-id') || '0';
      labelEl.textContent = btn.getAttribute('data-set-label') || '';
      modal.classList.remove('hidden');
      modal.classList.add('flex');
    }
    function closeRetakeModal() {
      var modal = document.getElementById('retakeModal');
      if (!modal) return;
      modal.classList.add('hidden');
      modal.classList.remove('flex');
    }
    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape') closeRetakeModal();
    });
  </script>
</main>
</div>
</body>
</html>

