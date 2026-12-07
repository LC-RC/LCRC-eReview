<?php
require_once 'session_config.php';
require_once 'auth.php';
require_once __DIR__ . '/includes/registration_school_options.php';
require_once __DIR__ . '/includes/commerce_catalog.php';

$schoolDropdownOptions = ereview_get_registration_school_dropdown_options($conn);
commerce_ensure_default_registration_packages($conn);
$regPackages = commerce_schema_ready($conn) ? commerce_catalog_packages_for_registration($conn) : [];

if (isLoggedIn() && verifySession()) {
    header('Location: ' . dashboardUrlForRole(getCurrentUserRole()));
    exit;
}

$pageTitle = 'Register';
$error = $_SESSION['error'] ?? null;
unset($_SESSION['error']);

$regUiForceStep = 1;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <?php require_once __DIR__ . '/includes/head_public.php'; ?>
  <link rel="stylesheet" href="assets/css/auth-frame8-shell.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/auth-frame8-shell.css') ?: time(); ?>">
  <style>
    /* === Modern light glass design tokens (registration) === */
    body.registration-prototype {
      --reg-bg: #eef4fb;
      --reg-surface: rgba(255, 255, 255, 0.78);
      --reg-surface-elevated: rgba(255, 255, 255, 0.9);
      --reg-input-bg: rgba(255, 255, 255, 0.82);
      --reg-border: rgba(31, 88, 195, 0.14);
      --reg-border-focus: #1F58C3;
      --reg-primary: #1F58C3;
      --reg-primary-hover: #2563eb;
      --reg-accent: #F59E0B;
      --reg-text: #0f172a;
      --reg-text-label: #0f172a;
      --reg-text-muted: #334155;
      --reg-radius: 0.85rem;
      --reg-radius-lg: 1.15rem;
      --reg-space: 1.5rem;
      --reg-input-height: 2.625rem;
      --reg-shadow-glow: 0 24px 50px -28px rgba(31, 88, 195, 0.28);
    }
    /* === Frame 8: split-panel layout, scrollable form === */
    body.registration-prototype {
      margin: 0;
      min-height: 100vh;
      color: #0f172a;
      display: flex;
      overflow: hidden;
      background:
        radial-gradient(ellipse 80% 50% at 0% 0%, rgba(31, 88, 195, 0.12), transparent 55%),
        radial-gradient(ellipse 60% 40% at 100% 100%, rgba(245, 158, 11, 0.1), transparent 50%),
        linear-gradient(180deg, #f8fbff 0%, #eef4fb 100%);
    }
    .reg-frame8-layout {
      display: flex;
      width: 100%;
      min-height: 100vh;
    }
    /* Decorative column — dotted paper + typewriter + rotating metrics/blurbs */
    .reg-frame8-left {
      flex: 0 0 50%;
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 2.5rem 3rem 5.5rem;
      position: relative;
      overflow: hidden;
    }
    .reg-offers {
      position: relative;
      z-index: 1;
      width: 100%;
      max-width: 28rem;
      margin-left: 0;
    }
    .reg-offers-kicker {
      margin: 0 0 0.5rem;
      font-size: 0.6875rem;
      font-weight: 700;
      letter-spacing: 0.14em;
      text-transform: uppercase;
      color: #8b8578;
    }
    .reg-offers-headline {
      margin: 0 0 0.75rem;
      font-size: clamp(1.15rem, 2.2vw, 1.4rem);
      font-weight: 800;
      line-height: 1.35;
      letter-spacing: -0.02em;
      color: #0f172a;
      min-height: 0;
    }
    .reg-offers .login-warmup-caret[hidden] {
      display: none !important;
    }
    .reg-offers-metrics {
      margin: 0 0 0.4rem;
      font-size: 0.9375rem;
      font-weight: 700;
      letter-spacing: 0.01em;
      color: #1F58C3;
      line-height: 1.4;
      min-height: 1.5em;
    }
    .reg-offers-metrics .login-warmup-caret {
      background: #1F58C3;
    }
    .reg-offers-blurb {
      margin: 0;
      font-size: 0.8125rem;
      font-weight: 500;
      color: #64748b;
      line-height: 1.5;
      min-height: 1.5em;
    }
    .reg-offers-blurb .login-warmup-caret {
      background: #94a3b8;
    }
    @media (max-width: 768px) {
      .reg-frame8-left {
        padding: 1.5rem 1.25rem 4.5rem;
        align-items: center;
        justify-content: center;
      }
      .reg-offers-headline { font-size: 1.05rem; }
      .reg-offers-metrics { font-size: 0.875rem; }
      .reg-offers-blurb { font-size: 0.75rem; }
    }
    .reg-frame8-right {
      flex: 0 0 50%;
      background: #ffffff;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      overflow-y: auto;
      overflow-x: hidden;
      position: relative;
    }
    .reg-frame8-header {
      display: flex;
      align-items: center;
      justify-content: flex-start;
      padding: 1.5rem 1.8rem 0.75rem;
      flex-shrink: 0;
    }
    .reg-frame8-brand {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 1.25rem;
      font-weight: 800;
      letter-spacing: -0.02em;
      line-height: 1;
      color: var(--reg-text-muted);
      text-decoration: none;
      transition: opacity 0.2s ease;
    }
    .reg-frame8-brand:hover { opacity: 0.85; }
    .reg-frame8-brand:focus-visible {
      outline: 2px solid #1F58C3;
      outline-offset: 4px;
      border-radius: 4px;
    }
    .reg-frame8-brand-logo {
      width: 1.85rem;
      height: 1.85rem;
      object-fit: contain;
      flex-shrink: 0;
      border-radius: 9999px;
    }
    .reg-frame8-brand .blue { color: #1F58C3; }
    .reg-frame8-brand .amber { color: #F59E0B; }
    @media (max-width: 480px) {
      .reg-frame8-brand { font-size: 1.1rem; }
      .reg-frame8-brand-logo { width: 1.65rem; height: 1.65rem; }
    }
    .reg-frame8-left-footer {
      position: absolute;
      left: 1.5rem;
      right: auto;
      bottom: 1rem;
      z-index: 2;
      display: flex;
      flex-direction: column;
      align-items: flex-start;
      max-width: calc(100% - 3rem);
    }
    .reg-frame8-left-footer .reg-frame8-logo-right {
      height: 2rem;
      width: auto;
      max-width: 150px;
      object-fit: contain;
      object-position: left center;
      display: block;
      margin: 0 0 0.45rem 0;
      filter: drop-shadow(0 1px 2px rgba(15, 23, 42, 0.12));
    }
    .reg-frame8-left-footer .reg-frame8-footer-copy {
      text-align: left;
    }
    .reg-frame8-main {
      flex: 1;
      display: flex;
      flex-direction: column;
      min-height: 0;
      padding: 0 1.5rem 0.75rem;
      max-width: 100%;
      width: 100%;
    }
    .reg-frame8-title {
      font-size: clamp(1.2rem, 2.8vw, 1.5rem);
      font-weight: 800;
      color: #1F58C3;
      margin: 0 0 0.35rem;
      letter-spacing: -0.025em;
      line-height: 1.25;
      text-align: center;
    }
    .reg-frame8-title .blue { color: #1F58C3; }
    .reg-frame8-title .amber { color: #F59E0B; }
    .reg-frame8-subtitle {
      font-size: 0.875rem;
      color: var(--reg-text-muted);
      margin: 0 0 1.15rem;
      text-align: center;
      line-height: 1.4;
    }
    .reg-info-rotating {
      transition: opacity 0.45s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .reg-frame8-info-block {
      flex-shrink: 0;
      padding: 0.75rem 1rem 0.75rem 1.25rem;
      margin-bottom: 1rem;
      background: rgba(31, 88, 195, 0.06);
      border: 1px solid rgba(31, 88, 195, 0.18);
      border-left: 3px solid var(--reg-primary);
      border-radius: var(--reg-radius);
      text-align: center;
      backdrop-filter: blur(8px);
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
    }
    .reg-frame8-info-block .reg-frame8-info-icon {
      flex-shrink: 0;
      font-size: 1rem;
      color: var(--reg-primary);
    }
    .reg-frame8-info-block .reg-frame8-info-line { margin: 0; font-size: 0.75rem; color: var(--reg-text-muted); line-height: 1.4; text-align: center; }
    .reg-frame8-info-block .reg-frame8-info-metrics { margin: 0.35rem 0 0; font-size: 0.75rem; color: #1F58C3; font-weight: 600; letter-spacing: 0.02em; text-align: center; }
    /* Info block below submit: compact so form content area gets more height */
    .reg-frame8-info-block.reg-info-below-submit {
      margin-top: 0.5rem;
      margin-bottom: 0;
      padding: 0.35rem 0.5rem 0.35rem 0.75rem;
      background: rgba(31, 88, 195, 0.04);
      border: 1px solid rgba(31, 88, 195, 0.1);
      border-left: 2px solid rgba(31, 88, 195, 0.25);
    }
    .reg-frame8-info-block.reg-info-below-submit .reg-frame8-info-icon { font-size: 0.75rem; color: rgba(31, 88, 195, 0.6); }
    .reg-frame8-info-block.reg-info-below-submit .reg-frame8-info-line { font-size: 0.625rem; color: var(--reg-text-muted); opacity: 0.85; line-height: 1.3; }
    .reg-frame8-info-block.reg-info-below-submit .reg-frame8-info-metrics { font-size: 0.625rem; color: #1F58C3; }
    #reg-form {
      display: flex;
      flex-direction: column;
      flex: 1;
      min-height: 0;
    }
    #reg-form .reg-form-progress { flex-shrink: 0; }
    .reg-frame8-form-fixed-bottom {
      flex-shrink: 0;
      padding-top: 0.5rem;
      margin-top: 0.25rem;
    }
    .reg-frame8-form-fixed-bottom .reg-submit { margin-top: 0.75rem; }
    .reg-frame8-form-scroll {
      flex: 1 1 0;
      min-height: 0;
      overflow-y: auto;
      overflow-x: hidden;
      padding: 1.25rem 1.25rem 1.35rem;
      -webkit-overflow-scrolling: touch;
      background: #ffffff;
      border-radius: var(--reg-radius-lg);
      border: 1px solid #e5e7eb;
    }
    .reg-frame8-form-scroll::-webkit-scrollbar { width: 6px; }
    .reg-frame8-form-scroll::-webkit-scrollbar-track { background: rgba(31, 88, 195, 0.1); border-radius: 3px; }
    .reg-frame8-form-scroll::-webkit-scrollbar-thumb { background: rgba(31, 88, 195, 0.4); border-radius: 3px; }
    .reg-frame8-form-scroll::-webkit-scrollbar-thumb:hover { background: rgba(31, 88, 195, 0.6); }
    /* Title (+ optional desc) stay tight; 16px only before content */
    .reg-section-block {
      display: flex;
      flex-direction: column;
      gap: 16px;
      margin: 0;
      padding: 0;
    }
    .reg-section-head {
      display: flex;
      flex-direction: column;
      gap: 4px;
      margin: 0;
      padding: 0;
      flex-shrink: 0;
    }
    .reg-section-title-row {
      display: flex;
      align-items: center;
      gap: 0.45rem;
      min-width: 0;
    }
    .reg-section-help {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 1.05rem;
      height: 1.05rem;
      margin: 0;
      padding: 0;
      border: 1px solid rgba(31, 88, 195, 0.42);
      border-radius: 999px;
      background: transparent;
      color: #1F58C3;
      font-size: 0.625rem;
      font-weight: 700;
      font-family: inherit;
      line-height: 1;
      cursor: help;
      flex-shrink: 0;
      z-index: 2;
    }
    .reg-section-help:hover,
    .reg-section-help:focus-visible {
      border-color: rgba(31, 88, 195, 0.75);
      background: rgba(31, 88, 195, 0.06);
      outline: none;
    }
    .reg-section-help::after,
    .reg-hover-tip::after {
      content: attr(data-tip);
      position: absolute;
      left: 0;
      top: calc(100% + 0.45rem);
      z-index: 40;
      width: max-content;
      max-width: min(18.5rem, 72vw);
      padding: 0.55rem 0.7rem;
      border-radius: 0.65rem;
      border: 1px solid rgba(31, 88, 195, 0.18);
      background: #0f172a;
      color: #f8fafc;
      font-size: 0.75rem;
      font-weight: 500;
      line-height: 1.45;
      text-align: left;
      text-transform: none;
      letter-spacing: normal;
      white-space: normal;
      box-shadow: 0 12px 28px -14px rgba(15, 23, 42, 0.55);
      opacity: 0;
      visibility: hidden;
      pointer-events: none;
      transform: translateY(0.2rem);
      transition: opacity 0.15s ease, transform 0.15s ease, visibility 0.15s ease;
    }
    .reg-section-help:hover::after,
    .reg-section-help:focus-visible::after,
    .reg-hover-tip:hover::after,
    .reg-hover-tip:focus-visible::after {
      opacity: 1;
      visibility: visible;
      transform: translateY(0);
    }
    .reg-hover-tip {
      position: relative;
      cursor: help;
    }
    .reg-enroll-card .reg-hover-tip::after,
    .reg-package-card .reg-hover-tip::after {
      left: 0;
      right: auto;
      top: auto;
      bottom: calc(100% + 0.4rem);
      transform: translateY(-0.15rem);
    }
    .reg-enroll-card .reg-hover-tip:hover::after,
    .reg-enroll-card .reg-hover-tip:focus-visible::after,
    .reg-package-card .reg-hover-tip:hover::after,
    .reg-package-card .reg-hover-tip:focus-visible::after {
      transform: translateY(0);
    }
    .reg-section-block__body {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin: 0;
      padding: 0;
      min-width: 0;
    }
    .reg-frame8-form-scroll > .reg-section-block ~ .reg-section-block,
    .reg-frame8-form-scroll > *:not(.reg-section-block):not(.reg-flow-steps) + .reg-section-block,
    #reg-step-1 > .reg-section-block ~ .reg-section-block,
    #reg-step-1 > *:not(.reg-section-block) + .reg-section-block {
      margin-top: 2rem;
    }
    .reg-section-block + .reg-section.reg-frame8-full {
      margin-top: 14px !important;
    }
    #reg-step-1 > .reg-section.reg-frame8-full + .reg-section-block {
      margin-top: 2rem;
    }
    .reg-section-label {
      position: relative;
      display: flex;
      align-items: center;
      gap: 0;
      font-size: 0.875rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.06em;
      color: #1e293b;
      line-height: 1;
      margin: 0 !important;
      padding: 0 0 0 9px !important; /* 4px bar + 5px before text */
      border-left: none;
      transition: color 0.3s ease, background 0.3s ease, box-shadow 0.3s ease;
      border-radius: 0;
      box-sizing: content-box;
      flex-shrink: 0;
    }
    .reg-section-label::before {
      content: '';
      position: absolute;
      left: 0;
      top: 0;
      width: 4px;
      height: 1em;
      border-radius: 999px;
      background: rgba(31, 88, 195, 0.65);
      pointer-events: none;
    }
    .reg-section-label:not(:first-child) { margin-top: 0 !important; }
    /* Fallback spacer if a title sits outside a block */
    .reg-section-gap {
      display: block !important;
      flex-shrink: 0 !important;
      height: 16px !important;
      min-height: 16px !important;
      width: 100%;
      margin: 0 !important;
      padding: 0 !important;
      border: 0 !important;
      overflow: hidden;
      pointer-events: none;
      font-size: 0;
      line-height: 0;
    }
    .reg-section-desc {
      display: none;
      margin: 0 !important;
      padding: 0;
      font-size: 0.9375rem;
      color: var(--reg-text-muted);
      line-height: 1.45;
    }
    /* Enrollment accordion — FAQ-style reveal (no nested card) */
    .reg-enroll-options {
      display: flex;
      flex-direction: column;
      gap: 0.65rem;
    }
    .reg-enroll-option {
      border: 2px solid #e5e7eb;
      border-radius: 1rem;
      background: #fff;
      overflow: visible;
      box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
      transition: border-color 0.25s ease, box-shadow 0.25s ease;
    }
    .reg-enroll-option:hover {
      border-color: rgba(31, 88, 195, 0.45);
      box-shadow: 0 8px 24px -8px rgba(31, 88, 195, 0.18);
    }
    .reg-enroll-option--open {
      border-color: rgba(31, 88, 195, 0.55);
      box-shadow: 0 8px 24px -8px rgba(31, 88, 195, 0.2);
    }
    .reg-enroll-card {
      position: relative;
      display: block;
      width: 100%;
      min-height: 3.25rem;
      border: 0 !important;
      border-radius: 0;
      background: transparent !important;
      box-shadow: none !important;
      color: #0f172a;
      font-size: 0.9375rem;
      padding: 1rem 2.75rem 1rem 1.25rem;
      cursor: pointer;
      text-align: left;
      transition: background 0.2s ease;
    }
    .reg-enroll-card:hover,
    .reg-enroll-card--active {
      background: rgba(31, 88, 195, 0.04) !important;
    }
    .reg-enroll-card__title {
      display: block;
      font-weight: 700;
      color: #0f172a;
      font-size: 0.975rem;
      line-height: 1.3;
    }
    .reg-enroll-card__sub {
      display: block;
      margin-top: 0.3rem;
      padding-right: 0.25rem;
      font-size: 0.8125rem !important;
      color: #475569 !important;
      line-height: 1.45;
      font-weight: 500;
    }
    .reg-enroll-card__chevron {
      position: absolute;
      right: 1.15rem;
      top: 1.15rem;
      font-size: 1.05rem;
      color: #1F58C3;
      transition: transform 0.3s ease;
    }
    .reg-enroll-panel {
      display: grid;
      grid-template-rows: 0fr;
      transition: grid-template-rows 0.35s ease;
    }
    .reg-enroll-option--open .reg-enroll-panel {
      grid-template-rows: 1fr;
    }
    .reg-enroll-panel__inner {
      overflow: hidden;
      min-height: 0;
    }
    .reg-enroll-panel__body {
      margin: 0;
      padding: 0.85rem 1.25rem 1.15rem;
      border-top: 1px solid #e5e7eb;
      background: rgba(248, 250, 252, 0.7);
      opacity: 0;
      transition: opacity 0.25s ease;
    }
    .reg-enroll-option--open .reg-enroll-panel__body {
      opacity: 1;
      transition-delay: 0.05s;
    }
    .reg-enroll-option:not(.reg-enroll-option--open) .reg-enroll-panel {
      pointer-events: none;
    }
    .reg-package-card { border-color: rgba(15, 23, 42, 0.12); background: #fff; }
    .reg-package-card.reg-enroll-card--active {
      border-color: #1F58C3 !important;
      background: rgba(31, 88, 195, 0.08) !important;
      box-shadow: 0 8px 24px -12px rgba(31, 88, 195, 0.45);
    }
    @media (prefers-reduced-motion: reduce) {
      .reg-enroll-panel,
      .reg-enroll-panel__body { transition: none; }
      .reg-enroll-option--open .reg-enroll-panel__body { opacity: 1; }
    }
    .reg-topic-browser {
      border: 1px solid rgba(15, 23, 42, 0.12);
      border-radius: 1rem;
      background: #fff;
      overflow: hidden;
    }
    .reg-topic-toolbar {
      padding: 0.85rem 1rem 0.65rem;
      border-bottom: 1px solid rgba(15, 23, 42, 0.08);
      background: linear-gradient(180deg, #f8fafc 0%, #fff 100%);
    }
    .reg-topic-search-wrap {
      position: relative;
      display: flex;
      align-items: center;
    }
    .reg-topic-search-wrap > .bi-search {
      position: absolute;
      left: 0.85rem;
      color: #475569;
      pointer-events: none;
    }
    .reg-topic-search {
      width: 100%;
      border: 1.5px solid rgba(15, 23, 42, 0.14);
      border-radius: 0.75rem;
      padding: 0.7rem 2.4rem 0.7rem 2.35rem;
      font-size: 0.9rem;
      color: #0f172a;
      background: #fff;
      outline: none;
    }
    .reg-topic-search:focus {
      border-color: #1F58C3;
      box-shadow: 0 0 0 3px rgba(31, 88, 195, 0.15);
    }
    .reg-topic-search-clear {
      position: absolute;
      right: 0.45rem;
      border: 0;
      background: transparent;
      color: #475569;
      width: 2rem;
      height: 2rem;
      border-radius: 999px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
    }
    .reg-topic-search-clear:hover { background: rgba(15, 23, 42, 0.06); color: #0f172a; }
    .reg-topic-toolbar-meta {
      display: flex;
      flex-wrap: wrap;
      gap: 0.35rem;
      margin-top: 0.55rem;
      font-size: 0.8125rem;
      color: var(--reg-text-muted);
    }
    .reg-topic-subject-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 0.4rem;
      padding: 0.65rem 1rem;
      border-bottom: 1px solid rgba(15, 23, 42, 0.06);
    }
    .reg-topic-chip {
      border: 1px solid rgba(15, 23, 42, 0.12);
      background: #fff;
      color: #1e293b;
      border-radius: 999px;
      padding: 0.3rem 0.7rem;
      font-size: 0.8125rem;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
    }
    .reg-topic-chip:hover { border-color: rgba(31, 88, 195, 0.4); color: #1F58C3; }
    .reg-topic-chip--active {
      background: rgba(31, 88, 195, 0.1);
      border-color: #1F58C3;
      color: #1F58C3;
    }
    .reg-topic-chip-count {
      min-width: 1.25rem;
      height: 1.25rem;
      border-radius: 999px;
      background: rgba(15, 23, 42, 0.08);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 0.68rem;
      padding: 0 0.3rem;
    }
    .reg-topic-chip--active .reg-topic-chip-count { background: rgba(31, 88, 195, 0.18); }
    .reg-topic-groups { max-height: 22rem; overflow: auto; }
    .reg-topic-subject { border-bottom: 1px solid rgba(15, 23, 42, 0.06); }
    .reg-topic-subject:last-child { border-bottom: 0; }
    .reg-topic-subject-head {
      width: 100%;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.8rem 1rem;
      background: #f8fafc;
      border: 0;
      cursor: pointer;
      text-align: left;
    }
    .reg-topic-subject-head:hover { background: #f1f5f9; }
    .reg-topic-subject-title {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      font-weight: 800;
      color: #0f172a;
      font-size: 0.9rem;
    }
    .reg-topic-subject-meta {
      display: inline-flex;
      align-items: center;
      gap: 0.45rem;
      font-size: 0.8rem;
      color: var(--reg-text-muted);
      white-space: nowrap;
    }
    .reg-topic-selected-badge {
      background: rgba(31, 88, 195, 0.12);
      color: #1F58C3;
      border-radius: 999px;
      padding: 0.15rem 0.5rem;
      font-weight: 700;
    }
    .reg-topic-subject-body { background: #fff; }
    .reg-topic-row {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 0.75rem 1rem;
      border-top: 1px solid rgba(15, 23, 42, 0.05);
      cursor: pointer;
    }
    .reg-topic-row:hover { background: rgba(31, 88, 195, 0.04); }
    .reg-topic-row--selected { background: rgba(31, 88, 195, 0.07); }
    .reg-topic-selected-summary {
      border-top: 1px solid rgba(15, 23, 42, 0.08);
      padding: 0.85rem 1rem 1rem;
      background: #f8fafc;
    }
    .reg-topic-selected-summary__title {
      font-size: 0.8125rem;
      font-weight: 800;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--reg-text-muted);
      margin-bottom: 0.5rem;
    }
    .reg-topic-selected-group { margin-bottom: 0.65rem; }
    .reg-topic-selected-group:last-child { margin-bottom: 0; }
    .reg-topic-selected-group__subj {
      font-size: 0.8rem;
      font-weight: 800;
      color: #1e293b;
      margin-bottom: 0.25rem;
    }
    .reg-topic-selected-group ul {
      list-style: none;
      margin: 0;
      padding: 0;
    }
    .reg-topic-selected-group li {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.4rem 0.65rem;
      font-size: 0.82rem;
      color: #334155;
      padding: 0.2rem 0;
    }
    .reg-topic-selected-price { color: #1F58C3; font-weight: 700; }
    .reg-topic-remove {
      margin-left: auto;
      border: 0;
      background: transparent;
      color: #b91c1c;
      font-size: 0.72rem;
      font-weight: 700;
      cursor: pointer;
      padding: 0.1rem 0.25rem;
    }
    .reg-topic-remove:hover { text-decoration: underline; }
    .sr-only {
      position: absolute;
      width: 1px;
      height: 1px;
      padding: 0;
      margin: -1px;
      overflow: hidden;
      clip: rect(0, 0, 0, 0);
      white-space: nowrap;
      border: 0;
    }
    #reg-label-account { margin-bottom: 0 !important; padding-bottom: 0 !important; }
    /* Unified top labels for selects and file upload (not float labels) */
    .reg-top-label {
      display: block;
      font-size: 0.875rem;
      font-weight: 600;
      color: var(--reg-text-label);
      margin: 0 0 10px;
      line-height: 1.3;
    }
    .reg-field {
      display: flex;
      flex-direction: column;
      min-width: 0;
    }
    .reg-password-field-wrap {
      position: relative;
    }
    .reg-inline-error {
      display: block;
      font-size: 0.75rem;
      color: #dc2626;
      margin-top: 0.25rem;
      min-height: 1.25rem;
    }
    .reg-inline-error:empty { display: none; }
    .reg-confirm-success {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.75rem;
      font-weight: 500;
      color: #22c55e;
      margin-top: 0.25rem;
    }
    .reg-confirm-success.hidden { display: none !important; }
    .reg-confirm-success i { font-size: 0.875rem; flex-shrink: 0; }
    .reg-security-subheading {
      display: none;
      font-size: 0.875rem;
      color: var(--reg-text-muted);
      margin: 0;
      padding: 0;
      font-weight: 500;
      line-height: 1.5;
    }
    .reg-security-hint {
      font-size: 0.8125rem;
      color: var(--reg-text-muted);
      margin: 0;
      padding: 0;
      opacity: 1;
      line-height: 1.5;
    }
    .reg-frame8-grid { display: grid; gap: var(--reg-space); }
    .reg-frame8-grid-2 { grid-template-columns: 1fr 1fr; }
    .reg-frame8-grid-2 .reg-frame8-full { grid-column: 1 / -1; }
    @media (max-width: 640px) {
      .reg-frame8-grid-2 { grid-template-columns: 1fr; }
    }
    .reg-frame8-footer {
      flex-shrink: 0;
      display: flex;
      align-items: center;
      justify-content: center;
      width: 100%;
      padding: 0.5rem 1.5rem 1rem;
    }
    .reg-frame8-footer-terms {
      font-size: 0.6875rem;
      color: #64748b;
      line-height: 1.4;
      margin: 0;
      text-align: center;
      max-width: 36rem;
    }
    body.registration-prototype .reg-frame8-footer-terms a {
      color: #F59E0B;
      text-decoration: none;
      transition: color 0.2s ease, text-decoration 0.2s ease, opacity 0.2s ease;
      font-weight: 700;
    }
    body.registration-prototype .reg-frame8-footer-terms a:hover {
      text-decoration: underline;
      color: #d97706;
      opacity: 1;
    }
    body.registration-prototype .reg-frame8-footer-terms a:focus-visible {
      outline: 2px solid #F59E0B;
      outline-offset: 2px;
    }
    .reg-frame8-footer-copy strong { font-weight: 700; }
    .reg-frame8-footer-copy {
      font-size: 0.5625rem;
      color: #64748b;
      margin: 0;
      text-align: right;
      line-height: 1.4;
    }
    @media (max-width: 900px) {
      .reg-frame8-footer-terms { white-space: normal; }
    }
    @media (max-width: 640px) {
      .reg-frame8-footer { padding: 0.5rem 1rem 0.75rem; }
      .reg-frame8-left-footer {
        left: 1rem;
        right: auto;
        bottom: 0.75rem;
      }
    }
    @media (max-width: 768px) {
      .reg-frame8-layout { flex-direction: column; }
      .reg-frame8-left { flex: 0 0 auto; min-height: 220px; order: 2; }
      .reg-frame8-right { flex: 1; min-height: 0; order: 1; }
      .reg-frame8-main { padding: 0 1.25rem 1rem; }
      .reg-frame8-form-scroll { max-height: 65vh; padding: 1.15rem 1.1rem 1.35rem; }
      .reg-frame8-form-fixed-bottom {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        z-index: 40;
        background: rgba(255, 255, 255, 0.88);
        padding: 0.5rem 1rem 0.75rem;
        margin: 0;
        border-top: 1px solid rgba(31, 88, 195, 0.12);
        box-shadow: 0 -8px 24px rgba(15, 23, 42, 0.08);
        backdrop-filter: blur(14px);
      }
    }
    /* === Form card & inputs (light glass) === */
    body.registration-prototype .animated-bg { background: transparent !important; }
    body.registration-prototype .animated-bg::before,
    body.registration-prototype .animated-bg::after { display: none !important; }
    body.registration-prototype .auth-corner-decor::before,
    body.registration-prototype .auth-corner-decor::after {
      width: 80px; height: 52px;
      background: rgba(255, 255, 255, 0.55);
      border: 1px solid rgba(31, 88, 195, 0.16);
      border-radius: 10px;
      backdrop-filter: blur(10px);
    }
    body.registration-prototype .auth-corner-dot {
      width: 5px; height: 5px;
      background: rgba(245, 158, 11, 0.95);
      box-shadow: 0 0 10px rgba(245, 158, 11, 0.4);
    }
    body.registration-prototype .auth-corner-dot.blue {
      background: rgba(31, 88, 195, 0.95);
      box-shadow: 0 0 10px rgba(31, 88, 195, 0.35);
    }
    body.registration-prototype .circuit-bg {
      position: fixed; inset: 0; z-index: 0; pointer-events: none;
      background-image:
        linear-gradient(rgba(31, 88, 195, 0.045) 1px, transparent 1px),
        linear-gradient(90deg, rgba(31, 88, 195, 0.045) 1px, transparent 1px);
      background-size: 36px 36px;
      animation: reg-bg-grid-pulse 12s ease-in-out infinite;
    }
    @keyframes reg-bg-grid-pulse { 0%, 100% { opacity: 0.45; } 50% { opacity: 0.85; } }
    body.registration-prototype .login-bg-animation {
      position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden;
    }
    .login-bg-node {
      position: absolute; width: 7px; height: 7px; border-radius: 50%;
      animation: reg-bg-float 24s ease-in-out infinite;
    }
    .login-bg-node--blue {
      background: rgba(31, 88, 195, 0.35);
      box-shadow: 0 0 12px rgba(31, 88, 195, 0.25);
      left: var(--x); top: var(--y);
      animation-delay: var(--delay); animation-duration: var(--dur);
    }
    .login-bg-node--gold {
      background: rgba(245, 158, 11, 0.4);
      box-shadow: 0 0 10px rgba(245, 158, 11, 0.25);
      left: var(--x); top: var(--y);
      animation-delay: var(--delay); animation-duration: var(--dur);
    }
    .login-bg-node--white {
      background: rgba(255, 255, 255, 0.9);
      box-shadow: 0 0 8px rgba(148, 163, 184, 0.35);
      left: var(--x); top: var(--y);
      animation-delay: var(--delay); animation-duration: var(--dur);
    }
    @keyframes reg-bg-float {
      0%, 100% { transform: translate(0, 0) scale(1); opacity: 0.7; }
      25% { transform: translate(8px, -12px) scale(1.05); opacity: 1; }
      50% { transform: translate(-5px, 6px) scale(0.95); opacity: 0.8; }
      75% { transform: translate(-10px, -5px) scale(1.02); opacity: 0.9; }
    }
    .login-bg-lines { position: absolute; inset: 0; opacity: 0.5; }
    .login-bg-lines svg { width: 100%; height: 100%; }
    .login-bg-lines .line {
      fill: none; stroke-width: 0.7; stroke-linecap: round;
      animation: reg-bg-line-flow 20s linear infinite;
    }
    .login-bg-lines .line--blue { stroke: rgba(31, 88, 195, 0.22); }
    .login-bg-lines .line--gold { stroke: rgba(245, 158, 11, 0.2); animation-delay: -5s; }
    .login-bg-lines .line--white { stroke: rgba(148, 163, 184, 0.18); animation-delay: -10s; }
    @keyframes reg-bg-line-flow { 0% { stroke-dashoffset: 0; } 100% { stroke-dashoffset: -200; } }
    .login-bg-blob {
      position: fixed; left: 50%; top: 50%; transform: translate(-50%, -50%);
      width: min(120vw, 680px); height: min(80vw, 520px);
      border-radius: 50% 40% 60% 50% / 50% 60% 40% 50%;
      background: radial-gradient(ellipse at 30% 20%, rgba(31, 88, 195, 0.22) 0%, transparent 50%),
                  radial-gradient(ellipse at 70% 80%, rgba(245, 158, 11, 0.14) 0%, transparent 45%),
                  radial-gradient(ellipse at 50% 50%, rgba(147, 197, 253, 0.16) 0%, transparent 55%);
      filter: blur(48px); z-index: 0; pointer-events: none;
      animation: login-blob-drift 20s ease-in-out infinite;
    }
    @keyframes login-blob-drift {
      0%, 100% { transform: translate(-50%, -50%) scale(1) rotate(0deg); }
      33% { transform: translate(-52%, -48%) scale(1.05) rotate(2deg); }
      66% { transform: translate(-48%, -52%) scale(0.98) rotate(-1deg); }
    }
    .login-cpa-visual { position: fixed; inset: 0; z-index: 0; pointer-events: none; opacity: 0.14; }
    .login-cpa-visual svg { width: 100%; height: 100%; object-fit: cover; }
    .login-cpa-visual .cpa-ring { fill: none; stroke-width: 1.5; stroke-linecap: round; stroke: rgba(31, 88, 195, 0.4); animation: cpa-ring-pulse 8s ease-in-out infinite; }
    .login-cpa-visual .cpa-line { fill: none; stroke: rgba(31, 88, 195, 0.28); stroke-width: 0.8; stroke-dasharray: 4 6; animation: cpa-line-flow 25s linear infinite; }
    @keyframes cpa-ring-pulse { 0%, 100% { opacity: 0.6; stroke-dashoffset: 0; } 50% { opacity: 1; stroke-dashoffset: -30; } }
    @keyframes cpa-line-flow { 0% { stroke-dashoffset: 0; } 100% { stroke-dashoffset: -200; } }
    .login-cashflow-path { position: fixed; inset: 0; z-index: 0; pointer-events: none; opacity: 0.2; }
    .login-cashflow-path svg { width: 100%; height: 100%; }
    .login-cashflow-path .path { fill: none; stroke: rgba(245, 158, 11, 0.4); stroke-width: 1; stroke-dasharray: 120 80; animation: login-cashflow-draw 18s linear infinite; }
    @keyframes login-cashflow-draw { 0% { stroke-dashoffset: 0; } 100% { stroke-dashoffset: -400; } }
    /* Staggered form entrance */
    body.registration-prototype .reg-frame8-form-scroll .reg-section {
      opacity: 0;
      transform: translateY(12px);
      animation: reg-section-in 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
    }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(1) { animation-delay: 0.05s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(2) { animation-delay: 0.1s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(3) { animation-delay: 0.15s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(4) { animation-delay: 0.2s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(5) { animation-delay: 0.25s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(6) { animation-delay: 0.3s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(7) { animation-delay: 0.35s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(8) { animation-delay: 0.4s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(9) { animation-delay: 0.45s; }
    body.registration-prototype .reg-frame8-form-scroll .reg-section:nth-child(10) { animation-delay: 0.5s; }
    @keyframes reg-section-in {
      to { opacity: 1; transform: translateY(0); }
    }
    @media (prefers-reduced-motion: reduce) {
      body.registration-prototype .reg-frame8-form-scroll .reg-section {
        opacity: 1;
        transform: none;
        animation: none;
      }
      body.registration-prototype .circuit-bg { animation: none; opacity: 0.55; }
      .login-bg-node { animation: none; }
      .login-bg-lines .line { animation: none; }
      .login-bg-blob { animation: none; }
      .login-cpa-visual .cpa-ring, .login-cpa-visual .cpa-line { animation: none; }
      .login-cashflow-path .path { animation: none; }
      body.registration-prototype .login-card .reg-submit:hover,
      body.registration-prototype .login-card .reg-submit:active { transform: none; }
    }
    body.registration-prototype .auth-card-wrap { max-width: 500px !important; }
    body.registration-prototype .login-card {
      background: linear-gradient(165deg, rgba(255,255,255,0.84) 0%, rgba(255,255,255,0.7) 100%) !important;
      border: 1px solid rgba(255, 255, 255, 0.7) !important;
      box-shadow: 0 28px 60px -28px rgba(15, 23, 42, 0.25), 0 0 0 1px rgba(31, 88, 195, 0.08), inset 0 1px 0 rgba(255,255,255,0.95) !important;
      border-radius: 1.15rem !important;
      padding: 0.9rem 1.5rem 1.1rem !important;
      backdrop-filter: blur(20px) saturate(1.3);
      -webkit-backdrop-filter: blur(20px) saturate(1.3);
      transition: box-shadow 0.25s ease;
    }
    body.registration-prototype .login-card:focus-within {
      box-shadow: 0 32px 70px -28px rgba(31, 88, 195, 0.25), 0 0 0 1px rgba(31, 88, 195, 0.14), 0 0 36px rgba(31, 88, 195, 0.1), inset 0 1px 0 rgba(255,255,255,0.98) !important;
    }
    body.registration-prototype .reg-section { margin-top: 0 !important; }
    body.registration-prototype .reg-section:first-of-type { margin-top: 0 !important; }
    body.registration-prototype .reg-frame8-form-scroll .reg-frame8-grid {
      gap: 14px;
    }
    body.registration-prototype .reg-frame8-form-scroll .reg-section.space-y-2 > :not([hidden]) + :not([hidden]) {
      margin-top: 14px;
    }
    body.registration-prototype .reg-frame8-form-scroll .reg-section.space-y-2 {
      gap: 0;
    }
    .reg-section-divider {
      height: 1px;
      background: rgba(31, 88, 195, 0.12);
      margin: 1.5rem 0 0;
    }
    body.registration-prototype .login-card .reg-intro { color: #64748b; font-size: 0.8125rem; margin-top: 0.375rem; }
    body.registration-prototype .login-header { margin-bottom: 1rem !important; }
    body.registration-prototype .login-logo-wrap { margin-bottom: 0.5rem !important; }
    body.registration-prototype .login-logo-hover { transition: transform 0.2s ease, filter 0.2s ease; }
    body.registration-prototype .login-logo-hover:hover { transform: scale(1.03); filter: drop-shadow(0 0 8px rgba(31, 88, 195, 0.28)); }
    body.registration-prototype .login-logo-img {
      height: 2.5rem; width: auto; max-width: 120px;
      object-fit: contain; object-position: center; display: block;
    }
    body.registration-prototype .login-card .brand-text {
      color: #0f172a; font-size: 1rem; font-weight: 700;
    }
    body.registration-prototype .login-card .brand-text .blue { color: #1F58C3; }
    body.registration-prototype .login-card .brand-text .amber { color: #F59E0B; }
    body.registration-prototype .login-welcome { margin-bottom: 1rem !important; }
    body.registration-prototype .login-card .subtext,
    body.registration-prototype .reg-frame8-form-fixed-bottom .subtext {
      color: var(--reg-text-muted);
      font-size: 0.875rem;
    }
    body.registration-prototype .login-card .subtext a,
    body.registration-prototype .reg-frame8-form-fixed-bottom .subtext a {
      color: #1F58C3 !important;
      font-weight: 700;
      text-decoration: none;
    }
    body.registration-prototype .login-card .subtext a:hover,
    body.registration-prototype .reg-frame8-form-fixed-bottom .subtext a:hover {
      color: #F59E0B !important;
      text-decoration: underline;
    }
    body.registration-prototype .login-card h1 {
      color: #0f172a !important; font-size: 1.25rem !important; font-weight: 800;
      letter-spacing: -0.025em;
    }
    body.registration-prototype .login-card label { color: var(--reg-text-label) !important; font-weight: 600; }
    /* Registration form fields - light glass inputs */
    body.registration-prototype .login-card .auth-input,
    body.registration-prototype .reg-frame8-main .auth-input {
      background: #ffffff !important;
      background-image: none !important;
      border: 1px solid #d1d5db !important;
      color: #0f172a !important;
      -webkit-text-fill-color: #0f172a !important;
      caret-color: #1F58C3 !important;
      border-radius: 10px !important;
      padding: 0.625rem 0.9rem !important;
      min-height: var(--reg-input-height) !important;
      height: var(--reg-input-height) !important;
      font-size: 0.9375rem !important;
      font-weight: 500 !important;
      letter-spacing: 0.01em !important;
      line-height: 1.35 !important;
      box-shadow: none !important;
      backdrop-filter: none;
      -webkit-backdrop-filter: none;
      transition: border-color 0.2s ease, box-shadow 0.2s ease, background 0.2s ease !important;
    }
    body.registration-prototype .login-card .auth-input::placeholder,
    body.registration-prototype .reg-frame8-main .auth-input::placeholder {
      color: #64748b !important;
      -webkit-text-fill-color: #64748b !important;
      opacity: 1;
    }
    body.registration-prototype .login-card .auth-input:-webkit-autofill,
    body.registration-prototype .reg-frame8-main .auth-input:-webkit-autofill,
    body.registration-prototype .login-card .auth-input:-webkit-autofill:hover,
    body.registration-prototype .reg-frame8-main .auth-input:-webkit-autofill:hover,
    body.registration-prototype .login-card .auth-input:-webkit-autofill:focus,
    body.registration-prototype .reg-frame8-main .auth-input:-webkit-autofill:focus {
      -webkit-text-fill-color: #0f172a !important;
      -webkit-box-shadow: 0 0 0 1000px #ffffff inset !important;
      box-shadow: 0 0 0 1000px #ffffff inset, inset 0 1px 2px rgba(15, 23, 42, 0.04) !important;
      transition: background-color 5000s ease-in-out 0s !important;
    }
    body.registration-prototype .login-card .auth-input:hover,
    body.registration-prototype .reg-frame8-main .auth-input:hover {
      border-color: #cbd5e1 !important;
      box-shadow: none !important;
    }
    body.registration-prototype .login-card .auth-input:focus,
    body.registration-prototype .reg-frame8-main .auth-input:focus {
      border-color: #F59E0B !important;
      outline: none !important;
      background: #ffffff !important;
      box-shadow: none !important;
    }
    body.registration-prototype .login-card .auth-input[aria-invalid="true"],
    body.registration-prototype .login-card .auth-input.is-invalid,
    body.registration-prototype .reg-frame8-main .auth-input[aria-invalid="true"],
    body.registration-prototype .reg-frame8-main .auth-input.is-invalid {
      border-color: rgba(239, 68, 68, 0.7) !important;
      background: rgba(254, 226, 226, 0.45) !important;
      box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.15), inset 0 1px 2px rgba(15, 23, 42, 0.03) !important;
    }
    body.registration-prototype .login-card .auth-input[aria-invalid="true"]:focus,
    body.registration-prototype .login-card .auth-input.is-invalid:focus,
    body.registration-prototype .reg-frame8-main .auth-input[aria-invalid="true"]:focus,
    body.registration-prototype .reg-frame8-main .auth-input.is-invalid:focus {
      border-color: #ef4444 !important;
      box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.22), inset 0 1px 2px rgba(15, 23, 42, 0.03) !important;
    }
    body.registration-prototype .login-card .reg-field:has(#reg-confirm-success:not(.hidden)) #reg-password-confirm-wrap .auth-input,
    body.registration-prototype .reg-frame8-main .reg-field:has(#reg-confirm-success:not(.hidden)) #reg-password-confirm-wrap .auth-input {
      border-color: rgba(34, 197, 94, 0.55) !important;
      background: rgba(220, 252, 231, 0.55) !important;
      box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.18) !important;
    }
    body.registration-prototype .login-card select.auth-input,
    body.registration-prototype .reg-frame8-main select.auth-input {
      appearance: none;
      -webkit-appearance: none;
      cursor: pointer;
      padding-right: 2.5rem !important;
      padding-left: 0.9rem !important;
      padding-top: 0.5rem !important;
      padding-bottom: 0.5rem !important;
      min-height: var(--reg-input-height) !important;
      height: var(--reg-input-height) !important;
      background-color: #ffffff !important;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%2364748b' viewBox='0 0 16 16'%3E%3Cpath d='M8 11L3 6h10l-5 5z'/%3E%3C/svg%3E") !important;
      background-repeat: no-repeat !important;
      background-position: right 0.85rem center !important;
      background-size: 1rem !important;
    }
    body.registration-prototype .login-card select.auth-input:hover,
    body.registration-prototype .reg-frame8-main select.auth-input:hover {
      border-color: #cbd5e1 !important;
    }
    body.registration-prototype .login-card select.auth-input:focus,
    body.registration-prototype .reg-frame8-main select.auth-input:focus {
      border-color: #F59E0B !important;
      box-shadow: none !important;
    }
    body.registration-prototype .login-card select.auth-input[aria-invalid="true"],
    body.registration-prototype .login-card select.auth-input.is-invalid,
    body.registration-prototype .reg-frame8-main select.auth-input[aria-invalid="true"],
    body.registration-prototype .reg-frame8-main select.auth-input.is-invalid {
      border-color: rgba(239, 68, 68, 0.7) !important;
      box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.2), 0 1px 3px rgba(0,0,0,0.25) inset !important;
    }
    body.registration-prototype .login-card select.auth-input option,
    body.registration-prototype .reg-frame8-main select.auth-input option {
      background: #ffffff;
      color: #0f172a;
    }
    body.registration-prototype .login-card .auth-password-wrap { position: relative; }
    body.registration-prototype .reg-frame8-main .auth-password-wrap { position: relative; }
    body.registration-prototype .login-card .auth-password-wrap .auth-input,
    body.registration-prototype .reg-frame8-main .auth-password-wrap .auth-input { padding-right: 2.75rem !important; }
    body.registration-prototype .login-card #toggle-register-password,
    body.registration-prototype .reg-frame8-main #toggle-register-password {
      position: absolute !important; right: 0.5rem !important; top: 50% !important;
      transform: translateY(-50%) !important;
      width: 2rem; height: 2rem; padding: 0 !important;
      display: inline-flex; align-items: center; justify-content: center;
      color: #94a3b8 !important; background: transparent !important; border: none !important;
    }
    body.registration-prototype .login-card #toggle-register-password:hover,
    body.registration-prototype .reg-frame8-main #toggle-register-password:hover { color: #F59E0B !important; }
    body.registration-prototype .login-card .auth-input:focus-visible,
    body.registration-prototype .reg-frame8-main .auth-input:focus-visible {
      outline: none;
      border-color: #F59E0B !important;
      box-shadow: none !important;
    }
    body.registration-prototype .login-card .reg-submit:focus-visible,
    body.registration-prototype .login-card .subtext a:focus-visible {
      outline: none;
      box-shadow: 0 0 0 2px #fff, 0 0 0 4px #F59E0B !important;
    }
    body.registration-prototype .reg-frame8-main #toggle-register-password-confirm {
      position: absolute !important; right: 0.5rem !important; top: 50% !important;
      transform: translateY(-50%) !important;
      width: 2rem; height: 2rem; padding: 0 !important;
      display: inline-flex; align-items: center; justify-content: center;
      color: #94a3b8 !important; background: transparent !important; border: none !important;
    }
    body.registration-prototype .login-card #toggle-register-password-confirm:hover,
    body.registration-prototype .reg-frame8-main #toggle-register-password-confirm:hover { color: #F59E0B !important; }
    body.registration-prototype .login-card #toggle-register-password:focus-visible,
    body.registration-prototype .login-card #toggle-register-password-confirm:focus-visible,
    body.registration-prototype .reg-frame8-main #toggle-register-password:focus-visible,
    body.registration-prototype .reg-frame8-main #toggle-register-password-confirm:focus-visible {
      outline: none;
      box-shadow: 0 0 0 2px #fff, 0 0 0 4px #F59E0B !important;
    }
    /* Success/error alerts: light glass */
    body.registration-prototype .login-card .auth-alert {
      display: flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.875rem 1rem;
      border-radius: 0.85rem;
      font-size: 0.875rem;
      margin-bottom: 1rem;
      border: 1px solid transparent;
      border-left: 3px solid;
      background: rgba(255, 255, 255, 0.75);
      animation: reg-alert-in 0.35s ease-out;
    }
    body.registration-prototype .login-card .auth-alert-icon { font-size: 1.25rem; flex-shrink: 0; }
    body.registration-prototype .login-card .auth-alert-text { font-weight: 600; }
    body.registration-prototype .login-card .auth-alert--error {
      background: rgba(254, 226, 226, 0.9);
      border-color: rgba(239, 68, 68, 0.3);
      border-left-color: #ef4444;
      color: #991b1b;
    }
    body.registration-prototype .login-card .auth-alert--error .auth-alert-icon { color: #dc2626; }
    @keyframes reg-alert-in {
      from { opacity: 0; transform: translateY(-6px); }
      to { opacity: 1; transform: translateY(0); }
    }
    body.registration-prototype .login-card .reg-submit,
    body.registration-prototype #reg-submit-btn,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit {
      background: linear-gradient(to right, #F59E0B, #FCD34D) !important;
      color: #fff !important;
      padding: 0 1.125rem !important;
      border-radius: 10px;
      font-weight: 700;
      text-transform: none;
      letter-spacing: -0.01em;
      font-size: 0.875rem;
      min-height: 42px !important;
      height: 42px !important;
      border: none;
      box-shadow: 0 4px 14px -4px rgba(245, 158, 11, 0.35);
      transition: background 0.2s ease, transform 0.2s ease, box-shadow 0.2s ease;
    }
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit {
      min-height: 42px !important;
      height: 42px !important;
      padding: 0 1.125rem !important;
      font-size: 0.875rem !important;
    }
    body.registration-prototype .login-card .reg-submit:hover,
    body.registration-prototype #reg-submit-btn:hover,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:hover {
      filter: none;
      background: linear-gradient(to right, #D97706, #F59E0B) !important;
      transform: translateY(-1.5px);
      box-shadow: 0 10px 22px -8px rgba(245, 158, 11, 0.45);
    }
    body.registration-prototype .login-card .reg-submit:active,
    body.registration-prototype #reg-submit-btn:active,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:active {
      transform: translateY(0) scale(0.98);
      transition-duration: 0.1s;
    }
    body.registration-prototype #reg-submit-btn:disabled:active,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:disabled:active {
      transform: none;
    }
    body.registration-prototype #reg-submit-btn:focus-visible,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:focus-visible {
      outline: none;
      box-shadow: 0 0 0 2px #fff, 0 0 0 4px #1F58C3 !important;
    }
    body.registration-prototype #reg-submit-btn:disabled,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:disabled {
      cursor: not-allowed;
      filter: none;
      transform: none;
      box-shadow: 0 2px 8px rgba(31, 88, 195, 0.25), 0 1px 0 rgba(255,255,255,0.06) inset;
    }
    body.registration-prototype #reg-submit-btn:disabled:hover,
    body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit:disabled:hover {
      filter: none;
      transform: none;
    }
    .reg-submit-hint {
      font-size: 0.8125rem;
      color: var(--reg-text-muted);
      margin: 0 0 0.5rem;
      text-align: center;
      min-height: 1.25rem;
      line-height: 1.45;
      padding: 0.5rem 0.85rem;
      background: rgba(31, 88, 195, 0.08);
      border: 1px solid rgba(31, 88, 195, 0.15);
      border-radius: 0.5rem;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      flex-wrap: wrap;
    }
    .reg-submit-hint .reg-hint-count { font-weight: 700; color: #1F58C3; }
    .reg-submit-hint.reg-hint-complete { background: rgba(34, 197, 94, 0.1); border-color: rgba(34, 197, 94, 0.25); }
    .reg-submit-hint.reg-hint-complete .reg-hint-count { color: #15803d; }
    .reg-submit-hint.hidden { display: none !important; }
    .reg-frame8-form-fixed-bottom .login-blurbs {
      margin-top: 0.5rem !important;
      padding-top: 0.5rem !important;
      border-top-color: rgba(31, 88, 195, 0.12);
    }
    .reg-frame8-form-fixed-bottom .login-blurb {
      font-size: 0.8125rem !important;
      min-height: 1.25rem !important;
      color: var(--reg-text-muted);
    }
    .reg-frame8-form-fixed-bottom .subtext {
      margin-top: 0.5rem !important;
      font-size: 0.875rem !important;
      color: var(--reg-text-muted);
    }
    .reg-frame8-form-fixed-bottom .subtext a { color: #1F58C3 !important; }
    body.registration-prototype .login-card .subtext a {
      transition: color 0.2s ease, text-decoration 0.2s ease;
      text-decoration: none;
    }
    body.registration-prototype .login-card .subtext a:hover {
      text-decoration: underline;
      color: #F59E0B !important;
    }
    body.registration-prototype .login-card .subtext a:focus-visible {
      outline: 2px solid #F59E0B;
      outline-offset: 2px;
    }
    @media (max-width: 640px) {
      body.registration-prototype .login-card .auth-input,
      body.registration-prototype .reg-frame8-main .auth-input { min-height: var(--reg-input-height) !important; }
      body.registration-prototype .login-card .reg-submit,
      body.registration-prototype #reg-submit-btn { min-height: var(--reg-input-height) !important; }
      body.registration-prototype .reg-frame8-form-fixed-bottom .reg-submit { min-height: 2.75rem !important; }
      body.registration-prototype .login-card #toggle-register-password,
      body.registration-prototype .login-card #toggle-register-password-confirm,
      body.registration-prototype .reg-frame8-main #toggle-register-password,
      body.registration-prototype .reg-frame8-main #toggle-register-password-confirm { min-width: 2.75rem !important; min-height: 2.75rem !important; }
    }
    @media (hover: none) and (pointer: coarse) {
      body.registration-prototype .login-card .auth-input,
      body.registration-prototype .reg-frame8-main .auth-input { min-height: var(--reg-input-height) !important; }
      body.registration-prototype .login-card .reg-submit,
      body.registration-prototype #reg-submit-btn { min-height: var(--reg-input-height) !important; }
      body.registration-prototype .login-card #toggle-register-password,
      body.registration-prototype .login-card #toggle-register-password-confirm,
      body.registration-prototype .reg-frame8-main #toggle-register-password,
      body.registration-prototype .reg-frame8-main #toggle-register-password-confirm { min-width: 2.75rem !important; min-height: 2.75rem !important; }
    }
    body.registration-prototype .login-footer-copy {
      color: #64748b !important; font-size: 0.6875rem !important;
      margin-top: 1rem; padding: 0.75rem 1rem; position: relative; z-index: 10;
    }
    body.registration-prototype .login-card .login-value-statement { font-size: 0.8125rem; color: #64748b; margin-bottom: 0.5rem; line-height: 1.4; }
    body.registration-prototype .login-card .reg-dashboard-preview {
      display: flex; align-items: center; justify-content: center; gap: 0.75rem;
      margin-top: 0.75rem; padding: 0.5rem 0.75rem;
      background: rgba(31, 88, 195, 0.08); border: 1px solid rgba(31, 88, 195, 0.2);
      border-radius: 0.75rem; font-size: 0.6875rem; color: #64748b;
    }
    body.registration-prototype .login-card .reg-dashboard-preview span { display: inline-flex; align-items: center; gap: 0.25rem; }
    body.registration-prototype .login-card .reg-dashboard-preview .score { color: #1F58C3; font-weight: 600; }
    body.registration-prototype .login-card .float-label-wrap,
    body.registration-prototype .reg-frame8-main .float-label-wrap {
      position: relative;
      overflow: visible;
    }
    body.registration-prototype .login-card .float-label-wrap .float-label,
    body.registration-prototype .reg-frame8-main .float-label-wrap .float-label {
      position: absolute;
      left: 0.9rem;
      top: 50%;
      transform: translateY(-50%);
      font-size: 0.875rem;
      font-weight: 500;
      color: #94a3b8;
      pointer-events: none;
      transition: top 0.2s ease, transform 0.2s ease, font-size 0.2s ease, color 0.2s ease, background 0.2s ease, padding 0.2s ease;
      z-index: 2;
      max-width: calc(100% - 1.75rem);
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    body.registration-prototype .login-card .float-label-wrap.focused .float-label,
    body.registration-prototype .login-card .float-label-wrap.has-value .float-label,
    body.registration-prototype .reg-frame8-main .float-label-wrap.focused .float-label,
    body.registration-prototype .reg-frame8-main .float-label-wrap.has-value .float-label,
    body.registration-prototype .reg-frame8-main .float-label-wrap:has(.auth-input:focus) .float-label,
    body.registration-prototype .reg-frame8-main .float-label-wrap:has(.auth-input:not(:placeholder-shown)) .float-label {
      top: 0;
      transform: translateY(-70%);
      font-size: 0.6875rem;
      font-weight: 700;
      color: #1F58C3 !important;
      background: #ffffff;
      padding: 0 0.35rem;
      border-radius: 4px;
      z-index: 5;
    }
    body.registration-prototype .login-card .reg-pw-strength-wrap,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-wrap {
      margin-top: 0.35rem;
      display: flex;
      align-items: center;
      gap: 0.45rem;
      flex-wrap: nowrap;
    }
    body.registration-prototype .login-card .reg-pw-strength-bar,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-bar {
      flex: 1;
      min-width: 0;
      height: 5px;
      border-radius: 999px;
      background: rgba(31, 88, 195, 0.12);
      overflow: hidden;
      transition: background 0.2s ease;
    }
    body.registration-prototype .login-card .reg-pw-strength-fill,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill {
      height: 100%;
      border-radius: 999px;
      width: 0;
      transition: width 0.35s ease, background 0.35s ease;
    }
    body.registration-prototype .login-card .reg-pw-strength-fill.weak,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill.weak { width: 20%; background: linear-gradient(90deg, #ef4444, #f87171); }
    body.registration-prototype .login-card .reg-pw-strength-fill.fair,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill.fair { width: 40%; background: linear-gradient(90deg, #f97316, #fb923c); }
    body.registration-prototype .login-card .reg-pw-strength-fill.good,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill.good { width: 60%; background: linear-gradient(90deg, #eab308, #facc15); }
    body.registration-prototype .login-card .reg-pw-strength-fill.strong,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill.strong { width: 85%; background: linear-gradient(90deg, #22c55e, #4ade80); }
    body.registration-prototype .login-card .reg-pw-strength-fill.very-strong,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-fill.very-strong { width: 100%; background: linear-gradient(90deg, #16a34a, #22c55e); }
    body.registration-prototype .login-card .reg-pw-strength-label,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label {
      margin: 0;
      font-size: 0.6875rem;
      font-weight: 700;
      letter-spacing: 0.04em;
      text-transform: uppercase;
      min-width: 0;
      padding: 0.15rem 0.4rem;
      border-radius: 999px;
      text-align: center;
      line-height: 1.2;
      color: var(--reg-text-muted);
      background: transparent;
      border: 1px solid transparent;
      transition: color 0.25s ease, background 0.25s ease, border-color 0.25s ease;
      white-space: nowrap;
    }
    body.registration-prototype .login-card .reg-pw-strength-label.weak,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label.weak { color: #b91c1c; background: rgba(254, 226, 226, 0.9); border-color: rgba(239, 68, 68, 0.22); }
    body.registration-prototype .login-card .reg-pw-strength-label.fair,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label.fair { color: #c2410c; background: rgba(255, 237, 213, 0.9); border-color: rgba(249, 115, 22, 0.22); }
    body.registration-prototype .login-card .reg-pw-strength-label.good,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label.good { color: #a16207; background: rgba(254, 249, 195, 0.9); border-color: rgba(234, 179, 8, 0.28); }
    body.registration-prototype .login-card .reg-pw-strength-label.strong,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label.strong { color: #15803d; background: rgba(220, 252, 231, 0.9); border-color: rgba(34, 197, 94, 0.22); }
    body.registration-prototype .login-card .reg-pw-strength-label.very-strong,
    body.registration-prototype .reg-frame8-main .reg-pw-strength-label.very-strong { color: #166534; background: rgba(187, 247, 208, 0.9); border-color: rgba(34, 197, 94, 0.3); }
    body.registration-prototype .reg-frame8-main .reg-pw-checklist-heading {
      margin: 0.45rem 0 0.2rem;
      font-size: 0.6875rem;
      font-weight: 600;
      letter-spacing: 0.05em;
      text-transform: uppercase;
      color: var(--reg-text-muted);
      line-height: 1.2;
    }
    body.registration-prototype .login-card .reg-pw-checklist,
    body.registration-prototype .reg-frame8-main .reg-pw-checklist {
      margin: 0 0 0.65rem;
      display: grid;
      grid-template-columns: 1fr 1fr;
      column-gap: 0.75rem;
      row-gap: 0.15rem;
    }
    @media (max-width: 480px) {
      body.registration-prototype .login-card .reg-pw-checklist,
      body.registration-prototype .reg-frame8-main .reg-pw-checklist { grid-template-columns: 1fr; }
    }
    body.registration-prototype .login-card .reg-pw-check-item,
    body.registration-prototype .reg-frame8-main .reg-pw-check-item {
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
      font-size: 0.75rem;
      color: var(--reg-text-muted);
      padding: 0.1rem 0;
      border: 0;
      border-radius: 0;
      background: transparent;
      line-height: 1.35;
      transition: color 0.2s ease;
    }
    body.registration-prototype .reg-frame8-main .reg-pw-check-item:hover {
      background: transparent;
      color: #334155;
    }
    body.registration-prototype .login-card .reg-pw-check-item i,
    body.registration-prototype .reg-frame8-main .reg-pw-check-item i {
      font-size: 0.7rem;
      flex-shrink: 0;
      transition: color 0.2s ease;
      color: #94a3b8;
    }
    body.registration-prototype .login-card .reg-pw-check-item.met,
    body.registration-prototype .reg-frame8-main .reg-pw-check-item.met {
      color: #15803d;
      background: transparent;
      border-color: transparent;
    }
    body.registration-prototype .login-card .reg-pw-check-item.met i,
    body.registration-prototype .reg-frame8-main .reg-pw-check-item.met i {
      color: #22c55e;
      transform: none;
    }
    body.registration-prototype .login-card .reg-confirm-error,
    body.registration-prototype .reg-frame8-main .reg-confirm-error {
      display: block;
      font-size: 0.75rem;
      color: #dc2626;
      margin-top: 0.25rem;
      min-height: 1.25rem;
    }
    body.registration-prototype .login-card .reg-confirm-error.hidden,
    body.registration-prototype .reg-frame8-main .reg-confirm-error.hidden { display: none !important; }
    body.registration-prototype .login-card .login-security-hint,
    body.registration-prototype .reg-frame8-main .login-security-hint { color: var(--reg-text-muted) !important; font-size: 0.8125rem !important; }
    body.registration-prototype .login-card .file-hint { color: var(--reg-text-muted); font-size: 0.75rem; }
    body.registration-prototype .login-card .file-feedback { color: var(--reg-text-muted); font-size: 0.8125rem; margin-top: 0.25rem; }
    body.registration-prototype .login-card input[type="file"] {
      color: #334155;
    }
    body.registration-prototype .login-card .reg-file-zone,
    body.registration-prototype .reg-frame8-main .reg-file-zone {
      min-height: 11rem;
      padding: 2rem 1.5rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      background: rgba(31, 88, 195, 0.06);
      border: 2px dashed rgba(31, 88, 195, 0.25);
      border-radius: var(--reg-radius);
      transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
      cursor: pointer;
    }
    body.registration-prototype .login-card .reg-file-zone.dragover,
    body.registration-prototype .reg-frame8-main .reg-file-zone.dragover {
      border-color: #1F58C3;
      background: rgba(31, 88, 195, 0.12);
      box-shadow: 0 0 0 3px rgba(31, 88, 195, 0.2);
    }
    body.registration-prototype .login-card .reg-file-zone.has-file,
    body.registration-prototype .reg-frame8-main .reg-file-zone.has-file {
      border-color: rgba(34, 197, 94, 0.4);
      background: rgba(34, 197, 94, 0.06);
      box-shadow: 0 0 0 1px rgba(34, 197, 94, 0.2);
      min-height: 6rem;
      padding: 1.25rem 1.5rem;
    }
    body.registration-prototype .login-card .reg-file-zone.is-invalid,
    body.registration-prototype .reg-frame8-main .reg-file-zone.is-invalid {
      border-color: rgba(239, 68, 68, 0.6) !important;
      background: rgba(239, 68, 68, 0.06);
    }
    body.registration-prototype .reg-frame8-main .reg-file-zone .file-hint,
    body.registration-prototype .login-card .reg-file-zone .file-hint {
      font-size: 0.75rem;
      color: var(--reg-text-muted);
      letter-spacing: 0.03em;
      line-height: 1.4;
      text-transform: uppercase;
    }
    /* Form container: bump common Tailwind greys + sizes for readability */
    body.registration-prototype .reg-frame8-form-scroll,
    body.registration-prototype .reg-frame8-form-fixed-bottom {
      color: var(--reg-text);
      font-size: 0.9375rem;
    }
    body.registration-prototype .reg-frame8-form-scroll .text-slate-400,
    body.registration-prototype .reg-frame8-form-scroll .text-slate-500,
    body.registration-prototype .reg-frame8-form-fixed-bottom .text-slate-400,
    body.registration-prototype .reg-frame8-form-fixed-bottom .text-slate-500 {
      color: #475569 !important;
    }
    body.registration-prototype .reg-frame8-form-scroll .text-slate-600,
    body.registration-prototype .reg-frame8-form-fixed-bottom .text-slate-600 {
      color: #334155 !important;
    }
    body.registration-prototype .reg-frame8-form-scroll .text-xs {
      font-size: 0.8125rem !important;
    }
    body.registration-prototype .reg-frame8-form-scroll .text-sm {
      font-size: 0.9375rem !important;
    }
    .reg-upload-box-wrap {
      display: flex;
      flex-direction: column;
      gap: 0.5rem;
    }
    /* Large circular avatar preview (Account section) */
    .reg-avatar-field {
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
      margin-bottom: 0.35rem;
    }
    .reg-avatar-field .reg-top-label {
      align-self: stretch;
      text-align: left;
    }
    .reg-avatar-circle {
      position: relative;
      width: 6.5rem;
      height: 6.5rem;
      border-radius: 50%;
      border: 2px dashed rgba(31, 88, 195, 0.4);
      background: rgba(31, 88, 195, 0.06);
      overflow: hidden;
      cursor: pointer;
      flex-shrink: 0;
      transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
    }
    .reg-avatar-circle:hover,
    .reg-avatar-circle:focus-visible {
      border-color: #1F58C3;
      background: rgba(31, 88, 195, 0.1);
      box-shadow: 0 0 0 4px rgba(31, 88, 195, 0.12);
      outline: none;
    }
    .reg-avatar-circle.has-file {
      border-style: solid;
      border-color: #1F58C3;
      background: #fff;
      box-shadow: 0 10px 28px -14px rgba(31, 88, 195, 0.45);
    }
    .reg-avatar-circle.is-invalid {
      border-color: rgba(239, 68, 68, 0.7) !important;
      background: rgba(239, 68, 68, 0.06);
    }
    .reg-avatar-circle.dragover {
      border-color: #1F58C3;
      background: rgba(31, 88, 195, 0.14);
      box-shadow: 0 0 0 4px rgba(31, 88, 195, 0.18);
    }
    .reg-avatar-circle__empty {
      position: absolute;
      inset: 0;
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.2rem;
      padding: 0.75rem;
      color: #334155;
    }
    .reg-avatar-circle__empty.hidden { display: none !important; }
    .reg-avatar-circle__empty .bi-person {
      font-size: 1.65rem;
      color: #1F58C3;
      line-height: 1;
    }
    .reg-avatar-circle__cta {
      font-size: 0.75rem;
      font-weight: 700;
      color: #0f172a;
    }
    .reg-avatar-circle__img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: block;
      border-radius: 50%;
    }
    .reg-avatar-circle__img.hidden { display: none !important; }
    .reg-avatar-circle__clear {
      position: absolute;
      top: 0.25rem;
      right: 0.25rem;
      width: 1.4rem;
      height: 1.4rem;
      font-size: 0.7rem;
      border-radius: 999px;
      border: 0;
      background: rgba(15, 23, 42, 0.72);
      color: #fff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      cursor: pointer;
      z-index: 2;
      transition: background 0.15s ease;
    }
    .reg-avatar-circle__clear:hover { background: #b91c1c; }
    .reg-avatar-circle__clear.hidden { display: none !important; }
    .reg-avatar-field .reg-inline-error {
      align-self: stretch;
      text-align: left;
    }
    body.registration-prototype .login-card .login-blurbs {
      margin-top: 1.5rem !important;
      padding-top: 1.1rem !important;
    }
    body.registration-prototype .login-card .login-blurb { transition: opacity 0.35s ease; }
    body.registration-prototype .login-card .reg-form-progress { height: 3px; background: rgba(31, 88, 195, 0.2); border-radius: 2px; overflow: hidden; margin-bottom: 1rem; }
    body.registration-prototype .login-card .reg-form-progress-bar { height: 100%; background: #1F58C3; border-radius: 2px; transition: width 0.35s ease; width: 0; }
    .reg-modal-backdrop {
      position: fixed; inset: 0; z-index: 80;
      display: flex; align-items: center; justify-content: center; padding: 1.5rem;
      background: rgba(15, 23, 42, 0.35); backdrop-filter: blur(14px);
      opacity: 0; pointer-events: none; transition: opacity 0.3s ease;
    }
    .reg-modal-backdrop.is-active { opacity: 1; pointer-events: auto; }
    .reg-modal-card {
      max-width: 400px; width: 100%;
      background: rgba(255, 255, 255, 0.9);
      border: 1px solid rgba(255,255,255,0.8); border-radius: 1.15rem;
      padding: 1.75rem; text-align: center;
      box-shadow: 0 28px 60px rgba(15, 23, 42, 0.2);
      backdrop-filter: blur(18px);
      transform: translateY(12px) scale(0.98); opacity: 0;
      transition: transform 0.3s ease, opacity 0.3s ease;
    }
    .reg-modal-backdrop.is-active .reg-modal-card { transform: translateY(0) scale(1); opacity: 1; }
    .reg-modal-card h2 { color: #0f172a; font-size: 1.125rem; margin: 0 0 0.75rem; font-weight: 800; }
    .reg-modal-card p { color: #64748b; font-size: 0.875rem; line-height: 1.6; margin: 0 0 1.25rem; }
    .reg-modal-card .btn-primary {
      display: inline-block; background: #1F58C3; color: #fff; padding: 0.75rem 1.25rem;
      border-radius: 0.75rem; font-weight: 600; font-size: 0.875rem; border: none; cursor: pointer;
      transition: background 0.2s, transform 0.2s; text-decoration: none; width: 100%;
      text-align: center; box-sizing: border-box;
    }
    .reg-modal-card .btn-primary:hover { background: #1E40AF; transform: translateY(-2px); }
    .reg-access-cta {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.55rem;
      width: auto;
      min-width: 10.5rem;
      max-width: 100%;
      margin: 0.35rem auto 0;
      padding: 0.65rem 1.35rem;
      border-radius: 999px;
      border: none;
      background: linear-gradient(to right, #F59E0B, #FBBF24);
      color: #fff;
      font-size: 0.9375rem;
      font-weight: 700;
      text-decoration: none;
      box-shadow: 0 10px 20px -8px rgba(245, 158, 11, 0.45);
      overflow: hidden;
      transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
      box-sizing: border-box;
    }
    .reg-access-cta::before {
      content: '';
      position: absolute;
      inset: 0;
      background: linear-gradient(to right, rgba(255,255,255,0), rgba(255,255,255,0.22), rgba(255,255,255,0));
      transform: translateX(-100%);
      transition: transform 0.5s ease;
    }
    .reg-access-cta:hover {
      background: linear-gradient(to right, #D97706, #F59E0B);
      box-shadow: 0 14px 28px -10px rgba(245, 158, 11, 0.5);
      transform: translateY(-2px);
      color: #fff;
    }
    .reg-access-cta:hover::before { transform: translateX(100%); }
    .reg-access-cta:active { transform: translateY(0); }
    .reg-access-cta > span,
    .reg-access-cta > i { position: relative; z-index: 1; }
    .reg-access-cta > i { transition: transform 0.25s ease; }
    .reg-access-cta:hover > i { transform: translateX(3px); }
    .reg-flow-steps { margin-bottom: 1.25rem; }
    .reg-flow-steps__list {
      list-style: none; margin: 0; padding: 0;
      display: flex; flex-wrap: wrap; gap: 0.625rem 1rem;
      align-items: center; justify-content: center;
    }
    .reg-flow-steps__item {
      display: inline-flex; align-items: center; gap: 0.45rem;
      font-size: 0.9rem; font-weight: 600; color: #64748b;
    }
    .reg-flow-steps__item.is-current { color: #1F58C3; }
    .reg-flow-steps__item.is-done { color: #15803d; }
    .reg-flow-steps__num {
      width: 1.5rem; height: 1.5rem; border-radius: 999px;
      display: inline-flex; align-items: center; justify-content: center;
      background: #e2e8f0; color: #475569; font-size: 0.75rem; font-weight: 800;
    }
    .reg-flow-steps__item.is-current .reg-flow-steps__num { background: #1F58C3; color: #fff; }
    .reg-flow-steps__item.is-done .reg-flow-steps__num { background: #15803d; color: #fff; }
    .reg-flow-steps__modal-steps { font-size: 0.8rem !important; color: #334155 !important; font-weight: 600; }
    .reg-success-check {
      width: 64px; height: 64px; margin: 0 auto 1rem; border-radius: 50%;
      background: rgba(34, 197, 94, 0.2); border: 2px solid #22c55e;
      display: flex; align-items: center; justify-content: center;
      animation: reg-check-pop 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
    }
    .reg-success-check i { font-size: 2rem; color: #22c55e; }
    @keyframes reg-check-pop {
      0% { transform: scale(0.5); opacity: 0; }
      70% { transform: scale(1.08); opacity: 1; }
      100% { transform: scale(1); opacity: 1; }
    }
    .reg-verify-step {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 16rem;
      padding: 1.25rem 0.5rem 1.5rem;
    }
    .reg-verify-step__card {
      width: 100%;
      max-width: 26rem;
      text-align: center;
      margin: 0 auto;
    }
    .reg-verify-step__title {
      margin: 0 0 0.65rem;
      font-size: 1.2rem;
      font-weight: 800;
      color: #0f172a;
    }
    .reg-verify-step__body {
      margin: 0 0 0.75rem;
      font-size: 0.9rem;
      line-height: 1.55;
      color: #64748b;
    }
    .reg-verify-step__email {
      margin: 0 0 0.85rem;
      font-size: 0.875rem;
      font-weight: 700;
      color: #1F58C3;
      word-break: break-all;
    }
    .reg-verify-step__hint {
      margin: 0;
      font-size: 0.8rem;
      line-height: 1.5;
      color: #94a3b8;
    }
    .reg-pay-step { padding: 0.25rem 0 1rem; }
    .reg-pay-step__block {
      border: 1px solid rgba(31, 88, 195, 0.14);
      border-radius: 1rem;
      background: rgba(255, 255, 255, 0.72);
      padding: 1rem 1.05rem;
      margin-bottom: 0.85rem;
    }
    .reg-pay-step__block h3 {
      margin: 0 0 0.65rem;
      font-size: 0.95rem;
      font-weight: 800;
      color: #0f172a;
    }
    .reg-pay-row {
      display: flex;
      justify-content: space-between;
      gap: 0.75rem;
      padding: 0.45rem 0;
      border-bottom: 1px solid rgba(15, 23, 42, 0.06);
      font-size: 0.875rem;
      color: #334155;
    }
    .reg-pay-row:last-child { border-bottom: 0; }
    .reg-pay-row .muted { color: #94a3b8; }
    .reg-pay-row .total { color: #1F58C3; font-weight: 800; font-size: 1.05rem; }
    .reg-pay-proof-square {
      position: relative;
      width: 100%;
      aspect-ratio: 1 / 1;
      max-height: min(100vw, 22rem);
      border-radius: 1rem;
      border: 1.5px dashed rgba(31, 88, 195, 0.35);
      background: rgba(31, 88, 195, 0.04);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      gap: 0.45rem;
      cursor: pointer;
      transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
      overflow: hidden;
    }
    .reg-pay-proof-square:hover,
    .reg-pay-proof-square:focus-visible {
      border-color: #1F58C3;
      background: rgba(31, 88, 195, 0.08);
      box-shadow: 0 0 0 3px rgba(31, 88, 195, 0.12);
      outline: none;
    }
    .reg-pay-proof-square input[type="file"] {
      position: absolute;
      inset: 0;
      opacity: 0;
      cursor: pointer;
      width: 100%;
      height: 100%;
    }
    .reg-pay-proof-square__icon {
      font-size: 2.25rem;
      color: #1F58C3;
      line-height: 1;
    }
    .reg-pay-proof-square__label {
      font-size: 0.875rem;
      font-weight: 700;
      color: #64748b;
      text-align: center;
      padding: 0 0.75rem;
      line-height: 1.25;
    }
    .reg-pay-proof-square.has-file {
      border-style: solid;
      border-color: rgba(31, 88, 195, 0.45);
    }
    .reg-pay-proof-square__preview {
      position: absolute;
      inset: 0;
      width: 100%;
      height: 100%;
      object-fit: cover;
      display: none;
    }
    .reg-pay-proof-square.has-file .reg-pay-proof-square__preview { display: block; }
    .reg-pay-proof-square.has-file .reg-pay-proof-square__icon,
    .reg-pay-proof-square.has-file .reg-pay-proof-square__label { display: none; }
    .reg-loading-orb {
      position: relative;
      width: 64px; height: 64px; margin: 0 auto 1rem;
    }
    .reg-loading-orb-spinner {
      position: absolute; inset: 0; border-radius: 50%;
      background: conic-gradient(from 200deg, #f59e0b, #1f58c3, #f59e0b);
      animation: reg-orb-spin 900ms linear infinite;
    }
    .reg-loading-orb-inner {
      position: absolute; inset: 3px; border-radius: 50%;
      background: #ffffff;
      display: flex; align-items: center; justify-content: center;
      overflow: hidden; z-index: 1;
    }
    .reg-loading-orb-logo {
      width: 78%; height: 78%;
      object-fit: cover; border-radius: 50%;
      display: block;
    }
    @keyframes reg-orb-spin { to { transform: rotate(360deg); } }
    /* Validation error modal (matches login error modal style) */
    .reg-error-backdrop {
      position: fixed; inset: 0; z-index: 90;
      display: flex; align-items: center; justify-content: center; padding: 1.5rem;
      background: rgba(15, 23, 42, 0.35); backdrop-filter: blur(16px);
      opacity: 0; pointer-events: none; transition: opacity 0.22s ease-out;
    }
    .reg-error-backdrop.is-active { opacity: 1; pointer-events: auto; }
    .reg-error-card {
      max-width: 380px; width: 100%; border-radius: 1.15rem;
      padding: 1.75rem 1.5rem; text-align: center;
      background: rgba(255, 255, 255, 0.92);
      border: 1px solid rgba(255,255,255,0.85);
      box-shadow: 0 28px 60px rgba(15, 23, 42, 0.2);
      backdrop-filter: blur(18px);
      transform: translateY(12px) scale(0.98); opacity: 0;
      transition: transform 0.22s ease-out, opacity 0.22s ease-out;
    }
    .reg-error-backdrop.is-active .reg-error-card {
      transform: translateY(0) scale(1); opacity: 1;
    }
    .reg-error-icon {
      margin: 0 auto 1rem;
      display: flex; align-items: center; justify-content: center;
      background: none; border: 0; width: auto; height: auto;
    }
    .reg-error-icon i { font-size: 2.35rem; color: #dc2626; line-height: 1; }
    .reg-error-card h2 { color: #0f172a; font-size: 1.125rem; margin: 0 0 0.5rem; font-weight: 800; }
    .reg-error-card .reg-error-message { color: #64748b; font-size: 0.875rem; line-height: 1.5; margin: 0 0 1.25rem; text-align: center; }
    .reg-error-card .reg-error-list { list-style: none; padding: 0; margin: 0 0 1.25rem; }
    .reg-error-card .reg-error-list li { padding: 0.35rem 0 0.35rem 1.25rem; position: relative; }
    .reg-error-card .reg-error-list li::before { content: ''; position: absolute; left: 0; top: 0.55rem; width: 4px; height: 4px; border-radius: 50%; background: #f87171; }
    .reg-error-card .reg-error-close-btn {
      cursor: pointer;
      border: none;
      width: 100%;
    }
  </style>
</head>
<body class="auth-page registration-prototype min-h-screen font-sans antialiased" x-data="regEnrollmentApp()">
  <div class="reg-frame8-layout">
    <div class="reg-frame8-left login-frame8-detail-paper">
        <div class="reg-offers" id="reg-offers" aria-live="polite">
          <p class="reg-offers-kicker">LCRC eReview</p>
          <p class="reg-offers-headline">
            <span id="reg-offers-text"></span><span class="login-warmup-caret" id="reg-offers-caret" aria-hidden="true"></span>
          </p>
          <p class="reg-offers-metrics" id="reg-left-metrics" hidden>
            <span id="reg-left-metrics-text"></span><span class="login-warmup-caret" id="reg-left-metrics-caret" aria-hidden="true" hidden></span>
          </p>
          <p class="reg-offers-blurb" id="reg-left-blurb" hidden>
            <span id="reg-left-blurb-text"></span><span class="login-warmup-caret" id="reg-left-blurb-caret" aria-hidden="true" hidden></span>
          </p>
        </div>
        <footer class="reg-frame8-left-footer">
          <img src="image%20assets/lcrc-logo-reg.png?v=<?php echo @filemtime(__DIR__ . '/image assets/lcrc-logo-reg.png') ?: time(); ?>" alt="LCRC Review School &amp; Training Center" class="reg-frame8-logo-right" width="140" height="36" loading="eager" decoding="async">
          <p class="reg-frame8-footer-copy">© Copyright <?php echo date('Y'); ?> <strong>LCRC eReview</strong>. All rights reserved. Built for aspiring CPAs</p>
        </footer>
      </div>
    <div class="reg-frame8-right">
      <header class="reg-frame8-header">
        <a href="./" class="reg-frame8-brand" aria-label="Back to LCRC eReview home">
          <img src="image%20assets/lms-logo.png" alt="" class="reg-frame8-brand-logo" width="40" height="40" loading="eager" decoding="async">
          <span class="reg-frame8-brand-text"><span class="blue">LCRC</span> <span class="amber">eReview</span></span>
        </a>
      </header>
      <main class="reg-frame8-main">
        <h1 class="reg-frame8-title" x-show="regStep === 1" x-cloak><span class="blue">Create your</span> <span class="amber">Account</span></h1>
        <h1 class="reg-frame8-title" x-show="regStep === 2" x-cloak><span class="blue">Verify your</span> <span class="amber">Email</span></h1>
        <h1 class="reg-frame8-title" x-show="regStep === 3" x-cloak><span class="blue">Complete</span> <span class="amber">Payment</span></h1>
        <h1 class="reg-frame8-title" x-show="regStep === 4" x-cloak><span class="blue">Submission</span> <span class="amber">Received</span></h1>
        <p class="reg-frame8-subtitle" x-show="regStep === 1" x-cloak>One step closer to your CPA journey.</p>
        <p class="reg-frame8-subtitle" x-show="regStep === 2" x-cloak>Check your inbox to continue enrollment.</p>
        <p class="reg-frame8-subtitle" x-show="regStep === 3" x-cloak>Pay via GCash, then upload your proof of payment.</p>
        <p class="reg-frame8-subtitle" x-show="regStep === 4" x-cloak>Your enrollment is awaiting admin approval.</p>

        <form action="register_process" method="POST" enctype="multipart/form-data" novalidate id="reg-form">
          <input type="hidden" name="csrf_token" value="<?php echo h(generateCSRFToken()); ?>">
          <div class="reg-form-progress" aria-hidden="true" id="reg-form-progress" x-show="regStep === 1" x-cloak>
            <div class="reg-form-progress-bar" id="reg-form-progress-bar"></div>
          </div>

          <div class="reg-frame8-form-scroll" id="reg-form-scroll">
            <?php if ($error): ?>
              <div class="auth-alert auth-alert--error" role="alert" aria-live="assertive" id="reg-error-alert">
                <i class="auth-alert-icon bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                <span class="auth-alert-text"><?php echo h($error); ?></span>
              </div>
            <?php endif; ?>

            <nav class="reg-flow-steps mb-4" aria-label="Enrollment steps">
              <ol class="reg-flow-steps__list">
                <li class="reg-flow-steps__item" :class="regStep === 1 ? 'is-current' : (regStep > 1 ? 'is-done' : '')"><span class="reg-flow-steps__num">1</span><span class="reg-flow-steps__label">Create Account</span></li>
                <li class="reg-flow-steps__item" :class="regStep === 2 ? 'is-current' : (regStep > 2 ? 'is-done' : '')"><span class="reg-flow-steps__num">2</span><span class="reg-flow-steps__label">Verify Email</span></li>
                <li class="reg-flow-steps__item" x-show="enrollmentPath !== 'free_access'" x-cloak :class="regStep === 3 ? 'is-current' : (regStep > 3 ? 'is-done' : '')"><span class="reg-flow-steps__num">3</span><span class="reg-flow-steps__label">Payment</span></li>
                <li class="reg-flow-steps__item" :class="regStep === 4 ? 'is-current' : ''"><span class="reg-flow-steps__num">4</span><span class="reg-flow-steps__label">Access</span></li>
              </ol>
            </nav>

            <div id="reg-step-1" x-show="regStep === 1" x-cloak>
            <div class="reg-section-block">
              <span class="reg-section-label" id="reg-label-account">Account</span>
              <div class="reg-section reg-frame8-grid reg-frame8-grid-2">
                <div class="reg-field reg-frame8-full reg-avatar-field">
                  <label class="reg-top-label" for="register-profile-picture">Profile picture</label>
                  <div class="reg-avatar-circle" id="reg-avatar-zone" role="button" tabindex="0" aria-label="Upload profile picture" aria-describedby="reg-error-profile_picture">
                    <input type="file" name="profile_picture" id="register-profile-picture" required accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" aria-describedby="reg-error-profile_picture">
                    <div class="reg-avatar-circle__empty" id="reg-avatar-placeholder">
                      <i class="bi bi-person" aria-hidden="true"></i>
                      <span class="reg-avatar-circle__cta">Add photo</span>
                    </div>
                    <img id="reg-avatar-thumb" class="reg-avatar-circle__img hidden" src="" alt="Profile preview">
                    <button type="button" class="reg-avatar-circle__clear hidden" id="reg-avatar-clear" aria-label="Remove photo">
                      <i class="bi bi-x-lg" aria-hidden="true"></i>
                    </button>
                  </div>
                  <span id="reg-error-profile_picture" class="reg-inline-error" role="alert" aria-live="polite"></span>
                </div>
                <div class="reg-field">
                  <label class="reg-top-label" for="reg-full_name">Full name</label>
                  <input type="text" name="full_name" id="reg-full_name" required placeholder="Enter your full name" class="auth-input w-full rounded-xl border px-4 py-3 text-sm" aria-describedby="reg-error-full_name">
                  <span id="reg-error-full_name" class="reg-inline-error" role="alert" aria-live="polite"></span>
                </div>
                <div class="reg-field">
                  <label class="reg-top-label" for="reg-email">Email address</label>
                  <input type="email" name="email" id="reg-email" required placeholder="Enter your email address" class="auth-input w-full rounded-xl border px-4 py-3 text-sm" aria-describedby="reg-error-email">
                  <span id="reg-error-email" class="reg-inline-error" role="alert" aria-live="polite"></span>
                </div>
                <div class="reg-field">
                  <label class="reg-top-label" for="reg-school">School</label>
                  <select name="school" id="reg-school" x-model="school" required class="auth-input w-full rounded-xl border px-4 py-3 text-sm" aria-describedby="reg-error-school" data-school-dynamic="1">
                    <option value="" selected disabled>Select school</option>
                    <?php foreach ($schoolDropdownOptions as $schoolOpt): ?>
                      <?php if ($schoolOpt === 'Other') { continue; } ?>
                      <option value="<?php echo h($schoolOpt); ?>"><?php echo h($schoolOpt); ?></option>
                    <?php endforeach; ?>
                    <option value="Other">Other</option>
                  </select>
                  <span id="reg-error-school" class="reg-inline-error" role="alert" aria-live="polite"></span>
                </div>
                <div class="reg-field">
                  <label class="reg-top-label" for="reg-review_type">Reviewee type</label>
                  <select name="review_type" id="reg-review_type" required class="auth-input w-full rounded-xl border px-4 py-3 text-sm" aria-describedby="reg-error-review_type">
                    <option value="" selected disabled>Select type</option>
                    <option value="reviewee">Reviewee</option>
                    <option value="undergrad">Undergrad</option>
                  </select>
                  <span id="reg-error-review_type" class="reg-inline-error" role="alert" aria-live="polite"></span>
                </div>
              </div>
            </div>

            <div class="reg-section reg-frame8-full" x-show="school === 'Other'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
              <div class="reg-field">
                <label class="reg-top-label" for="reg-school_other">School name</label>
                <input type="text" name="school_other" id="reg-school_other" placeholder="Enter your school name" class="auth-input w-full rounded-xl border px-4 py-3 text-sm">
              </div>
            </div>

            <?php require __DIR__ . '/includes/registration_enrollment_section.php'; ?>

            <div class="reg-section-block">
              <div class="reg-section-head">
                <div class="reg-section-title-row">
                  <span class="reg-section-label" id="reg-label-security">Security</span>
                  <button type="button"
                          class="reg-section-help"
                          aria-label="Security help"
                          data-tip="Choose a strong password. Scroll down to view the password requirements and confirmation field.">?</button>
                </div>
              </div>
              <div class="reg-section-block__body">
              <div class="reg-section reg-frame8-full space-y-2">
              <div class="reg-field">
                <label class="reg-top-label" for="register-password">Password</label>
                <div class="reg-password-field-wrap auth-password-wrap" id="reg-password-wrap">
                  <input type="password" name="password" id="register-password" required minlength="8" placeholder="Enter password" class="auth-input w-full rounded-xl border px-4 pr-12 py-3 text-sm" autocomplete="new-password" aria-describedby="reg-error-password reg-pw-strength-label reg-pw-checklist">
                  <button type="button" id="toggle-register-password" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 transition-colors" aria-label="Show password">
                    <i id="toggle-register-password-icon" class="bi bi-eye-fill text-lg"></i>
                  </button>
                </div>
                <span id="reg-error-password" class="reg-inline-error" role="alert" aria-live="polite"></span>
              </div>
              <div class="reg-pw-strength-wrap" id="reg-pw-strength-wrap" aria-live="polite">
                <div class="reg-pw-strength-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="5" aria-label="Password strength">
                  <div class="reg-pw-strength-fill" id="reg-pw-strength-fill"></div>
                </div>
                <p class="reg-pw-strength-label" id="reg-pw-strength-label">-</p>
              </div>
              <p class="reg-pw-checklist-heading" id="reg-pw-checklist-heading">Password requirements</p>
              <div class="reg-pw-checklist" id="reg-pw-checklist" aria-live="polite">
                <div class="reg-pw-check-item" id="reg-pw-check-length" data-check="length">
                  <i class="bi bi-circle" aria-hidden="true"></i>
                  <span>At least 8 characters</span>
                </div>
                <div class="reg-pw-check-item" id="reg-pw-check-number" data-check="number">
                  <i class="bi bi-circle" aria-hidden="true"></i>
                  <span>One number</span>
                </div>
                <div class="reg-pw-check-item" id="reg-pw-check-upper" data-check="upper">
                  <i class="bi bi-circle" aria-hidden="true"></i>
                  <span>One uppercase letter</span>
                </div>
                <div class="reg-pw-check-item" id="reg-pw-check-lower" data-check="lower">
                  <i class="bi bi-circle" aria-hidden="true"></i>
                  <span>One lowercase letter</span>
                </div>
                <div class="reg-pw-check-item" id="reg-pw-check-symbol" data-check="symbol">
                  <i class="bi bi-circle" aria-hidden="true"></i>
                  <span>One symbol (!@#$%)</span>
                </div>
              </div>
              <div class="reg-field">
                <label class="reg-top-label" for="register-password-confirm">Confirm password</label>
                <div class="reg-password-field-wrap auth-password-wrap" id="reg-password-confirm-wrap">
                  <input type="password" name="password_confirm" id="register-password-confirm" required minlength="8" placeholder="Confirm password" class="auth-input w-full rounded-xl border px-4 pr-12 py-3 text-sm" autocomplete="new-password" aria-describedby="reg-confirm-error reg-confirm-success">
                  <button type="button" id="toggle-register-password-confirm" class="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-1.5 transition-colors" aria-label="Show confirm password">
                    <i id="toggle-register-password-confirm-icon" class="bi bi-eye-fill text-lg"></i>
                  </button>
                </div>
                <span class="reg-inline-error reg-confirm-error hidden" id="reg-confirm-error" role="alert"></span>
                <p class="reg-confirm-success hidden" id="reg-confirm-success" role="status" aria-live="polite"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Passwords match</p>
              </div>
              <p class="login-security-hint text-xs">Secure sign-in. We never share your data.</p>
              </div>
              </div>
            </div>
            </div><!-- /#reg-step-1 -->

            <div id="reg-step-2" class="reg-verify-step" x-show="regStep === 2" x-cloak>
              <div class="reg-verify-step__card">
                <div class="reg-loading-orb" aria-hidden="true">
                  <div class="reg-loading-orb-spinner"></div>
                  <div class="reg-loading-orb-inner">
                    <img src="assets/branding/lcrc-logo.png" alt="" class="reg-loading-orb-logo" width="48" height="48" decoding="async">
                  </div>
                </div>
                <p class="reg-verify-step__body">Open the verification email and click the link. This page will update automatically when verification is complete.</p>
                <p class="reg-verify-step__email" x-show="pendingEmail" x-text="pendingEmail"></p>
                <p class="reg-verify-step__hint">After verification, paid enrollments continue to payment. Free Access waits for admin approval.</p>
              </div>
            </div>

            <div id="reg-step-3" class="reg-pay-step" x-show="regStep === 3 && enrollmentPath !== 'free_access'" x-cloak>
              <div class="reg-pay-step__block">
                <h3>Order summary</h3>
                <div class="reg-pay-row">
                  <div>
                    <div x-text="(selectedPackage && selectedPackage.name) ? selectedPackage.name : '6 Months'"></div>
                    <div class="muted" style="font-size:0.78rem;margin-top:0.15rem;">Full LMS · package access</div>
                  </div>
                  <div x-text="(selectedPackage && selectedPackage.price_display) ? selectedPackage.price_display : '₱2,000.00'"></div>
                </div>
                <div class="reg-pay-row">
                  <div class="muted">Total</div>
                  <div class="total" x-text="(selectedPackage && selectedPackage.price_display) ? selectedPackage.price_display : '₱2,000.00'"></div>
                </div>
              </div>
              <div class="reg-pay-step__block">
                <h3>Pay with GCash</h3>
                <div class="reg-pay-row"><span class="muted">Account name</span><span>RA****D M*****</span></div>
                <div class="reg-pay-row"><span class="muted">G-Cash number</span><span>0917 500 3920</span></div>
              </div>
              <div class="reg-pay-step__block">
                <div class="reg-field">
                  <label class="reg-top-label" for="reg-gcash-reference">GCash reference number</label>
                  <input type="text" id="reg-gcash-reference" class="auth-input w-full rounded-xl border px-4 py-3 text-sm" placeholder="Enter the reference from your GCash receipt" autocomplete="off">
                </div>
                <div class="reg-field" style="margin-top:0.85rem;">
                  <span class="reg-top-label" id="reg-payment-proof-label">Payment proof</span>
                  <div class="reg-pay-proof-square" id="reg-pay-proof-zone" role="button" tabindex="0" aria-labelledby="reg-payment-proof-label">
                    <input type="file" id="reg-payment-proof" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" aria-labelledby="reg-payment-proof-label">
                    <i class="bi bi-cloud-upload reg-pay-proof-square__icon" aria-hidden="true"></i>
                    <span class="reg-pay-proof-square__label">Click to upload</span>
                    <img class="reg-pay-proof-square__preview" id="reg-pay-proof-preview" alt="Payment proof preview">
                  </div>
                </div>
              </div>
            </div>

            <div id="reg-step-4" class="reg-verify-step" x-show="regStep === 4" x-cloak>
              <div class="reg-verify-step__card">
                <div class="reg-success-check" aria-hidden="true">
                  <i class="bi bi-check-lg"></i>
                </div>
                <h2 class="reg-verify-step__title" id="reg-access-title">Submission received</h2>
                <p class="reg-verify-step__body" id="reg-access-body">Please wait for an administrator to review and approve your enrollment. You will be notified once access is ready.</p>
                <a href="login" class="reg-access-cta" id="reg-access-login">
                  <span>Go to Login</span>
                  <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
              </div>
            </div>

          </div>

          <div class="reg-frame8-form-fixed-bottom" x-show="regStep === 1" x-cloak>
            <button type="submit" class="reg-submit btn-shine w-full inline-flex items-center justify-center gap-2 rounded-xl px-6 py-3.5 text-sm transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#1F58C3] focus-visible:ring-offset-2 focus-visible:ring-offset-white disabled:opacity-70 disabled:cursor-not-allowed" id="reg-submit-btn">
              <span id="reg-submit-text">Create Account</span>
              <span id="reg-submit-spinner" class="hidden" aria-hidden="true"><i class="bi bi-arrow-repeat animate-spin text-lg"></i></span>
              <i class="bi bi-arrow-right text-lg" id="reg-submit-arrow" aria-hidden="true"></i>
            </button>
            <p class="text-center text-xs subtext mt-3">
              Already have an account? <a href="login">Login</a>
            </p>
          </div>
          <div class="reg-frame8-form-fixed-bottom" x-show="regStep === 3 && enrollmentPath !== 'free_access'" x-cloak>
            <button type="button" class="reg-submit btn-shine w-full inline-flex items-center justify-center gap-2 rounded-xl px-6 py-3.5 text-sm" id="reg-pay-submit-btn">
              <span>Submit Payment</span>
            </button>
          </div>
        </form>
      </main>
      <footer class="reg-frame8-footer">
        <p class="reg-frame8-footer-terms">By continuing, you agree to LCRC <a href="terms_of_service" target="_blank" rel="noopener noreferrer">Terms of Service</a> and <a href="privacy_policy" target="_blank" rel="noopener noreferrer">Privacy Policy</a>.</p>
      </footer>
    </div>
  </div>

  <script>
    function regEnrollmentApp() {
      return {
        school: '',
        enrollmentPath: '',
        packageId: null,
        freeAccessNote: '',
        regStep: <?php echo (int) $regUiForceStep; ?>,
        pendingEmail: '',
        packages: <?php echo json_encode($regPackages, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>,
        get selectedPackage() {
          var id = this.packageId;
          if (!id) return (this.packages && this.packages[0]) ? this.packages[0] : null;
          var found = null;
          (this.packages || []).forEach(function (p) {
            if (String(p.package_id) === String(id)) found = p;
          });
          return found || ((this.packages && this.packages[0]) ? this.packages[0] : null);
        },
        goToVerifyStep: function (email) {
          this.pendingEmail = String(email || '').trim();
          this.regStep = 2;
          var scrollEl = document.getElementById('reg-form-scroll');
          if (scrollEl) scrollEl.scrollTop = 0;
        },
        goToPaymentStep: function () {
          this.regStep = 3;
          var scrollEl = document.getElementById('reg-form-scroll');
          if (scrollEl) scrollEl.scrollTop = 0;
        },
        goToAccessStep: function (title, body) {
          var titleEl = document.getElementById('reg-access-title');
          var bodyEl = document.getElementById('reg-access-body');
          if (titleEl && title) titleEl.textContent = title;
          if (bodyEl && body) bodyEl.textContent = body;
          this.regStep = 4;
          var scrollEl = document.getElementById('reg-form-scroll');
          if (scrollEl) scrollEl.scrollTop = 0;
        }
      };
    }
  </script>
  <div id="reg-modal-loading" class="reg-modal-backdrop" aria-hidden="true">
    <div class="reg-modal-card">
      <div class="reg-loading-orb" aria-hidden="true">
        <div class="reg-loading-orb-spinner"></div>
        <div class="reg-loading-orb-inner">
          <img src="assets/branding/lcrc-logo.png" alt="" class="reg-loading-orb-logo" width="48" height="48" decoding="async">
        </div>
      </div>
      <p style="margin:0;color:#64748b;">Creating your account. Please wait...</p>
    </div>
  </div>
  <div id="reg-modal-error" class="reg-error-backdrop" aria-hidden="true">
    <div class="reg-error-card">
      <div class="reg-error-icon">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
      </div>
      <h2 id="reg-error-title">Registration issue</h2>
      <p id="reg-error-message" class="reg-error-message" role="alert"></p>
      <button type="button" id="reg-error-close" class="reg-error-close-btn btn-shine inline-flex items-center justify-center px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-[#1F58C3] shadow-md shadow-[#1F58C3]/30 transition-all duration-200 hover:bg-[#1E40AF] hover:-translate-y-0.5 active:translate-y-0">
        <span>OK, try again</span>
      </button>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function () {
      var passwordInput = document.getElementById('register-password');
      var togglePasswordButton = document.getElementById('toggle-register-password');
      var togglePasswordIcon = document.getElementById('toggle-register-password-icon');
      var avatarInput = document.getElementById('register-profile-picture');
      var avatarZone = document.getElementById('reg-avatar-zone');
      var avatarPlaceholder = document.getElementById('reg-avatar-placeholder');
      var avatarThumb = document.getElementById('reg-avatar-thumb');
      var avatarClear = document.getElementById('reg-avatar-clear');
      var avatarObjectUrl = null;
      var payProofInput = document.getElementById('reg-payment-proof');
      var payProofZone = document.getElementById('reg-pay-proof-zone');
      var payProofPreview = document.getElementById('reg-pay-proof-preview');
      var payProofObjectUrl = null;
      if (payProofZone && payProofInput) {
        payProofZone.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            payProofInput.click();
          }
        });
        payProofInput.addEventListener('change', function () {
          if (payProofObjectUrl) {
            URL.revokeObjectURL(payProofObjectUrl);
            payProofObjectUrl = null;
          }
          var file = payProofInput.files && payProofInput.files[0] ? payProofInput.files[0] : null;
          var label = payProofZone.querySelector('.reg-pay-proof-square__label');
          if (!file) {
            payProofZone.classList.remove('has-file');
            if (payProofPreview) payProofPreview.removeAttribute('src');
            if (label) label.textContent = 'Click to upload';
            return;
          }
          if (file.type && file.type.indexOf('image/') === 0 && payProofPreview) {
            payProofObjectUrl = URL.createObjectURL(file);
            payProofPreview.src = payProofObjectUrl;
            payProofZone.classList.add('has-file');
            if (label) label.textContent = 'Click to upload';
          } else {
            payProofZone.classList.remove('has-file');
            if (payProofPreview) payProofPreview.removeAttribute('src');
            if (label) label.textContent = file.name;
          }
        });
      }
      var regForm = document.getElementById('reg-form');
      var regSubmitBtn = document.getElementById('reg-submit-btn');
      var regSubmitText = document.getElementById('reg-submit-text');
      var regSubmitSpinner = document.getElementById('reg-submit-spinner');
      var regSubmitArrow = document.getElementById('reg-submit-arrow');
      var confirmInput = document.getElementById('register-password-confirm');
      var toggleConfirmBtn = document.getElementById('toggle-register-password-confirm');
      var toggleConfirmIcon = document.getElementById('toggle-register-password-confirm-icon');
      var confirmErrorEl = document.getElementById('reg-confirm-error');

      function updateFloatLabel(wrap, input) {
        if (!wrap || !input) return;
        var hasVal = input.value.trim() !== '';
        var isFocused = document.activeElement === input;
        wrap.classList.toggle('has-value', hasVal);
        wrap.classList.toggle('focused', isFocused);
      }
      var inlineErrorIds = {
        full_name: 'reg-error-full_name',
        email: 'reg-error-email',
        school: 'reg-error-school',
        review_type: 'reg-error-review_type',
        enrollment_path: 'reg-error-enrollment_path',
        package_id: 'reg-error-package_id',
        lesson_ids: 'reg-error-lesson_ids',
        password: 'reg-error-password',
        profile_picture: 'reg-error-profile_picture'
      };
      function setInlineError(fieldKey, message) {
        var id = inlineErrorIds[fieldKey];
        var control = null;
        if (fieldKey === 'full_name') control = document.getElementById('reg-full_name');
        else if (fieldKey === 'email') control = document.getElementById('reg-email');
        else if (fieldKey === 'school') control = document.getElementById('reg-school');
        else if (fieldKey === 'review_type') control = document.getElementById('reg-review_type');
        else if (fieldKey === 'password') control = document.getElementById('register-password');
        else if (fieldKey === 'profile_picture') control = document.getElementById('register-profile-picture');
        var el = id ? document.getElementById(id) : null;
        if (el) {
          el.textContent = message || '';
        }
        if (fieldKey === 'profile_picture') {
          var avatarZoneEl = document.getElementById('reg-avatar-zone');
          if (avatarZoneEl) avatarZoneEl.classList.toggle('is-invalid', !!message);
        }
        if (control) {
          if (message) {
            control.setAttribute('aria-invalid', 'true');
            control.classList.add('is-invalid');
          } else {
            control.removeAttribute('aria-invalid');
            control.classList.remove('is-invalid');
          }
        }
        if (fieldKey === 'password_confirm' || fieldKey === 'confirm') {
          var errConfirm = document.getElementById('reg-confirm-error');
          if (errConfirm) {
            errConfirm.textContent = message || '';
            errConfirm.classList.toggle('hidden', !message);
          }
          var confirmControl = document.getElementById('register-password-confirm');
          if (confirmControl) {
            if (message) {
              confirmControl.setAttribute('aria-invalid', 'true');
              confirmControl.classList.add('is-invalid');
            } else {
              confirmControl.removeAttribute('aria-invalid');
              confirmControl.classList.remove('is-invalid');
            }
          }
        }
      }
      function clearAllInlineErrors() {
        Object.keys(inlineErrorIds).forEach(function (k) { setInlineError(k, ''); });
        setInlineError('confirm', '');
        var confirmErr = document.getElementById('reg-confirm-error');
        if (confirmErr) { confirmErr.textContent = ''; confirmErr.classList.add('hidden'); }
        document.querySelectorAll('.auth-input, select.auth-input').forEach(function (c) {
          c.removeAttribute('aria-invalid');
          c.classList.remove('is-invalid');
        });
        var avatarZoneEl = document.getElementById('reg-avatar-zone');
        if (avatarZoneEl) avatarZoneEl.classList.remove('is-invalid');
      }
      function normalizeFullNameInput(val) {
        if (!val) return '';
        var s = val.replace(/[^A-Za-z.\s]/g, '').replace(/\s+/g, ' ').replace(/\.\.+/g, '.').replace(/^\s+/, '');
        return s;
      }
      function formatFullNameCapitalize(val) {
        if (!val) return '';
        return val.split(/\s+/).map(function (word) {
          if (!word) return '';
          return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
        }).join(' ');
      }
      function validateFullNameValue(name) {
        var t = name.trim().replace(/\s+/g, ' ');
        if (!t) return { valid: false, msg: 'Enter your full name.' };
        if (/^\s/.test(name) || /\s\s+/.test(name)) return { valid: false, msg: 'No leading or double spaces allowed.' };
        if (!/^[A-Za-z.\s]+$/.test(t)) return { valid: false, msg: 'Full name can only contain letters, spaces, and single dots.' };
        if (/\.\./.test(t)) return { valid: false, msg: 'Do not use multiple dots in a row.' };
        return { valid: true };
      }
      function validateEmailValue(emailVal) {
        var t = (emailVal || '').trim();
        if (!t) return { valid: false, msg: 'Enter your email address.' };
        var at = t.indexOf('@');
        var local = at >= 0 ? t.substring(0, at) : '';
        if (!local || /^\s+$/.test(local)) return { valid: false, msg: 'Enter a valid email address.' };
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(t)) return { valid: false, msg: 'Enter a valid email address.' };
        return { valid: true };
      }
      function validateForm() {
        clearAllInlineErrors();
        var fullName = document.getElementById('reg-full_name');
        var email = document.getElementById('reg-email');
        var school = document.getElementById('reg-school');
        var reviewType = document.getElementById('reg-review_type');
        var pwRaw = passwordInput ? passwordInput.value : '';
        var pw = (pwRaw || '').trim();
        var confirmRaw = confirmInput ? confirmInput.value : '';
        var confirm = (confirmRaw || '').trim();
        var avatarInputEl = document.getElementById('register-profile-picture');
        var firstInvalid = null;
        var messages = [];
        var fnVal = validateFullNameValue(fullName ? fullName.value : '');
        if (!fnVal.valid) {
          setInlineError('full_name', fnVal.msg);
          messages.push(fnVal.msg);
          if (!firstInvalid) firstInvalid = fullName;
        }
        var emVal = validateEmailValue(email ? email.value : '');
        if (!emVal.valid) {
          setInlineError('email', emVal.msg);
          messages.push(emVal.msg);
          if (!firstInvalid) firstInvalid = email;
        }
        if (!school || !school.value) {
          setInlineError('school', 'Select your school.');
          messages.push('Select your school.');
          if (!firstInvalid) firstInvalid = school;
        }
        if (!reviewType || !reviewType.value) {
          setInlineError('review_type', 'Select reviewee type.');
          messages.push('Select reviewee type.');
          if (!firstInvalid) firstInvalid = reviewType;
        }
        if (!pwRaw || !pwRaw.trim()) {
          setInlineError('password', 'Enter a password.');
          messages.push('Enter a password.');
          if (!firstInvalid) firstInvalid = passwordInput;
        } else if (/^\s+$/.test(pwRaw)) {
          setInlineError('password', 'Password cannot be only spaces.');
          messages.push('Password cannot be only spaces.');
          if (!firstInvalid) firstInvalid = passwordInput;
        } else if (!allPasswordChecksMet(pw)) {
          setInlineError('password', 'Password must meet all requirements below.');
          messages.push('Password must meet all requirements below.');
          if (!firstInvalid) firstInvalid = passwordInput;
        }
        if (pw !== confirm) {
          setInlineError('confirm', 'Passwords do not match.');
          messages.push('Passwords do not match.');
          if (!firstInvalid) firstInvalid = confirmInput;
        } else if (confirm && !allPasswordChecksMet(pw)) {
          setInlineError('confirm', 'Complete all password requirements first.');
          messages.push('Complete all password requirements first.');
          if (!firstInvalid) firstInvalid = confirmInput;
        }
        var enrollPathEl = document.getElementById('reg-enrollment_path');
        var enrollPath = enrollPathEl ? String(enrollPathEl.value || '').trim() : '';
        if (!enrollPath || ['package', 'free_access'].indexOf(enrollPath) === -1) {
          setInlineError('enrollment_path', 'Select Package or Free Access.');
          messages.push('Select an enrollment type.');
          if (!firstInvalid) firstInvalid = document.getElementById('reg-label-enrollment') || enrollPathEl;
        } else if (enrollPath === 'package') {
          var pkgId = document.getElementById('reg-package_id');
          if (!pkgId || !String(pkgId.value || '').trim()) {
            setInlineError('package_id', 'Select a package from the catalog.');
            messages.push('Select a package.');
            if (!firstInvalid) firstInvalid = document.getElementById('reg-label-enrollment');
          }
        }
        if (avatarInputEl && avatarInputEl.files && avatarInputEl.files.length > 0) {
          var af = avatarInputEl.files[0];
          var avatarAllowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
          var avatarExt = (af.name.split('.').pop() || '').toLowerCase();
          var avatarAllowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
          if (!avatarAllowedTypes.includes(af.type) || !avatarAllowedExt.includes(avatarExt)) {
            setInlineError('profile_picture', 'Please upload JPG, PNG, WEBP, or GIF only.');
            messages.push('Invalid profile picture type. Upload image files only.');
            if (avatarZone) avatarZone.classList.add('is-invalid');
            if (!firstInvalid) firstInvalid = avatarZone || avatarInputEl;
          }
        } else {
          setInlineError('profile_picture', 'Upload a profile picture to continue registration.');
          messages.push('Profile picture is required. Please upload JPG, PNG, WEBP, or GIF.');
          if (avatarZone) avatarZone.classList.add('is-invalid');
          if (!firstInvalid) firstInvalid = avatarZone || avatarInputEl;
        }
        return { valid: !firstInvalid, firstInvalid: firstInvalid, messages: messages };
      }
      function scrollToFirstError(el) {
        if (!el) return;
        var scrollEl = document.getElementById('reg-form-scroll');
        if (scrollEl) {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } else {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
      }
      function isFormValid() {
        var fullName = document.getElementById('reg-full_name');
        var email = document.getElementById('reg-email');
        var school = document.getElementById('reg-school');
        var reviewType = document.getElementById('reg-review_type');
        var pw = (passwordInput ? passwordInput.value : '').trim();
        var confirm = (confirmInput ? confirmInput.value : '').trim();
        var avatarInputEl = document.getElementById('register-profile-picture');
        if (!validateFullNameValue(fullName ? fullName.value : '').valid) return false;
        if (!validateEmailValue(email ? email.value : '').valid) return false;
        if (!school || !school.value) return false;
        if (!reviewType || !reviewType.value) return false;
        if (!pw || /^\s+$/.test(passwordInput ? passwordInput.value : '')) return false;
        if (!allPasswordChecksMet(pw)) return false;
        if (pw !== confirm) return false;
        var enrollPathEl = document.getElementById('reg-enrollment_path');
        var enrollPath = enrollPathEl ? String(enrollPathEl.value || '').trim() : '';
        if (!enrollPath || ['package', 'free_access'].indexOf(enrollPath) === -1) return false;
        if (enrollPath === 'package') {
          var pkgId = document.getElementById('reg-package_id');
          if (!pkgId || !String(pkgId.value || '').trim()) return false;
        }
        if (avatarInputEl && avatarInputEl.files && avatarInputEl.files.length > 0) {
          var af = avatarInputEl.files[0];
          var avatarAllowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
          var avatarExt = (af.name.split('.').pop() || '').toLowerCase();
          if (!avatarAllowedTypes.includes(af.type) || !['jpg', 'jpeg', 'png', 'webp', 'gif'].includes(avatarExt)) return false;
        } else {
          return false;
        }
        return true;
      }
      function getFormCompleteCount() {
        var fullName = document.getElementById('reg-full_name');
        var email = document.getElementById('reg-email');
        var school = document.getElementById('reg-school');
        var reviewType = document.getElementById('reg-review_type');
        var pw = passwordInput ? passwordInput.value : '';
        var confirm = confirmInput ? confirmInput.value : '';
        var avatarInputEl = document.getElementById('register-profile-picture');
        var n = 0;
        if (fullName && fullName.value.trim()) n++;
        if (email && email.value.trim()) n++;
        if (school && school.value) n++;
        if (reviewType && reviewType.value) n++;
        if (pw && pw.length) n++;
        if (confirm && confirm.length) n++;
        if (avatarInputEl && avatarInputEl.files && avatarInputEl.files.length) n++;
        return n;
      }
      function updateSubmitState() {
        var valid = isFormValid();
        var hintEl = document.getElementById('reg-submit-hint');
        if (hintEl) {
          if (valid) {
            hintEl.textContent = '';
            hintEl.classList.add('hidden');
          } else {
            var count = getFormCompleteCount();
            if (count === 0) {
              hintEl.textContent = 'Complete the fields above to continue.';
              hintEl.classList.remove('reg-hint-complete');
            } else {
              hintEl.innerHTML = '<span class="reg-hint-count">' + count + '</span> of 7 complete - fill all required fields to submit.';
              hintEl.classList.toggle('reg-hint-complete', count >= 7);
            }
            hintEl.classList.remove('hidden');
          }
        }
      }
      document.querySelectorAll('[data-float-wrap]').forEach(function (wrap) {
        var input = wrap.querySelector('input');
        if (!input) return;
        input.addEventListener('focus', function () { updateFloatLabel(wrap, input); });
        input.addEventListener('blur', function () { updateFloatLabel(wrap, input); });
        input.addEventListener('input', function () {
          updateFloatLabel(wrap, input);
          input.removeAttribute('aria-invalid');
          input.classList.remove('is-invalid');
          var errId = input.id === 'reg-full_name' ? 'reg-error-full_name' : input.id === 'reg-email' ? 'reg-error-email' : input.id === 'register-password' ? 'reg-error-password' : null;
          if (errId) { var e = document.getElementById(errId); if (e) e.textContent = ''; }
        });
        updateFloatLabel(wrap, input);
      });
      var fullNameInput = document.getElementById('reg-full_name');
      if (fullNameInput) {
        fullNameInput.addEventListener('input', function () {
          var v = this.value;
          var normalized = normalizeFullNameInput(v);
          if (normalized.length > 0 && /[a-z]/.test(normalized.charAt(0))) {
            normalized = normalized.charAt(0).toUpperCase() + normalized.slice(1);
          }
          if (normalized !== v) {
            var sel = this.selectionStart;
            this.value = normalized;
            this.setSelectionRange(Math.min(sel, normalized.length), Math.min(sel, normalized.length));
          }
        });
        fullNameInput.addEventListener('blur', function () {
          var v = this.value.trim().replace(/\s+/g, ' ');
          if (v) this.value = formatFullNameCapitalize(v);
        });
      }
      var emailInput = document.getElementById('reg-email');
      var emailCheckTimeout = null;
      if (emailInput) {
        emailInput.addEventListener('input', function () {
          var v = this.value;
          if (/\s/.test(v)) {
            var sel = this.selectionStart;
            this.value = v.replace(/\s/g, '');
            this.setSelectionRange(Math.min(sel, this.value.length), Math.min(sel, this.value.length));
          }
        });
        emailInput.addEventListener('blur', function () {
          var em = (this.value || '').trim();
          if (!em || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(em)) return;
          if (emailCheckTimeout) clearTimeout(emailCheckTimeout);
          emailCheckTimeout = setTimeout(function () {
            fetch('check_email?email=' + encodeURIComponent(em))
              .then(function (r) { return r.json(); })
              .then(function (data) {
                if (data.available === false && data.message) {
                  setInlineError('email', data.message);
                  if (emailInput) { emailInput.setAttribute('aria-invalid', 'true'); emailInput.classList.add('is-invalid'); }
                }
              })
              .catch(function () {});
          }, 400);
        });
      }
      document.querySelectorAll('select.auth-input').forEach(function (sel) {
        sel.addEventListener('change', function () {
          sel.removeAttribute('aria-invalid');
          sel.classList.remove('is-invalid');
          var errId = sel.id === 'reg-school' ? 'reg-error-school' : sel.id === 'reg-review_type' ? 'reg-error-review_type' : null;
          if (errId) { var e = document.getElementById(errId); if (e) e.textContent = ''; }
        });
      });
      if (document.getElementById('reg-error-alert')) {
        var firstInput = regForm && regForm.querySelector('.auth-input');
        if (firstInput) {
          firstInput.setAttribute('aria-invalid', 'true');
          firstInput.classList.add('is-invalid');
          firstInput.focus();
        }
      }

      if (togglePasswordButton && togglePasswordIcon && passwordInput) {
        togglePasswordButton.addEventListener('click', function () {
          var isPassword = passwordInput.type === 'password';
          passwordInput.type = isPassword ? 'text' : 'password';
          togglePasswordIcon.classList.remove('bi-eye-fill', 'bi-eye-slash-fill');
          togglePasswordIcon.classList.add(isPassword ? 'bi-eye-fill' : 'bi-eye-slash-fill');
        });
      }
      if (toggleConfirmBtn && toggleConfirmIcon && confirmInput) {
        toggleConfirmBtn.addEventListener('click', function () {
          var isPassword = confirmInput.type === 'password';
          confirmInput.type = isPassword ? 'text' : 'password';
          toggleConfirmIcon.classList.remove('bi-eye-fill', 'bi-eye-slash-fill');
          toggleConfirmIcon.classList.add(isPassword ? 'bi-eye-fill' : 'bi-eye-slash-fill');
        });
      }
      if (passwordInput) {
        passwordInput.addEventListener('input', function () {
          var v = this.value;
          if (/\s/.test(v)) {
            this.value = v.replace(/\s/g, '');
            updateStrengthBar(this.value);
            updateChecklist(this.value);
            updateConfirmFeedback();
          }
        });
      }
      if (confirmInput) {
        confirmInput.addEventListener('input', function () {
          var v = this.value;
          if (/\s/.test(v)) this.value = v.replace(/\s/g, '');
          updateConfirmFeedback();
        });
      }

      function checkPasswordRequirement(pw, key) {
        switch (key) {
          case 'length': return pw.length >= 8;
          case 'number': return /\d/.test(pw);
          case 'upper': return /[A-Z]/.test(pw);
          case 'lower': return /[a-z]/.test(pw);
          case 'symbol': return /[^A-Za-z0-9]/.test(pw);
          default: return false;
        }
      }
      var strengthLevels = ['weak', 'fair', 'good', 'strong', 'very-strong'];
      var strengthLabels = { 'weak': 'Weak', 'fair': 'Fair', 'good': 'Good', 'strong': 'Strong', 'very-strong': 'Very strong' };
      function getPasswordStrengthLevel(pw) {
        if (!pw || pw.length === 0) return { level: '', label: '-' };
        var score = 0;
        if (pw.length >= 8) score++;
        if (pw.length >= 10) score++;
        if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
        if (/\d/.test(pw)) score++;
        if (/[^A-Za-z0-9]/.test(pw)) score++;
        if (pw.length >= 12) score++;
        if (score <= 1) return { level: 'weak', label: 'Weak' };
        if (score <= 2) return { level: 'fair', label: 'Fair' };
        if (score <= 4) return { level: 'good', label: 'Good' };
        if (score <= 5) return { level: 'strong', label: 'Strong' };
        return { level: 'very-strong', label: 'Very strong' };
      }
      function updateStrengthBar(pw) {
        var fill = document.getElementById('reg-pw-strength-fill');
        var label = document.getElementById('reg-pw-strength-label');
        var wrap = document.getElementById('reg-pw-strength-wrap');
        if (!fill || !label) return;
        var r = getPasswordStrengthLevel(pw);
        strengthLevels.forEach(function (l) {
          fill.classList.remove(l);
          label.classList.remove(l);
        });
        if (r.level) {
          fill.classList.add(r.level);
          label.classList.add(r.level);
          label.textContent = r.label;
        } else {
          label.textContent = r.label;
        }
        var bar = wrap ? wrap.querySelector('.reg-pw-strength-bar') : null;
        if (bar) {
          var val = r.level === 'weak' ? 1 : r.level === 'fair' ? 2 : r.level === 'good' ? 3 : r.level === 'strong' ? 4 : r.level === 'very-strong' ? 5 : 0;
          bar.setAttribute('aria-valuenow', val);
        }
      }
      function updateChecklist(pw) {
        ['length', 'number', 'upper', 'lower', 'symbol'].forEach(function (key) {
          var el = document.getElementById('reg-pw-check-' + key);
          if (!el) return;
          var met = checkPasswordRequirement(pw, key);
          el.classList.toggle('met', met);
          var icon = el.querySelector('i');
          if (icon) {
            icon.classList.toggle('bi-circle', !met);
            icon.classList.toggle('bi-check-circle-fill', met);
          }
        });
      }
      function allPasswordChecksMet(pw) {
        return ['length', 'number', 'upper', 'lower', 'symbol'].every(function (key) { return checkPasswordRequirement(pw, key); });
      }
      var confirmSuccessEl = document.getElementById('reg-confirm-success');
      function updateConfirmFeedback() {
        var pw = (passwordInput ? passwordInput.value : '').trim();
        var conf = (confirmInput ? confirmInput.value : '').trim();
        if (confirmErrorEl) {
          if (!confirmInput || !confirmInput.value) {
            confirmErrorEl.textContent = '';
            confirmErrorEl.classList.add('hidden');
          } else if (pw !== conf) {
            confirmErrorEl.textContent = 'Passwords do not match.';
            confirmErrorEl.classList.remove('hidden');
          } else {
            confirmErrorEl.textContent = '';
            confirmErrorEl.classList.add('hidden');
          }
        }
        if (confirmSuccessEl) {
          if (conf && pw === conf && allPasswordChecksMet(pw)) {
            confirmSuccessEl.classList.remove('hidden');
          } else {
            confirmSuccessEl.classList.add('hidden');
          }
        }
        updateSubmitState();
      }
      if (passwordInput) {
        passwordInput.addEventListener('input', function () {
          var pw = passwordInput.value;
          updateStrengthBar(pw);
          updateChecklist(pw);
          updateConfirmFeedback();
        });
      }
      if (confirmInput && confirmErrorEl) {
        confirmInput.addEventListener('input', function () {
          updateConfirmFeedback();
        });
      }

      function formatSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
      }
      var allowedAvatarTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
      var allowedAvatarExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
      function showInvalidAvatarModal() {
        var errModal = document.getElementById('reg-modal-error');
        var errTitle = document.getElementById('reg-error-title');
        var errMsg = document.getElementById('reg-error-message');
        if (errModal && errTitle && errMsg) {
          errTitle.textContent = 'Invalid profile picture';
          errMsg.innerHTML = 'Please upload JPG, PNG, WEBP, or GIF only. Video, audio, and other file types are not allowed.';
          errModal.classList.add('is-active');
        }
      }
      function resetAvatarPreview() {
        if (avatarObjectUrl) {
          try { URL.revokeObjectURL(avatarObjectUrl); } catch (err) {}
          avatarObjectUrl = null;
        }
        if (avatarPlaceholder) avatarPlaceholder.classList.remove('hidden');
        if (avatarThumb) {
          avatarThumb.classList.add('hidden');
          avatarThumb.removeAttribute('src');
          avatarThumb.alt = 'Profile preview';
        }
        if (avatarClear) avatarClear.classList.add('hidden');
        if (avatarZone) avatarZone.classList.remove('has-file');
      }
      function showAvatarPreview(file) {
        if (avatarObjectUrl) {
          try { URL.revokeObjectURL(avatarObjectUrl); } catch (err) {}
          avatarObjectUrl = null;
        }
        if (avatarPlaceholder) avatarPlaceholder.classList.add('hidden');
        if (avatarClear) avatarClear.classList.remove('hidden');
        if (avatarZone) avatarZone.classList.add('has-file');
        if (avatarThumb && file && file.type.indexOf('image/') === 0) {
          avatarObjectUrl = URL.createObjectURL(file);
          avatarThumb.src = avatarObjectUrl;
          avatarThumb.alt = file.name || 'Profile preview';
          avatarThumb.classList.remove('hidden');
        }
      }
      if (avatarZone && avatarInput) {
        avatarZone.addEventListener('click', function (e) {
          if (e.target.closest('#reg-avatar-clear')) return;
          avatarInput.click();
        });
        avatarZone.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            avatarInput.click();
          }
        });
        avatarZone.addEventListener('dragover', function (e) { e.preventDefault(); avatarZone.classList.add('dragover'); });
        avatarZone.addEventListener('dragleave', function () { avatarZone.classList.remove('dragover'); });
        avatarZone.addEventListener('drop', function (e) {
          e.preventDefault();
          avatarZone.classList.remove('dragover');
          if (e.dataTransfer.files.length) {
            try {
              var dt = new DataTransfer();
              dt.items.add(e.dataTransfer.files[0]);
              avatarInput.files = dt.files;
            } catch (err) {
              try { avatarInput.files = e.dataTransfer.files; } catch (err2) {}
            }
            avatarInput.dispatchEvent(new Event('change', { bubbles: true }));
          }
        });
      }
      if (avatarInput && avatarPlaceholder && avatarThumb && avatarClear) {
        avatarInput.addEventListener('change', function () {
          var file = this.files[0];
          if (!file) {
            resetAvatarPreview();
            setInlineError('profile_picture', '');
            updateSubmitState();
            return;
          }
          var ext = (file.name.split('.').pop() || '').toLowerCase();
          if (allowedAvatarTypes.indexOf(file.type) === -1 || allowedAvatarExt.indexOf(ext) === -1) {
            this.value = '';
            resetAvatarPreview();
            setInlineError('profile_picture', 'Please upload JPG, PNG, WEBP, or GIF only.');
            if (avatarZone) avatarZone.classList.add('is-invalid');
            showInvalidAvatarModal();
            updateSubmitState();
            return;
          }
          setInlineError('profile_picture', '');
          if (avatarZone) avatarZone.classList.remove('is-invalid');
          showAvatarPreview(file);
          updateSubmitState();
        });
        avatarClear.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          avatarInput.value = '';
          avatarInput.dispatchEvent(new Event('change', { bubbles: true }));
        });
      }

      if (regForm && regSubmitBtn && regSubmitText && regSubmitSpinner && regSubmitArrow) {
        regForm.addEventListener('submit', function (e) {
          e.preventDefault();
          var v = validateForm();
          if (!v.valid) {
            var errModal = document.getElementById('reg-modal-error');
            var errTitle = document.getElementById('reg-error-title');
            var errMsg = document.getElementById('reg-error-message');
            if (errModal && errTitle && errMsg) {
              errTitle.textContent = 'Please fix the following';
              errMsg.innerHTML = v.messages && v.messages.length
                ? '<ul class="reg-error-list">' + v.messages.map(function (m) { return '<li>' + (m || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</li>'; }).join('') + '</ul>'
                : 'Please complete all required fields.';
              errModal.classList.add('is-active');
            }
            scrollToFirstError(v.firstInvalid);
            if (v.firstInvalid) {
              if (typeof v.firstInvalid.focus === 'function') v.firstInvalid.focus();
              else if (v.firstInvalid.id === 'reg-avatar-zone' && avatarZone) {
                avatarZone.focus();
              }
            }
            return;
          }

          var loadingModal = document.getElementById('reg-modal-loading');
          var emailInput = document.getElementById('reg-email');
          var pendingEmail = emailInput ? emailInput.value.trim() : '';
          var getRegApp = function () {
            var root = document.body;
            if (root && root._x_dataStack && root._x_dataStack[0]) return root._x_dataStack[0];
            return null;
          };

          regSubmitBtn.disabled = true;
          regSubmitText.textContent = 'Submitting...';
          regSubmitSpinner.classList.remove('hidden');
          regSubmitArrow.classList.add('hidden');
          if (loadingModal) loadingModal.classList.add('is-active');

          var formData = new FormData(regForm);
          formData.append('ajax', '1');
          fetch(regForm.action, {
            method: 'POST',
            body: formData,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
          }).then(function (r) {
            return r.text().then(function (text) {
              var data = null;
              try {
                data = JSON.parse(text);
              } catch (e1) {
                var start = text.indexOf('{');
                var end = text.lastIndexOf('}');
                if (start !== -1 && end > start) {
                  try { data = JSON.parse(text.slice(start, end + 1)); } catch (e2) { data = null; }
                }
              }
              if (!data || typeof data !== 'object') {
                throw new Error('Invalid server response');
              }
              return data;
            });
          }).then(function (data) {
            if (loadingModal) loadingModal.classList.remove('is-active');
            if (data.success) {
              pendingEmail = data.email || pendingEmail;
              var app = getRegApp();
              if (app && typeof app.goToVerifyStep === 'function') {
                app.goToVerifyStep(pendingEmail);
              }
              var pollUrl = 'check_verification?email=' + encodeURIComponent(pendingEmail);
              var pollInterval = setInterval(function () {
                fetch(pollUrl).then(function (r) { return r.json(); }).then(function (res) {
                  if (res.verified) {
                    clearInterval(pollInterval);
                    var pathEl = document.getElementById('reg-enrollment_path');
                    var path = pathEl ? String(pathEl.value || '') : '';
                    var appAfter = getRegApp();
                    if (path === 'package' && appAfter && typeof appAfter.goToPaymentStep === 'function') {
                      appAfter.goToPaymentStep();
                    } else if (appAfter && typeof appAfter.goToAccessStep === 'function') {
                      appAfter.goToAccessStep(
                        'Request submitted',
                        'Please wait for an administrator to review and approve your Free Access request. You will be notified once access is ready.'
                      );
                    }
                  }
                }).catch(function () {});
              }, 2500);
            } else {
              regSubmitText.textContent = 'Create Account';
              regSubmitSpinner.classList.add('hidden');
              regSubmitArrow.classList.remove('hidden');
              if (regSubmitBtn) regSubmitBtn.disabled = false;
              updateSubmitState();
              var errModal = document.getElementById('reg-modal-error');
              var errTitle = document.getElementById('reg-error-title');
              var errMsg = document.getElementById('reg-error-message');
              if (errModal && errTitle && errMsg) {
                errTitle.textContent = 'Registration issue';
                errMsg.textContent = data.error || 'Registration failed. Please try again.';
                errModal.classList.add('is-active');
              } else {
                alert(data.error || 'Registration failed. Please try again.');
              }
            }
          }).catch(function () {
            if (loadingModal) loadingModal.classList.remove('is-active');
            regSubmitText.textContent = 'Create Account';
            regSubmitSpinner.classList.add('hidden');
            regSubmitArrow.classList.remove('hidden');
            if (regSubmitBtn) regSubmitBtn.disabled = false;
            updateSubmitState();
            var errModal = document.getElementById('reg-modal-error');
            var errTitle = document.getElementById('reg-error-title');
            var errMsg = document.getElementById('reg-error-message');
            if (errModal && errTitle && errMsg) {
              errTitle.textContent = 'Registration issue';
              errMsg.textContent = 'Could not complete registration. If this keeps happening, check that email/SMTP is working, then try again.';
              errModal.classList.add('is-active');
            } else {
              alert('Could not complete registration. Please try again.');
            }
          });
        });
      }

      var paySubmitBtn = document.getElementById('reg-pay-submit-btn');
      if (paySubmitBtn) {
        paySubmitBtn.addEventListener('click', function () {
          var appPay = (document.body && document.body._x_dataStack) ? document.body._x_dataStack[0] : null;
          if (appPay && typeof appPay.goToAccessStep === 'function') {
            appPay.goToAccessStep(
              'Payment submitted',
              'Please wait for an administrator to review and approve your enrollment. You will be notified once access is ready.'
            );
          }
        });
      }

      var regErrorClose = document.getElementById('reg-error-close');
      var regErrorModal = document.getElementById('reg-modal-error');
      if (regErrorClose && regErrorModal) {
        regErrorClose.addEventListener('click', function () {
          regErrorModal.classList.remove('is-active');
        });
        document.addEventListener('keydown', function closeOnEscape(e) {
          if (e.key === 'Escape' && regErrorModal.classList.contains('is-active')) {
            regErrorModal.classList.remove('is-active');
          }
        });
      }

      function updateRegProgress() {
        var bar = document.getElementById('reg-form-progress-bar');
        var fullName = document.getElementById('reg-full_name');
        var email = document.getElementById('reg-email');
        var school = document.querySelector('select[name="school"]');
        var reviewType = document.querySelector('select[name="review_type"]');
        var pw = document.getElementById('register-password');
        var confirm = document.getElementById('register-password-confirm');
        var avatar = document.getElementById('register-profile-picture');
        var enrollPath = document.getElementById('reg-enrollment_path');
        var n = 0;
        if (fullName && fullName.value.trim()) n++;
        if (email && email.value.trim()) n++;
        if (school && school.value) n++;
        if (reviewType && reviewType.value) n++;
        if (pw && pw.value) n++;
        if (confirm && confirm.value) n++;
        if (enrollPath && String(enrollPath.value || '').trim()) n++;
        if (avatar && avatar.files && avatar.files.length) n++;
        var pct = n >= 8 ? 100 : Math.round((n / 8) * 100);
        if (bar) bar.style.width = pct + '%';
        updateSubmitState();
      }
      ['reg-full_name', 'reg-email', 'register-password', 'register-password-confirm'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('input', updateRegProgress);
      });
      document.querySelectorAll('select[name="school"], select[name="review_type"]').forEach(function (el) {
        el.addEventListener('change', updateRegProgress);
      });
      updateRegProgress();

      // Left-column: typewriter headline → metrics → blurb, then re-type on rotate
      (function initRegOffers() {
        var headlineTextEl = document.getElementById('reg-offers-text');
        var headlineCaretEl = document.getElementById('reg-offers-caret');
        var metricsWrap = document.getElementById('reg-left-metrics');
        var metricsTextEl = document.getElementById('reg-left-metrics-text');
        var metricsCaretEl = document.getElementById('reg-left-metrics-caret');
        var blurbWrap = document.getElementById('reg-left-blurb');
        var blurbTextEl = document.getElementById('reg-left-blurb-text');
        var blurbCaretEl = document.getElementById('reg-left-blurb-caret');
        if (!headlineTextEl || !metricsWrap || !metricsTextEl || !blurbWrap || !blurbTextEl) return;

        var headline = 'Track. Practice. Improve. All in one place.';
        var metricsSlides = [
          'Mock exam cohort 71% · Drill sets 69%',
          'FAR 78% · RFBT 82% · AUD 65%',
          'Tax intensive 74% · Practice quizzes 80%'
        ];
        var blurbs = [
          'Benchmarked vs national pass rates.',
          'Master simulations with timed drills.',
          'Track your weakest topics in real time.'
        ];
        var metricsIndex = 0;
        var blurbIndex = 0;
        var headlineTimer = null;
        var metricsTimer = null;
        var blurbTimer = null;
        var metricsRotateTimer = null;
        var blurbRotateTimer = null;
        var metricsBusy = false;
        var blurbBusy = false;

        function setCaret(caretEl, on) {
          if (!caretEl) return;
          if (on) {
            caretEl.hidden = false;
            caretEl.classList.remove('is-paused');
          } else {
            caretEl.classList.add('is-paused');
            caretEl.hidden = true;
          }
        }

        function typeInto(textEl, caretEl, full, getTimer, setTimer, done) {
          if (getTimer()) clearTimeout(getTimer());
          var i = 0;
          textEl.textContent = '';
          setCaret(caretEl, true);
          function step() {
            textEl.textContent = full.slice(0, i);
            if (i >= full.length) {
              setTimer(null);
              setCaret(caretEl, false);
              if (done) done();
              return;
            }
            var ch = full.charAt(i);
            var delay = ch === ' ' ? 18 : (ch === '.' || ch === '·' ? 70 : 22 + Math.floor(Math.random() * 14));
            i += 1;
            setTimer(setTimeout(step, delay));
          }
          step();
        }

        function typeMetrics(index, done) {
          metricsBusy = true;
          metricsWrap.hidden = false;
          typeInto(
            metricsTextEl,
            metricsCaretEl,
            metricsSlides[index],
            function () { return metricsTimer; },
            function (t) { metricsTimer = t; },
            function () {
              metricsBusy = false;
              if (done) done();
            }
          );
        }

        function typeBlurb(index, done) {
          blurbBusy = true;
          blurbWrap.hidden = false;
          typeInto(
            blurbTextEl,
            blurbCaretEl,
            blurbs[index],
            function () { return blurbTimer; },
            function (t) { blurbTimer = t; },
            function () {
              blurbBusy = false;
              if (done) done();
            }
          );
        }

        function rotateMetrics() {
          if (metricsBusy) return;
          metricsIndex = (metricsIndex + 1) % metricsSlides.length;
          typeMetrics(metricsIndex);
        }

        function rotateBlurb() {
          if (blurbBusy) return;
          blurbIndex = (blurbIndex + 1) % blurbs.length;
          typeBlurb(blurbIndex);
        }

        if (headlineTimer) clearTimeout(headlineTimer);
        if (metricsTimer) clearTimeout(metricsTimer);
        if (blurbTimer) clearTimeout(blurbTimer);
        if (metricsRotateTimer) clearInterval(metricsRotateTimer);
        if (blurbRotateTimer) clearInterval(blurbRotateTimer);
        headlineTextEl.textContent = '';
        metricsTextEl.textContent = '';
        blurbTextEl.textContent = '';
        metricsWrap.hidden = true;
        blurbWrap.hidden = true;
        setCaret(headlineCaretEl, true);
        setCaret(metricsCaretEl, false);
        setCaret(blurbCaretEl, false);

        typeInto(
          headlineTextEl,
          headlineCaretEl,
          headline,
          function () { return headlineTimer; },
          function (t) { headlineTimer = t; },
          function () {
            typeMetrics(0, function () {
              typeBlurb(0, function () {
                metricsRotateTimer = setInterval(rotateMetrics, 7000);
                blurbRotateTimer = setInterval(rotateBlurb, 8500);
              });
            });
          }
        );
      })();
    });
  </script>
</body>
</html>
