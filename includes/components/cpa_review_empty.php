<?php
/**
 * Empty state for My CPA Review list pages (clean white card, no icon bg, gold primary CTA).
 */
$cpaEmptyIcon = $cpaEmptyIcon ?? 'bi-inbox';
$cpaEmptyTitle = $cpaEmptyTitle ?? 'Nothing here yet';
$cpaEmptyText = $cpaEmptyText ?? '';
$cpaEmptyCtaHref = $cpaEmptyCtaHref ?? '';
$cpaEmptyCtaLabel = $cpaEmptyCtaLabel ?? 'Get started';
?>
<div class="cpa-empty rounded-xl border border-slate-200 bg-white text-center" style="padding:2.75rem 1.5rem;box-shadow:0 1px 2px rgba(15,23,42,0.04);">
  <i class="bi <?php echo h($cpaEmptyIcon); ?>" aria-hidden="true" style="display:inline-block;font-size:2.25rem;line-height:1;color:#D97706;margin-bottom:0.85rem;"></i>
  <p class="text-base font-bold text-slate-900 m-0"><?php echo h($cpaEmptyTitle); ?></p>
  <?php if ($cpaEmptyText !== ''): ?>
    <p class="text-sm text-slate-600" style="margin:0.35rem auto 0;max-width:520px;line-height:1.5;"><?php echo h($cpaEmptyText); ?></p>
  <?php endif; ?>
  <?php if ($cpaEmptyCtaHref !== '' && $cpaEmptyCtaHref !== '#'): ?>
    <div style="margin-top:1.15rem;">
      <a href="<?php echo h($cpaEmptyCtaHref); ?>" class="cpa-toolbar-btn is-active">
        <?php echo h($cpaEmptyCtaLabel); ?>
      </a>
    </div>
  <?php elseif ($cpaEmptyCtaHref === '#' && $cpaEmptyCtaLabel !== ''): ?>
    <p class="text-sm font-semibold" style="color:#1F58C3;margin:1rem 0 0;"><?php echo h($cpaEmptyCtaLabel); ?></p>
  <?php endif; ?>
</div>
