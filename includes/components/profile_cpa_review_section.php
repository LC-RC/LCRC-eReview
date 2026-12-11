<?php
/**
 * Profile section: My CPA Review workspace (compact, blue-gold theme).
 * Expects $conn and $uid from student_profile.php.
 * Exposes $cpaVisibleActivity for the unified Activity section.
 */
require_once __DIR__ . '/../student_cpa_review.php';

$cpaUserId = (int) ($uid ?? getCurrentUserId());
student_cpa_review_ensure_schema($conn);
student_cpa_sync_quiz_mistakes($conn, $cpaUserId);
$cpaCounts = student_cpa_dashboard_counts($conn, $cpaUserId);
$cpaActivity = student_cpa_recent_activity($conn, $cpaUserId, 8);
$cpaProgressPct = student_cpa_overall_progress_pct($conn, $cpaUserId);
$cpaLastMinute = student_cpa_last_minute_pack($conn, $cpaUserId);

$cpaVisibleActivity = [];
foreach ($cpaActivity as $a) {
    $sum = trim((string) ($a['summary'] ?? $a['action'] ?? ''));
    if ($sum === '' || preg_match('/\b(sample|smoke|demo)\b/i', $sum)) {
        continue;
    }
    $cpaVisibleActivity[] = $a + ['_sum' => $sum];
}

$cpaCards = [
    ['label' => 'Notes', 'count' => $cpaCounts['notes'], 'href' => 'student_cpa_notes', 'icon' => 'bi-journal-text', 'hint' => 'Study notebook'],
    ['label' => 'Bookmarks', 'count' => $cpaCounts['bookmarks'], 'href' => 'student_cpa_bookmarks', 'icon' => 'bi-bookmark', 'hint' => 'Return later'],
    ['label' => 'Important', 'count' => $cpaCounts['important'], 'href' => 'student_cpa_important', 'icon' => 'bi-star', 'hint' => 'Key concepts'],
    ['label' => 'Mistakes', 'count' => $cpaCounts['mistakes'], 'href' => 'student_cpa_mistakes', 'icon' => 'bi-x-octagon', 'hint' => $cpaCounts['mistakes_unreviewed'] > 0 ? ($cpaCounts['mistakes_unreviewed'] . ' unreviewed') : 'Wrong answers'],
    ['label' => 'Quick Review', 'count' => $cpaCounts['quick_review'], 'href' => 'student_cpa_quick_review', 'icon' => 'bi-lightning-charge', 'hint' => 'Condensed cards'],
    [
        'label' => 'Progress',
        'href' => 'student_cpa_progress',
        'icon' => 'bi-graph-up',
        'hint' => $cpaProgressPct !== null ? 'Overall progress' : 'Videos & quizzes',
        'count' => $cpaProgressPct,
        'display' => $cpaProgressPct !== null ? ((int) $cpaProgressPct . '%') : 'View',
    ],
];
?>
<section class="sp-section" id="ereProfSectionCpaReview" aria-labelledby="ereProfCpaReviewTitle">
  <div class="sp-section__head">
    <h2 class="sp-section__title" id="ereProfCpaReviewTitle"><i class="bi bi-book" aria-hidden="true"></i> My CPA Review</h2>
    <a href="student_cpa_last_minute" class="sp-btn sp-btn--gold sp-btn--sm">
      <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
      <span>Last-Minute Review<?php if ($cpaLastMinute['total'] > 0): ?> (<?php echo (int) $cpaLastMinute['total']; ?>)<?php endif; ?></span>
    </a>
  </div>

  <div class="sp-cpa-grid">
    <?php foreach ($cpaCards as $c): ?>
      <a href="<?php echo h($c['href']); ?>" class="sp-cpa-tile">
        <div class="sp-cpa-tile__top">
          <span class="sp-cpa-tile__icon"><i class="bi <?php echo h($c['icon']); ?>"></i></span>
          <i class="bi bi-chevron-right sp-cpa-tile__chev" aria-hidden="true"></i>
        </div>
        <div class="sp-cpa-tile__count"><?php echo h((string) ($c['display'] ?? (string) (int) $c['count'])); ?></div>
        <div class="sp-cpa-tile__label"><?php echo h($c['label']); ?></div>
        <?php if (!empty($c['hint'])): ?>
          <div class="sp-cpa-tile__hint"><?php echo h($c['hint']); ?></div>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
