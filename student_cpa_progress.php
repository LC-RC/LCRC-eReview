<?php
require_once 'auth.php';
require_once __DIR__ . '/includes/student_cpa_review.php';
requireRole('student');

$userId = (int) getCurrentUserId();
student_cpa_review_ensure_schema($conn);
$progress = student_cpa_progress_by_subject($conn, $userId);
$weak = student_cpa_weak_areas($conn, $userId, 5);
$pageTitle = 'My Progress';

$badgePalettes = [
    ['bg' => '#eff6ff', 'fg' => '#1d4ed8', 'border' => '#bfdbfe'],
    ['bg' => '#fef3c7', 'fg' => '#b45309', 'border' => '#fde68a'],
    ['bg' => '#ecfdf5', 'fg' => '#047857', 'border' => '#a7f3d0'],
    ['bg' => '#f5f3ff', 'fg' => '#6d28d9', 'border' => '#ddd6fe'],
    ['bg' => '#fff1f2', 'fg' => '#be123c', 'border' => '#fecdd3'],
    ['bg' => '#f0f9ff', 'fg' => '#0369a1', 'border' => '#bae6fd'],
];

$subjectAcronym = static function (string $name): string {
    $snLower = strtolower(trim($name));
    if ($snLower === 'aud prob' || str_contains($snLower, 'auditing problem')) {
        return 'AUD P';
    }
    if ($snLower === 'aud theories' || str_contains($snLower, 'auditing theor')) {
        return 'AUD T';
    }
    if (str_contains($snLower, 'advanced financial')) {
        return 'AFAR';
    }
    if (str_contains($snLower, 'financial accounting')) {
        return 'FAR';
    }
    if (str_contains($snLower, 'regulatory framework') || str_contains($snLower, 'business transactions')) {
        return 'RFBT';
    }
    if (str_contains($snLower, 'management advisory')) {
        return 'MAS';
    }
    if (str_contains($snLower, 'tax')) {
        return 'TAX';
    }
    if (strlen(trim($name)) <= 6) {
        return strtoupper(trim($name));
    }
    return strtoupper(substr(trim($name), 0, 4));
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <?php require __DIR__ . '/includes/components/cpa_review_styles.php'; ?>
  <style>
    .cpa-prog-card {
      background: #fff;
      border: 1px solid #E2E8F0;
      border-radius: 0.875rem;
      padding: 1.25rem;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
      margin-bottom: 1.25rem;
    }
    .cpa-prog-list {
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }
    .cpa-prog-row {
      display: flex;
      align-items: center;
      gap: 0.85rem;
      padding: 0.7rem 0.85rem;
      border-radius: 0.75rem;
      border: 1px solid #F1F5F9;
      background: #fff;
      text-decoration: none;
      color: #0F172A;
      transition: border-color 0.15s ease, background 0.15s ease;
    }
    .cpa-prog-row:hover {
      border-color: #CBD5E1;
      background: #F8FAFC;
    }
    .cpa-prog-badge {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      min-width: 48px;
      height: 40px;
      padding: 0 0.45rem;
      border-radius: 0.6rem;
      border: 1px solid;
      font-size: 0.72rem;
      font-weight: 800;
      letter-spacing: 0.03em;
      flex-shrink: 0;
    }
    .cpa-prog-main {
      flex: 1;
      min-width: 0;
      display: flex;
      flex-direction: column;
      gap: 0.35rem;
    }
    .cpa-prog-top {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.5rem;
      flex-wrap: wrap;
    }
    .cpa-prog-name {
      font-size: 0.9rem;
      font-weight: 700;
      color: #0F172A;
    }
    .cpa-prog-meta {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.78rem;
      font-weight: 700;
      color: #475569;
    }
    .cpa-prog-track {
      display: block;
      width: 100%;
      height: 7px;
      border-radius: 999px;
      background: #E2E8F0;
      overflow: hidden;
    }
    .cpa-prog-fill {
      display: block;
      height: 100%;
      border-radius: 999px;
      background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%);
    }
    .cpa-prog-sub {
      font-size: 0.74rem;
      color: #64748B;
    }
    .cpa-prog-chev {
      color: #94A3B8;
      font-size: 0.85rem;
      flex-shrink: 0;
    }
    html[data-student-theme="dark"] .cpa-prog-card {
      background: #121a2a !important;
      border-color: rgba(148, 183, 255, 0.18) !important;
      color: #f1f5fb !important;
      box-shadow: none !important;
    }
    html[data-student-theme="dark"] .cpa-prog-row {
      background: #182236 !important;
      border-color: rgba(148, 183, 255, 0.16) !important;
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .cpa-prog-row:hover {
      background: #1f2b44 !important;
      border-color: rgba(148, 183, 255, 0.3) !important;
    }
    html[data-student-theme="dark"] .cpa-prog-name {
      color: #f1f5fb !important;
    }
    html[data-student-theme="dark"] .cpa-prog-meta,
    html[data-student-theme="dark"] .cpa-prog-sub,
    html[data-student-theme="dark"] .cpa-prog-chev {
      color: #93a4be !important;
    }
    html[data-student-theme="dark"] .cpa-prog-track {
      background: rgba(255, 255, 255, 0.08) !important;
    }
  </style>
</head>
<body class="font-sans antialiased">
  <?php include 'student_sidebar.php'; ?>
  <?php $topbarSubtitle = false; include 'student_topbar.php'; ?>

  <div class="student-dashboard-page cpa-page min-h-full pb-8">
    <header class="dash-anim delay-1" style="display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 1.15rem; row-gap: 0.25rem; align-items: center; margin-bottom: 1.25rem;">
      <span class="block text-xs font-extrabold uppercase tracking-widest text-slate-500" style="grid-column: 2; grid-row: 1;">MY CPA REVIEW</span>
      <a href="student_profile#ereProfSectionCpaReview" class="cpa-sub-back-btn" style="grid-column: 1; grid-row: 2;" aria-label="Back to Profile" title="Back to Profile">
        <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
      </a>
      <div style="grid-column: 2; grid-row: 2; min-width: 0;">
        <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">PROGRESS</h1>
        <p class="text-sm sm:text-base text-slate-600 mt-1 mb-0">Video completion and quiz accuracy by subject from your real activity.</p>
      </div>
    </header>

    <?php if (empty($progress)): ?>
      <?php
        $cpaEmptyIcon = 'bi-graph-up';
        $cpaEmptyTitle = 'No progress data yet';
        $cpaEmptyText = 'Watch lesson videos or submit quizzes to build your progress map.';
        $cpaEmptyCtaHref = 'student_subjects';
        $cpaEmptyCtaLabel = 'Start learning';
        require __DIR__ . '/includes/components/cpa_review_empty.php';
      ?>
    <?php else: ?>
      <section class="cpa-prog-card">
        <div class="cpa-prog-list" role="list">
          <?php foreach ($progress as $idx => $p): ?>
            <?php
              $pal = $badgePalettes[$idx % count($badgePalettes)];
              $acronym = $subjectAcronym((string) ($p['subject_name'] ?? ''));
              $barPct = $p['video_pct'] !== null ? (int) round((float) $p['video_pct']) : ($p['quiz_accuracy'] !== null ? (int) round((float) $p['quiz_accuracy']) : 0);
              $barPct = min(100, max(0, $barPct));
            ?>
            <a href="student_subject?subject_id=<?php echo (int) $p['subject_id']; ?>" class="cpa-prog-row" role="listitem">
              <span class="cpa-prog-badge" style="background: <?php echo $pal['bg']; ?>; color: <?php echo $pal['fg']; ?>; border-color: <?php echo $pal['border']; ?>;" aria-hidden="true"><?php echo h($acronym); ?></span>
              <span class="cpa-prog-main">
                <span class="cpa-prog-top">
                  <span class="cpa-prog-name"><?php echo h($p['subject_name']); ?></span>
                  <span class="cpa-prog-meta">
                    <?php if ($p['quiz_label']): ?>
                      <span class="text-xs font-bold px-2 py-0.5 rounded-full <?php echo ($p['quiz_accuracy'] ?? 100) < 75 ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'; ?>">
                        Quiz: <?php echo h(number_format((float) $p['quiz_accuracy'], 0)); ?>%
                      </span>
                    <?php endif; ?>
                    <span><?php echo $barPct; ?>%</span>
                  </span>
                </span>
                <span class="cpa-prog-track" role="progressbar" aria-valuenow="<?php echo $barPct; ?>" aria-valuemin="0" aria-valuemax="100">
                  <span class="cpa-prog-fill" style="width: <?php echo $barPct; ?>%;"></span>
                </span>
                <span class="cpa-prog-sub">
                  <?php if ($p['video_pct'] !== null): ?>
                    <?php echo (int) $p['video_done']; ?>/<?php echo (int) $p['video_total']; ?> videos watched
                  <?php endif; ?>
                  <?php if ($p['video_pct'] !== null && $p['quiz_accuracy'] !== null): ?> · <?php endif; ?>
                  <?php if ($p['quiz_accuracy'] !== null): ?>
                    <?php echo (int) $p['quiz_answers']; ?> quiz answers
                  <?php endif; ?>
                </span>
              </span>
              <span class="cpa-prog-chev" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="cpa-prog-card">
      <h2 class="text-base font-bold text-slate-900 m-0" style="margin-bottom: 0.75rem;">Weak areas (under 75%)</h2>
      <?php
        $needs = array_values(array_filter($weak, static fn($w) => ($w['accuracy'] ?? 100) < 75));
      ?>
      <?php if (empty($needs)): ?>
        <p class="text-sm text-slate-600 m-0">No weak areas with enough data, or all subjects are at Good (≥75%).</p>
      <?php else: ?>
        <div class="cpa-prog-list">
          <?php foreach ($needs as $w): ?>
            <a href="student_subject?subject_id=<?php echo (int) $w['subject_id']; ?>" class="cpa-prog-row">
              <span class="cpa-prog-badge" style="background:#FFF1F2;color:#BE123C;border-color:#FECDD3;" aria-hidden="true"><?php echo h($subjectAcronym((string) ($w['subject_name'] ?? ''))); ?></span>
              <span class="cpa-prog-main">
                <span class="cpa-prog-top">
                  <span class="cpa-prog-name"><?php echo h($w['subject_name']); ?></span>
                  <span class="text-xs font-bold text-rose-700"><?php echo h(number_format((float) $w['accuracy'], 0)); ?>%</span>
                </span>
              </span>
              <span class="cpa-prog-chev" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</body>
</html>
