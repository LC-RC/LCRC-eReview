<?php
if (!function_exists('professor_admin_catalog')) {
    http_response_code(404);
    exit;
}
/**
 * Permission checkboxes for create and edit.
 * Expects $grantable, $checkedFlip, and optionally $lockUngrantable with $editKeys.
 */
$grantFlip = array_flip($grantable);
$lockUngrantable = !empty($lockUngrantable);
?>
<div class="paa-groups">
  <?php foreach (professor_admin_catalog() as $group): ?>
    <fieldset class="paa-group">
      <legend><?php echo h($group['label']); ?></legend>
      <?php if ($group['id'] === 'examinations'): ?>
        <p class="paa-note">Teachers can view examinations that apply to their assigned students. Creating, editing, publishing, duplicating, and deleting examinations is not available for this account.</p>
      <?php endif; ?>
      <?php foreach ($group['keys'] as $key => $label): ?>
        <?php if (professor_admin_exam_management_key($key)) { continue; } ?>
        <?php
          $checked = isset($checkedFlip[$key]);
          $canGrant = isset($grantFlip[$key]);
          $locked = $lockUngrantable && $checked && !$canGrant;
          $disabled = !$canGrant || $locked;
        ?>
        <label class="paa-check<?php echo $disabled ? ' is-disabled' : ''; ?>">
          <input type="checkbox" name="permission_keys[]" value="<?php echo h($key); ?>" <?php echo $checked ? 'checked' : ''; ?> <?php echo $disabled ? 'disabled' : ''; ?>>
          <span><?php echo h($label); ?></span>
        </label>
        <?php if ($locked): ?>
          <input type="hidden" name="permission_keys[]" value="<?php echo h($key); ?>">
        <?php endif; ?>
      <?php endforeach; ?>
    </fieldset>
  <?php endforeach; ?>
</div>
