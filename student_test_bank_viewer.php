<?php
/**
 * Full-page Test Bank viewer. View only - no download/print in UI.
 * Uses same layout as student subject: sidebar + topbar + title card.
 */
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireLogin();
if (!hasRole('student') && !hasRole('admin')) {
    $_SESSION['error'] = 'Access denied.';
    header('Location: index');
    exit;
}
require_once __DIR__ . '/db.php';

$id = (int)($_GET['id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? 0);
if ($id <= 0) {
    header('Location: student_subjects');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT id, subject_id, title, description, question_file_path, solution_file_path FROM test_bank WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$row) {
    $_SESSION['error'] = 'Test bank entry not found.';
    header('Location: student_subjects');
    exit;
}

if ($subjectId <= 0 && !empty($row['subject_id'])) {
    $subjectId = (int)$row['subject_id'];
}
$subjectName = 'Practice Tests';
if ($subjectId > 0) {
    $sStmt = mysqli_prepare($conn, "SELECT subject_name FROM subjects WHERE subject_id=? LIMIT 1");
    if ($sStmt) {
        mysqli_stmt_bind_param($sStmt, 'i', $subjectId);
        mysqli_stmt_execute($sStmt);
        $sRow = mysqli_fetch_assoc(mysqli_stmt_get_result($sStmt));
        mysqli_stmt_close($sStmt);
        if ($sRow && !empty($sRow['subject_name'])) {
            $subjectName = $sRow['subject_name'];
        }
    }
}

if (hasRole('student')) {
    sca_ensure_schema($conn);
    sca_enforce_student_session($conn);
    $uid = getCurrentUserId();
    if (!sca_has_access($conn, (int)$uid, 'test_bank', $id)) {
        $_SESSION['error'] = SCA_DENIED_MESSAGE;
        header('Location: student_test_bank');
        exit;
    }
}

$hasQuestion = !empty(trim($row['question_file_path'] ?? ''));
$hasSolution = !empty(trim($row['solution_file_path'] ?? ''));
$questionExt = $hasQuestion ? strtolower(pathinfo($row['question_file_path'], PATHINFO_EXTENSION)) : '';
$solutionExt = $hasSolution ? strtolower(pathinfo($row['solution_file_path'], PATHINFO_EXTENSION)) : '';
$viewMode = isset($_GET['view']) ? trim($_GET['view']) : '';
if (!in_array($viewMode, ['questions', 'solutions', 'split'], true)) {
    $viewMode = $hasQuestion ? 'questions' : 'solutions';
}

$title = $row['title'] ?: 'Test Bank';
$description = $row['description'] ?? '';
$backUrl = $subjectId > 0 ? 'student_subject?subject_id=' . $subjectId . '#testbank' : 'student_subjects';

$fileUrl = function ($type) use ($id) {
    $t = ($type === 'solution') ? '2' : '1';
    return 'test_bank_file?id=' . (int)$id . '&type=' . $t . '#toolbar=0&navpanes=0';
};

$overviewLabel = ($hasQuestion && $hasSolution) ? 'Questions + Answers' : ($hasQuestion ? 'Questions only' : 'Answers only');
$pageTitle = $title . ' - Test Bank';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    .tb-sub-back-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 38px;
      height: 38px;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #475569;
      text-decoration: none;
      flex-shrink: 0;
      transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }
    .tb-sub-back-btn:hover {
      border-color: #1F58C3;
      color: #1F58C3;
      background: #f8fafc;
    }
    .tb-sub-title {
      background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    /* Unified white card shell matching student_lesson_viewer.php & student_subject.php */
    .tb-main-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .tb-main-card__header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: flex-end;
      gap: 0.65rem 0.85rem;
      padding: 0.9rem 1.5rem;
      border-bottom: 1px solid #e2e8f0;
      background: #ffffff;
    }
    .tb-main-card__body {
      padding: 1.25rem 1.5rem 1.5rem;
      background: #ffffff;
    }
    .tb-view-toggle {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }
    .tb-view-toggle__label {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #64748b;
    }
    .tb-view-seg {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      height: 36px;
      padding: 2px;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
    }
    .tb-view-seg a {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      height: 30px;
      padding: 0 0.75rem;
      border-radius: 9999px;
      border: 0;
      background: transparent;
      color: #475569;
      font-size: 0.8rem;
      font-weight: 600;
      text-decoration: none;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .tb-view-seg a:hover:not(.is-active) {
      color: #1F58C3;
    }
    .tb-view-seg a.is-active {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(217, 119, 6, 0.25);
    }
    .tb-pill-btn {
      display: inline-flex;
      align-items: center;
      gap: 0.4rem;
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
    .tb-pill-btn:hover {
      border-color: #94a3b8;
      color: #1F58C3;
      background: #f8fafc;
    }
    .viewer-split { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; min-height: 62vh; }
    @media (max-width: 768px) {
      .viewer-split { grid-template-columns: 1fr; min-height: 50vh; gap: 0.75rem; }
      .viewer-iframe { min-height: 45vh !important; }
    }
    .viewer-pane {
      display: flex;
      flex-direction: column;
      min-height: 0;
      overflow: hidden;
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
      color: #0f172a;
    }
    .viewer-pane__head {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.75rem 1rem;
      background: #ffffff;
      border-bottom: 1px solid #e2e8f0;
      font-size: 0.85rem;
      font-weight: 700;
      color: #0f172a;
    }
    .viewer-iframe { flex: 1; width: 100%; min-height: 58vh; border: 0; border-radius: 0 0 12px 12px; }
    @media (max-width: 640px) {
      .student-dashboard-page { padding-left: 0.75rem; padding-right: 0.75rem; }
      .student-dashboard-page header h1 { font-size: 1.45rem !important; line-height: 1.18 !important; word-break: break-word; }
      .tb-main-card__header { padding: 0.75rem 0.9rem; justify-content: flex-start; gap: 0.5rem; }
      .tb-main-card__body { padding: 0.85rem 0.9rem 1rem; }
      .tb-view-seg a { padding: 0 0.6rem; font-size: 0.76rem; }
      .tb-pill-btn { height: 34px; padding: 0 0.7rem; font-size: 0.76rem; }
      #testbank-viewer-wrap { min-height: 55vh !important; }
      .viewer-iframe { min-height: 55vh !important; }
    }
    /* Full screen: clean light-mode top bar + content matching student_lesson_viewer.php */
    #testbank-viewer-wrap { display: flex; flex-direction: column; }
    #testbank-viewer-wrap .testbank-fs-header { display: none; }
    #testbank-viewer-wrap:fullscreen,
    #testbank-viewer-wrap:-webkit-full-screen { display: flex; flex-direction: column; background: #ffffff; padding: 0; }
    #testbank-viewer-wrap:fullscreen .testbank-fs-header,
    #testbank-viewer-wrap:-webkit-full-screen .testbank-fs-header { display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; padding: 0.85rem 1.5rem; background: #ffffff; border-bottom: 1px solid #e2e8f0; }
    #testbank-viewer-wrap:fullscreen .testbank-fs-header .testbank-fs-title,
    #testbank-viewer-wrap:-webkit-full-screen .testbank-fs-header .testbank-fs-title { color: #0f172a; font-size: 0.95rem; font-weight: 700; }
    #testbank-viewer-wrap:fullscreen .testbank-fs-body,
    #testbank-viewer-wrap:-webkit-full-screen .testbank-fs-body { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 1.25rem 1.5rem; background: #ffffff; overflow: auto; }
    #testbank-viewer-wrap:fullscreen .viewer-split,
    #testbank-viewer-wrap:-webkit-full-screen .viewer-split { min-height: 0; flex: 1; }
    #testbank-viewer-wrap:fullscreen .viewer-pane,
    #testbank-viewer-wrap:-webkit-full-screen .viewer-pane { min-height: 0; flex: 1; }
    #testbank-viewer-wrap:fullscreen .viewer-iframe,
    #testbank-viewer-wrap:-webkit-full-screen .viewer-iframe { min-height: 0; flex: 1; }
    #testbank-viewer-wrap .testbank-exit-fullscreen { display: none; }
    #testbank-viewer-wrap:fullscreen .testbank-exit-fullscreen,
    #testbank-viewer-wrap:-webkit-full-screen .testbank-exit-fullscreen { display: inline-flex; align-items: center; gap: 0.4rem; height: 36px; padding: 0 0.9rem; font-size: 0.8rem; font-weight: 600; color: #334155; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 9999px; cursor: pointer; transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease; }
    #testbank-viewer-wrap:fullscreen .testbank-exit-fullscreen:hover,
    #testbank-viewer-wrap:-webkit-full-screen .testbank-exit-fullscreen:hover { border-color: #94a3b8; color: #1F58C3; background: #f8fafc; }
    @media print { body, .viewer-full { display: none !important; } }
    html[data-student-theme="dark"] .tb-main-card,
    html[data-student-theme="dark"] .tb-main-card__header,
    html[data-student-theme="dark"] .tb-main-card__body,
    html[data-student-theme="dark"] #testbank-viewer-wrap:fullscreen,
    html[data-student-theme="dark"] #testbank-viewer-wrap:-webkit-full-screen,
    html[data-student-theme="dark"] #testbank-viewer-wrap:fullscreen .testbank-fs-header,
    html[data-student-theme="dark"] #testbank-viewer-wrap:-webkit-full-screen .testbank-fs-header,
    html[data-student-theme="dark"] #testbank-viewer-wrap:fullscreen .testbank-fs-body,
    html[data-student-theme="dark"] #testbank-viewer-wrap:-webkit-full-screen .testbank-fs-body {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .tb-main-card .bg-white,
    html[data-student-theme="dark"] #testbank-viewer-wrap .bg-white {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .tb-main-card .border-slate-200,
    html[data-student-theme="dark"] #testbank-viewer-wrap .border-slate-200 {
      border-color: rgba(148, 183, 255, 0.16) !important;
    }
    html[data-student-theme="dark"] .tb-main-card .text-slate-900,
    html[data-student-theme="dark"] .tb-main-card .text-slate-800,
    html[data-student-theme="dark"] #testbank-viewer-wrap:fullscreen .testbank-fs-title {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .tb-main-card .text-slate-700,
    html[data-student-theme="dark"] .tb-main-card .text-slate-600 {
      color: #cbd5e1 !important;
    }
    html[data-student-theme="dark"] .tb-main-card .text-slate-500 {
      color: #93a4be !important;
    }
    html[data-student-theme="dark"] .tb-sub-back-btn,
    html[data-student-theme="dark"] .tb-view-seg,
    html[data-student-theme="dark"] .tb-pill-btn,
    html[data-student-theme="dark"] .tb-dropdown-trigger,
    html[data-student-theme="dark"] .tb-dropdown-menu,
    html[data-student-theme="dark"] #testbank-viewer-wrap:fullscreen .testbank-exit-fullscreen {
      background: #0c1220 !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
    }
    html[data-student-theme="dark"] .tb-view-seg button:not(.is-active),
    html[data-student-theme="dark"] .tb-dropdown-item:not(.is-active) {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .tb-dropdown-item:not(.is-active):hover,
    html[data-student-theme="dark"] .tb-pill-btn:hover,
    html[data-student-theme="dark"] .tb-dropdown-trigger:hover,
    html[data-student-theme="dark"] .tb-sub-back-btn:hover {
      background: #182236 !important;
      color: #93c5fd !important;
    }
  </style>
  <style>
    .student-protected {
      -webkit-user-select: none;
      -moz-user-select: none;
      -ms-user-select: none;
      user-select: none;
    }
    .student-protected ::selection {
      background: transparent;
    }
  </style>
</head>
<body class="font-sans antialiased student-protected">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full pb-8" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <!-- Flat header matching student_subject.php & student_lesson_viewer.php -->
    <section class="mb-6">
      <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">
          <?php echo h($subjectName); ?>
        </span>
        <a href="<?php echo htmlspecialchars($backUrl); ?>"
           class="tb-sub-back-btn"
           style="grid-column: 1; grid-row: 2; width: 2.5rem; height: 2.5rem;"
           aria-label="Back to subject"
           title="Back to subject">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <div style="grid-column: 2; grid-row: 2; min-width: 0;">
          <h1 class="tb-sub-title text-3xl sm:text-4xl font-extrabold m-0 tracking-tight inline-block" style="line-height: 1.12;">
            <?php echo h($title); ?>
          </h1>
        </div>
        <p class="text-sm sm:text-base text-slate-500 mt-1 mb-0" style="grid-column: 2; grid-row: 3;">
          <?php echo $description !== '' ? h(mb_substr($description, 0, 100)) . (mb_strlen($description) > 100 ? '...' : '') : h($overviewLabel) . ' &middot; View only'; ?>
        </p>
      </header>
    </section>

    <!-- Unified white card: toolbar header on right + viewer content below -->
    <div class="tb-main-card">
      <div class="tb-main-card__header">
        <div class="tb-view-toggle">
          <span class="tb-view-toggle__label hidden sm:inline">View</span>
          <div class="tb-view-seg">
            <?php if ($hasQuestion): ?>
              <a href="?id=<?php echo $id; ?>&subject_id=<?php echo $subjectId; ?>&view=questions" class="<?php echo $viewMode === 'questions' ? 'is-active' : ''; ?>"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Questions</a>
            <?php endif; ?>
            <?php if ($hasSolution): ?>
              <a href="?id=<?php echo $id; ?>&subject_id=<?php echo $subjectId; ?>&view=solutions" class="<?php echo $viewMode === 'solutions' ? 'is-active' : ''; ?>"><i class="bi bi-file-earmark-check" aria-hidden="true"></i> Answers</a>
            <?php endif; ?>
            <?php if ($hasQuestion && $hasSolution): ?>
              <a href="?id=<?php echo $id; ?>&subject_id=<?php echo $subjectId; ?>&view=split" class="<?php echo $viewMode === 'split' ? 'is-active' : ''; ?>"><i class="bi bi-layout-split" aria-hidden="true"></i> Split</a>
            <?php endif; ?>
          </div>
        </div>
        <button type="button" id="testbank-fullscreen-btn" class="tb-pill-btn" title="Full screen">
          <i class="bi bi-fullscreen" aria-hidden="true"></i> Full screen
        </button>
      </div>

      <div class="tb-main-card__body">
        <!-- Viewer content (can go full screen) -->
        <div id="testbank-viewer-wrap" class="relative overflow-hidden min-h-[60vh]">
          <div class="testbank-fs-header">
            <span class="testbank-fs-title"><?php echo h($title); ?></span>
            <button type="button" id="testbank-exit-fullscreen-btn" class="testbank-exit-fullscreen" title="Exit full screen"><i class="bi bi-fullscreen-exit"></i> Exit full screen</button>
          </div>
          <div class="testbank-fs-body">
          <?php if ($viewMode === 'split' && $hasQuestion && $hasSolution): ?>
            <div class="viewer-split">
              <div class="viewer-pane">
                <div class="viewer-pane__head"><i class="bi bi-file-earmark-text text-[#1F58C3]" aria-hidden="true"></i> Questions</div>
                <?php if ($questionExt === 'pdf'): ?>
                  <div id="tb-question-viewer" class="viewer-iframe bg-[#111827] flex items-center justify-center">
                    <div class="text-gray-200 text-sm">Loading questions...</div>
                  </div>
                <?php else: ?>
                  <iframe class="viewer-iframe" src="<?php echo $fileUrl('question'); ?>" title="Questions"></iframe>
                <?php endif; ?>
              </div>
              <div class="viewer-pane">
                <div class="viewer-pane__head"><i class="bi bi-file-earmark-check text-emerald-600" aria-hidden="true"></i> Answers</div>
                <?php if ($solutionExt === 'pdf'): ?>
                  <div id="tb-solution-viewer" class="viewer-iframe bg-[#111827] flex items-center justify-center">
                    <div class="text-gray-200 text-sm">Loading answers...</div>
                  </div>
                <?php else: ?>
                  <iframe class="viewer-iframe" src="<?php echo $fileUrl('solution'); ?>" title="Answers"></iframe>
                <?php endif; ?>
              </div>
            </div>
          <?php elseif ($viewMode === 'questions' && $hasQuestion): ?>
            <div class="viewer-pane" style="min-height: 65vh;">
              <?php if ($questionExt === 'pdf'): ?>
                <div id="tb-question-viewer" class="viewer-iframe bg-[#111827] flex items-center justify-center" style="min-height: 64vh;">
                  <div class="text-gray-200 text-sm">Loading questions...</div>
                </div>
              <?php else: ?>
                <iframe class="viewer-iframe" src="<?php echo $fileUrl('question'); ?>" title="Questions" style="min-height: 64vh;"></iframe>
              <?php endif; ?>
            </div>
          <?php elseif ($viewMode === 'solutions' && $hasSolution): ?>
            <div class="viewer-pane" style="min-height: 65vh;">
              <?php if ($solutionExt === 'pdf'): ?>
                <div id="tb-solution-viewer" class="viewer-iframe bg-[#111827] flex items-center justify-center" style="min-height: 64vh;">
                  <div class="text-gray-200 text-sm">Loading answers...</div>
                </div>
              <?php else: ?>
                <iframe class="viewer-iframe" src="<?php echo $fileUrl('solution'); ?>" title="Answers" style="min-height: 64vh;"></iframe>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div id="testbankSecurityBanner" class="fixed bottom-4 left-1/2 -translate-x-1/2 z-[1200] hidden px-4 py-2 rounded-full bg-[#143D59] text-white text-sm shadow-lg">
    <i class="bi bi-shield-lock mr-2"></i> Screen activity detected. This action is not allowed.
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.2.67/pdf.min.js" integrity="sha512-w0dUYihsxAMpL7AQLEKUp8NRhdZwvp7CDv+/PiSu9yyet3vaea2g7f3CiC1pydG00zsVfCuuXNVPLYp5Xz9s5g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
  <script>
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
  </script>
  <script>
  (function() {
    var wrap = document.getElementById('testbank-viewer-wrap');
    var btn = document.getElementById('testbank-fullscreen-btn');
    var exitBtn = document.getElementById('testbank-exit-fullscreen-btn');
    if (wrap && btn) {
      btn.addEventListener('click', function() {
        if (!document.fullscreenElement) {
          wrap.requestFullscreen ? wrap.requestFullscreen() : (wrap.webkitRequestFullscreen && wrap.webkitRequestFullscreen());
        }
      });
    }
    if (wrap && exitBtn) {
      exitBtn.addEventListener('click', function() {
        if (document.fullscreenElement) {
          document.exitFullscreen ? document.exitFullscreen() : (document.webkitExitFullscreen && document.webkitExitFullscreen());
        }
      });
    }
    document.addEventListener('fullscreenchange', function() {
      if (btn) btn.style.visibility = document.fullscreenElement ? 'hidden' : 'visible';
    });
    document.addEventListener('webkitfullscreenchange', function() {
      if (btn) btn.style.visibility = document.webkitFullscreenElement ? 'hidden' : 'visible';
    });

    function preventPrintSave() {
      document.addEventListener('contextmenu', function(e) { e.preventDefault(); return false; }, true);
      window.addEventListener('keydown', function(e) {
        var ctrl = (navigator.platform || '').toUpperCase().indexOf('MAC') >= 0 ? e.metaKey : e.ctrlKey;
        if (ctrl && (e.key === 'p' || e.key === 'P' || e.key === 's' || e.key === 'S')) {
          e.preventDefault();
          e.stopPropagation();
          alert('Printing and saving are disabled.');
          return false;
        }
      }, true);
      window.addEventListener('beforeprint', function(e) { e.preventDefault(); }, true);
      window.print = function() { alert('Printing is disabled.'); };
    }
    preventPrintSave();
    var iframes = document.querySelectorAll('.viewer-iframe');
    iframes.forEach(function(fr) {
      fr.addEventListener('load', function() {
        try {
          var doc = fr.contentDocument || fr.contentWindow.document;
          if (doc) {
            doc.addEventListener('contextmenu', function(e) { e.preventDefault(); return false; }, true);
          }
        } catch (e) {}
      });
    });

    // PDF.js rendering for PDFs (canvas-only, no text layer)
    function renderPdfInto(containerId, url) {
      var container = document.getElementById(containerId);
      if (!container) return;
      // If PDF.js is not available (e.g., offline / CDN blocked), fall back to normal iframe
      if (!window['pdfjsLib']) {
        container.innerHTML =
          '<iframe class="w-full h-full border-0" src="' + url +
          '" title="Document"></iframe>';
        return;
      }
      container.innerHTML = '';
      container.style.overflow = 'auto';
      container.style.background = '#111827';
      var loading = document.createElement('div');
      loading.className = 'text-gray-200 text-sm py-4 text-center';
      loading.textContent = 'Loading...';
      container.appendChild(loading);
      pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/4.2.67/pdf.worker.min.js';
      var loadingTask = pdfjsLib.getDocument(url);
      loadingTask.promise.then(function(pdf) {
        container.removeChild(loading);
        var pageCount = pdf.numPages;
        for (var pageNum = 1; pageNum <= pageCount; pageNum++) {
          (function(num) {
            pdf.getPage(num).then(function(page) {
              var viewport = page.getViewport({ scale: 1.2 });
              var canvas = document.createElement('canvas');
              canvas.style.display = 'block';
              canvas.style.margin = '0 auto 12px auto';
              var context = canvas.getContext('2d');
              canvas.height = viewport.height;
              canvas.width = viewport.width;
              container.appendChild(canvas);
              var renderContext = { canvasContext: context, viewport: viewport };
              page.render(renderContext);
            });
          })(pageNum);
        }
      }).catch(function() {
        container.innerHTML = '<div class="text-gray-200 text-sm py-4 text-center">Unable to load document.</div>';
      });
    }

    // Auto-init PDF.js viewers when containers exist
    var qViewer = document.getElementById('tb-question-viewer');
    if (qViewer) {
      renderPdfInto('tb-question-viewer', '<?php echo $fileUrl('question'); ?>');
    }
    var sViewer = document.getElementById('tb-solution-viewer');
    if (sViewer) {
      renderPdfInto('tb-solution-viewer', '<?php echo $fileUrl('solution'); ?>');
    }

    // Screen activity protection: show banner on tab switch / blur
    var secBanner = document.getElementById('testbankSecurityBanner');
    function showBanner() {
      if (!secBanner) return;
      secBanner.classList.remove('hidden');
      clearTimeout(secBanner._hideTimer);
      secBanner._hideTimer = setTimeout(function() {
        secBanner.classList.add('hidden');
      }, 4000);
    }
    document.addEventListener('visibilitychange', function() {
      if (document.hidden) showBanner();
    });
    window.addEventListener('blur', showBanner);
  })();
  </script>
</main>
</div>
<?php
$studentActivityBoot = [
    'event_type' => 'test_bank_open',
    'page_key' => 'student_test_bank_viewer',
    'page_title' => $pageTitle ?? 'Test Bank',
    'subject_id' => (int) ($subjectId ?? 0),
];
include __DIR__ . '/includes/student_activity_boot.php';
?>
</body>
</html>
