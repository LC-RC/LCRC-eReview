<?php
/**
 * Registration enrollment mode + catalog selection (Phase 4).
 * Expects $regPackages from commerce helpers.
 */
$regPackages = $regPackages ?? [];
$enrollHelp = 'Choose how you want to enroll. Package prices are based on the current catalog. Payment follows email verification. Complete your GCash payment and upload your proof of payment to finalize your request.';
$packageHelp = 'Full CPA Online Review packages with duration and features. Prices match the current catalog.';
$freeAccessHelp = 'No payment, GCash QR code, proof of payment, or reference number is required. Once you verify your email, an administrator will review your request and assign your package access, including its duration.';
?>
<div class="reg-section-block">
<div class="reg-section-head">
  <div class="reg-section-title-row">
    <span class="reg-section-label" id="reg-label-enrollment">Enrollment</span>
    <button type="button"
            class="reg-section-help"
            aria-label="Enrollment help"
            data-tip="<?php echo htmlspecialchars($enrollHelp, ENT_QUOTES, 'UTF-8'); ?>">?</button>
  </div>
</div>
<div class="reg-section-block__body">

<input type="hidden" name="enrollment_path" id="reg-enrollment_path" :value="enrollmentPath" required>
<input type="hidden" name="package_id" id="reg-package_id" :value="packageId || ''">

<div class="reg-enroll-options" role="radiogroup" aria-label="Enrollment type">

  <!-- Package -->
  <div class="reg-enroll-option"
       :class="enrollmentPath === 'package' ? 'reg-enroll-option--open' : ''">
    <button type="button"
            class="reg-enroll-card text-left"
            :class="enrollmentPath === 'package' ? 'reg-enroll-card--active' : ''"
            @click="enrollmentPath = (enrollmentPath === 'package' ? '' : 'package'); if (enrollmentPath === 'package') { packageId = packageId || null }"
            :aria-pressed="enrollmentPath === 'package'"
            :aria-expanded="enrollmentPath === 'package'">
      <span class="reg-enroll-card__title">Package</span>
      <span class="reg-enroll-card__sub reg-hover-tip"
            data-tip="<?php echo htmlspecialchars($packageHelp, ENT_QUOTES, 'UTF-8'); ?>">Full CPA Online Review packages · catalog pricing</span>
      <i class="bi reg-enroll-card__chevron"
         :class="enrollmentPath === 'package' ? 'bi-chevron-up' : 'bi-chevron-down'"
         aria-hidden="true"></i>
    </button>
    <div class="reg-enroll-panel" :aria-hidden="enrollmentPath !== 'package'">
      <div class="reg-enroll-panel__inner">
        <div class="reg-enroll-panel__body space-y-3">
          <p class="text-sm text-slate-600" x-show="packages.length === 0">No purchasable packages are available yet. Please check back later or contact support.</p>
          <template x-for="pkg in packages" :key="pkg.package_id">
            <label class="block rounded-xl border-2 p-4 cursor-pointer transition reg-package-card"
                   :class="String(packageId) === String(pkg.package_id) ? 'reg-enroll-card--active' : ''">
              <div class="flex gap-3 items-start">
                <input type="radio" class="mt-1" name="package_id_radio" :value="pkg.package_id" x-model.number="packageId">
                <div class="min-w-0 flex-1">
                  <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="font-bold text-slate-900" x-text="pkg.name"></span>
                    <span class="font-extrabold text-[#1F58C3]" x-text="pkg.price_display"></span>
                  </div>
                  <p class="text-sm text-slate-600 mt-2 reg-hover-tip"
                     :data-tip="pkg.description || ('CPA Online Review Package — full LMS access for ' + pkg.duration_value + ' months.')"
                     x-text="'Full LMS access · ' + pkg.duration_value + ' months'"></p>
                  <p class="mt-2 text-xs font-semibold text-emerald-700">Full LMS access included</p>
                </div>
              </div>
            </label>
          </template>
          <span id="reg-error-package_id" class="reg-inline-error" role="alert" aria-live="polite"></span>
        </div>
      </div>
    </div>
  </div>

  <!-- Free Access -->
  <div class="reg-enroll-option"
       :class="enrollmentPath === 'free_access' ? 'reg-enroll-option--open' : ''">
    <button type="button"
            class="reg-enroll-card text-left"
            :class="enrollmentPath === 'free_access' ? 'reg-enroll-card--active' : ''"
            @click="enrollmentPath = (enrollmentPath === 'free_access' ? '' : 'free_access'); if (enrollmentPath === 'free_access') { packageId = null }"
            :aria-pressed="enrollmentPath === 'free_access'"
            :aria-expanded="enrollmentPath === 'free_access'">
      <span class="reg-enroll-card__title">Free Access</span>
      <span class="reg-enroll-card__sub reg-hover-tip"
            data-tip="<?php echo htmlspecialchars($freeAccessHelp, ENT_QUOTES, 'UTF-8'); ?>">No payment · admin assigns access after email verify</span>
      <i class="bi reg-enroll-card__chevron"
         :class="enrollmentPath === 'free_access' ? 'bi-chevron-up' : 'bi-chevron-down'"
         aria-hidden="true"></i>
    </button>
    <div class="reg-enroll-panel" :aria-hidden="enrollmentPath !== 'free_access'">
      <div class="reg-enroll-panel__inner">
        <div class="reg-enroll-panel__body space-y-3">
          <div>
            <label class="reg-top-label" for="reg-free_access_note">Optional note for admin</label>
            <textarea class="auth-input w-full rounded-xl border px-4 py-3 text-sm" name="free_access_note" id="reg-free_access_note" rows="3" maxlength="1000" placeholder="Tell us briefly why you are requesting free access (optional)" x-model="freeAccessNote"></textarea>
          </div>
        </div>
      </div>
    </div>
  </div>

</div>
<span id="reg-error-enrollment_path" class="reg-inline-error" role="alert" aria-live="polite"></span>

</div>
</div>
