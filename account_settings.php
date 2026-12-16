<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/remember_me.php';
requireLogin();
$role = (string)($_SESSION['role'] ?? '');
$pageTitle = 'Settings';
$csrf = generateCSRFToken();
$rememberMessage = null;
$rememberError = null;
$currentUserId = (int)($_SESSION['user_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!verifyCSRFToken($postedToken)) {
        $rememberError = 'Invalid request. Please refresh and try again.';
    } elseif (isset($_POST['remember_revoke_all'])) {
        clearRememberMeForUserId($currentUserId);
        clearCurrentRememberedDevice($currentUserId);
        $rememberMessage = 'All remembered devices were signed out.';
    } elseif (isset($_POST['remember_revoke_one'])) {
        $tokenId = (int)($_POST['token_id'] ?? 0);
        if ($tokenId > 0 && revokeRememberedDevice($currentUserId, $tokenId)) {
            $rememberMessage = 'Selected remembered device was removed.';
        } else {
            $rememberError = 'Could not remove that remembered device.';
        }
    }
}

$rememberDevices = getRememberedDevices($currentUserId);

if (!in_array($role, ['student', 'college_student', 'admin', 'professor_admin'], true)) {
    header('Location: index');
    exit;
}

$blurb = 'Notification preferences and display options will appear here in a future update. For now, use the bell in the top bar to read announcements and system messages.';
if ($role === 'admin' || $role === 'professor_admin') {
    $blurb = 'Staff preferences (defaults, notifications, and display) will be configurable here. Alerts from the bell remain the fastest way to see pending work.';
}

