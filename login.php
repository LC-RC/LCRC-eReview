<?php
require_once 'session_config.php';
require_once 'db.php';
require_once 'auth.php';
require_once 'login_rate_limit.php';

if (isLoggedIn() && verifySession()) {
    require_once __DIR__ . '/includes/platform_access.php';
    require_once __DIR__ . '/includes/college_schema.php';
    $uid = (int) getCurrentUserId();
    $userRow = ereview_user_load_platform_row($conn, $uid);
    if ($userRow && !isStaffRole((string) ($userRow['role'] ?? '')) && ereview_user_enterable_portals($conn, $uid, $userRow) === []) {
        $preferCollege = in_array('college_examination', ereview_user_available_portals($conn, $uid, $userRow), true);
        ereview_session_end_no_enterable_portal($preferCollege);
    }
    header('Location: ' . ($userRow ? ereview_resolve_post_login_url($conn, $userRow) : dashboardUrlForRole(getCurrentUserRole())));
    exit;
}

// Magic link sign-in: validate token and log user in
if (!empty($_GET['magic'])) {
    require_once __DIR__ . '/magic_link.php';
    $magicRaw = $_GET['magic'];
    $magicResult = validateMagicLinkToken($magicRaw);
    if ($magicResult !== null) {
        $stmt = mysqli_prepare($conn, "SELECT user_id, full_name, role, status, access_end FROM users WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $magicResult['user_id']);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        if ($user) {
            require_once __DIR__ . '/includes/college_schema.php';
            require_once __DIR__ . '/includes/college_exam_helpers.php';
            $examBlock = college_exam_login_blocked_by_active_exam_session($conn, (int)$user['user_id']);
            if ($examBlock !== null) {
                $_SESSION['error'] = $examBlock;
                $_SESSION['error_type'] = 'exam_session_active';
                header('Location: login');
                exit;
            }
            if (!isStaffRole($user['role'])) {
                require_once __DIR__ . '/includes/platform_access.php';
                $gate = ereview_user_can_authenticate($conn, $user);
                if (empty($gate['ok'])) {
                    $_SESSION['error'] = (string) ($gate['error'] ?? 'Your account is not approved yet.');
                    $_SESSION['error_type'] = (string) ($gate['error_type'] ?? 'not_approved');
                    header('Location: login');
                    exit;
                }
            }
            if ((string) ($user['role'] ?? '') === 'professor_admin') {
                require_once __DIR__ . '/examination/includes/professor_admin_permissions.php';
                if (!professor_admin_login_allowed($conn, (int) $user['user_id'])) {
                    deleteMagicLinkToken($magicResult['token_id']);
                    $_SESSION['error'] = 'This Professor Admin account is disabled.';
                    $_SESSION['error_type'] = 'account_disabled';
                    header('Location: login');
                    exit;
                }
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['created'] = time();
            $_SESSION['last_activity'] = time();
            require_once __DIR__ . '/includes/platform_access.php';
            ereview_session_mark_identity_auth('magic');
            deleteMagicLinkToken($magicResult['token_id']);
            if (!isStaffRole((string) ($user['role'] ?? ''))
                && ereview_user_enterable_portals($conn, (int) $user['user_id'], $user) === []
            ) {
                $preferCollege = ereview_user_has_college_examination_access($conn, (int) $user['user_id'], $user);
                ereview_session_end_no_enterable_portal($preferCollege);
            }
            $uid = (int) $user['user_id'];
            $now = date('Y-m-d H:i:s');
            $ip = function_exists('getLoginClientIp') ? getLoginClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '');
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
            $upd = @mysqli_prepare($conn, 'UPDATE users SET last_login_at = ?, last_login_ip = ?, last_login_user_agent = ? WHERE user_id = ?');
            if ($upd) {
                mysqli_stmt_bind_param($upd, 'sssi', $now, $ip, $ua, $uid);
                @mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
            }
            setUserPresenceStatus($uid, true);
            if (verifySession()) {
                header('Location: ' . ereview_resolve_post_login_url($conn, $user));
                exit;
            }
        }
    }
    $_SESSION['error'] = 'This sign-in link is invalid or has expired.';
    $_SESSION['error_type'] = 'invalid_credentials';
    header('Location: login');
    exit;
}

$pageTitle = 'Login';
unset($_SESSION['ereview_ui_portal']);
$error = $_SESSION['error'] ?? null;
$errorType = $_SESSION['error_type'] ?? 'invalid_credentials';
$rateLimitUntil = isset($_SESSION['rate_limit_until']) ? (int) $_SESSION['rate_limit_until'] : null;
unset($_SESSION['error'], $_SESSION['error_type']);

// DB is source of truth; clamp any legacy 15-minute lockouts down to 2 minutes.
list($dbRateLimited, $dbLockedUntil) = isLoginRateLimited();
if ($dbRateLimited && $dbLockedUntil !== null) {
    $rateLimitUntil = $dbLockedUntil;
    $_SESSION['rate_limit_until'] = $dbLockedUntil;
} elseif ($rateLimitUntil !== null && $rateLimitUntil > time()) {
    $rateLimitUntil = login_rate_limit_normalize_locked_until($rateLimitUntil, false);
    $_SESSION['rate_limit_until'] = $rateLimitUntil;
}

