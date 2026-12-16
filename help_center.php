<?php
require_once __DIR__ . '/auth.php';
requireLogin();
$role = (string)($_SESSION['role'] ?? '');
$pageTitle = 'Help Center';

if (!in_array($role, ['student', 'college_student', 'admin', 'professor_admin'], true)) {
    header('Location: index');
    exit;
}

$blurb = 'Use the search bar in the top navigation to quickly find courses and materials. For account or enrollment questions, contact your LCRC eReview administrator.';
if ($role === 'admin' || $role === 'professor_admin') {
    $blurb = 'Search students and subjects from the top bar. For technical issues with the admin console, contact your system owner or hosting support.';
}

if ($role === 'student') {
    requireRole('student');
    $loadStudentTheme = true;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    .hc-grid {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.85rem;
      margin-bottom: 1.25rem;
    }
    @media (min-width: 768px) {
      .hc-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }
    }
    .hc-card {
      background: #fff;
      border: 1px solid #E2E8F0;
      border-radius: 0.875rem;
      padding: 1.15rem 1.25rem;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    html[data-student-theme="dark"] .hc-card {
      background: #0c1220;
      border: 1px solid #121a2a;
    }
    .hc-card__title {
      margin: 0 0 0.35rem;
      font-size: 0.95rem;
      font-weight: 800;
      color: #0F172A;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .hc-card__title i {
      color: #D97706;
    }
    html[data-student-theme="dark"] .hc-card__title {
      color: #E2E8F0;
    }
    .hc-card__text {
      margin: 0;
      font-size: 0.84rem;
      color: #475569;
      line-height: 1.55;
    }
    html[data-student-theme="dark"] .hc-card__text {
      color:rgb(229, 233, 238);
    }
  </style>
</head>
<body class="font-sans antialiased">
  <?php include __DIR__ . '/student_sidebar.php'; ?>
  <div class="student-dashboard-page min-h-full" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <header class="dash-anim delay-1" style="margin-bottom: 1.25rem;">
      <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">HELP CENTER</h1>
      <p class="text-sm sm:text-base text-slate-600 mt-1.5 mb-0">Quick guides and tips for getting the most out of your CPA review.</p>
    </header>

    <div class="hc-grid dash-anim delay-2">
      <div class="hc-card">
        <h2 class="hc-card__title"><i class="bi bi-journal-bookmark" aria-hidden="true"></i> Subjects &amp; Lessons</h2>
        <p class="hc-card__text">Open <strong>Subjects</strong> from the sidebar to watch video lectures, download handouts, and take topic quizzes. Your quiz timer pauses automatically if you leave halfway and resumes when you return.</p>
      </div>
      <div class="hc-card">
        <h2 class="hc-card__title"><i class="bi bi-clipboard-check" aria-hidden="true"></i> Preboards &amp; Preweek</h2>
        <p class="hc-card__text">Use <strong>Preboards</strong> for timed mock exams and <strong>Preweek</strong> for final-week materials. If you need another attempt on a completed preboard set, use the request retake option on the set card.</p>
      </div>
      <div class="hc-card">
        <h2 class="hc-card__title"><i class="bi bi-book" aria-hidden="true"></i> My CPA Review</h2>
        <p class="hc-card__text">Visit your <strong>Profile</strong> to access Notes, Bookmarks, Important Concepts, Mistake Notebook, Quick Review cards, Progress tracking, and your Last-Minute Review pack.</p>
      </div>
      <div class="hc-card">
        <h2 class="hc-card__title"><i class="bi bi-bell" aria-hidden="true"></i> Notifications &amp; Messages</h2>
        <p class="hc-card__text">Use the top-right bell and message icons to view announcements, system alerts, and instructor messages. Use the search bar in the top bar to jump straight to lessons and materials.</p>
      </div>
    </div>

    <div class="hc-card dash-anim delay-3" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;">
      <div style="min-width:0;flex:1 1 280px;">
        <h2 class="hc-card__title"><i class="bi bi-headset" aria-hidden="true"></i> Need account or enrollment help?</h2>
        <p class="hc-card__text">For enrollment access, payment proof verification, or account questions, contact lcrc.mmco.elearning@gmail.com or the System Administrator through the message app in the top navigation bar.</p>
      </div>
    </div>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

if ($role === 'college_student') {
    requireRole('college_student');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/examination/includes/examination_head_app.php'; ?>
</head>
<body class="font-sans antialiased<?php echo !empty($examinationStudentBodyClass) ? ' ' . h($examinationStudentBodyClass) : ''; ?>">
  <?php include __DIR__ . '/college_student_sidebar.php'; ?>
  <div class="cp-page-shell cp-content cp-content--help ereview-shell-no-fade pt-2">
    <?php
      $cpPageVariant = 'compact';
      $cpPageTitle = 'Help Center';
      $cpPageSubtitle = 'How can we help?';
      require __DIR__ . '/includes/components/college_portal_page_header.php';
    ?>
    <div class="cp-dash-panel cp-anim delay-2">
      <div class="cp-dash-panel__head">
        <h2 class="cp-dash-panel__title">Help topics</h2>
      </div>
      <div class="cp-dash-panel__body cp-dash-panel__body--flush">
    <div class="cp-help-list">
      <article class="cp-help-item">
        <h2 class="cp-help-item__title"><i class="bi bi-journal-text"></i> Examinations</h2>
        <p class="cp-help-item__text">Submit exams from <strong>Exams</strong> before the deadline shown on each examination card.</p>
      </article>
      <article class="cp-help-item">
        <h2 class="cp-help-item__title"><i class="bi bi-cloud-upload"></i> Uploads</h2>
        <p class="cp-help-item__text">Upload files from <strong>Uploads</strong> when your professor assigns a task.</p>
      </article>
      <article class="cp-help-item">
        <h2 class="cp-help-item__title"><i class="bi bi-info-circle"></i> General guidance</h2>
        <p class="cp-help-item__text"><?php echo h($blurb); ?></p>
      </article>
    </div>
      </div>
    </div>

    <p class="cp-page-foot cp-anim delay-3"><a href="college_student_dashboard" class="cp-btn cp-btn--secondary cp-btn--sm"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

if ($role === 'admin') {
    requireRole('admin');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_admin.php'; ?>
  <style>
    .ereview-static-hero-admin {
      border-radius: 1rem;
      border: 1px solid rgba(255, 255, 255, 0.12);
      background: radial-gradient(120% 140% at 0% 0%, rgba(59, 130, 246, 0.22) 0%, transparent 55%),
        linear-gradient(130deg, #1e293b 0%, #0f172a 100%);
      box-shadow: 0 18px 44px rgba(0, 0, 0, 0.5);
    }
  </style>
</head>
<body class="font-sans antialiased admin-app">
  <?php include __DIR__ . '/admin_sidebar.php'; ?>
  <div class="max-w-3xl px-5 pb-10">
    <section class="ereview-static-hero-admin mb-6 px-5 py-6">
      <h1 class="text-2xl font-extrabold m-0 flex items-center gap-3 text-white"><i class="bi bi-life-preserver"></i> Help Center</h1>
      <p class="text-white/80 mt-2 mb-0 text-sm leading-relaxed">Administrator reference for LCRC eReview.</p>
    </section>
    <div class="ereview-static-card-admin px-6 py-6 rounded-2xl border border-white/10 bg-[#111] text-slate-200 shadow-xl">
      <p class="m-0 text-sm leading-relaxed text-slate-300"><?php echo h($blurb); ?></p>
      <ul class="mt-4 space-y-2 text-sm text-slate-300 list-disc pl-5">
        <li>Approve or reject students under <strong>Students</strong>; pending counts appear in the sidebar.</li>
        <li>Maintain subjects, lessons, quizzes, and media from the <strong>Content</strong> area.</li>
      </ul>
      <p class="mt-6 mb-0"><a href="admin_dashboard" class="inline-flex items-center gap-2 text-sm font-bold text-sky-400 hover:underline"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
    </div>
  </div>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

requireRole('professor_admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_admin.php'; ?>
  <style>
    .ereview-static-hero-prof {
      border-radius: 1rem;
      border: 1px solid rgba(22, 163, 74, 0.28);
      background: linear-gradient(130deg, #0f766e 0%, #0e9f6e 40%, #15803d 100%);
      box-shadow: 0 14px 34px -20px rgba(5, 46, 22, 0.75);
    }
    .ereview-static-card-prof {
      border-radius: 1rem;
      border: 1px solid rgba(22, 163, 74, 0.2);
      background: linear-gradient(180deg, #f4fff8 0%, #fff 55%);
      box-shadow: 0 12px 32px -22px rgba(21, 128, 61, 0.45);
    }
  </style>
</head>
<body class="font-sans antialiased prof-dashboard-page">
  <?php include __DIR__ . '/professor_admin_sidebar.php'; ?>
  <main class="dashboard-shell w-full max-w-none">
    <div class="px-4 md:px-6 pb-10 max-w-3xl">
      <section class="ereview-static-hero-prof mb-6 px-5 py-6 text-white">
        <h1 class="text-2xl font-extrabold m-0 flex items-center gap-3"><i class="bi bi-life-preserver"></i> Help Center</h1>
        <p class="text-white/90 mt-2 mb-0 text-sm leading-relaxed">Professor tools for college exams and uploads.</p>
      </section>
      <div class="ereview-static-card-prof px-6 py-6 text-slate-800">
        <p class="m-0 text-sm leading-relaxed text-slate-600"><?php echo h($blurb); ?></p>
        <ul class="mt-4 space-y-2 text-sm text-slate-700 list-disc pl-5">
          <li>Create and publish exams from <strong>Exams</strong>; monitor attempts from <strong>Monitor</strong>.</li>
          <li>Collect files with <strong>Upload tasks</strong> and track submissions from the task monitor.</li>
        </ul>
        <p class="mt-6 mb-0"><a href="professor_admin_dashboard" class="inline-flex items-center gap-2 text-sm font-bold text-emerald-800 hover:underline"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
      </div>
    </div>
  </main>
</body>
</html>
