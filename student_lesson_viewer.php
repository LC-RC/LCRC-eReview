<?php
/**
 * Full-page Lesson Materials viewer (videos + handouts). Same flow as Test Bank: list on subject, open here on click.
 */
require_once 'auth.php';
require_once __DIR__ . '/includes/student_content_access.php';
require_once __DIR__ . '/includes/lesson_video_embed.php';
require_once __DIR__ . '/includes/student_activity.php';
require_once __DIR__ . '/includes/student_cpa_review.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$lessonId = (int)($_GET['lesson_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? 0);
if ($lessonId <= 0) {
    header('Location: student_subjects');
    exit;
}

$stmt = mysqli_prepare($conn, "SELECT l.lesson_id, l.title, l.subject_id, s.subject_name FROM lessons l JOIN subjects s ON s.subject_id = l.subject_id WHERE l.lesson_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $lessonId);
mysqli_stmt_execute($stmt);
$lesson = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if (!$lesson) {
    $_SESSION['error'] = 'Lesson not found.';
    header('Location: student_subjects');
    exit;
}
$subjectId = $subjectId > 0 ? $subjectId : (int)$lesson['subject_id'];

$userId = getCurrentUserId();
if (!sca_has_access($conn, (int)$userId, 'lesson', $lessonId)) {
    $_SESSION['error'] = SCA_DENIED_MESSAGE;
    header('Location: student_subject?subject_id=' . (int)$subjectId);
    exit;
}

student_cpa_review_ensure_schema($conn);
$cpaCsrf = generateCSRFToken();
$lessonBookmarked = student_cpa_bookmark_has($conn, (int) $userId, 'lesson', $lessonId);
$lessonViewerUrl = 'student_lesson_viewer?lesson_id=' . (int) $lessonId . '&subject_id=' . (int) $subjectId;

$videosResult = mysqli_query($conn, "SELECT video_id, video_title, video_url FROM lesson_videos WHERE lesson_id = " . (int)$lessonId . " ORDER BY video_id ASC");
$handoutsResult = mysqli_query($conn, "SELECT handout_id, handout_title, file_path, file_name, file_size, allow_download FROM lesson_handouts WHERE lesson_id = " . (int)$lessonId . " ORDER BY handout_id DESC");

$handouts = [];
if ($handoutsResult) while ($h = mysqli_fetch_assoc($handoutsResult)) $handouts[] = $h;
$firstHandoutId = (count($handouts) > 0 && !empty($handouts[0]['handout_id'])) ? (int)$handouts[0]['handout_id'] : '';

$selectedVideoId = (int)($_GET['video'] ?? 0);
$videos = [];
while ($videosResult && ($row = mysqli_fetch_assoc($videosResult))) {
    $videos[] = $row;
}
$selectedVideo = null;
if ($selectedVideoId > 0) {
    foreach ($videos as $v) {
        if ((int)$v['video_id'] === $selectedVideoId) {
            $selectedVideo = $v;
            break;
        }
    }
}
if (!$selectedVideo && count($videos) > 0) {
    $selectedVideo = $videos[0];
}

$videoIds = [];
foreach ($videos as $vRow) {
    $videoIds[] = (int) ($vRow['video_id'] ?? 0);
}
$progressMap = student_activity_get_progress_map($conn, (int) $userId, $videoIds);
$selectedResumeSec = 0.0;
$selectedProgress = null;
if ($selectedVideo) {
    $selectedProgress = $progressMap[(int) $selectedVideo['video_id']] ?? null;
    if (is_array($selectedProgress)) {
        $selectedResumeSec = student_activity_resume_seconds($selectedProgress);
    }
}

$lessonTitle = $lesson['title'] ?: 'Lesson';
$backUrl = $subjectId > 0 ? 'student_subject?subject_id=' . $subjectId . '#materials' : 'student_subjects';
$pageTitle = $lessonTitle . ' - Materials';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    .student-shell-page { background: transparent; min-height: 100%; }
    html[data-student-theme="light"] .student-shell-page {
      background: linear-gradient(180deg, #eef5fc 0%, #e4f0fa 45%, #ebf4fc 100%);
    }
    .student-hero {
      border-radius: 0.75rem;
      border: 1px solid rgba(255,255,255,0.28);
      background: linear-gradient(130deg, #1665A0 0%, #145a8f 38%, #143D59 100%);
      box-shadow: 0 14px 34px -20px rgba(20, 61, 89, 0.85), inset 0 1px 0 rgba(255,255,255,0.22);
    }
    html[data-student-theme="dark"] .student-hero {
      border-color: var(--student-border, rgba(148, 183, 255, 0.14));
      background:
        radial-gradient(ellipse 70% 80% at 100% 0%, rgba(242, 176, 30, 0.16), transparent 55%),
        radial-gradient(ellipse 60% 70% at 0% 100%, rgba(59, 159, 217, 0.18), transparent 50%),
        linear-gradient(130deg, rgba(16, 24, 40, 0.92) 0%, rgba(10, 16, 28, 0.95) 100%);
      box-shadow: var(--student-shadow-lg), inset 0 1px 0 rgba(255, 255, 255, 0.08);
    }
    .dash-anim { opacity: 0; transform: translateY(10px); animation: dashFadeUp .55s ease-out forwards; }
    .delay-1 { animation-delay: .05s; } .delay-2 { animation-delay: .12s; } .delay-3 { animation-delay: .18s; }
    @keyframes dashFadeUp { to { opacity: 1; transform: translateY(0); } }
    .lesson-viewer-page .rounded-2xl { border-radius: 0.75rem !important; }
    .lesson-viewer-page .rounded-xl { border-radius: 0.625rem !important; }
    .lesson-viewer-page .rounded-lg { border-radius: 0.5rem !important; }
    .video-embed { aspect-ratio: 16/9; width: 100%; border: 0; border-radius: 12px; background: #000; }
    .lesson-split-container { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; min-height: 65vh; }
    @media (max-width: 900px) {
      .lesson-split-container { grid-template-columns: 1fr; min-height: auto; }
    }
    .lesson-split-pane { display: flex; flex-direction: column; min-height: 0; overflow: hidden; background: var(--student-glass-strong, #fff); border: 1px solid var(--student-border, rgba(22, 101, 160, 0.2)); border-radius: 12px; box-shadow: var(--student-shadow, 0 2px 8px rgba(20,61,89,0.08)); color: var(--student-text, inherit); }
    .lesson-split-pane iframe { flex: 1; width: 100%; min-height: 400px; border: 0; border-radius: 0 0 12px 12px; }
    @media (max-width: 768px) {
      .lesson-viewer-title-card { padding: 1rem !important; flex-direction: column; align-items: flex-start !important; gap: 0.75rem !important; }
      .lesson-viewer-title-card .lesson-viewer-title-block h1 { font-size: 1.125rem !important; }
      .lesson-view-row { flex-direction: column; align-items: stretch !important; }
      #lesson-fullscreen-btn { width: 100%; justify-content: center; }
      #lesson-viewer-wrap { min-height: 50vh !important; }
    }
    @media (max-width: 480px) {
      #lesson-viewer-wrap:fullscreen .lesson-fs-header,
      #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-header { padding: 0.5rem 0.75rem; flex-wrap: wrap; gap: 0.5rem; }
      #lesson-viewer-wrap:fullscreen .lesson-fs-header .lesson-fs-title,
      #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-header .lesson-fs-title { font-size: 0.8125rem; max-width: 60vw; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
      #lesson-viewer-wrap:fullscreen .lesson-exit-fullscreen,
      #lesson-viewer-wrap:-webkit-full-screen .lesson-exit-fullscreen { padding: 0.4rem 0.75rem; font-size: 0.8125rem; }
    }
    /* Full screen: header + content like Test Bank */
    #lesson-viewer-wrap { display: flex; flex-direction: column; min-height: 60vh; background: transparent; border: none; border-radius: 12px; overflow: visible; box-shadow: none; }
    #lesson-viewer-wrap .lesson-fs-header { display: none; }
    #lesson-viewer-wrap:fullscreen,
    #lesson-viewer-wrap:-webkit-full-screen { display: flex; flex-direction: column; background: #ffffff; padding: 0; min-height: 0; }
    #lesson-viewer-wrap:fullscreen .lesson-fs-header,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-header { display: flex; align-items: center; justify-content: space-between; flex-shrink: 0; padding: 0.85rem 1.5rem; background: #ffffff; border-bottom: 1px solid #e2e8f0; }
    #lesson-viewer-wrap:fullscreen .lesson-fs-header .lesson-fs-title,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-header .lesson-fs-title { color: #0f172a; font-size: 0.95rem; font-weight: 700; }
    #lesson-viewer-wrap:fullscreen .lesson-fs-body,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-body { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 1.25rem 1.5rem; background: #ffffff; overflow: auto; }
    #lesson-viewer-wrap:fullscreen .lesson-split-container,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-split-container { flex: 1; min-height: 0; display: grid; }
    #lesson-viewer-wrap:fullscreen .lesson-split-pane,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-split-pane { min-height: 0; }
    #lesson-viewer-wrap .lesson-exit-fullscreen { display: none; }
    #lesson-viewer-wrap:fullscreen .lesson-exit-fullscreen,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-exit-fullscreen { display: inline-flex; align-items: center; gap: 0.4rem; height: 36px; padding: 0 0.9rem; font-size: 0.8rem; font-weight: 600; color: #334155; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 9999px; cursor: pointer; transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease; }
    #lesson-viewer-wrap:fullscreen .lesson-exit-fullscreen:hover,
    #lesson-viewer-wrap:-webkit-full-screen .lesson-exit-fullscreen:hover { border-color: #94a3b8; color: #1F58C3; background: #f8fafc; }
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
    .lesson-viewer-page .student-dashboard-page {
      padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem !important;
      background: #ffffff !important;
    }
    .lesson-sub-back-btn {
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
    .lesson-sub-back-btn:hover {
      border-color: #1F58C3;
      color: #1F58C3;
      background: #f8fafc;
    }
    .lesson-sub-title {
      background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }
    .lesson-normal-side-col {
      display: grid;
      grid-template-rows: minmax(0, 1fr) minmax(0, 1fr);
      gap: 1rem;
      min-height: 460px;
    }
    @media (min-width: 1024px) {
      .lesson-normal-grid {
        align-items: stretch;
      }
      .lesson-normal-side-wrap {
        position: relative;
        min-height: 100%;
      }
      .lesson-normal-side-col {
        position: absolute;
        inset: 0;
        min-height: 0;
      }
    }
    .lesson-side-pane {
      display: flex;
      flex-direction: column;
      min-height: 0;
      overflow: hidden;
    }
    .lesson-side-pane__body {
      flex: 1 1 0%;
      min-height: 0;
      overflow-y: auto;
    }
    /* Unified white card shell matching Materials/Quizzes tab panel */
    .lesson-main-card {
      background: #ffffff;
      border: 1px solid #e2e8f0;
      border-radius: 16px;
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
      overflow: hidden;
    }
    .lesson-main-card__header {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: flex-end;
      gap: 0.65rem 0.85rem;
      padding: 0.9rem 1.5rem;
      border-bottom: 1px solid #e2e8f0;
      background: #ffffff;
    }
    .lesson-main-card__body {
      padding: 1.25rem 1.5rem 1.5rem;
      background: #ffffff;
    }
    .lesson-view-toggle {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }
    .lesson-view-toggle__label {
      font-size: 0.72rem;
      font-weight: 700;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: #64748b;
    }
    .lesson-view-seg {
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      height: 36px;
      padding: 2px;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
    }
    .lesson-view-seg button {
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
      cursor: pointer;
      transition: background 0.15s ease, color 0.15s ease;
    }
    .lesson-view-seg button:hover:not(.is-active) {
      color: #1F58C3;
    }
    .lesson-view-seg button.is-active {
      background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
      color: #ffffff;
      box-shadow: 0 2px 6px rgba(217, 119, 6, 0.25);
    }
    .lesson-pill-btn {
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
    .lesson-pill-btn:hover {
      border-color: #94a3b8;
      color: #1F58C3;
      background: #f8fafc;
    }
    .lesson-pill-btn.is-active {
      border-color: #1F58C3;
      background: #eff6ff;
      color: #1F58C3;
    }
    /* Custom pill dropdown + rounded submenu matching student_subject.php */
    .lesson-dropdown {
      position: relative;
    }
    .lesson-dropdown-trigger {
      display: inline-flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      height: 36px;
      padding: 0 0.9rem;
      border-radius: 9999px;
      border: 1px solid #cbd5e1;
      background: #ffffff;
      color: #334155;
      font-size: 0.8rem;
      font-weight: 600;
      cursor: pointer;
      transition: border-color 0.15s ease, color 0.15s ease, background 0.15s ease;
    }
    .lesson-dropdown-trigger:hover {
      border-color: #94a3b8;
      color: #1F58C3;
    }
    .lesson-dropdown-trigger--wide {
      width: 100%;
    }
    .lesson-dropdown-caret {
      font-size: 0.7rem;
      flex-shrink: 0;
      transition: transform 0.15s ease;
    }
    .lesson-dropdown-caret.is-open {
      transform: rotate(180deg);
    }
    .lesson-dropdown-menu {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      z-index: 50;
      min-width: 220px;
      max-width: 360px;
      max-height: 280px;
      overflow-y: auto;
      padding: 0.4rem;
      border-radius: 12px;
      border: 1px solid #e2e8f0;
      background: #ffffff;
      box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
      display: flex;
      flex-direction: column;
      gap: 0.2rem;
    }
    .lesson-dropdown-item {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      width: 100%;
      padding: 0.5rem 0.7rem;
      border-radius: 8px;
      border: 0;
      background: transparent;
      color: #334155;
      font-size: 0.8rem;
      font-weight: 600;
      text-align: left;
      text-decoration: none;
      cursor: pointer;
      transition: background 0.12s ease, color 0.12s ease;
    }
    .lesson-dropdown-item:hover {
      background: #f8fafc;
      color: #1F58C3;
    }
    .lesson-dropdown-item.is-active {
      background: #1F58C3;
      color: #ffffff;
    }
    .lesson-split-pane iframe,
    .lesson-split-pane video,
    .lesson-split-pane .aspect-video {
      border-radius: 0.75rem !important;
      overflow: hidden !important;
    }
    html[data-student-theme="dark"] .lesson-main-card,
    html[data-student-theme="dark"] .lesson-main-card__header,
    html[data-student-theme="dark"] .lesson-main-card__body,
    html[data-student-theme="dark"] #lesson-viewer-wrap:fullscreen,
    html[data-student-theme="dark"] #lesson-viewer-wrap:-webkit-full-screen,
    html[data-student-theme="dark"] #lesson-viewer-wrap:fullscreen .lesson-fs-header,
    html[data-student-theme="dark"] #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-header,
    html[data-student-theme="dark"] #lesson-viewer-wrap:fullscreen .lesson-fs-body,
    html[data-student-theme="dark"] #lesson-viewer-wrap:-webkit-full-screen .lesson-fs-body {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      border-radius: 16px;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .lesson-main-card .bg-white,
    html[data-student-theme="dark"] #lesson-viewer-wrap .bg-white {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .lesson-main-card .border-slate-200,
    html[data-student-theme="dark"] #lesson-viewer-wrap .border-slate-200 {
      border-color: rgba(148, 183, 255, 0.16) !important;
    }
    html[data-student-theme="dark"] .lesson-main-card .text-slate-900,
    html[data-student-theme="dark"] .lesson-main-card .text-slate-800,
    html[data-student-theme="dark"] #lesson-viewer-wrap .text-slate-900,
    html[data-student-theme="dark"] #lesson-viewer-wrap .text-slate-800,
    html[data-student-theme="dark"] #lesson-viewer-wrap:fullscreen .lesson-fs-title {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .lesson-main-card .text-slate-700,
    html[data-student-theme="dark"] .lesson-main-card .text-slate-600,
    html[data-student-theme="dark"] #lesson-viewer-wrap .text-slate-700,
    html[data-student-theme="dark"] #lesson-viewer-wrap .text-slate-600 {
      color: #cbd5e1 !important;
    }
    html[data-student-theme="dark"] #cpa-note-title,
    html[data-student-theme="dark"] #cpa-note-content,
    html[data-student-theme="dark"] #cpa-note-tags,
    html[data-student-theme="dark"] #cpa-note-starred {
      background: #0c1220 !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .lesson-main-card .text-slate-500,
    html[data-student-theme="dark"] #lesson-viewer-wrap .text-slate-500,
    html[data-student-theme="dark"] .lesson-view-toggle__label,
    html[data-student-theme="dark"] .lesson-dropdown-caret {
      color: #93a4be !important;
    }
    html[data-student-theme="dark"] .lesson-sub-back-btn,
    html[data-student-theme="dark"] .lesson-view-seg,
    html[data-student-theme="dark"] .lesson-pill-btn,
    html[data-student-theme="dark"] .lesson-dropdown-trigger,
    html[data-student-theme="dark"] .lesson-dropdown-menu,
    html[data-student-theme="dark"] #lesson-viewer-wrap:fullscreen .lesson-exit-fullscreen {
      background: #0c1220 !important;
      color: #f1f5fb !important;
      border-color: rgba(148, 183, 255, 0.22) !important;
    }
    html[data-student-theme="dark"] .lesson-view-seg button:not(.is-active),
    html[data-student-theme="dark"] .lesson-dropdown-item:not(.is-active) {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .lesson-dropdown-item:not(.is-active):hover,
    html[data-student-theme="dark"] .lesson-pill-btn:hover,
    html[data-student-theme="dark"] .lesson-dropdown-trigger:hover,
    html[data-student-theme="dark"] .lesson-sub-back-btn:hover {
      background: #182236 !important;
      color: #93c5fd !important;
    }
  </style>
  <?php require __DIR__ . '/includes/components/cpa_review_styles.php'; ?>
  <style>
    .dash-anim { animation: none !important; opacity: 1 !important; transform: none !important; }
    @media (max-width: 640px) {
      .lesson-viewer-page .student-dashboard-page { padding-left: 0.75rem; padding-right: 0.75rem; }
      .lesson-viewer-page header h1 { font-size: 1.45rem !important; line-height: 1.18 !important; word-break: break-word; }
      .lesson-main-card__header {
        padding: 0.75rem 0.9rem !important;
        justify-content: flex-start !important;
        gap: 0.5rem !important;
      }
      .lesson-main-card__body {
        padding: 0.85rem 0.9rem 1rem !important;
      }
      .lesson-view-toggle {
        flex-wrap: wrap;
        gap: 0.35rem;
      }
      .lesson-pill-btn {
        height: 34px;
        padding: 0 0.7rem;
        font-size: 0.76rem;
      }
      .lesson-split-container {
        grid-template-columns: 1fr !important;
        gap: 0.85rem !important;
      }
      .lesson-normal-side-col {
        min-height: auto;
        grid-template-rows: auto auto;
      }
      .lesson-dropdown-menu {
        max-width: calc(100vw - 2rem);
      }
    }
  </style>
</head>
<body class="font-sans antialiased student-protected lesson-viewer-page student-shell-page" x-data="{ viewMode: 'normal', selectedHandoutId: '<?php echo $firstHandoutId; ?>' }">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full pb-8" x-data>
    <!-- Flat header matching student_subject.php -->
    <section class="mb-6 dash-anim delay-1">
      <header style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center;">
        <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">
          <?php echo h($lesson['subject_name'] ?? 'Material'); ?>
        </span>
        <a href="<?php echo htmlspecialchars($backUrl); ?>"
           class="lesson-sub-back-btn"
           style="grid-column: 1; grid-row: 2; width: 2.5rem; height: 2.5rem;"
           aria-label="Back to subject"
           title="Back to subject">
          <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
        </a>
        <div style="grid-column: 2; grid-row: 2; min-width: 0;">
          <h1 class="lesson-sub-title text-3xl sm:text-4xl font-extrabold m-0 tracking-tight inline-block" style="line-height: 1.12;">
            <?php echo h($lessonTitle); ?>
          </h1>
        </div>
        <p class="text-sm sm:text-base text-slate-500 mt-1 mb-0" style="grid-column: 2; grid-row: 3;">Videos and handouts</p>
      </header>
    </section>

    <!-- Unified white card: header controls on right + viewer grid below -->
    <div class="lesson-main-card dash-anim delay-2" style="overflow: visible;">
      <div class="lesson-main-card__header" style="justify-content: space-between;">
        <!-- Split-screen playlist dropdown on left (expands to fill available width) -->
        <div x-show="viewMode === 'split'" x-cloak class="lesson-dropdown" x-data="{ plOpen: false }" @click.outside="plOpen = false" style="flex: 1 1 220px; min-width: 0;">
          <button type="button"
                  class="lesson-dropdown-trigger lesson-dropdown-trigger--wide"
                  @click="plOpen = !plOpen"
                  :aria-expanded="plOpen"
                  aria-haspopup="true">
            <span class="inline-flex items-center gap-2 min-w-0 truncate">
              <i class="bi bi-list text-[#1F58C3] shrink-0" aria-hidden="true"></i>
              <span class="truncate"><?php echo h($selectedVideo ? ($selectedVideo['video_title'] ?: 'Untitled Video') : 'Select video...'); ?></span>
            </span>
            <i class="bi bi-chevron-down lesson-dropdown-caret" :class="plOpen ? 'is-open' : ''" aria-hidden="true"></i>
          </button>
          <div class="lesson-dropdown-menu" style="width: 100%; max-width: none;" x-show="plOpen" x-cloak x-transition.opacity.duration.150ms role="menu">
            <?php foreach ($videos as $v):
              $vid = (int) $v['video_id'];
              $isActive = $selectedVideo && $vid === (int) $selectedVideo['video_id'];
              $vp = $progressMap[$vid] ?? null;
              $vpPct = is_array($vp) ? (float) ($vp['percent'] ?? 0) : 0.0;
            ?>
              <a href="student_lesson_viewer?lesson_id=<?php echo (int)$lessonId; ?>&subject_id=<?php echo (int)$subjectId; ?>&video=<?php echo $vid; ?>"
                 class="lesson-dropdown-item <?php echo $isActive ? 'is-active' : ''; ?>"
                 role="menuitem">
                <span class="truncate"><?php echo h($v['video_title'] ?: 'Untitled Video'); ?></span>
                <?php if ($vpPct > 0): ?>
                  <span class="text-xs opacity-80 shrink-0"><?php echo h(number_format($vpPct, 0)); ?>%</span>
                <?php endif; ?>
              </a>
            <?php endforeach; ?>
            <?php if (count($videos) === 0): ?>
              <div class="px-3 py-2 text-xs text-slate-400">No videos</div>
            <?php endif; ?>
          </div>
        </div>
        <div x-show="viewMode !== 'split'" style="flex: 1 1 auto;"></div>
        <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 0.65rem 0.85rem;">
        <div class="lesson-view-toggle" role="group" aria-label="Viewer layout">
          <span class="lesson-view-toggle__label">View</span>
          <div class="lesson-view-seg">
            <button type="button" @click="viewMode = 'normal'" :class="viewMode === 'normal' ? 'is-active' : ''" :aria-pressed="viewMode === 'normal'">
              <i class="bi bi-layout-split" aria-hidden="true"></i><span>Normal</span>
            </button>
            <button type="button" @click="viewMode = 'split'" :class="viewMode === 'split' ? 'is-active' : ''" :aria-pressed="viewMode === 'split'">
              <i class="bi bi-columns-gap" aria-hidden="true"></i><span>Split screen</span>
            </button>
          </div>
        </div>
        <button type="button" class="lesson-pill-btn" data-cpa-action="open_note_modal" title="Add note">
          <i class="bi bi-journal-plus" aria-hidden="true"></i><span>Add Note</span>
        </button>
        <button type="button" class="lesson-pill-btn <?php echo $lessonBookmarked ? 'is-active' : ''; ?>"
          data-cpa-action="bookmark_toggle"
          data-item-type="lesson"
          data-item-id="<?php echo (int) $lessonId; ?>"
          data-title="<?php echo h($lesson['title'] ?? 'Lesson'); ?>"
          data-url="<?php echo h($lessonViewerUrl); ?>"
          data-subject-id="<?php echo (int) $subjectId; ?>"
          data-lesson-id="<?php echo (int) $lessonId; ?>"
          aria-pressed="<?php echo $lessonBookmarked ? 'true' : 'false'; ?>">
          <i class="bi bi-bookmark<?php echo $lessonBookmarked ? '-fill' : ''; ?>" aria-hidden="true"></i>
          <span data-cpa-label><?php echo $lessonBookmarked ? 'Bookmarked' : 'Bookmark'; ?></span>
        </button>
        <button type="button" class="lesson-pill-btn" data-cpa-action="open_concept_modal" title="Save important concept">
          <i class="bi bi-star" aria-hidden="true"></i><span>Important</span>
        </button>
        <button type="button" id="lesson-fullscreen-btn" class="lesson-pill-btn" title="Full screen">
          <i class="bi bi-fullscreen" aria-hidden="true"></i><span>Full screen</span>
        </button>
        </div>
      </div>

      <div class="lesson-main-card__body">
    <!-- Viewer content (can go full screen like Test Bank) -->
    <div id="lesson-viewer-wrap">
      <div class="lesson-fs-header">
        <span class="lesson-fs-title"><?php echo h($lessonTitle); ?></span>
        <button type="button" id="lesson-exit-fullscreen-btn" class="lesson-exit-fullscreen" title="Exit full screen"><i class="bi bi-fullscreen-exit"></i> Exit full screen</button>
      </div>
      <div class="lesson-fs-body">
    <!-- Split screen: video left (same clean UI as normal), handout right -->
    <div x-show="viewMode === 'split'" x-cloak class="lesson-split-container">
      <div class="lesson-split-pane bg-white border border-slate-200 rounded-2xl overflow-hidden">
        <div class="flex-1 min-h-0 p-4 flex flex-col bg-white">
          <?php if ($selectedVideo): ?>
            <?php ereview_render_lesson_video_player($selectedVideo, $selectedResumeSec); ?>
          <?php else: ?>
            <div class="flex-1 flex items-center justify-center text-slate-400"><i class="bi bi-play-circle text-4xl block mb-2"></i><p>No video</p></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="lesson-split-pane bg-white border border-slate-200 rounded-2xl" style="overflow: visible;">
        <div class="px-4 py-2.5 border-b border-slate-200 bg-white rounded-t-2xl flex items-center gap-3">
          <span class="text-sm font-semibold text-slate-800 flex items-center gap-2 shrink-0"><i class="bi bi-file-earmark-pdf text-[#1F58C3]"></i> Handout</span>
          <div class="lesson-dropdown" style="flex: 1 1 0%; min-width: 0;" x-data="{ hoOpen: false, hoLabel: '<?php echo h(count($handouts) > 0 ? ($handouts[0]['handout_title'] ?: 'Untitled Handout') : 'Select handout...'); ?>' }" @click.outside="hoOpen = false">
            <button type="button"
                    class="lesson-dropdown-trigger lesson-dropdown-trigger--wide"
                    @click="hoOpen = !hoOpen"
                    :aria-expanded="hoOpen"
                    aria-haspopup="true">
              <span class="truncate" x-text="selectedHandoutId ? hoLabel : 'Select handout...'"></span>
              <i class="bi bi-chevron-down lesson-dropdown-caret" :class="hoOpen ? 'is-open' : ''" aria-hidden="true"></i>
            </button>
            <div class="lesson-dropdown-menu" style="width: 100%; max-width: none;" x-show="hoOpen" x-cloak x-transition.opacity.duration.150ms role="menu">
              <?php if (count($handouts) === 0): ?>
                <div class="px-3 py-2 text-xs text-slate-400">No handouts available</div>
              <?php else: ?>
                <?php foreach ($handouts as $h):
                  $hid = (int)$h['handout_id'];
                  $htitle = $h['handout_title'] ?: 'Untitled Handout';
                ?>
                  <button type="button"
                          class="lesson-dropdown-item"
                          :class="String(selectedHandoutId) === '<?php echo $hid; ?>' ? 'is-active' : ''"
                          @click="selectedHandoutId = '<?php echo $hid; ?>'; hoLabel = <?php echo htmlspecialchars(json_encode($htitle), ENT_QUOTES, 'UTF-8'); ?>; hoOpen = false">
                    <span class="truncate"><?php echo h($htitle); ?></span>
                  </button>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
        <div class="flex-1 min-h-0 relative bg-white rounded-b-2xl overflow-hidden">
          <iframe x-show="selectedHandoutId" :src="selectedHandoutId ? ('handout_viewer?handout_id=' + selectedHandoutId) : ''" class="absolute inset-0 w-full h-full border-0 rounded-b-xl" title="Handout"></iframe>
          <div x-show="!selectedHandoutId" class="absolute inset-0 flex items-center justify-center flex-col text-slate-400 bg-white">
            <i class="bi bi-file-earmark-pdf text-4xl block mb-2"></i>
            <p>Select a handout to view</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Normal view: 2 columns (video lecture left; playlist + handouts equally split right, same height) -->
    <div x-show="viewMode === 'normal'" class="lesson-normal-grid grid grid-cols-1 lg:grid-cols-12 gap-4 sm:gap-5">
      <!-- Column 1: Main video lecture -->
      <div class="lg:col-span-8 flex flex-col">
        <div class="flex-1 flex flex-col rounded-2xl border border-slate-200 overflow-hidden bg-white">
          <div class="p-4 bg-white flex-1 flex flex-col">
            <?php if ($selectedVideo): ?>
              <?php if ($selectedResumeSec > 0): ?>
                <div id="video-resume-banner" class="mb-3 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-sm text-slate-700 flex flex-wrap items-center justify-between gap-2">
                  <span>
                    <i class="bi bi-skip-forward-circle text-[#1F58C3]"></i>
                    Continue from <strong><?php echo h(student_activity_format_duration($selectedResumeSec)); ?></strong>
                    <?php if (!empty($selectedProgress['percent'])): ?>
                      (<?php echo h(number_format((float) $selectedProgress['percent'], 0)); ?>% watched)
                    <?php endif; ?>
                  </span>
                  <button type="button" id="video-resume-restart" class="text-xs font-semibold underline opacity-80 hover:opacity-100">Start from beginning</button>
                </div>
              <?php elseif (is_array($selectedProgress) && (float) ($selectedProgress['percent'] ?? 0) >= 95): ?>
                <div class="mb-3 rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
                  <i class="bi bi-check-circle"></i> You finished this video previously.
                </div>
              <?php endif; ?>
              <?php ereview_render_lesson_video_player($selectedVideo, $selectedResumeSec); ?>
            <?php else: ?>
              <div class="text-center text-slate-400 py-12">
                <i class="bi bi-play-circle text-4xl block mb-2"></i>
                <p class="mt-2 mb-0">No videos for this lesson yet.</p>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Column 2: 2 equal rows — Playlist (top) & Handouts (bottom), locked to video column height -->
      <div class="lg:col-span-4 lesson-normal-side-wrap">
        <div class="lesson-normal-side-col">
          <!-- Row 1: Playlist -->
          <div class="lesson-side-pane rounded-2xl border border-slate-200 bg-white">
            <div class="px-4 py-3 border-b border-slate-200 bg-white font-semibold text-slate-800 flex items-center gap-2 shrink-0"><i class="bi bi-list text-[#1F58C3]"></i> Playlist · your progress</div>
            <div class="lesson-side-pane__body divide-y divide-slate-100">
              <?php foreach ($videos as $v):
                $vid = (int) $v['video_id'];
                $isActive = $selectedVideo && $vid === (int) $selectedVideo['video_id'];
                $vp = $progressMap[$vid] ?? null;
                $vpPct = is_array($vp) ? (float) ($vp['percent'] ?? 0) : 0.0;
                $vpPos = is_array($vp) ? (float) ($vp['position_sec'] ?? 0) : 0.0;
                $vpDone = $vpPct >= 95;
              ?>
                <a href="student_lesson_viewer?lesson_id=<?php echo (int)$lessonId; ?>&subject_id=<?php echo (int)$subjectId; ?>&video=<?php echo $vid; ?>" class="block px-4 py-3 text-left transition <?php echo $isActive ? 'bg-blue-50/70 text-[#1F58C3] font-semibold border-l-4 border-[#1F58C3]' : 'hover:bg-slate-50 text-slate-700'; ?>">
                  <div class="flex items-center gap-2">
                    <i class="bi <?php echo $vpDone ? 'bi-check-circle-fill text-emerald-600' : 'bi-play-circle'; ?>"></i>
                    <span class="flex-1 min-w-0 truncate"><?php echo h($v['video_title'] ?: 'Untitled Video'); ?></span>
                    <?php if ($vpPct > 0): ?>
                      <span class="text-xs opacity-70 whitespace-nowrap"><?php echo h(number_format($vpPct, 0)); ?>%</span>
                    <?php endif; ?>
                  </div>
                  <?php if ($vpPos > 0 || $vpPct > 0): ?>
                    <div class="mt-1.5 h-1 rounded-full bg-slate-200 overflow-hidden">
                      <div class="h-full <?php echo $vpDone ? 'bg-emerald-500' : 'bg-[#1F58C3]'; ?>" style="width: <?php echo h((string) min(100, max(0, $vpPct))); ?>%"></div>
                    </div>
                    <div class="text-[11px] opacity-60 mt-1">
                      <?php if ($vpDone): ?>Completed
                      <?php else: ?>Stopped at <?php echo h(student_activity_format_duration($vpPos)); ?>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </a>
              <?php endforeach; ?>
              <?php if (count($videos) === 0): ?>
                <div class="px-4 py-6 text-center text-slate-400 text-sm">No videos</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Row 2: Handouts -->
          <div class="lesson-side-pane rounded-2xl border border-slate-200 bg-white">
            <div class="px-4 py-3 border-b border-slate-200 bg-white font-semibold text-slate-800 flex items-center gap-2 shrink-0"><i class="bi bi-file-earmark-pdf text-[#1F58C3]"></i> Handouts</div>
            <div class="lesson-side-pane__body p-3 space-y-2.5">
              <?php if (count($handouts) === 0): ?>
                <p class="text-slate-400 text-sm m-0 px-1 py-3 text-center">No handouts for this lesson yet.</p>
              <?php else: ?>
                <?php foreach ($handouts as $h): ?>
                  <div class="border border-slate-200 rounded-xl p-3 bg-white">
                    <h3 class="font-semibold text-sm text-slate-800 mb-1 truncate" title="<?php echo h($h['handout_title'] ?: 'Untitled Handout'); ?>"><?php echo h($h['handout_title'] ?: 'Untitled Handout'); ?></h3>
                    <?php if (!empty($h['file_size'])): ?>
                      <p class="text-slate-500 text-xs mb-2"><?php
                        $bytes = (int)$h['file_size'];
                        $units = ['B', 'KB', 'MB', 'GB'];
                        $i = 0; $size = $bytes;
                        while ($size >= 1024 && $i < count($units) - 1) { $size /= 1024; $i++; }
                        echo number_format($size, $size >= 10 || $i === 0 ? 0 : 1) . ' ' . $units[$i];
                      ?></p>
                    <?php endif; ?>
                    <div class="flex flex-wrap gap-2 mt-1.5">
                      <?php if (!empty($h['file_path'])): ?>
                        <a href="handout_viewer?handout_id=<?php echo (int)$h['handout_id']; ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#1F58C3] text-white hover:bg-[#17469e] transition"><i class="bi bi-eye"></i> View</a>
                        <?php if (!empty($h['allow_download'])): ?>
                          <a href="handout_download?handout_id=<?php echo (int)$h['handout_id']; ?>" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-300 text-slate-700 hover:border-[#1F58C3] hover:text-[#1F58C3] transition"><i class="bi bi-download"></i> Download</a>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

      </div>
    </div>
      </div>
    </div>
  </div>
  <script>
  (function() {
    var wrap = document.getElementById('lesson-viewer-wrap');
    var btn = document.getElementById('lesson-fullscreen-btn');
    var exitBtn = document.getElementById('lesson-exit-fullscreen-btn');
    if (wrap && btn) {
      btn.addEventListener('click', function() {
        if (!document.fullscreenElement && !document.webkitFullscreenElement) {
          wrap.requestFullscreen ? wrap.requestFullscreen() : (wrap.webkitRequestFullscreen && wrap.webkitRequestFullscreen());
        }
      });
    }
    if (wrap && exitBtn) {
      exitBtn.addEventListener('click', function() {
        if (document.fullscreenElement || document.webkitFullscreenElement) {
          document.exitFullscreen ? document.exitFullscreen() : (document.webkitExitFullscreen && document.webkitExitFullscreen());
        }
      });
    }
    function updateFullscreenBtn() {
      if (btn) btn.style.visibility = (document.fullscreenElement || document.webkitFullscreenElement) ? 'hidden' : 'visible';
    }
    document.addEventListener('fullscreenchange', updateFullscreenBtn);
    document.addEventListener('webkitfullscreenchange', updateFullscreenBtn);
  })();
  </script>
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
<?php
$studentActivityBoot = [
    'event_type' => 'lesson_open',
    'page_key' => 'student_lesson_viewer',
    'page_title' => ($lesson['title'] ?? 'Lesson') . (!empty($selectedVideo)
        ? (' / ' . (!empty($selectedVideo['video_title']) ? $selectedVideo['video_title'] : ('Video #' . (int) $selectedVideo['video_id'])))
        : ''),
    'subject_id' => (int) $subjectId,
    'lesson_id' => (int) $lessonId,
    'video_id' => (int) ($selectedVideo['video_id'] ?? 0),
    'resume_sec' => $selectedResumeSec,
];
if (!empty($selectedVideo['video_id'])) {
    require_once __DIR__ . '/includes/student_activity.php';
    student_activity_log_event($conn, (int) getCurrentUserId(), 'video_open', $studentActivityBoot);
    // Seed a progress row so Live board shows the video immediately (does not reset watch).
    student_activity_seed_video_progress(
        $conn,
        (int) getCurrentUserId(),
        (int) $selectedVideo['video_id'],
        (int) $lessonId,
        (int) $subjectId
    );
}
$studentActivityNeedsVimeo = false;
$studentActivityNeedsYoutube = false;
if (!empty($selectedVideo['video_url'])) {
    $embedInfo = ereview_lesson_video_embed((string) $selectedVideo['video_url']);
    $studentActivityNeedsVimeo = ($embedInfo['type'] === 'vimeo');
    $studentActivityNeedsYoutube = ($embedInfo['type'] === 'youtube');
}
include __DIR__ . '/includes/student_activity_boot.php';
$csrfToken = $cpaCsrf;
$cpaNoteSubjectId = (int) $subjectId;
$cpaNoteLessonId = (int) $lessonId;
$cpaNoteLessonTitle = (string) ($lesson['title'] ?? 'Lesson');
?>
</main>
<?php
require __DIR__ . '/includes/components/cpa_review_note_modal.php';
require __DIR__ . '/includes/components/cpa_review_concept_modal.php';
?>
<script>window.CPA_REVIEW = Object.assign(window.CPA_REVIEW || {}, { apiUrl: 'student_cpa_review_api', csrf: <?php echo json_encode($cpaCsrf); ?> });</script>
<script src="assets/js/student-cpa-review.js?v=<?php echo (int)(@filemtime(__DIR__ . '/assets/js/student-cpa-review.js') ?: 1); ?>"></script>
</body>
</html>