// Clear expired rate limit so we don't show the block on next load
if ($rateLimitUntil !== null && time() >= $rateLimitUntil) {
    unset($_SESSION['rate_limit_until']);
    $rateLimitUntil = null;
}

$showRateLimitBlock = $rateLimitUntil !== null && $rateLimitUntil > time();
$csrf = generateCSRFToken();

// CAPTCHA after 2+ failed attempts (when configured)
$loginAttemptCount = $showRateLimitBlock ? 0 : getLoginAttemptCount();
$recaptchaConfig = file_exists(__DIR__ . '/config/recaptcha_config.php') ? require __DIR__ . '/config/recaptcha_config.php' : [];
$recaptchaSiteKey = is_array($recaptchaConfig) ? trim($recaptchaConfig['site_key'] ?? '') : '';
$showRecaptcha = ($loginAttemptCount >= LOGIN_CAPTCHA_AFTER_ATTEMPTS && $recaptchaSiteKey !== '');

// Modal title by error type (clearer server-side messages)
$errorTitles = [
    'rate_limit' => 'Too many attempts',
    'not_approved' => 'Account not approved',
    'pending_approval' => 'Account not approved',
    'archived' => 'Account inactive',
    'rejected' => 'Account not approved',
    'no_platform_access' => 'No platform access',
    'access_expired' => 'Access expired',
    'invalid_credentials' => 'Incorrect credentials',
    'csrf' => 'Invalid request',
    'password_required' => 'Password required',
    'session_failed' => 'Session error',
    'google_no_account' => 'No account found',
    'google_not_verified' => 'Email not verified',
    'google_not_configured' => 'Temporarily unavailable',
    'exam_session_active' => 'Exam in progress elsewhere',
    'college_password_required' => 'College password required',
];
$errorModalTitle = $errorTitles[$errorType] ?? 'Incorrect credentials';
if (isset($_SESSION['google_redirect_uri'])) {
    unset($_SESSION['google_redirect_uri']);
}
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <?php require_once __DIR__ . '/includes/head_public.php'; ?>
  <?php require_once __DIR__ . '/includes/auth_theme_light_glass.php'; ?>
  <link rel="stylesheet" href="assets/css/auth-frame8-shell.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/auth-frame8-shell.css') ?: time(); ?>">
