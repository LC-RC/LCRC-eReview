<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/profile_avatar.php';
require_once __DIR__ . '/includes/student_content_access.php';
requireRole('student');

sca_ensure_schema($conn);
sca_enforce_student_session($conn);

$uid = (int)$_SESSION['user_id'];

// Consume flash while session is writable, then unlock before subject-access scans.
$subjectsFlashError = isset($_SESSION['error']) ? (string) $_SESSION['error'] : '';
unset($_SESSION['error']);
if (function_exists('ereview_release_session_lock')) {
    ereview_release_session_lock();
}

$subjectsResult = mysqli_query($conn, "SELECT * FROM subjects WHERE status='active' ORDER BY subject_name ASC");
$lessonCounts = [];
$totalLessons = 0;
$lessonRes = @mysqli_query($conn, "SELECT subject_id, COUNT(*) AS c FROM lessons GROUP BY subject_id");
if ($lessonRes) {
    while ($lr = mysqli_fetch_assoc($lessonRes)) {
        $sid = (int)($lr['subject_id'] ?? 0);
        $cnt = (int)($lr['c'] ?? 0);
        $lessonCounts[$sid] = $cnt;
        $totalLessons += $cnt;
    }
    mysqli_free_result($lessonRes);
}

/** Theme slug for subject catalog card (matches fixed CPA subject list). */
function ereview_subject_card_theme(string $subjectName): string
{
    $k = strtolower(trim($subjectName));
    $map = [
        'afar' => 'afar',
        'aud prob' => 'aud-prob',
        'aud theories' => 'aud-theories',
        'far' => 'far',
        'mas' => 'mas',
        'rfbt' => 'rfbt',
        'tax' => 'tax',
    ];

    return $map[$k] ?? 'default';
}

