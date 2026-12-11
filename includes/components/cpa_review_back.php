<?php
/** Circular back button to Profile (matches Subjects / Preboards / Preweek subpages). */
$cpaBackLabel = $cpaBackLabel ?? 'Back to Profile';
?>
<div style="margin-bottom: 0.75rem;">
  <a href="student_profile#ereProfSectionCpaReview" class="cpa-sub-back-btn" aria-label="<?php echo h($cpaBackLabel); ?>" title="<?php echo h($cpaBackLabel); ?>">
    <i class="bi bi-arrow-left text-lg leading-none" aria-hidden="true"></i>
  </a>
</div>