</head>
<body class="auth-page login-prototype login-frame8 min-h-screen font-sans antialiased" data-login-error="<?php echo ($error && !$showRateLimitBlock) ? '1' : '0'; ?>" data-login-error-message="<?php echo ($error && !$showRateLimitBlock) ? h($error) : ''; ?>" data-login-error-title="<?php echo ($error && !$showRateLimitBlock) ? h($errorModalTitle) : ''; ?>" data-login-error-type="<?php echo ($error && !$showRateLimitBlock) ? h($errorType) : ''; ?>" data-rate-limit-until="<?php echo $showRateLimitBlock ? $rateLimitUntil : ''; ?>">
  <div class="login-page-layout relative z-10">
    <div class="login-card-wrap">
      <div class="login-frame8-layout">
        <div class="login-frame8-form-col login-card">
          <header class="login-frame8-header">
            <a href="./" class="login-frame8-brand" aria-label="Back to LCRC eReview home">
              <img src="image%20assets/lms-logo.png" alt="" class="login-frame8-brand-logo" width="40" height="40" loading="eager" decoding="async">
              <span class="login-frame8-brand-text"><span class="blue">LCRC</span> <span class="amber">eReview</span></span>
            </a>
          </header>
          <main class="login-frame8-main">
            <div class="login-frame8-stack">
            <h1 class="login-frame8-title"><span class="blue">WELCOME</span> <span class="amber">BACK!</span></h1>
            <p class="login-frame8-subtitle">Sign in to continue your CPA review journey.</p>

            <?php if ($showRateLimitBlock): ?>
            <div class="login-ratelimit-block login-piece login-piece-3" id="login-ratelimit-block" data-until="<?php echo (int) $rateLimitUntil; ?>">
              <div class="login-ratelimit-block-icon-wrap">
                <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
              </div>
              <h2 class="login-ratelimit-block-title">Too many login attempts</h2>
              <p class="login-ratelimit-block-desc">For your security, we've temporarily limited sign-in from this device. You can try again when the timer below reaches zero.</p>
              <div class="login-ratelimit-countdown" id="login-ratelimit-countdown" role="timer" aria-live="polite">-</div>
              <p class="mt-3 text-xs text-amber-700/80">Attempts are limited to <?php echo LOGIN_RATE_LIMIT_MAX_ATTEMPTS; ?> in <?php echo (int) (LOGIN_RATE_LIMIT_WINDOW_SECONDS / 60); ?> minutes. Lockout lasts <?php echo (int) (LOGIN_RATE_LIMIT_LOCKOUT_SECONDS / 60); ?> minutes.</p>
              <p class="mt-2 text-xs"><a href="forgot_password" class="text-amber-600 hover:underline font-medium">Reset your password</a> to unlock sooner.</p>
            </div>
            <?php endif; ?>

            <div class="login-form-wrap" id="login-form-wrap"<?php if ($showRateLimitBlock): ?> style="display: none;"<?php endif; ?>>
              <form action="login_process" method="POST" class="login-form-fields" novalidate id="login-form"<?php if ($showRecaptcha): ?> data-recaptcha="1" data-recaptcha-key="<?php echo h($recaptchaSiteKey); ?>"<?php endif; ?>>
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <?php if ($showRecaptcha): ?>
                <input type="hidden" name="g-recaptcha-response" id="g-recaptcha-response" value="">
                <?php endif; ?>
                <div class="login-field login-piece login-piece-4">
                  <div class="relative float-label-wrap" id="login-email-wrap">
                    <label for="login-email" class="float-label">Email Address</label>
                    <span class="auth-input-icon-wrap absolute left-0 top-0 bottom-0 flex items-center justify-center input-icon" aria-hidden="true">
                      <i class="bi bi-envelope-fill" style="color:#003865;-webkit-text-fill-color:#003865;opacity:1" aria-hidden="true"></i>
                    </span>
                    <input
                      id="login-email"
                      name="email"
                      type="email"
                      inputmode="email"
                      autocomplete="email"
                      required
                      placeholder=" "
                      class="auth-input"
                      aria-describedby="email-error"
                    >
                  </div>
                  <p id="email-error" class="login-field-error" role="alert" aria-live="polite"></p>
                </div>

                <div class="login-field login-piece login-piece-5">
                  <div class="relative float-label-wrap auth-password-wrap" id="login-password-wrap">
                    <label for="login-password" class="float-label">Password</label>
                    <span class="auth-input-icon-wrap absolute left-0 top-0 bottom-0 flex items-center justify-center input-icon" aria-hidden="true">
                      <i class="bi bi-lock-fill" style="color:#003865;-webkit-text-fill-color:#003865;opacity:1" aria-hidden="true"></i>
                    </span>
                    <input
                      id="login-password"
                      name="password"
                      type="password"
                      autocomplete="current-password"
                      required
                      placeholder=" "
                      class="auth-input"
                      aria-describedby="password-error"
                    >
                    <button
                      type="button"
                      id="toggle-password"
                      class="auth-toggle-password"
                      aria-label="Show password"
                      aria-pressed="false"
                      title="Show password"
                    >
                      <i id="toggle-password-icon" class="bi bi-eye-fill" style="color:#003865;-webkit-text-fill-color:#003865;opacity:1" aria-hidden="true"></i>
                    </button>
                  </div>
                  <p id="password-error" class="login-field-error" role="alert" aria-live="polite"></p>
                </div>

                <div class="login-forgot-row login-piece login-piece-5b">
                  <a href="forgot_password" class="login-forgot-link">Forgot password?</a>
                </div>

                <button
                  type="submit"
                  name="login"
                  id="login-submit"
                  class="btn-shine login-piece login-piece-6 login-submit-gold"
                  aria-label="Login"
                >
                  <span id="login-submit-spinner" class="login-submit-spinner hidden" aria-hidden="true"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></span>
                  <span id="login-submit-text">LOGIN</span>
                  <i id="login-submit-arrow" class="hidden" aria-hidden="true"></i>
                </button>

                <div class="flex items-center or-divider login-piece login-piece-7">
                  <span class="h-px flex-1"></span>
                  <span>OR</span>
                  <span class="h-px flex-1"></span>
                </div>

                <div class="login-piece login-piece-8">
                  <div class="login-social-actions">
                    <a href="google_auth" class="login-google-btn" aria-label="Continue with Google">
                      <img src="https://www.gstatic.com/firebasejs/ui/2.0.0/images/auth/google.svg" alt="" class="login-google-icon" aria-hidden="true">
                      <span>Google</span>
                    </a>
                    <a href="request_magic_link" class="login-magic-btn" aria-label="Email me a sign-in link">
                      <i class="bi bi-envelope-paper-fill" aria-hidden="true"></i>
                      <span>Email</span>
                    </a>
                  </div>
                </div>
                <p class="login-frame8-signup">Don&rsquo;t have an account yet? <a href="registration">Sign up</a></p>
              </form>
            </div>
            </div>
          </main>
        </div>

        <div class="login-frame8-detail-col login-frame8-detail-paper">
          <div class="login-warmup" aria-live="polite">
            <p class="login-warmup-kicker">Board warm-up</p>
            <p class="login-warmup-q">
              <span id="login-warmup-text"></span><span class="login-warmup-caret" aria-hidden="true"></span>
            </p>
            <ul class="login-warmup-choices" id="login-warmup-choices" hidden></ul>
          </div>
          <footer class="login-frame8-footer">
            <img src="image%20assets/lcrc-logo-reg.png" alt="LCRC Review School &amp; Training Center" class="login-frame8-logo" width="140" height="36" loading="eager" decoding="async">
            <p class="login-frame8-footer-copy">© Copyright <?php echo date('Y'); ?> <strong>LCRC eReview</strong>. All rights reserved. Built for aspiring CPAs</p>
          </footer>
        </div>
      </div>
    </div>
  </div>
  <div id="login-loading" class="login-loading-backdrop" aria-hidden="true" hidden>
    <div class="login-loading-stack">
      <div class="login-loading-orb">
        <div class="login-loading-orb-inner">
          <span></span>
        </div>
      </div>
      <div class="login-loading-label">Signing you in...</div>
    </div>
  </div>
  <div id="login-error-modal" class="login-error-backdrop" aria-hidden="true" hidden>
    <div class="login-error-card">
      <div class="login-error-icon">
        <div class="login-error-circle">
          <span class="login-error-line login-error-line-1"></span>
          <span class="login-error-line login-error-line-2"></span>
        </div>
      </div>
      <h2 id="login-error-title" class="text-base font-semibold mb-1.5 text-gray-100 login-error-title">Incorrect credentials</h2>
      <p class="text-xs text-gray-300 mb-2 login-error-text" id="login-error-message" role="alert" aria-live="assertive">
        The email or password you entered is incorrect. Please check your credentials and try again.
      </p>
      <div id="login-error-hint" class="text-xs text-gray-400 mb-4">Check your email and password, or <a href="forgot_password" id="login-error-forgot-link" class="text-amber-400 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 rounded">reset your password</a>.</div>
      <button id="login-error-close" class="btn-shine inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-[#1F58C3] shadow-md shadow-[#1F58C3]/30 transition-all duration-200 hover:bg-[#1E40AF] hover:-translate-y-0.5 active:translate-y-0">
        <span>OK, try again</span>
      </button>
    </div>
  </div>
  <?php if ($showRecaptcha): ?>
  <script src="https://www.google.com/recaptcha/api.js?render=<?php echo h($recaptchaSiteKey); ?>" async defer></script>
  <?php endif; ?>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const form = document.getElementById('login-form');
      const emailInput = document.getElementById('login-email');
      const passwordInput = document.getElementById('login-password');
      const emailError = document.getElementById('email-error');
      const passwordError = document.getElementById('password-error');
      const togglePasswordButton = document.getElementById('toggle-password');
      const togglePasswordIcon = document.getElementById('toggle-password-icon');
      const loadingOverlay = document.getElementById('login-loading');
      const errorModal = document.getElementById('login-error-modal');
      const errorClose = document.getElementById('login-error-close');
      const errorMessage = document.getElementById('login-error-message');
      const loginCard = document.querySelector('.login-card');
      const submitBtn = document.getElementById('login-submit');
      const submitText = document.getElementById('login-submit-text');
      const submitSpinner = document.getElementById('login-submit-spinner');
      const submitArrow = document.getElementById('login-submit-arrow');
      let isSigningIn = false;

      function setSigningIn(active) {
        isSigningIn = !!active;
        if (submitBtn) {
          submitBtn.disabled = isSigningIn;
          submitBtn.setAttribute('aria-busy', isSigningIn ? 'true' : 'false');
          submitBtn.setAttribute('aria-label', isSigningIn ? 'Signing in' : 'Login');
          submitBtn.classList.toggle('is-loading', isSigningIn);
        }
        if (submitText) submitText.textContent = isSigningIn ? 'Signing in...' : 'Login';
        if (submitSpinner) {
          submitSpinner.classList.toggle('hidden', !isSigningIn);
          submitSpinner.setAttribute('aria-hidden', isSigningIn ? 'false' : 'true');
        }
        if (submitArrow) submitArrow.classList.add('hidden');
        if (loadingOverlay) {
          loadingOverlay.classList.toggle('is-active', isSigningIn);
          loadingOverlay.setAttribute('aria-hidden', isSigningIn ? 'false' : 'true');
          if (isSigningIn) loadingOverlay.removeAttribute('hidden');
          else loadingOverlay.setAttribute('hidden', '');
        }
      }

      // Mobile back/bfcache can leave the "Signing you in..." overlay stuck.
      window.addEventListener('pageshow', function (ev) {
        if (ev.persisted || isSigningIn) setSigningIn(false);
      });
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && isSigningIn) {
          // If submit did not navigate away within a few seconds, unlock UI.
          setTimeout(function () {
            if (isSigningIn && document.visibilityState === 'visible') setSigningIn(false);
          }, 8000);
        }
      });

      function setInputState(input, isValid, errorEl, message) {
        if (isValid) {
          input.classList.remove('border-red-500', 'focus:ring-red-500/40');
          input.classList.add('border-gray-200', 'focus:border-[#1F58C3]', 'focus:ring-[#1F58C3]/20');
          input.setAttribute('aria-invalid', 'false');
          if (errorEl) errorEl.textContent = '';
        } else {
          input.classList.add('border-red-500', 'focus:ring-red-500/40');
          input.classList.remove('border-gray-200', 'focus:border-[#1F58C3]', 'focus:ring-[#1F58C3]/20');
          input.setAttribute('aria-invalid', 'true');
          if (errorEl) errorEl.textContent = message || '';
        }
      }

      function validateEmail() {
        const email = emailInput.value.trim();
        if (!email) {
          setInputState(emailInput, false, emailError, 'Please enter your email.');
          return false;
        }
        var re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!re.test(email)) {
          setInputState(emailInput, false, emailError, 'Please enter a valid email address.');
          return false;
        }
        setInputState(emailInput, true, emailError);
        return true;
      }

      function validatePassword() {
        const password = passwordInput.value;
        if (!password) {
          setInputState(passwordInput, false, passwordError, 'Please enter your password.');
          return false;
        }
        setInputState(passwordInput, true, passwordError);
        return true;
      }

      function updateFloatLabel(wrap, input) {
        if (!wrap || !input) return;
        var hasVal = input.value.trim() !== '';
        var isFocused = document.activeElement === input;
        wrap.classList.toggle('has-value', hasVal);
        wrap.classList.toggle('focused', isFocused);
      }
      var emailWrap = document.getElementById('login-email-wrap');
      var passwordWrap = document.getElementById('login-password-wrap');
      [emailInput, passwordInput].forEach(function (input) {
        var wrap = input.id === 'login-email' ? emailWrap : passwordWrap;
        input.addEventListener('focus', function () { updateFloatLabel(wrap, input); });
        input.addEventListener('blur', function () { updateFloatLabel(wrap, input); });
        input.addEventListener('input', function () { updateFloatLabel(wrap, input); });
        input.addEventListener('change', function () { updateFloatLabel(wrap, input); });
        // Chrome autofill often skips input/change; animationstart fires on -webkit-autofill
        input.addEventListener('animationstart', function (e) {
          if (e.animationName === 'login-autofill-on') updateFloatLabel(wrap, input);
        });
      });
      updateFloatLabel(emailWrap, emailInput);
      updateFloatLabel(passwordWrap, passwordInput);
      // Autofill can land after first paint
      [50, 200, 500, 1000].forEach(function (ms) {
        setTimeout(function () {
          updateFloatLabel(emailWrap, emailInput);
          updateFloatLabel(passwordWrap, passwordInput);
        }, ms);
      });

      try {
        var lastEmail = localStorage.getItem('lcreview_last_email');
        if (lastEmail && emailInput && !emailInput.value.trim()) {
          emailInput.value = lastEmail;
          updateFloatLabel(emailWrap, emailInput);
        }
      } catch (err) {}

      emailInput.addEventListener('input', function () {
        if (emailError && emailError.textContent) validateEmail();
      });
      emailInput.addEventListener('blur', function () {
        if (emailInput.value.trim()) validateEmail();
      });
      passwordInput.addEventListener('input', function () {
        if (passwordError && passwordError.textContent) validatePassword();
      });

      if (togglePasswordButton && togglePasswordIcon && passwordInput) {
        function updateToggleState() {
          const isPassword = passwordInput.type === 'password';
          togglePasswordIcon.classList.toggle('bi-eye-fill', !isPassword);
          togglePasswordIcon.classList.toggle('bi-eye-slash-fill', isPassword);
          togglePasswordButton.setAttribute('aria-label', isPassword ? 'Show password' : 'Hide password');
          togglePasswordButton.setAttribute('aria-pressed', isPassword ? 'false' : 'true');
          togglePasswordButton.setAttribute('title', isPassword ? 'Show password' : 'Hide password');
        }
        togglePasswordButton.addEventListener('click', function () {
          const isPassword = passwordInput.type === 'password';
          passwordInput.type = isPassword ? 'text' : 'password';
          updateToggleState();
        });
        togglePasswordButton.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            togglePasswordButton.click();
          }
        });
      }

      form.addEventListener('submit', function (event) {
        if (isSigningIn) {
          event.preventDefault();
          return;
        }
        var isEmailValid = validateEmail();
        var isPasswordValid = validatePassword();
        if (!isEmailValid || !isPasswordValid) {
          event.preventDefault();
          (emailInput.value.trim() ? passwordInput : emailInput).focus();
          return;
        }
        var recaptchaRequired = form.dataset.recaptcha === '1';
        var recaptchaInput = document.getElementById('g-recaptcha-response');
        if (recaptchaRequired && recaptchaInput && !recaptchaInput.value) {
          event.preventDefault();
          setSigningIn(true);
          var siteKey = form.dataset.recaptchaKey || '';
          function doSubmitWithToken() {
            if (typeof grecaptcha === 'undefined' || !grecaptcha.execute) {
              setSigningIn(false);
              if (emailError) emailError.textContent = 'Security check is loading. Please wait a moment and try again.';
              return;
            }
            grecaptcha.execute(siteKey, { action: 'login' }).then(function (token) {
              recaptchaInput.value = token;
              try { var e = emailInput.value.trim(); if (e) localStorage.setItem('lcreview_last_email', e); } catch (err) {}
              form.submit();
            }, function () {
              setSigningIn(false);
              if (emailError) emailError.textContent = 'Security check failed. Please try again.';
            });
          }
          if (typeof grecaptcha !== 'undefined' && grecaptcha.ready) {
            grecaptcha.ready(doSubmitWithToken);
          } else {
            window.addEventListener('load', function () { doSubmitWithToken(); });
          }
          return;
        }
        setSigningIn(true);
        try {
          var e = emailInput.value.trim();
          if (e) localStorage.setItem('lcreview_last_email', e);
        } catch (err) {}
      });

      var hasServerError = document.body.dataset.loginError === '1';
      var serverErrorMessage = document.body.dataset.loginErrorMessage || '';
      var serverErrorTitle = document.body.dataset.loginErrorTitle || 'Incorrect credentials';
      var serverErrorType = (document.body.dataset.loginErrorType || '').trim();
      var defaultErrorMessage = errorMessage ? errorMessage.textContent.trim() : '';
      var errorHint = document.getElementById('login-error-hint');

      window.loginDebug = function () {
        var m = document.getElementById('login-error-modal');
        var backdrop = document.querySelector('.login-error-backdrop');
        var card = document.querySelector('.login-error-card');
        var info = {
          page: 'login',
          bodyData: {
            loginError: document.body.dataset.loginError,
            loginErrorMessage: (document.body.dataset.loginErrorMessage || '').substring(0, 80),
            loginErrorTitle: document.body.dataset.loginErrorTitle || '',
            loginErrorType: document.body.dataset.loginErrorType || '',
            rateLimitUntil: document.body.dataset.rateLimitUntil || ''
          },
          shouldShowModal: hasServerError,
          modal: {
            found: !!m,
            hasActiveClass: m ? m.classList.contains('is-active') : false,
            display: m ? (window.getComputedStyle(m).display) : 'N/A',
            visibility: m ? (window.getComputedStyle(m).visibility) : 'N/A',
            opacity: backdrop ? (window.getComputedStyle(backdrop).opacity) : 'N/A'
          },
          referrer: document.referrer || '(none)'
        };
        console.group('LCRC Login Debug');
        console.log('Summary:', info);
        console.log('Paste this in console to re-run: loginDebug()');
        console.groupEnd();
        return info;
      };

      if (hasServerError) {
        var titleEl = document.getElementById('login-error-title');
        if (titleEl) titleEl.textContent = serverErrorTitle;
        if (errorMessage) {
          var normalizedMessage = serverErrorMessage.trim();
          errorMessage.textContent = normalizedMessage || defaultErrorMessage || 'The email or password you entered is incorrect. Please check your credentials and try again.';
        }
        if (errorHint) {
          if (serverErrorType === 'google_not_configured') {
            errorHint.textContent = 'You can still sign in with your email and password while we finish maintenance.';
          } else if (serverErrorType === 'google_no_account') {
            errorHint.innerHTML = 'Create an account with your email first, then you can <a href="google_auth" class="text-amber-400 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 rounded">sign in with Google</a>. <a href="registration" class="text-amber-400 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 rounded ml-1">Register here</a>.';
          } else if (serverErrorType === 'not_approved') {
            errorHint.textContent = 'An admin must approve your account before you can sign in. Please try again later or contact support.';
          } else if (serverErrorType === 'exam_session_active') {
            errorHint.textContent = 'Finish or submit the exam in the browser where you started it, or log out there first. Starting the same exam on two devices is not allowed.';
          } else if (serverErrorType === 'college_password_required') {
            errorHint.innerHTML = 'Use your College Examination email and password, or <a href="college_forgot_password" id="login-error-forgot-link" class="text-amber-400 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 rounded">reset your College password</a>. Google and sign-in links cannot open College Examination.';
          } else {
            errorHint.innerHTML = 'Check your email and password, or <a href="forgot_password" id="login-error-forgot-link" class="text-amber-400 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-400 rounded">reset your password</a>.';
          }
        }
        if (errorModal) {
          errorModal.classList.add('is-active');
          errorModal.removeAttribute('hidden');
          errorModal.setAttribute('aria-hidden', 'false');
        }
        if (loginCard) {
          loginCard.classList.remove('login-card--shake');
          void loginCard.offsetWidth;
          loginCard.classList.add('login-card--shake');
          setTimeout(function () { loginCard.classList.remove('login-card--shake'); }, 460);
        }
        setTimeout(function () {
          if (errorClose) errorClose.focus();
        }, 120);
      }

      if (typeof window.loginDebug === 'function') {
        setTimeout(window.loginDebug, 200);
      }

      if (errorClose && errorModal) {
        errorClose.addEventListener('click', function () {
          errorModal.classList.remove('is-active');
          errorModal.setAttribute('hidden', '');
          errorModal.setAttribute('aria-hidden', 'true');
          if (loadingOverlay) {
            loadingOverlay.classList.remove('is-active');
            loadingOverlay.setAttribute('hidden', '');
            loadingOverlay.setAttribute('aria-hidden', 'true');
          }
          if (emailInput) emailInput.focus();
        });
        var modalFocusables = errorModal ? [].slice.call(errorModal.querySelectorAll('button, [href]')).filter(function (el) { return el.getAttribute('tabindex') !== '-1' && !el.disabled; }) : [];
        errorModal.addEventListener('keydown', function (e) {
          if (e.key !== 'Tab' || !errorModal.classList.contains('is-active')) return;
          var first = modalFocusables[0];
          var last = modalFocusables[modalFocusables.length - 1];
          if (e.shiftKey) {
            if (document.activeElement === first) { e.preventDefault(); last.focus(); }
          } else {
            if (document.activeElement === last) { e.preventDefault(); first.focus(); }
          }
        });
      }

      // Rate limit countdown
      var rateLimitUntil = document.body.getAttribute('data-rate-limit-until');
      if (rateLimitUntil) {
        var untilTs = parseInt(rateLimitUntil, 10) * 1000;
        var countdownEl = document.getElementById('login-ratelimit-countdown');
        function updateCountdown() {
          var now = Date.now();
          var rem = Math.max(0, Math.floor((untilTs - now) / 1000));
          if (rem <= 0) {
            if (window.loginRateLimitTimer) clearInterval(window.loginRateLimitTimer);
            if (countdownEl) countdownEl.textContent = 'You can try again now';
            setTimeout(function () { window.location.reload(); }, 800);
            return;
          }
          var m = Math.floor(rem / 60);
          var s = rem % 60;
          if (countdownEl) countdownEl.textContent = m + ' min ' + s + ' sec';
        }
        updateCountdown();
        window.loginRateLimitTimer = setInterval(updateCountdown, 1000);
      }

      // Right-column CPA warm-up typewriter
      (function initLoginWarmup() {
        var root = document.querySelector('.login-warmup');
        var textEl = document.getElementById('login-warmup-text');
        var caretEl = document.querySelector('.login-warmup-caret');
        var choicesEl = document.getElementById('login-warmup-choices');
        if (!root || !textEl || !choicesEl) return;

        var bank = [
          {
            q: 'An entity changes its inventory cost formula from FIFO to weighted average. How should this be accounted for?',
            choices: [
              'Prospective only',
              'Retrospective restatement, unless impracticable',
              'As a prior-period error',
              'Through OCI only'
            ],
            answer: 1
          },
          {
            qHtml: 'Using <span class="login-warmup-formula">BEP<sub>units</sub> = FC ÷ CM/unit</span>, if FC = ₱120,000 and CM/unit = ₱40, break-even units are:',
            q: 'Using BEP(units) = FC / CM per unit, if FC = 120,000 and CM/unit = 40, break-even units are:',
            choices: ['2,400', '3,000', '4,800', '120,040'],
            answer: 1
          },
          {
            q: 'In an acquisition, contingent consideration classified as a liability later changes in fair value. Those changes are generally recognized in:',
            choices: [
              'Equity only',
              'Profit or loss',
              'Goodwill adjustment',
              'OCI permanently'
            ],
            answer: 1
          },
          {
            qHtml: 'Apply <span class="login-warmup-formula">CM ratio = CM ÷ Sales</span>. Sales ₱500,000 and variable costs ₱350,000. CM ratio is:',
            q: 'Apply CM ratio = CM / Sales. Sales 500,000 and variable costs 350,000. CM ratio is:',
            choices: ['30%', '70%', '35%', '15%'],
            answer: 0
          },
          {
            q: 'After the audit report date but before issuance, management refuses to disclose a material subsequent event. The auditor should most likely:',
            choices: [
              'Ignore it if after report date',
              'Issue an unmodified opinion anyway',
              'Modify the opinion or withdraw',
              'Dual-date without further action'
            ],
            answer: 2
          },
          {
            qHtml: 'Using <span class="login-warmup-formula">ROI = Operating income ÷ Avg. assets</span>, income ₱90,000 and average assets ₱600,000 gives ROI of:',
            q: 'Using ROI = Operating income / Average assets, income 90,000 and average assets 600,000 gives ROI of:',
            choices: ['6.7%', '15%', '66.7%', '9%'],
            answer: 1
          },
          {
            q: 'When the debtor loses the specific thing due without fault before delay, the obligation is:',
            choices: [
              'Converted to a generic obligation',
              'Extinguished',
              'Still demandable at cost',
              'Converted to damages automatically'
            ],
            answer: 1
          },
          {
            qHtml: 'For EOQ, <span class="login-warmup-formula">EOQ = √(2DS ÷ H)</span>. If D = 8,000, S = ₱50, H = ₱4, EOQ is closest to:',
            q: 'For EOQ = sqrt(2DS / H). If D = 8,000, S = 50, H = 4, EOQ is closest to:',
            choices: ['200', '447', '632', '1,000'],
            answer: 1
          },
          {
            q: 'For a lessee under PFRS 16, which component is generally excluded from the lease liability at commencement?',
            choices: [
              'Fixed payments',
              'In-substance fixed payments',
              'Variable payments based solely on future sales',
              'Residual value guarantees expected to be payable'
            ],
            answer: 2
          },
          {
            qHtml: 'Current ratio = <span class="login-warmup-formula">CA ÷ CL</span>. CA ₱480,000 and CL ₱160,000. Current ratio is:',
            q: 'Current ratio = CA / CL. CA 480,000 and CL 160,000. Current ratio is:',
            choices: ['0.33', '2.0', '3.0', '4.8'],
            answer: 2
          },
          {
            qHtml: 'Using <span class="login-warmup-formula">PV = FV ÷ (1 + r)<sup>n</sup></span>, which rises when the discount rate increases (other factors constant)?',
            q: 'Using PV = FV / (1+r)^n, which rises when the discount rate increases (other factors constant)?',
            choices: [
              'Present value of a future sum',
              'Discount factor',
              'Interest component over the period',
              'None of the cash flows'
            ],
            answer: 2
          },
          {
            q: 'A material weakness differs from a significant deficiency primarily because a material weakness:',
            choices: [
              'Relates only to IT controls',
              'Is a deficiency with reasonable possibility of material misstatement',
              'Must involve fraud',
              'Cannot be communicated to those charged with governance'
            ],
            answer: 1
          },
          {
            q: 'Under the Conceptual Framework, which qualitative characteristic is an enhancing characteristic rather than a fundamental one?',
            choices: [
              'Relevance',
              'Faithful representation',
              'Comparability',
              'None—all three are fundamental'
            ],
            answer: 2
          },
          {
            qHtml: 'Gross margin = <span class="login-warmup-formula">(Sales − COGS) ÷ Sales</span>. Sales ₱800,000 and COGS ₱520,000. Gross margin is:',
            q: 'Gross margin = (Sales - COGS) / Sales. Sales 800,000 and COGS 520,000. Gross margin is:',
            choices: ['35%', '65%', '28%', '52%'],
            answer: 0
          }
        ];

        function shuffleInPlace(arr) {
          for (var i = arr.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var tmp = arr[i];
            arr[i] = arr[j];
            arr[j] = tmp;
          }
          return arr;
        }

        function prepareItem(raw) {
          var letters = ['A', 'B', 'C', 'D'];
          var choiceTexts = raw.choices.slice();
          var correctText = choiceTexts[raw.answer];
          shuffleInPlace(choiceTexts);
          return {
            q: raw.q,
            qHtml: raw.qHtml,
            choices: choiceTexts.map(function (text, idx) {
              return letters[idx] + '. ' + text;
            }),
            answer: choiceTexts.indexOf(correctText)
          };
        }

        // Shuffle bank, take up to 10, and reshuffle choice order per question.
        var deck = shuffleInPlace(bank.slice()).slice(0, Math.min(10, bank.length)).map(prepareItem);
        var index = 0;
        var typingTimer = null;
        var holdTimer = null;
        var activeAnswer = -1;

        function clearTimers() {
          if (typingTimer) clearTimeout(typingTimer);
          if (holdTimer) clearTimeout(holdTimer);
          typingTimer = null;
          holdTimer = null;
        }

        function typeText(full, i, done) {
          textEl.textContent = full.slice(0, i);
          if (i >= full.length) {
            if (caretEl) caretEl.classList.add('is-paused');
            done();
            return;
          }
          if (caretEl) caretEl.classList.remove('is-paused');
          var ch = full.charAt(i);
          var delay = ch === ' ' ? 18 : (ch === ',' || ch === ';' ? 55 : 26 + Math.floor(Math.random() * 18));
          typingTimer = setTimeout(function () { typeText(full, i + 1, done); }, delay);
        }

        function showChoices(item) {
          activeAnswer = item.answer;
          choicesEl.innerHTML = '';
          item.choices.forEach(function (label, idx) {
            var li = document.createElement('li');
            li.style.animationDelay = (idx * 0.08) + 's';
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'login-warmup-choice-btn';
            btn.setAttribute('data-choice-index', String(idx));
            btn.innerHTML = '<span class="login-warmup-choice-label"></span><span class="login-warmup-choice-icon" aria-hidden="true"></span>';
            btn.querySelector('.login-warmup-choice-label').textContent = label;
            btn.addEventListener('click', function () {
              var icon = btn.querySelector('.login-warmup-choice-icon');
              btn.classList.remove('is-correct', 'is-wrong');
              if (idx === activeAnswer) {
                btn.classList.add('is-correct');
                if (icon) icon.innerHTML = '<i class="bi bi-check-lg"></i>';
              } else {
                btn.classList.add('is-wrong');
                if (icon) icon.innerHTML = '<i class="bi bi-x-lg"></i>';
              }
            });
            li.appendChild(btn);
            choicesEl.appendChild(li);
          });
          choicesEl.hidden = false;
        }

        function runItem(item) {
          root.classList.remove('is-fading');
          textEl.textContent = '';
          choicesEl.hidden = true;
          choicesEl.innerHTML = '';
          activeAnswer = -1;
          if (caretEl) caretEl.classList.remove('is-paused');

          typeText(item.q, 0, function () {
            if (item.qHtml) textEl.innerHTML = item.qHtml;
            showChoices(item);
            holdTimer = setTimeout(function () {
              root.classList.add('is-fading');
              holdTimer = setTimeout(function () {
                index = (index + 1) % deck.length;
                runItem(deck[index]);
              }, 380);
            }, 4200);
          });
        }

        clearTimers();
        runItem(deck[0]);
      })();
    });
  </script>
</body>
</html>
