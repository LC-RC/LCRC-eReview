<?php
/**
 * Profile section: My CPA Review workspace (merged from the former sidebar page).
 * Expects $conn and $uid from student_profile.php.
 */
require_once __DIR__ . '/../student_cpa_review.php';

$cpaUserId = (int) ($uid ?? getCurrentUserId());
student_cpa_review_ensure_schema($conn);
$cpaCounts = student_cpa_dashboard_counts($conn, $cpaUserId);
$cpaActivity = student_cpa_recent_activity($conn, $cpaUserId, 10);
$cpaContinue = student_cpa_continue_review($conn, $cpaUserId);
$cpaFocus = student_cpa_your_focus($conn, $cpaUserId, 5);
$cpaProgressPct = student_cpa_overall_progress_pct($conn, $cpaUserId);
$cpaLastMinute = student_cpa_last_minute_pack($conn, $cpaUserId);

$cpaCards = [
    ['label' => 'Notes', 'count' => $cpaCounts['notes'], 'href' => 'student_cpa_notes', 'icon' => 'bi-journal-text', 'hint' => 'Study notebook'],
    ['label' => 'Bookmarks', 'count' => $cpaCounts['bookmarks'], 'href' => 'student_cpa_bookmarks', 'icon' => 'bi-bookmark', 'hint' => 'Return later'],
    ['label' => 'Important', 'count' => $cpaCounts['important'], 'href' => 'student_cpa_important', 'icon' => 'bi-star', 'hint' => 'Key concepts'],
    ['label' => 'Mistakes', 'count' => $cpaCounts['mistakes'], 'href' => 'student_cpa_mistakes', 'icon' => 'bi-x-octagon', 'hint' => $cpaCounts['mistakes_unreviewed'] > 0 ? ($cpaCounts['mistakes_unreviewed'] . ' unreviewed') : 'Review wrong answers'],
    ['label' => 'Quick Review', 'count' => $cpaCounts['quick_review'], 'href' => 'student_cpa_quick_review', 'icon' => 'bi-lightning-charge', 'hint' => 'Condensed cards'],
    [
        'label' => 'Progress',
        'href' => 'student_cpa_progress',
        'icon' => 'bi-graph-up',
        'hint' => $cpaProgressPct !== null ? 'Overall study progress' : 'Videos & quiz accuracy',
        'count' => $cpaProgressPct,
        'display' => $cpaProgressPct !== null ? ((int) $cpaProgressPct . '%') : 'View',
        'is_progress' => true,
    ],
];