$pageTitle = 'Subjects';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require_once __DIR__ . '/includes/student_lock_styles.php'; ?>
  <style>
    /* Page-local motion + subject accent themes; surfaces come from student-saas.css */
    .dash-anim { opacity: 0; transform: translateY(10px); animation: dashFadeUp 0.55s ease-out forwards; }
    .delay-1 { animation-delay: 0.05s; }
    .delay-2 { animation-delay: 0.12s; }
    .delay-3 { animation-delay: 0.18s; }
    @keyframes dashFadeUp { to { opacity: 1; transform: translateY(0); } }

    .subject-catalog-card {
      --subject-accent: #1665A0;
      --subject-color: #1665A0;
      --subject-overlay-opacity: 0.12;
      --subject-accent-soft: rgba(22, 101, 160, 0.12);
      --subject-fallback: transparent;
      position: relative;
      height: 100%;
      border-radius: 1rem;
      overflow: hidden;
      transition: transform 0.28s cubic-bezier(0.34, 1.2, 0.64, 1), box-shadow 0.28s ease, border-color 0.28s ease;
    }
    .subject-catalog-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: linear-gradient(90deg, var(--subject-accent), color-mix(in srgb, var(--subject-accent) 70%, white));
      z-index: 3;
    }
    .subject-catalog-card:hover {
      transform: translateY(-4px);
    }
    .subject-catalog-card__link {
      display: flex;
      flex-direction: column;
      height: 100%;
      color: inherit;
      text-decoration: none;
    }
    .subject-catalog-card__link--locked { cursor: not-allowed; }
    .subject-catalog-card__media {
      position: relative;
      flex-shrink: 0;
      height: 96px;
      overflow: hidden;
    }
    .subject-catalog-card__media::after {
      content: '';
      position: absolute;
      inset: 0;
      z-index: 1;
      background: var(--subject-color);
      opacity: var(--subject-overlay-opacity);
      pointer-events: none;
    }
    .subject-catalog-card__bg {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      filter: none;
      transition: transform 0.45s cubic-bezier(0.25, 0.46, 0.45, 0.94);
    }
    .subject-catalog-card:hover .subject-catalog-card__bg {
      transform: scale(1.06);
    }
    .subject-catalog-card__bg-fallback {
      width: 100%;
      height: 100%;
      background: var(--subject-fallback);
    }
    .subject-catalog-card__body {
      position: relative;
      flex: 1;
      display: flex;
      flex-direction: column;
      padding: 1.5rem 1.15rem 1.1rem;
    }
    .subject-catalog-card__badge {
      position: absolute;
      top: -1.25rem;
      left: 1.1rem;
      z-index: 2;
      width: 2.5rem;
      height: 2.5rem;
      border-radius: 0.75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      background: linear-gradient(145deg, var(--subject-accent), color-mix(in srgb, var(--subject-accent) 80%, #000));
      color: #fff;
      font-size: 1rem;
    }
    .subject-catalog-card__title {
      margin: 0;
      font-size: 1.125rem;
      font-weight: 800;
      letter-spacing: -0.025em;
      line-height: 1.25;
    }
    .subject-catalog-card__desc {
      margin: 0.4rem 0 0;
      font-size: 0.8125rem;
      line-height: 1.5;
      font-weight: 500;
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
      flex: 1;
    }
    .subject-catalog-card__footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      margin-top: auto;
      padding-top: 0.875rem;
    }
    .subject-catalog-card__lessons {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      min-width: 0;
      padding: 0.35rem 0.65rem;
      border-radius: 999px;
      background: var(--subject-accent-soft);
      font-size: 0.75rem;
      font-weight: 700;
      color: var(--subject-accent);
    }
    .subject-catalog-card__lessons i {
      font-size: 0.8rem;
      opacity: 0.85;
    }
    .subject-catalog-card__arrow {
      flex-shrink: 0;
      width: 2rem;
      height: 2rem;
      border-radius: 999px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.95rem;
      transition: transform 0.25s ease, background 0.25s ease, color 0.25s ease, border-color 0.25s ease;
    }
    .subject-catalog-card:hover .subject-catalog-card__arrow {
      transform: translateX(2px);
    }
    .subject-catalog-card__link:focus-visible {
      outline: 2px solid var(--subject-accent);
      outline-offset: 3px;
      border-radius: 1rem;
    }

    .subject-catalog-card[data-subject-theme="afar"] {
      --subject-accent: #7c3aed;
      --subject-color: #7c3aed;
      --subject-overlay-opacity: 0.1;
      --subject-accent-soft: rgba(124, 58, 237, 0.1);
    }
    .subject-catalog-card[data-subject-theme="aud-prob"] {
      --subject-accent: #2563eb;
      --subject-color: #2563eb;
      --subject-overlay-opacity: 0.1;
      --subject-accent-soft: rgba(37, 99, 235, 0.1);
    }
    .subject-catalog-card[data-subject-theme="aud-theories"] {
      --subject-accent: #64748b;
      --subject-color: #64748b;
      --subject-overlay-opacity: 0.1;
      --subject-accent-soft: rgba(100, 116, 139, 0.1);
    }
    .subject-catalog-card[data-subject-theme="far"] {
      --subject-accent: #e11d48;
      --subject-color: #e11d48;
      --subject-overlay-opacity: 0.08;
      --subject-accent-soft: rgba(225, 29, 72, 0.1);
    }
    .subject-catalog-card[data-subject-theme="mas"] {
      --subject-accent: #059669;
      --subject-color: #059669;
      --subject-overlay-opacity: 0.1;
      --subject-accent-soft: rgba(5, 150, 105, 0.1);
    }
    .subject-catalog-card[data-subject-theme="rfbt"] {
      --subject-accent: #991b1b;
      --subject-color: #991b1b;
      --subject-overlay-opacity: 0.1;
      --subject-accent-soft: rgba(153, 27, 27, 0.1);
    }
    .subject-catalog-card[data-subject-theme="tax"] {
      --subject-accent: #d97706;
      --subject-color: #d97706;
      --subject-overlay-opacity: 0.12;
      --subject-accent-soft: rgba(217, 119, 6, 0.12);
    }

    .subject-catalog-card.lms-locked-card {
      opacity: 0.78;
    }

    @media (prefers-reduced-motion: reduce) {
      .subject-catalog-card,
      .subject-catalog-card__bg,
      .subject-catalog-card__arrow {
        transition: none !important;
      }
      .subject-catalog-card:hover,
      .subject-catalog-card:hover .subject-catalog-card__bg {
        transform: none;
      }
    }

    /* ---- Stacked Notebook Covers Shelf ---- */
    .subject-notebook-shelf {
      display: flex;
      align-items: stretch;
      width: 100%;
      padding: 1.25rem 0.5rem 2.5rem;
      overflow-x: auto;
      overflow-y: visible;
      scrollbar-width: thin;
      scrollbar-color: rgba(100, 116, 139, 0.35) transparent;
    }

    .subject-notebook {
      --nb-from: #1F58C3;
      --nb-to: #0f2f6b;
      --nb-spine: #133b8a;
      --nb-accent: #FCD34D;
      position: relative;
      isolation: isolate;
      overflow: hidden;
      flex: 1 1 290px;
      min-width: 270px;
      height: 390px;
      display: flex;
      border-radius: 6px 20px 20px 6px;
      background: linear-gradient(145deg, var(--nb-from) 0%, var(--nb-to) 100%);
      color: #ffffff;
      box-shadow:
        -8px 12px 26px -10px rgba(15, 23, 42, 0.42),
        inset -3px 0 0 rgba(255, 255, 255, 0.22),
        inset 0 1px 0 rgba(255, 255, 255, 0.28);
      cursor: pointer;
      outline: none;
      transition:
        transform 0.38s cubic-bezier(0.22, 1, 0.36, 1),
        margin-left 0.38s cubic-bezier(0.22, 1, 0.36, 1),
        box-shadow 0.38s ease,
        filter 0.25s ease;
    }

    .subject-notebook:not(:first-child) {
      margin-left: -140px;
    }

    .subject-notebook:hover,
    .subject-notebook:focus-within {
      transform: translateY(-20px) scale(1.02);
      z-index: 30;
      box-shadow:
        0 28px 46px -16px rgba(15, 23, 42, 0.52),
        inset -3px 0 0 rgba(255, 255, 255, 0.3),
        inset 0 1px 0 rgba(255, 255, 255, 0.35);
    }

    .subject-notebook:hover + .subject-notebook,
    .subject-notebook:focus-within + .subject-notebook {
      margin-left: 16px;
    }

    /* Subject theme palettes */
    .subject-notebook[data-subject-theme="far"] {
      --nb-from: #1d4ed8;
      --nb-to: #0f2f6b;
      --nb-spine: #172554;
    }
    .subject-notebook[data-subject-theme="afar"] {
      --nb-from: #d97706;
      --nb-to: #92400e;
      --nb-spine: #78350f;
    }
    .subject-notebook[data-subject-theme="aud-prob"] {
      --nb-from: #0284c7;
      --nb-to: #0c4a6e;
      --nb-spine: #082f49;
    }
    .subject-notebook[data-subject-theme="aud-theories"] {
      --nb-from: #4f46e5;
      --nb-to: #312e81;
      --nb-spine: #1e1b4b;
    }
    .subject-notebook[data-subject-theme="tax"] {
      --nb-from: #b45309;
      --nb-to: #713f12;
      --nb-spine: #451a03;
    }
    .subject-notebook[data-subject-theme="rfbt"] {
      --nb-from: #be123c;
      --nb-to: #881337;
      --nb-spine: #4c0519;
    }
    .subject-notebook[data-subject-theme="mas"] {
      --nb-from: #059669;
      --nb-to: #065f46;
      --nb-spine: #022c22;
    }

    .subject-notebook--locked {
      filter: saturate(0.55);
      opacity: 0.88;
    }

    .subject-notebook__lock {
      position: absolute;
      top: 0.75rem;
      right: 0.85rem;
      z-index: 5;
      width: 1.75rem;
      height: 1.75rem;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.45);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.78rem;
    }

    /* Left visible spine strip showing acronym */
    .subject-notebook__spine {
      flex: 0 0 54px;
      width: 54px;
      height: 100%;
      background: rgba(0, 0, 0, 0.22);
      border-right: 1px solid rgba(255, 255, 255, 0.16);
      border-radius: 6px 0 0 6px;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: space-between;
      padding: 1.25rem 0.35rem;
      position: relative;
      z-index: 2;
    }

    .subject-notebook__acronym {
      writing-mode: vertical-rl;
      transform: rotate(180deg);
      font-size: 1.05rem;
      font-weight: 800;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: #ffffff;
      text-shadow: 0 1px 4px rgba(0, 0, 0, 0.25);
      white-space: nowrap;
    }

    .subject-notebook__lessons-dot {
      width: 1.75rem;
      height: 1.75rem;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.18);
      border: 1px solid rgba(255, 255, 255, 0.28);
      font-size: 0.72rem;
      font-weight: 800;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #ffffff;
    }

    /* Main cover face (revealed on hover) */
    .subject-notebook__cover {
      position: relative;
      flex: 1 1 auto;
      min-width: 0;
      height: 100%;
      border-radius: 0 18px 18px 0;
      overflow: hidden;
      display: flex;
      flex-direction: column;
    }

    .subject-notebook__bg-img {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      opacity: 0.22;
      pointer-events: none;
    }

    .subject-notebook__cover-inner {
      position: relative;
      z-index: 2;
      flex: 1 1 auto;
      display: flex;
      flex-direction: column;
      padding: 1.5rem 1.35rem 1.4rem;
    }

    .subject-notebook__kicker {
      font-size: 0.68rem;
      font-weight: 800;
      letter-spacing: 0.08em;
      text-transform: uppercase;
      color: rgba(255, 255, 255, 0.78);
    }

    .subject-notebook__title {
      margin: 0.4rem 0 0;
      font-size: 1.25rem;
      font-weight: 800;
      line-height: 1.2;
      color: #ffffff;
    }

    .subject-notebook__desc {
      margin: 0.75rem 0 0;
      font-size: 0.8rem;
      line-height: 1.5;
      color: rgba(255, 255, 255, 0.9);
      display: -webkit-box;
      -webkit-line-clamp: 5;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }

    .subject-notebook__btn {
      margin-top: auto;
      margin-bottom: 0.65rem;
      margin-inline: auto;
      display: block;
      width: 78%;
      padding: 0 0 0.4rem;
      border: 0;
      border-bottom: 1.5px solid rgba(255, 255, 255, 0.35);
      border-radius: 0;
      background: transparent;
      color: rgba(255, 255, 255, 0.92);
      font-size: 0.82rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-align: center;
      text-decoration: none;
      box-shadow: none;
      transition: border-color 0.18s ease, color 0.18s ease, letter-spacing 0.18s ease;
    }

    .subject-notebook__btn:hover {
      background: transparent;
      color: #ffffff;
      border-bottom-color: rgba(255, 255, 255, 0.85);
      letter-spacing: 0.06em;
    }

    .subject-notebook__btn--locked {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.4rem;
      background: transparent;
      color: rgba(255, 255, 255, 0.65);
      border-bottom-color: rgba(255, 255, 255, 0.22);
      cursor: not-allowed;
    }

    .subject-notebook:hover .subject-notebook__desc,
    .subject-notebook:focus-within .subject-notebook__desc,
    .subject-notebook:hover .subject-notebook__btn,
    .subject-notebook:focus-within .subject-notebook__btn,
    .subject-notebook:last-child .subject-notebook__desc,
    .subject-notebook:last-child .subject-notebook__btn {
      opacity: 1;
      transform: translateY(0);
    }

    @media (max-width: 767px) {
      .subjects-page-wrap {
        padding: 0.35rem 1rem 2.25rem !important;
      }
      .subject-notebook-shelf {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 280px));
        justify-content: center;
        gap: 1.15rem;
        padding: 0.75rem 0 1.75rem;
        overflow-x: visible;
      }
      .subject-notebook {
        min-width: 0;
        width: 100%;
        height: 360px;
        border-radius: 6px 20px 20px 6px;
      }
      .subject-notebook:not(:first-child) {
        margin-left: 0;
      }
      .subject-notebook:hover,
      .subject-notebook:focus-within {
        transform: none;
      }
      .subject-notebook:hover + .subject-notebook,
      .subject-notebook:focus-within + .subject-notebook {
        margin-left: 0;
      }
      .subject-notebook__cover-inner,
      .subject-notebook__desc,
      .subject-notebook__btn {
        opacity: 1;
        pointer-events: auto;
        transform: none;
      }
    }
  </style>