if ($role === 'student') {
    requireRole('student');
    $pageTitle = 'Settings';
    $loadStudentTheme = true;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_app.php'; ?>
  <style>
    .st-card {
      background: #fff;
      border: 1px solid #E2E8F0;
      border-radius: 0.875rem;
      padding: 1.15rem 1.25rem;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
      margin-bottom: 1rem;
    }
    html[data-student-theme="dark"] .st-card {
      background: #0c1220;
      border: 1px solid #121a2a;
    }
    .st-card__title {
      margin: 0;
      font-size: 0.95rem;
      font-weight: 800;
      color: #0F172A;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    .st-card__title i {
      color: #D97706;
    }
    html[data-student-theme="dark"] .st-card__title {
      color: #E2E8F0;
    }
    .st-card__sub {
      margin: 0.25rem 0 0;
      font-size: 0.82rem;
      color: #64748B;
      line-height: 1.45;
    }
    html[data-student-theme="dark"] .st-card__sub {
      color:rgb(229, 233, 238);
    }
    .st-device-list {
      margin-top: 0.85rem;
      border: 1px solid #E2E8F0;
      border-radius: 0.7rem;
      overflow: hidden;
    }
    .st-device-row {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      border-bottom: 1px solid #F1F5F9;
      background: #fff;
    }
    .st-device-row:last-child {
      border-bottom: 0;
    }
  </style>
</head>
<body class="font-sans antialiased">
  <?php include __DIR__ . '/student_sidebar.php'; ?>
  <div class="student-dashboard-page min-h-full" style="padding: 0.5rem clamp(1.25rem, 3.5vw, 3rem) 3.5rem;">
    <header class="dash-anim delay-1" style="margin-bottom: 1.25rem;">
      <h1 class="text-3xl sm:text-4xl font-extrabold uppercase tracking-tight m-0 inline-block" style="background: linear-gradient(90deg, #1F58C3 0%, #D97706 100%); -webkit-background-clip: text; background-clip: text; color: transparent;">SETTINGS</h1>
      <p class="text-sm sm:text-base text-slate-600 mt-1.5 mb-0">Manage your account security and remembered devices.</p>
    </header>

    <div class="st-card dash-anim delay-2" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;">
      <div>
        <h2 class="st-card__title"><i class="bi bi-key" aria-hidden="true"></i> Password</h2>
        <p class="st-card__sub">Update your account password anytime.</p>
      </div>
      <button
        type="button"
        id="ereviewSettingsChangePwBtn"
        onclick="if (window.ereviewOpenProfileEditModal) { window.ereviewOpenProfileEditModal(); }"
        style="display:inline-flex;align-items:center;gap:0.4rem;padding:0.52rem 1.05rem;border-radius:10px;background:linear-gradient(135deg, #f59e0b 0%, #d97706 100%);color:#fff;font-size:0.82rem;font-weight:600;border:0;cursor:pointer;box-shadow:0 2px 8px rgba(217, 119, 6, 0.25);"
      >
        <i class="bi bi-key" aria-hidden="true"></i> Change password
      </button>
    </div>

    <div class="st-card dash-anim delay-3">
      <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;">
        <div>
          <h2 class="st-card__title"><i class="bi bi-laptop" aria-hidden="true"></i> Remembered devices</h2>
          <p class="st-card__sub">Manage browsers that can auto sign-in using Remember Me.</p>
        </div>
        <?php if (!empty($rememberDevices)): ?>
          <form method="POST" action="account_settings" style="margin:0;">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <button type="submit" name="remember_revoke_all" style="padding:0.42rem 0.85rem;border-radius:8px;border:1px solid #FECACA;background:#FEF2F2;color:#B91C1C;font-size:0.78rem;font-weight:600;cursor:pointer;">
              Sign out all devices
            </button>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($rememberMessage): ?>
        <div style="margin-top:0.75rem;padding:0.55rem 0.85rem;border-radius:0.55rem;background:#ECFDF5;border:1px solid #A7F3D0;color:#047857;font-size:0.82rem;font-weight:600;"><?php echo h($rememberMessage); ?></div>
      <?php endif; ?>
      <?php if ($rememberError): ?>
        <div style="margin-top:0.75rem;padding:0.55rem 0.85rem;border-radius:0.55rem;background:#FEF2F2;border:1px solid #FECACA;color:#B91C1C;font-size:0.82rem;font-weight:600;"><?php echo h($rememberError); ?></div>
      <?php endif; ?>

      <?php if (empty($rememberDevices)): ?>
        <p style="margin:0.85rem 0 0;font-size:0.82rem;color:#94A3B8;">No active remembered devices.</p>
      <?php else: ?>
        <div class="st-device-list">
          <?php foreach ($rememberDevices as $device): ?>
            <div class="st-device-row">
              <div>
                <div style="font-size:0.85rem;font-weight:700;color:#0F172A;">
                  Device #<?php echo (int)$device['id']; ?>
                  <span style="font-weight:500;color:#64748B;"> · Expires <?php echo h((string)($device['expires_at'] ?? '')); ?></span>
                </div>
                <div style="font-size:0.76rem;color:#64748B;margin-top:0.15rem;">
                  Last used: <?php echo h((string)($device['last_used_at'] ?? ($device['created_at'] ?? 'unknown'))); ?>
                </div>
              </div>
              <form method="POST" action="account_settings" style="margin:0;">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                <input type="hidden" name="token_id" value="<?php echo (int)$device['id']; ?>">
                <button type="submit" name="remember_revoke_one" style="padding:0.35rem 0.7rem;border-radius:8px;border:1px solid #BFDBFE;background:#EFF6FF;color:#1F58C3;font-size:0.76rem;font-weight:600;cursor:pointer;">
                  Sign out
                </button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

if ($role === 'college_student') {
    requireRole('college_student');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/examination/includes/examination_head_app.php'; ?>
</head>
<body class="font-sans antialiased<?php echo !empty($examinationStudentBodyClass) ? ' ' . h($examinationStudentBodyClass) : ''; ?>">
  <?php include __DIR__ . '/college_student_sidebar.php'; ?>
  <div class="cp-page-shell cp-content cp-content--settings ereview-shell-no-fade pt-2">
    <?php
      $studentFullName = trim((string)($_SESSION['full_name'] ?? 'Student'));
      $studentEmail = trim((string)($_SESSION['email'] ?? ''));
      $cpPageVariant = 'compact';
      $cpPageTitle = 'Settings';
      $cpPageSubtitle = $studentFullName . ($studentEmail !== '' ? ' · ' . $studentEmail : '');
      require __DIR__ . '/includes/components/college_portal_page_header.php';
    ?>

    <section class="cp-dash-panel cp-anim delay-2">
      <div class="cp-dash-panel__head">
        <h2 class="cp-dash-panel__title">General</h2>
      </div>
      <div class="cp-dash-panel__body">
      <p class="cp-settings-block__text"><?php echo h($blurb); ?></p>
      </div>
    </section>

    <section class="cp-dash-panel cp-anim delay-3">
      <div class="cp-dash-panel__head">
        <h2 class="cp-dash-panel__title">Security</h2>
      </div>
      <div class="cp-dash-panel__body">
      <p class="cp-settings-block__desc">Manage browsers that can auto sign-in using Remember Me.</p>
        <?php if ($rememberMessage): ?><p class="cp-alert cp-alert--success"><?php echo h($rememberMessage); ?></p><?php endif; ?>
        <?php if ($rememberError): ?><p class="cp-alert cp-alert--error"><?php echo h($rememberError); ?></p><?php endif; ?>
        <?php if (empty($rememberDevices)): ?>
          <div class="cp-empty-inline">
            <p>No active remembered devices.</p>
          </div>
        <?php else: ?>
          <ul class="cp-device-list">
            <?php foreach ($rememberDevices as $device): ?>
              <li class="cp-device-list__item">
                <div class="cp-device-list__main">
                  <span class="cp-device-list__title">Device token #<?php echo (int)$device['id']; ?></span>
                  <span class="cp-device-list__meta">Expires <?php echo h((string)($device['expires_at'] ?? '')); ?> · Last used <?php echo h((string)($device['last_used_at'] ?? ($device['created_at'] ?? 'unknown'))); ?></span>
                  <?php if (!empty($device['last_used_ip'])): ?><span class="cp-device-list__meta">IP <?php echo h((string)$device['last_used_ip']); ?></span><?php endif; ?>
                </div>
                <form method="POST" action="account_settings">
                  <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="token_id" value="<?php echo (int)$device['id']; ?>">
                  <button type="submit" name="remember_revoke_one" class="cp-btn cp-btn--danger-text">Sign out device</button>
                </form>
              </li>
            <?php endforeach; ?>
          </ul>
          <form method="POST" action="account_settings" class="cp-settings-panel__foot">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <button type="submit" name="remember_revoke_all" class="cp-btn cp-btn--danger-text">Sign out all remembered devices</button>
          </form>
        <?php endif; ?>
      </div>
    </section>

    <p class="cp-page-foot cp-anim delay-4"><a href="college_student_dashboard" class="cp-btn cp-btn--secondary cp-btn--sm"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

if ($role === 'admin') {
    requireRole('admin');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_admin.php'; ?>
  <style>
    .ereview-static-hero-admin {
      border-radius: 1rem;
      border: 1px solid rgba(255, 255, 255, 0.12);
      background: radial-gradient(120% 140% at 0% 0%, rgba(52, 211, 153, 0.15) 0%, transparent 55%),
        linear-gradient(130deg, #1e293b 0%, #0f172a 100%);
      box-shadow: 0 18px 44px rgba(0, 0, 0, 0.5);
    }
  </style>
</head>
<body class="font-sans antialiased admin-app">
  <?php include __DIR__ . '/admin_sidebar.php'; ?>
  <div class="max-w-3xl px-5 pb-10">
    <section class="ereview-static-hero-admin mb-6 px-5 py-6">
      <h1 class="text-2xl font-extrabold m-0 flex items-center gap-3 text-white"><i class="bi bi-gear"></i> Settings</h1>
      <p class="text-white/80 mt-2 mb-0 text-sm leading-relaxed">Administrator account settings (coming soon).</p>
    </section>
    <div class="px-6 py-6 rounded-2xl border border-white/10 bg-[#111] text-slate-200 shadow-xl">
      <p class="m-0 text-sm leading-relaxed text-slate-300"><?php echo h($blurb); ?></p>
      <div class="mt-6 rounded-xl border border-white/15 bg-[#0b0b0b] p-4">
        <h2 class="text-base font-bold text-white m-0">Remembered devices</h2>
        <p class="mt-1 text-xs text-slate-400">Manage browsers that can auto sign-in using Remember Me.</p>
        <?php if ($rememberMessage): ?><p class="mt-3 text-sm text-emerald-400"><?php echo h($rememberMessage); ?></p><?php endif; ?>
        <?php if ($rememberError): ?><p class="mt-3 text-sm text-rose-400"><?php echo h($rememberError); ?></p><?php endif; ?>
        <?php if (empty($rememberDevices)): ?>
          <p class="mt-3 text-sm text-slate-400">No active remembered devices.</p>
        <?php else: ?>
          <div class="mt-3 space-y-2">
            <?php foreach ($rememberDevices as $device): ?>
              <div class="rounded-lg border border-white/10 bg-[#151515] p-3">
                <p class="m-0 text-sm font-semibold text-white">Token #<?php echo (int)$device['id']; ?> · Expires <?php echo h((string)($device['expires_at'] ?? '')); ?></p>
                <p class="m-0 mt-1 text-xs text-slate-400">Last used: <?php echo h((string)($device['last_used_at'] ?? ($device['created_at'] ?? 'unknown'))); ?></p>
                <?php if (!empty($device['last_used_ip'])): ?><p class="m-0 mt-1 text-xs text-slate-500">IP: <?php echo h((string)$device['last_used_ip']); ?></p><?php endif; ?>
                <form method="POST" action="account_settings" class="mt-2">
                  <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                  <input type="hidden" name="token_id" value="<?php echo (int)$device['id']; ?>">
                  <button type="submit" name="remember_revoke_one" class="text-xs font-semibold text-rose-400 hover:underline">Sign out this device</button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <form method="POST" action="account_settings" class="mt-3">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
            <button type="submit" name="remember_revoke_all" class="text-sm font-semibold text-rose-400 hover:underline">Sign out all remembered devices</button>
          </form>
        <?php endif; ?>
      </div>
      <p class="mt-6 mb-0"><a href="admin_dashboard" class="inline-flex items-center gap-2 text-sm font-bold text-sky-400 hover:underline"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
    </div>
  </div>
  </div>
</main>
</body>
</html>
    <?php
    exit;
}

requireRole('professor_admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_admin.php'; ?>
  <style>
    .ereview-static-hero-prof {
      border-radius: 1rem;
      border: 1px solid rgba(22, 163, 74, 0.28);
      background: linear-gradient(130deg, #0f766e 0%, #0e9f6e 40%, #15803d 100%);
      box-shadow: 0 14px 34px -20px rgba(5, 46, 22, 0.75);
    }
    .ereview-static-card-prof {
      border-radius: 1rem;
      border: 1px solid rgba(22, 163, 74, 0.2);
      background: linear-gradient(180deg, #f4fff8 0%, #fff 55%);
      box-shadow: 0 12px 32px -22px rgba(21, 128, 61, 0.45);
    }
  </style>
</head>
<body class="font-sans antialiased prof-dashboard-page">
  <?php include __DIR__ . '/professor_admin_sidebar.php'; ?>
  <main class="dashboard-shell w-full max-w-none">
    <div class="px-4 md:px-6 pb-10 max-w-3xl">
      <section class="ereview-static-hero-prof mb-6 px-5 py-6 text-white">
        <h1 class="text-2xl font-extrabold m-0 flex items-center gap-3"><i class="bi bi-gear"></i> Settings</h1>
        <p class="text-white/90 mt-2 mb-0 text-sm leading-relaxed">Professor workspace settings (coming soon).</p>
      </section>
      <div class="ereview-static-card-prof px-6 py-6 text-slate-800">
        <p class="m-0 text-sm leading-relaxed text-slate-600"><?php echo h($blurb); ?></p>
        <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50/40 p-4">
          <h2 class="text-base font-bold text-emerald-900 m-0">Remembered devices</h2>
          <p class="mt-1 text-xs text-emerald-800/80">Manage browsers that can auto sign-in using Remember Me.</p>
          <?php if ($rememberMessage): ?><p class="mt-3 text-sm text-emerald-700"><?php echo h($rememberMessage); ?></p><?php endif; ?>
          <?php if ($rememberError): ?><p class="mt-3 text-sm text-rose-700"><?php echo h($rememberError); ?></p><?php endif; ?>
          <?php if (empty($rememberDevices)): ?>
            <p class="mt-3 text-sm text-slate-600">No active remembered devices.</p>
          <?php else: ?>
            <div class="mt-3 space-y-2">
              <?php foreach ($rememberDevices as $device): ?>
                <div class="rounded-lg border border-emerald-200 bg-white p-3">
                  <p class="m-0 text-sm font-semibold text-slate-800">Token #<?php echo (int)$device['id']; ?> · Expires <?php echo h((string)($device['expires_at'] ?? '')); ?></p>
                  <p class="m-0 mt-1 text-xs text-slate-600">Last used: <?php echo h((string)($device['last_used_at'] ?? ($device['created_at'] ?? 'unknown'))); ?></p>
                  <?php if (!empty($device['last_used_ip'])): ?><p class="m-0 mt-1 text-xs text-slate-500">IP: <?php echo h((string)$device['last_used_ip']); ?></p><?php endif; ?>
                  <form method="POST" action="account_settings" class="mt-2">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
                    <input type="hidden" name="token_id" value="<?php echo (int)$device['id']; ?>">
                    <button type="submit" name="remember_revoke_one" class="text-xs font-semibold text-rose-700 hover:underline">Sign out this device</button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
            <form method="POST" action="account_settings" class="mt-3">
              <input type="hidden" name="csrf_token" value="<?php echo h($csrf); ?>">
              <button type="submit" name="remember_revoke_all" class="text-sm font-semibold text-rose-700 hover:underline">Sign out all remembered devices</button>
            </form>
          <?php endif; ?>
        </div>
        <p class="mt-6 mb-0"><a href="professor_admin_dashboard" class="inline-flex items-center gap-2 text-sm font-bold text-emerald-800 hover:underline"><i class="bi bi-arrow-left"></i> Back to dashboard</a></p>
      </div>
    </div>
  </main>
</body>
</html>
