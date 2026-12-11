<?php
/**
 * Filter bar for CPA Review list pages (Subjects-style clean card, gold primary).
 */
$cpaFilterAction = $cpaFilterAction ?? '';
$cpaSubjects = $cpaSubjects ?? [];
$cpaLessons = $cpaLessons ?? [];
$cpaShowLesson = !empty($cpaShowLesson);
$cpaShowSort = $cpaShowSort ?? true;
$cpaExtraFilters = $cpaExtraFilters ?? '';
$cpaFilterActions = $cpaFilterActions ?? '';
$cpaQ = (string) ($cpaQ ?? ($_GET['q'] ?? ''));
$cpaSubjectId = (int) ($cpaSubjectId ?? ($_GET['subject_id'] ?? 0));
$cpaLessonId = (int) ($cpaLessonId ?? ($_GET['lesson_id'] ?? 0));
$cpaSort = (string) ($cpaSort ?? ($_GET['sort'] ?? 'updated_desc'));
?>
<form method="get" action="<?php echo h($cpaFilterAction); ?>" class="cpa-filters rounded-xl border border-slate-200 bg-white flex flex-wrap items-end gap-3" style="padding:1rem 1.25rem;margin-bottom:1.25rem;box-shadow:0 1px 2px rgba(15,23,42,0.04);">
  <div class="flex-1 min-w-[160px]">
    <label class="block text-xs font-bold uppercase tracking-wide text-slate-500 mb-1">Search</label>
    <input type="search" name="q" value="<?php echo h($cpaQ); ?>" placeholder="Search…" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
  </div>
  <div class="min-w-[140px]">
    <label class="block text-xs font-bold uppercase tracking-wide text-slate-500 mb-1">Subject</label>
    <select name="subject_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
      <option value="0">All subjects</option>
      <?php foreach ($cpaSubjects as $s): ?>
        <option value="<?php echo (int) $s['subject_id']; ?>" <?php echo $cpaSubjectId === (int) $s['subject_id'] ? 'selected' : ''; ?>><?php echo h($s['subject_name']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php if ($cpaShowLesson): ?>
  <div class="min-w-[140px]">
    <label class="block text-xs font-bold uppercase tracking-wide text-slate-500 mb-1">Lesson</label>
    <select name="lesson_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
      <option value="0">All lessons</option>
      <?php foreach ($cpaLessons as $l): ?>
        <option value="<?php echo (int) $l['lesson_id']; ?>" <?php echo $cpaLessonId === (int) $l['lesson_id'] ? 'selected' : ''; ?>><?php echo h($l['title']); ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <?php if ($cpaShowSort): ?>
  <div class="min-w-[120px]">
    <label class="block text-xs font-bold uppercase tracking-wide text-slate-500 mb-1">Sort</label>
    <select name="sort" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 bg-white">
      <option value="updated_desc" <?php echo $cpaSort === 'updated_desc' ? 'selected' : ''; ?>>Recently updated</option>
      <option value="newest" <?php echo $cpaSort === 'newest' ? 'selected' : ''; ?>>Newest</option>
      <option value="oldest" <?php echo $cpaSort === 'oldest' ? 'selected' : ''; ?>>Oldest</option>
      <option value="title" <?php echo $cpaSort === 'title' ? 'selected' : ''; ?>>Title A–Z</option>
    </select>
  </div>
  <?php endif; ?>
  <?php echo $cpaExtraFilters; ?>
  <button type="submit" class="cpa-toolbar-btn is-active" style="padding:0.52rem 1.05rem;">Filter</button>
  <?php if ($cpaFilterActions !== ''): ?>
    <?php echo $cpaFilterActions; ?>
  <?php endif; ?>
</form>