</head>
<body class="font-sans antialiased">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page min-h-full subjects-page-wrap" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <header class="dash-anim delay-1" style="margin-bottom: 0.75rem;">
      <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">SUBJECTS</h1>
      <p class="text-sm sm:text-base text-slate-600 mt-1.5 mb-0">Choose a subject to open lessons, videos, handouts, and quizzes.</p>
    </header>

    <?php if ($subjectsFlashError !== ''): ?>
      <div class="dash-anim delay-1 mb-5 p-4 rounded-xl bg-red-50 border border-red-200 flex items-center gap-2 text-red-800">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <span><?php echo h($subjectsFlashError); ?></span>
      </div>
    <?php endif; ?>

    <section aria-label="Subjects list">
      <?php if ($subjectsResult && mysqli_num_rows($subjectsResult) > 0): ?>
        <div class="subject-notebook-shelf dash-anim delay-2">
          <?php mysqli_data_seek($subjectsResult, 0); ?>
          <?php while ($s = mysqli_fetch_assoc($subjectsResult)): ?>
            <?php
              $cnt = (int)($lessonCounts[(int)$s['subject_id']] ?? 0);
              $coverImgSrc = '';
              $rawCover = isset($s['subject_cover']) ? trim((string)$s['subject_cover']) : '';
              if ($rawCover !== '') {
                  $coverImgSrc = ereview_avatar_img_src($rawCover);
              }
              $subjectName = (string)($s['subject_name'] ?? '');
              $cardTheme = ereview_subject_card_theme($subjectName);
              $subjectIdRow = (int)($s['subject_id'] ?? 0);
              $subjectOpen = sca_subject_has_any_access($conn, $uid, $subjectIdRow);

              // Short acronym for the visible notebook spine/edge + full title for the cover
              $snLower = strtolower(trim($subjectName));
              $fullTitleMap = [
                  'far' => 'Financial Accounting and Reporting',
                  'afar' => 'Advanced Financial Accounting and Reporting',
                  'aud prob' => 'Auditing Problems',
                  'aud theories' => 'Auditing Theory',
                  'tax' => 'Taxation',
                  'rfbt' => 'Regulatory Framework for Business Transactions',
                  'mas' => 'Management Advisory Services',
              ];
              $nbFullTitle = $fullTitleMap[$snLower] ?? $subjectName;

              if ($snLower === 'aud prob') {
                  $nbAcronym = 'AUD P';
              } elseif ($snLower === 'aud theories') {
                  $nbAcronym = 'AUD T';
              } elseif (str_contains($snLower, 'advanced financial')) {
                  $nbAcronym = 'AFAR';
              } elseif (str_contains($snLower, 'financial accounting')) {
                  $nbAcronym = 'FAR';
              } elseif (str_contains($snLower, 'regulatory framework')) {
                  $nbAcronym = 'RFBT';
              } elseif (str_contains($snLower, 'management advisory')) {
                  $nbAcronym = 'MAS';
              } elseif (strlen(trim($subjectName)) <= 6) {
                  $nbAcronym = strtoupper(trim($subjectName));
              } else {
                  $nbAcronym = strtoupper(substr(trim($subjectName), 0, 4));
              }

              $rawDesc = trim((string)($s['description'] ?? ''));
              if ($rawDesc !== '' && preg_match('/^(?:.*?)(?:\s*[—–]\s*|\s*---+\s*)(.+)$/u', $rawDesc, $dm)) {
                  $nbDesc = trim($dm[1]);
              } else {
                  $nbDesc = $rawDesc !== '' ? $rawDesc : 'Focused coverage of key exam topics for this subject.';
              }
              $nbDesc = ucfirst($nbDesc);
            ?>
            <article class="subject-notebook<?php echo $subjectOpen ? '' : ' subject-notebook--locked'; ?>" data-subject-theme="<?php echo h($cardTheme); ?>" tabindex="0">
              <?php if (!$subjectOpen): ?>
                <span class="subject-notebook__lock" aria-label="Locked"><i class="bi bi-lock-fill"></i></span>
              <?php endif; ?>
              <div class="subject-notebook__spine" aria-hidden="true">
                <span class="subject-notebook__acronym"><?php echo h($nbAcronym); ?></span>
              </div>
              <div class="subject-notebook__cover">
                <?php if ($coverImgSrc !== ''): ?>
                  <img src="<?php echo h($coverImgSrc); ?>" alt="" class="subject-notebook__bg-img" loading="lazy" decoding="async">
                <?php endif; ?>
                <div class="subject-notebook__cover-inner">
                  <h2 class="subject-notebook__title"><?php echo h($nbFullTitle); ?></h2>
                  <p class="subject-notebook__desc"><?php echo h($nbDesc); ?></p>
                  <?php if ($subjectOpen): ?>
                    <a href="student_subject?subject_id=<?php echo $subjectIdRow; ?>" class="subject-notebook__btn">
                      <span>Open Subject</span>
                    </a>
                  <?php else: ?>
                    <span class="subject-notebook__btn subject-notebook__btn--locked" aria-disabled="true">
                      <i class="bi bi-lock-fill" aria-hidden="true"></i>
                      <span>Locked</span>
                    </span>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endwhile; ?>
        </div>
      <?php else: ?>
        <div class="dash-card dash-anim delay-3 p-12 text-center text-[#143D59]/80">
          <i class="bi bi-inbox text-5xl mb-3 text-[#1665A0]" aria-hidden="true"></i>
          <p class="text-lg font-semibold m-0">No subjects available yet.</p>
          <p class="text-sm mt-1 mb-0">Check back later or contact your administrator for enrollment assistance.</p>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>
</div>
</body>
</html>
