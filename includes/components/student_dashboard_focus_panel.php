<?php
/**
 * Inner content for student dashboard Focus panel (included twice: mobile <details> + desktop <aside>).
 * Expects variables from student_dashboard scope.
 */
$fpQuizInProgress = (int)($quizInProgressCount ?? 0);
$fpPreSubjects = (int)($preboardsSubjectsCount ?? 0);
$fpPreSets = (int)($preboardsSetsCount ?? 0);
$fpQuizSub = (int)($quizSubmittedCount ?? 0);
$fpPreSub = (int)($preboardsSubmittedCount ?? 0);
$fpQzDistinct = (int)($quizzesSubmittedDistinct ?? 0);
$fpPreDistinct = (int)($preboardsSetsSubmittedDistinct ?? 0);
$fpAccessDays = isset($focusAccessDaysLeft) ? (int)$focusAccessDaysLeft : null;
$fpAccessEndTs = isset($focusAccessEndTs) ? (int)$focusAccessEndTs : 0;
$fpAccessPct = isset($focusAccessPctUsed) ? (int)$focusAccessPctUsed : null;
?>
<div class="focus-flat-list">
  <div class="focus-flat-section">
    <p class="focus-flat-kicker m-0">Quizzes</p>
    <?php if (!empty($focusQuizRows)): ?>
      <ul class="focus-flat-items">
        <?php foreach ($focusQuizRows as $row):
            $qid = (int)($row['quiz_id'] ?? 0);
            $sid = (int)($row['subject_id'] ?? 0);
            $expiresRaw = $row['expires_at'] ?? null;
            $timeNote = '';
            if ($expiresRaw) {
                $ex = strtotime((string)$expiresRaw);
                if ($ex !== false) {
                    $remain = $ex - time();
                    if ($remain <= 0) {
                        $timeNote = 'Timer may expire soon';
                    } elseif ($remain < 3600) {
                        $timeNote = (int)ceil($remain / 60) . ' min left';
                    } else {
                        $timeNote = (int)floor($remain / 3600) . 'h left';
                    }
                }
            }
            $href = 'student_take_quiz?quiz_id=' . $qid . '&subject_id=' . $sid;
        ?>
        <li>
          <a href="<?php echo h($href); ?>" class="focus-flat-row-link">
            <span class="focus-flat-item-title block"><?php echo h((string)($row['quiz_title'] ?? 'Quiz')); ?></span>
            <span class="focus-flat-item-sub block"><?php echo h((string)($row['subject_name'] ?? '')); ?><?php echo $timeNote !== '' ? ' · ' . h($timeNote) : ''; ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="focus-flat-empty m-0 mt-1.5">No quizzes in progress.</p>
    <?php endif; ?>
  </div>

  <div class="focus-flat-section" title="<?php echo $fpPreSubjects; ?> subject<?php echo $fpPreSubjects === 1 ? '' : 's'; ?> · <?php echo $fpPreSets; ?> practice set<?php echo $fpPreSets === 1 ? '' : 's'; ?> available">
    <p class="focus-flat-kicker m-0">Preboards</p>
    <?php if (!empty($focusPreboardRows)): ?>
      <ul class="focus-flat-items">
        <?php foreach ($focusPreboardRows as $row):
            $pset = (int)($row['preboards_set_id'] ?? 0);
            $psub = (int)($row['preboards_subject_id'] ?? 0);
            $phref = 'student_take_preboard?preboards_set_id=' . $pset . '&preboards_subject_id=' . $psub;
        ?>
        <li>
          <a href="<?php echo h($phref); ?>" class="focus-flat-row-link">
            <span class="focus-flat-item-title block"><?php echo h((string)($row['set_title'] ?? 'Preboard')); ?></span>
            <span class="focus-flat-item-sub block"><?php echo h((string)($row['subject_name'] ?? '')); ?></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="focus-flat-empty m-0 mt-1.5">No preboards in progress.</p>
    <?php endif; ?>
  </div>
</div>
