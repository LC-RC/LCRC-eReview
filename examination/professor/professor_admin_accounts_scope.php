<?php
if (!function_exists('professor_admin_scope_picker_catalog')) {
    http_response_code(404);
    exit;
}
$paaScopeSections = is_array($paaScopeCatalog['sections'] ?? null) ? $paaScopeCatalog['sections'] : [];
$paaScopeSchools = is_array($paaScopeCatalog['schools'] ?? null) ? $paaScopeCatalog['schools'] : [];
$paaScopeSelectedSections = is_array($paaScopeSelectedSections ?? null) ? $paaScopeSelectedSections : [];
$paaSelectedSchoolId = (int) ($formSchoolId ?? 0);
$paaScopeSchoolCount = (int) ($paaScopeSchoolCount ?? 0);
?>
<fieldset class="paa-scope" data-paa-scope>
  <legend class="paa-section-title">School and sections</legend>
  <p class="paa-scope-note">Choose one directory school, then the sections at that school. Students in an unchecked section stay hidden. The same section name at another school is not included.</p>
  <?php if ($paaScopeSchoolCount > 1): ?>
    <p class="paa-scope-note">This account currently has sections at more than one school. Saving keeps only the school and sections selected here. Individual student assignments stay stored.</p>
  <?php endif; ?>
  <label class="paa-field">School
    <select name="school_id" required data-paa-school>
      <option value="">Select a school</option>
      <?php foreach ($paaScopeSchools as $school): ?>
        <?php $schoolId = (int) ($school['school_id'] ?? 0); ?>
        <option value="<?php echo $schoolId; ?>" <?php echo $schoolId === $paaSelectedSchoolId ? 'selected' : ''; ?>><?php echo h((string) ($school['school_name'] ?? '')); ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php if ($paaScopeSchools === []): ?>
    <p class="paa-scope-empty">No directory schools are available for you to assign.</p>
  <?php endif; ?>
  <div class="paa-scope-block">
    <div class="paa-scope-head">
      <h3>Assigned sections</h3>
      <?php if ($paaScopeSections !== []): ?>
        <div class="paa-scope-tools">
          <button type="button" class="paa-text-btn" data-paa-sections-all>Select all</button>
          <button type="button" class="paa-text-btn" data-paa-sections-none>Deselect all</button>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($paaScopeSections === []): ?>
      <p class="paa-scope-empty">No sections are available for you to assign.</p>
    <?php else: ?>
      <div class="paa-scope-grid">
        <?php foreach ($paaScopeSections as $section): ?>
          <?php
            $sectionId = (int) ($section['section_id'] ?? 0);
            $schoolChoices = is_array($section['school_choices'] ?? null) ? $section['school_choices'] : [];
            $choiceIds = [];
            foreach ($schoolChoices as $schoolChoice) {
                $choiceId = (int) ($schoolChoice['school_id'] ?? 0);
                if ($choiceId > 0) {
                    $choiceIds[$choiceId] = $choiceId;
                }
            }
            $sectionChecked = $paaSelectedSchoolId > 0
                && isset($paaScopeSelectedSections[$sectionId])
                && isset($choiceIds[$paaSelectedSchoolId]);
          ?>
          <div class="paa-section-grant" data-paa-schools="<?php echo h(implode(',', array_values($choiceIds))); ?>" <?php echo ($paaSelectedSchoolId > 0 && isset($choiceIds[$paaSelectedSchoolId])) ? '' : 'hidden'; ?>>
            <label class="paa-check<?php echo $choiceIds === [] ? ' is-disabled' : ''; ?>">
              <input type="checkbox" name="section_ids[]" value="<?php echo $sectionId; ?>" data-paa-section <?php echo $sectionChecked ? 'checked' : ''; ?><?php echo ($choiceIds === [] || $paaSelectedSchoolId <= 0 || !isset($choiceIds[$paaSelectedSchoolId])) ? ' disabled' : ''; ?>>
              <span>
                <?php echo h((string) ($section['section_name'] ?? '')); ?>
                <small><?php echo (int) ($section['student_count'] ?? 0); ?> student<?php echo (int) ($section['student_count'] ?? 0) === 1 ? '' : 's'; ?> in this section name</small>
              </span>
            </label>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="paa-scope-empty" data-paa-section-none hidden>No sections at this school are available to assign.</p>
    <?php endif; ?>
  </div>
  <p class="paa-scope-note">Examinations that apply to students in the selected sections are visible, including a general examination when one of those students is eligible. Visibility does not allow editing, publishing, or deleting that examination.</p>
</fieldset>