$cpaActivityIcon = static function (string $action): string {
    if (str_contains($action, 'note')) {
        return 'bi-journal-text';
    }
    if (str_contains($action, 'bookmark')) {
        return 'bi-bookmark';
    }
    if (str_contains($action, 'mistake')) {
        return 'bi-x-octagon';
    }
    if (str_contains($action, 'concept') || str_contains($action, 'important')) {
        return 'bi-star';
    }
    if (str_contains($action, 'quick')) {
        return 'bi-lightning-charge';
    }
    return 'bi-circle';
};
?>
<section class="ere-prof__section ere-prof__section--delay-1" id="ereProfSectionCpaReview" aria-labelledby="ereProfCpaReviewTitle">
  <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
    <h2 class="ere-prof__section-head m-0" id="ereProfCpaReviewTitle"><i class="bi bi-book" aria-hidden="true"></i> My CPA Review</h2>
    <a href="student_cpa_last_minute" class="cpa-last-minute-btn">
      <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
      <span>Last-Minute Review<?php if ($cpaLastMinute['total'] > 0): ?> (<?php echo (int) $cpaLastMinute['total']; ?>)<?php endif; ?></span>
    </a>
  </div>

  <div class="cpa-page">
    <div class="grid grid-cols-2 md:grid-cols-3 gap-3 mb-5">
      <?php foreach ($cpaCards as $c): ?>
        <a href="<?php echo h($c['href']); ?>" class="cpa-count-card cpa-workspace-card">
          <div class="flex items-center justify-between mb-3">
            <span class="cpa-card-icon"><i class="bi <?php echo h($c['icon']); ?>"></i></span>
            <i class="bi bi-chevron-right text-[#1665A0]/40"></i>
          </div>
          <div class="cpa-count"><?php echo h((string) ($c['display'] ?? (string) (int) $c['count'])); ?></div>
          <div class="cpa-count-label"><?php echo h($c['label']); ?></div>
          <?php if (!empty($c['hint'])): ?>
            <div class="text-xs text-[#64748b] mt-1"><?php echo h($c['hint']); ?></div>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <?php if ($cpaContinue): ?>
      <?php
        $cpaHeadline = $cpaContinue['subject_name'];
        if (!empty($cpaContinue['topic'])) {
            $cpaHeadline .= ' — ' . $cpaContinue['topic'];
        }
      ?>
      <div class="mb-5 rounded-2xl border border-[#1665A0]/15 bg-white p-5 shadow-[0_1px_4px_rgba(15,23,42,0.06)]">
        <h3 class="text-base font-bold text-[#143D59] m-0 mb-3 flex items-center gap-2"><i class="bi bi-play-circle text-[#1665A0]"></i> Continue your review</h3>
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="min-w-0">
            <p class="font-semibold text-[#143D59] m-0 text-lg"><?php echo h($cpaHeadline); ?></p>
            <p class="text-sm text-[#64748b] mt-1 mb-0">Last activity: <?php echo h($cpaContinue['activity_label']); ?><?php if (!empty($cpaContinue['detail'])): ?> — <?php echo h($cpaContinue['detail']); ?><?php endif; ?></p>
          </div>
          <div class="flex flex-wrap gap-2">
            <?php if (!empty($cpaContinue['note_id'])): ?>
              <a href="student_cpa_notes" class="cpa-toolbar-btn is-active">View note</a>
            <?php elseif (!empty($cpaContinue['important_id'])): ?>
              <a href="student_cpa_important?edit=<?php echo (int) $cpaContinue['important_id']; ?>" class="cpa-toolbar-btn is-active">View concept</a>
            <?php elseif (!empty($cpaContinue['bookmarks'])): ?>
              <a href="student_cpa_bookmarks" class="cpa-toolbar-btn is-active">Open bookmarks</a>
            <?php elseif (!empty($cpaContinue['mistakes'])): ?>
              <a href="student_cpa_mistakes?reviewed=no" class="cpa-toolbar-btn is-active">Review mistakes</a>
            <?php endif; ?>
            <?php if (!empty($cpaContinue['lesson_id'])): ?>
              <a href="student_lesson_viewer?lesson_id=<?php echo (int) $cpaContinue['lesson_id']; ?>&subject_id=<?php echo (int) ($cpaContinue['subject_id'] ?? 0); ?>" class="cpa-toolbar-btn">Open lesson</a>
            <?php elseif (!empty($cpaContinue['subject_id'])): ?>
              <a href="student_subject?subject_id=<?php echo (int) $cpaContinue['subject_id']; ?>" class="cpa-toolbar-btn">Open subject</a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="mb-5 rounded-2xl border border-[#1665A0]/15 bg-gradient-to-b from-[#f4f8fe] to-white p-5 shadow-[0_1px_4px_rgba(15,23,42,0.06)]">
      <h3 class="text-base font-bold text-[#143D59] m-0 mb-3 flex items-center gap-2"><i class="bi bi-bullseye text-[#1665A0]"></i> Your focus</h3>
      <?php if (empty($cpaFocus)): ?>
        <p class="text-sm text-[#64748b] m-0">No focus areas yet. Submit quizzes and save mistakes from wrong answers — subjects with lower accuracy or unreviewed mistakes will appear here.</p>
      <?php else: ?>
        <ul class="space-y-3 m-0 p-0 list-none">
          <?php foreach ($cpaFocus as $f): ?>
            <li class="rounded-xl bg-white border border-[#1665A0]/10 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
              <div class="min-w-0">
                <p class="font-semibold text-[#143D59] m-0"><?php echo h($f['subject_name']); ?></p>
                <p class="text-sm text-[#64748b] mt-1 mb-0">
                  <?php if ($f['accuracy'] !== null): ?>
                    <?php echo h(number_format((float) $f['accuracy'], 0)); ?>% quiz accuracy
                  <?php else: ?>
                    Quiz accuracy unavailable
                  <?php endif; ?>
                  <?php if ((int) $f['unreviewed'] > 0): ?>
                    · <?php echo (int) $f['unreviewed']; ?> unreviewed mistake<?php echo (int) $f['unreviewed'] === 1 ? '' : 's'; ?>
                  <?php elseif ((int) $f['total_mistakes'] > 0): ?>
                    · <?php echo (int) $f['total_mistakes']; ?> saved mistake<?php echo (int) $f['total_mistakes'] === 1 ? '' : 's'; ?>
                  <?php endif; ?>
                </p>
              </div>
              <div class="flex flex-wrap gap-2">
                <?php if ((int) $f['unreviewed'] > 0 || (int) $f['total_mistakes'] > 0): ?>
                  <a href="student_cpa_mistakes?subject_id=<?php echo (int) $f['subject_id']; ?>&reviewed=no" class="cpa-toolbar-btn">Review mistakes</a>
                <?php endif; ?>
                <a href="student_subject?subject_id=<?php echo (int) $f['subject_id']; ?>" class="cpa-toolbar-btn is-active">Review topic</a>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
      <div class="rounded-2xl border border-[#1665A0]/12 bg-gradient-to-b from-[#f4f8fe] to-white shadow-[0_1px_4px_rgba(15,23,42,0.08)] p-5">
        <h3 class="text-base font-bold text-[#143D59] m-0 mb-3 flex items-center gap-2"><i class="bi bi-activity"></i> Recent CPA activity</h3>
        <?php
          $cpaVisibleActivity = [];
          foreach ($cpaActivity as $a) {
              $sum = trim((string) ($a['summary'] ?? $a['action'] ?? ''));
              if ($sum === '' || preg_match('/\b(sample|smoke|demo)\b/i', $sum)) {
                  continue;
              }
              $cpaVisibleActivity[] = $a + ['_sum' => $sum];
          }
        ?>
        <?php if (empty($cpaVisibleActivity)): ?>
          <p class="text-sm text-[#64748b] m-0">No activity yet. Use Add Note or Bookmark on a lesson, then manage everything here.</p>
        <?php else: ?>
          <ul class="space-y-2.5 m-0 p-0 list-none">
            <?php foreach ($cpaVisibleActivity as $a): ?>
              <li class="flex items-start gap-2.5 text-sm">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#e8f2fa] text-[#1665A0]"><i class="bi <?php echo h($cpaActivityIcon((string) ($a['action'] ?? ''))); ?>"></i></span>
                <div class="min-w-0 flex-1 border-b border-[#1665A0]/8 pb-2">
                  <div class="text-[#143D59] font-medium"><?php echo h($a['_sum']); ?></div>
                  <div class="text-xs text-[#64748b]"><?php echo !empty($a['created_at']) ? h(date('M j, g:i A', strtotime($a['created_at']))) : ''; ?></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>

      <div class="rounded-2xl border border-[#1665A0]/12 bg-gradient-to-b from-[#f4f8fe] to-white shadow-[0_1px_4px_rgba(15,23,42,0.08)] p-5">
        <div class="flex items-center justify-between gap-2 mb-3">
          <h3 class="text-base font-bold text-[#143D59] m-0 flex items-center gap-2"><i class="bi bi-pin-angle"></i> Pre-exam pack</h3>
          <a href="student_cpa_last_minute" class="text-xs font-semibold text-[#1665A0] hover:underline">Open Last-Minute Review</a>
        </div>
        <p class="text-sm text-[#64748b] m-0 mb-3">Pinned concepts, starred notes, unreviewed mistakes, and important quick cards — ready for exam week.</p>
        <div class="grid grid-cols-2 gap-2 text-sm">
          <div class="rounded-lg bg-white border border-[#1665A0]/10 px-3 py-2"><span class="font-bold text-[#143D59]"><?php echo count($cpaLastMinute['concepts']); ?></span> <span class="text-[#64748b]">concepts</span></div>
          <div class="rounded-lg bg-white border border-[#1665A0]/10 px-3 py-2"><span class="font-bold text-[#143D59]"><?php echo count($cpaLastMinute['notes']); ?></span> <span class="text-[#64748b]">starred notes</span></div>
          <div class="rounded-lg bg-white border border-[#1665A0]/10 px-3 py-2"><span class="font-bold text-[#143D59]"><?php echo count($cpaLastMinute['mistakes']); ?></span> <span class="text-[#64748b]">unreviewed</span></div>
          <div class="rounded-lg bg-white border border-[#1665A0]/10 px-3 py-2"><span class="font-bold text-[#143D59]"><?php echo count($cpaLastMinute['quick']); ?></span> <span class="text-[#64748b]">quick cards</span></div>
        </div>
      </div>
    </div>
  </div>
</section>
