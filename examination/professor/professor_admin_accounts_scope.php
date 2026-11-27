<?php
if (!function_exists('professor_admin_scope_picker_catalog')) {
    http_response_code(404);
    exit;
}
$paaScopeSections = is_array($paaScopeCatalog['sections'] ?? null) ? $paaScopeCatalog['sections'] : [];
$paaScopeSchools = is_array($paaScopeCatalog['schools'] ?? null) ? $paaScopeCatalog['schools'] : [];
$paaScopeStudents = is_array($paaScopeCatalog['students'] ?? null) ? $paaScopeCatalog['students'] : [];
$paaScopeSelectedSections = is_array($paaScopeSelectedSections ?? null) ? $paaScopeSelectedSections : [];
$paaScopeSelectedStudents = is_array($paaScopeSelectedStudents ?? null) ? $paaScopeSelectedStudents : [];
$paaScopeSelectedSectionSchools = is_array($paaScopeSelectedSectionSchools ?? null) ? $paaScopeSelectedSectionSchools : [];
?>
<?php
$paaStudentTotal = (int) ($paaScopeCatalog['student_total'] ?? count($paaScopeStudents));
$paaStudentPage = max(1, (int) ($paaScopeCatalog['student_page'] ?? 1));
$paaStudentPages = max(1, (int) ($paaScopeCatalog['student_pages'] ?? 1));
?>
<fieldset class="paa-scope" data-paa-student-endpoint="professor_admin_accounts?scope_students=1">
  <legend class="paa-section-title">Student visibility</legend>
  <p class="paa-scope-note">No selection means this account cannot see any students. A student stays visible only while their current directory school matches the school stored on the section or individual assignment. The same section name at another school is not included.</p>
  <div class="paa-scope-block">
    <div class="paa-scope-head">
      <h3>Sections</h3>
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
      <?php if ($paaScopeSchools === []): ?>
        <p class="paa-scope-empty">No directory schools are available for you to assign.</p>
      <?php endif; ?>
      <div class="paa-scope-grid">
        <?php foreach ($paaScopeSections as $section): ?>
          <?php
            $sectionId = (int) ($section['section_id'] ?? 0);
            $selectedSchools = is_array($paaScopeSelectedSectionSchools[$sectionId] ?? null) ? $paaScopeSelectedSectionSchools[$sectionId] : [];
            $schoolChoices = is_array($section['school_choices'] ?? null) ? $section['school_choices'] : [];
            $schoolState = professor_admin_section_school_picker_state($schoolChoices, array_map('intval', array_keys($selectedSchools)));
            $schoolMode = (string) ($schoolState['mode'] ?? 'none');
            $sectionChecked = $schoolMode !== 'none' && isset($paaScopeSelectedSections[$sectionId]);
          ?>
          <div class="paa-section-grant">
            <label class="paa-check<?php echo $schoolMode === 'none' ? ' is-disabled' : ''; ?>">
              <input type="checkbox" name="section_ids[]" value="<?php echo $sectionId; ?>" data-paa-section <?php echo $sectionChecked ? 'checked' : ''; ?><?php echo $schoolMode === 'none' ? ' disabled' : ''; ?>>
              <span>
                <?php echo h((string) ($section['section_name'] ?? '')); ?>
                <small><?php echo (int) ($section['student_count'] ?? 0); ?> student<?php echo (int) ($section['student_count'] ?? 0) === 1 ? '' : 's'; ?> in this section name</small>
              </span>
            </label>
            <?php if ($schoolMode === 'single'): ?>
              <?php $onlySchool = $schoolChoices[0] ?? ['school_id' => 0, 'school_name' => '']; ?>
              <p class="paa-school-fixed">Directory school: <?php echo h((string) ($onlySchool['school_name'] ?? '')); ?></p>
              <input type="hidden" name="section_school[<?php echo $sectionId; ?>][]" value="<?php echo (int) ($onlySchool['school_id'] ?? 0); ?>">
            <?php elseif ($schoolMode === 'multiple'): ?>
              <label class="paa-field">Directory school
                <select class="paa-school-select" name="section_school[<?php echo $sectionId; ?>][]" multiple size="<?php echo max(2, min(4, count($schoolChoices))); ?>">
                  <?php foreach ($schoolChoices as $school): ?>
                    <?php $schoolId = (int) ($school['school_id'] ?? 0); ?>
                    <option value="<?php echo $schoolId; ?>" <?php echo in_array($schoolId, $schoolState['selected_ids'], true) ? 'selected' : ''; ?>><?php echo h((string) ($school['school_name'] ?? '')); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php else: ?>
              <p class="paa-school-error">No student in this section has a valid directory school.</p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <p class="paa-scope-note">Examinations that apply to these students are visible automatically, including a general examination when one of these students is eligible. Visibility does not allow editing, publishing, or deleting that examination.</p>
  <div class="paa-scope-block" data-paa-student-block>
    <div class="paa-scope-head">
      <h3>Individual students</h3>
    </div>
    <div data-paa-selected>
      <?php foreach (array_keys($paaScopeSelectedStudents) as $selectedStudentId): ?>
        <input type="hidden" name="student_ids[]" value="<?php echo (int) $selectedStudentId; ?>" data-paa-selected-id="<?php echo (int) $selectedStudentId; ?>">
      <?php endforeach; ?>
    </div>
    <label class="paa-field">Search
      <input type="search" data-paa-student-search placeholder="Search by name or email" autocomplete="off">
    </label>
    <div class="paa-student-list" data-paa-student-list>
      <?php foreach ($paaScopeStudents as $student): ?>
        <?php $studentId = (int) ($student['user_id'] ?? 0); ?>
        <label class="paa-check">
          <input type="checkbox" value="<?php echo $studentId; ?>" data-paa-student-pick="<?php echo $studentId; ?>" <?php echo isset($paaScopeSelectedStudents[$studentId]) ? 'checked' : ''; ?>>
          <span>
            <?php echo h((string) ($student['full_name'] ?? '')); ?>
            <small><?php echo h((string) ($student['email'] ?? '')); ?><?php echo ($student['section'] ?? '') !== '' ? ' · ' . h((string) $student['section']) : ' · No section'; ?><?php echo ($student['directory_school'] ?? '') !== '' ? ' · ' . h((string) $student['directory_school']) : ''; ?></small>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <p class="paa-scope-empty" data-paa-student-none <?php echo $paaScopeStudents === [] ? '' : 'hidden'; ?>>No students match that search.</p>
    <div class="paa-student-pager" data-paa-student-pager data-page="<?php echo $paaStudentPage; ?>" data-pages="<?php echo $paaStudentPages; ?>">
      <button type="button" class="paa-text-btn" data-paa-student-prev <?php echo $paaStudentPage <= 1 ? 'disabled' : ''; ?>>Previous</button>
      <span data-paa-student-meta>Page <?php echo $paaStudentPage; ?> of <?php echo $paaStudentPages; ?> · <?php echo $paaStudentTotal; ?> students</span>
      <button type="button" class="paa-text-btn" data-paa-student-next <?php echo $paaStudentPage >= $paaStudentPages ? 'disabled' : ''; ?>>Next</button>
    </div>
  </div>
</fieldset>
