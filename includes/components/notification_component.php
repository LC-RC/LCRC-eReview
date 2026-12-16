<?php
$notificationTheme = ($notificationTheme ?? 'admin') === 'student'
    ? 'student'
    : (($notificationTheme ?? '') === 'professor' ? 'professor' : 'admin');
$notificationRoleLabel = $notificationTheme === 'student'
    ? 'Reviewee'
    : ($notificationTheme === 'professor' ? 'Professor Admin' : 'Admin');
$notificationCsrfToken = function_exists('generateCSRFToken') ? generateCSRFToken() : (string)($_SESSION['csrf_token'] ?? '');
?>
<aside
  id="ereviewNotificationPanel"
  class="ere-notif <?php echo $notificationTheme === 'student' ? 'ere-notif--student' : ($notificationTheme === 'professor' ? 'ere-notif--professor' : 'ere-notif--admin'); ?>"
  data-theme="<?php echo h($notificationTheme); ?>"
  data-role-label="<?php echo h($notificationRoleLabel); ?>"
  data-csrf-token="<?php echo h($notificationCsrfToken); ?>"
  aria-hidden="true"
  hidden
>
  <button type="button" class="ere-notif__backdrop" data-notification-close tabindex="-1" aria-hidden="true"></button>
  <section class="ere-notif__panel" role="dialog" aria-modal="true" aria-labelledby="ereviewNotificationTitle">
    <header class="ere-notif__header">
      <h2 class="ere-notif__title" id="ereviewNotificationTitle"><i class="bi bi-bell" aria-hidden="true"></i> Notifications</h2>
      <button type="button" class="ere-notif__close" data-notification-close aria-label="Close notifications">
        <i class="bi bi-x-lg" aria-hidden="true"></i>
      </button>
    </header>

    <div class="ere-notif__meta">
      <button type="button" class="ere-notif__action ere-notif__action--danger" data-delete-all>Delete all</button>
      <button type="button" class="ere-notif__action ere-notif__markall" data-mark-all-read>Mark all as read</button>
    </div>

    <div class="ere-notif__list" data-notification-list role="list">
      <div class="ere-notif__state">Loading notifications...</div>
    </div>
  </section>
</aside>
<div id="ereviewNotificationToasts" class="ere-notif-toasts" aria-live="polite" aria-atomic="true" hidden></div>

<template id="ereviewNotificationItemTemplate">
  <div class="ere-notif__swipe-wrap" role="listitem">
    <div class="ere-notif__swipe-bg" aria-hidden="true">
      <button type="button" class="ere-notif__swipe-delete-btn" data-swipe-delete tabindex="-1" aria-label="Delete notification">
        <i class="bi bi-trash3" aria-hidden="true"></i>
        <span>Delete</span>
      </button>
    </div>
    <article class="ere-notif__item">
      <div class="ere-notif__actor">
        <span class="ere-notif__avatar" data-actor-avatar>U</span>
        <div class="ere-notif__actor-meta">
          <p class="ere-notif__actor-name" data-actor-name></p>
          <p class="ere-notif__actor-sub" data-actor-time></p>
        </div>
      </div>
      <h3 class="ere-notif__item-title"></h3>
      <p class="ere-notif__item-message"></p>
    </article>
  </div>
</template>

<style>
  .ere-notif {
    position: fixed;
    inset: 0;
    z-index: 1200;
    pointer-events: none;
    visibility: hidden;
  }
  [data-notification-toggle] { position: relative; }
  .ere-notif__badge,
  [data-notification-badge] {
    position: absolute;
    top: 0.1rem;
    right: 0.12rem;
    min-width: 1rem;
    height: 1rem;
    border-radius: 999px;
    padding: 0 0.24rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.62rem;
    font-weight: 800;
    color: #fff;
    background: #ef4444;
    border: 2px solid rgba(255, 255, 255, 0.95);
    line-height: 1;
  }
  [data-notification-badge].is-empty { display: none; }

  .ere-notif__backdrop {
    position: absolute;
    inset: 0;
    border: 0;
    padding: 0;
    background: rgba(6, 11, 20, 0.38);
    opacity: 0;
    /* Closed: must not capture clicks. Parent pointer-events:none does NOT block children with auto. */
    pointer-events: none;
    transition: opacity 0.26s ease;
  }
  .ere-notif__panel {
    position: absolute;
    right: 0;
    top: 0;
    bottom: 0;
    width: min(100vw, 430px);
    display: flex;
    flex-direction: column;
    background: #fff;
    color: #0f172a;
    box-shadow: -22px 0 44px rgba(6, 18, 40, 0.18);
    overflow: hidden;
    /* translateX for slide; when open use transform:none + will-change:auto so text isn't stuck on a blurry GPU layer (Chromium) */
    transform: translateX(100%);
    transition: transform 0.28s cubic-bezier(0.2, 0.7, 0.18, 1);
    will-change: transform;
    pointer-events: none;
  }
  .ere-notif.is-open {
    pointer-events: auto;
    visibility: visible;
  }
  .ere-notif.is-open .ere-notif__backdrop {
    opacity: 1;
    pointer-events: auto;
  }
  .ere-notif.is-open .ere-notif__panel {
    transform: none;
    will-change: auto;
    pointer-events: auto;
  }

  .ere-notif__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.9rem 1rem;
    border: 0;
    border-bottom: 1px solid rgba(217, 119, 6, 0.28);
    background: linear-gradient(115deg, #F59E0B 0%, #FBBF24 48%, #FCD34D 100%);
    color: #fff;
    box-sizing: border-box;
    flex-shrink: 0;
  }
  .ere-notif__title {
    margin: 0;
    font-size: 1rem;
    line-height: 1.25;
    font-weight: 800;
    color: #fff;
    display: flex;
    align-items: center;
    gap: 0.55rem;
    text-shadow: 0 1px 0 rgba(146, 64, 14, 0.18);
  }
  .ere-notif__title i {
    font-size: 1.05rem;
    opacity: 0.95;
    line-height: 1;
  }
  .ere-notif__close {
    width: 2rem;
    height: 2rem;
    border: 1px solid rgba(255, 255, 255, 0.42);
    border-radius: 9999px;
    background: rgba(255, 255, 255, 0.2);
    color: #fff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    margin: 0;
    line-height: 0;
    cursor: pointer;
    transition: transform 0.18s ease, background-color 0.18s ease;
  }
  .ere-notif__close i,
  .ere-notif__close .bi {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 1em;
    height: 1em;
    line-height: 1;
    font-size: 0.92rem;
    margin: 0;
    padding: 0;
  }
  .ere-notif__close:hover {
    transform: translateY(-1px);
    background: rgba(255, 255, 255, 0.3);
  }

  .ere-notif__meta {
    padding: 0.65rem 1rem;
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 0.5rem;
    background: #fff;
    border-bottom: 1px solid #e5e7eb;
    flex-shrink: 0;
  }
  .ere-notif__action {
    border: 1px solid #e2e8f0;
    background: #fff;
    color: #334155;
    border-radius: 0.55rem;
    font-size: 0.74rem;
    font-weight: 700;
    padding: 0.36rem 0.68rem;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, opacity 0.15s ease;
  }
  .ere-notif__action:hover:not(:disabled) {
    border-color: #cbd5e1;
    background: #f8fafc;
    color: #0f172a;
  }
  .ere-notif__action--danger {
    color: #dc2626;
    border-color: rgba(239, 68, 68, 0.26);
  }
  .ere-notif__action--danger:hover:not(:disabled) {
    background: #fef2f2;
    border-color: rgba(239, 68, 68, 0.48);
    color: #b91c1c;
  }
  .ere-notif__action:disabled {
    opacity: 0.45;
    cursor: not-allowed;
  }

  .ere-notif__list {
    flex: 1;
    overflow-y: auto;
    overflow-x: hidden;
    padding: 0.85rem 0.9rem 1rem;
    display: flex;
    flex-direction: column;
    gap: 0.65rem;
    background: #fff;
  }
  .ere-notif__swipe-wrap {
    position: relative;
    border-radius: 0.8rem;
    overflow: hidden;
    flex-shrink: 0;
    user-select: none;
    -webkit-user-select: none;
    touch-action: pan-y;
    transition: opacity 0.2s ease, max-height 0.22s ease, margin 0.22s ease;
  }
  .ere-notif__swipe-bg {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: stretch;
    justify-content: flex-end;
    background: #ef4444;
    border-radius: 0.8rem;
    transition: background-color 0.15s ease;
  }
  .ere-notif__swipe-wrap.is-swipe-commit .ere-notif__swipe-bg {
    background: #dc2626;
  }
  .ere-notif__swipe-delete-btn {
    border: 0;
    background: transparent;
    color: #fff;
    min-width: 92px;
    padding: 0 1rem;
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.22rem;
    font-size: 0.72rem;
    font-weight: 800;
    cursor: pointer;
  }
  .ere-notif__swipe-delete-btn i {
    font-size: 1rem;
    line-height: 1;
  }
  .ere-notif__item {
    position: relative;
    z-index: 1;
    border: 1px solid #e2e8f0;
    border-radius: 0.8rem;
    background: #fff;
    padding: 0.82rem 0.9rem;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
    transform: translate3d(0, 0, 0);
    transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1), background-color 0.18s ease, border-color 0.18s ease, opacity 0.18s ease;
    cursor: grab;
  }
  .ere-notif__item.is-dragging {
    transition: none;
    cursor: grabbing;
  }
  .ere-notif__item.is-unread {
    background: #fff;
    border-color: #cbd5e1;
    box-shadow: 0 4px 14px -6px rgba(15, 23, 42, 0.14);
  }
  .ere-notif__item.is-read {
    background: #f8fafc;
    border-color: #eef2f6;
    box-shadow: none;
  }
  .ere-notif__item.is-read .ere-notif__actor,
  .ere-notif__item.is-read .ere-notif__item-title,
  .ere-notif__item.is-read .ere-notif__item-message {
    opacity: 0.54;
  }
  .ere-notif__actor {
    display: flex;
    align-items: center;
    gap: 0.6rem;
    margin-bottom: 0.55rem;
  }
  .ere-notif__avatar {
    width: 2.05rem;
    height: 2.05rem;
    border-radius: 999px;
    background: #1e293b;
    color: #fff;
    font-weight: 800;
    font-size: 0.78rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    border: 1px solid rgba(15, 23, 42, 0.08);
    flex-shrink: 0;
  }
  .ere-notif__avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .ere-notif__actor-meta { min-width: 0; }
  .ere-notif__actor-name {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.25;
  }
  .ere-notif__actor-sub {
    margin: 0.1rem 0 0;
    font-size: 0.71rem;
    font-weight: 600;
    color: #64748b;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .ere-notif__state {
    text-align: center;
    color: #64748b;
    font-size: 0.84rem;
    border: 1px dashed #cbd5e1;
    border-radius: 0.75rem;
    padding: 1.2rem 0.85rem;
    background: #f8fafc;
  }
  .ere-notif__item-title {
    margin: 0;
    font-size: 0.9rem;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.3;
  }
  .ere-notif__item-message {
    margin: 0.32rem 0 0;
    color: #475569;
    font-size: 0.82rem;
    line-height: 1.48;
  }

  .ere-notif--admin .ere-notif__panel {
    background: #0d1117;
    color: #e6edf3;
  }
  .ere-notif--admin .ere-notif__header {
    background: linear-gradient(115deg, #0f172a 0%, #111827 100%);
    border-bottom-color: rgba(230, 237, 243, 0.12);
  }
  .ere-notif--admin .ere-notif__meta {
    background: #0d1117;
    border-bottom-color: rgba(230, 237, 243, 0.1);
  }
  .ere-notif--admin .ere-notif__list {
    background: #0d1117;
  }
  .ere-notif--admin .ere-notif__title,
  .ere-notif--admin .ere-notif__item-title {
    color: #f0f6fc;
  }
  .ere-notif--admin .ere-notif__item-message {
    color: rgba(230, 237, 243, 0.82);
  }
  .ere-notif--admin .ere-notif__actor-name { color: #f8fafc; }
  .ere-notif--admin .ere-notif__actor-sub { color: rgba(226, 232, 240, 0.65); }
  .ere-notif--admin .ere-notif__close,
  .ere-notif--admin .ere-notif__action {
    border-color: rgba(230, 237, 243, 0.16);
    background: #0f1722;
    color: rgba(230, 237, 243, 0.85);
  }
  .ere-notif--admin .ere-notif__close:hover,
  .ere-notif--admin .ere-notif__action:hover:not(:disabled) {
    color: #bfdbfe;
    border-color: rgba(147, 197, 253, 0.42);
    background: rgba(147, 197, 253, 0.12);
  }
  .ere-notif--admin .ere-notif__action--danger {
    color: #fca5a5;
    border-color: rgba(248, 113, 113, 0.35);
  }
  .ere-notif--admin .ere-notif__action--danger:hover:not(:disabled) {
    background: rgba(127, 29, 29, 0.35);
    border-color: rgba(248, 113, 113, 0.55);
    color: #fecaca;
  }
  .ere-notif--admin .ere-notif__item {
    border-color: rgba(230, 237, 243, 0.13);
    background: #111827;
  }
  .ere-notif--admin .ere-notif__item.is-unread {
    border-color: rgba(147, 197, 253, 0.32);
    background: #131c2e;
    box-shadow: 0 4px 14px rgba(2, 6, 23, 0.45);
  }
  .ere-notif--admin .ere-notif__item.is-read {
    background: #0b111d;
    border-color: rgba(230, 237, 243, 0.08);
  }
  .ere-notif--admin .ere-notif__state {
    background: #111827;
    border-color: rgba(230, 237, 243, 0.18);
    color: rgba(230, 237, 243, 0.65);
  }
  .ere-notif--admin [data-notification-badge] {
    border-color: rgba(13, 17, 23, 0.95);
  }

  /* Student / reviewee uses the shared gold-header + white-body design */
  .ere-notif--student .ere-notif__backdrop {
    background: rgba(2, 6, 23, 0.56);
    backdrop-filter: blur(4px);
    -webkit-backdrop-filter: blur(4px);
  }
  .ere-notif--student [data-notification-badge] {
    border-color: rgba(255, 255, 255, 0.95);
  }

  .ere-notif-toasts {
    position: fixed;
    top: 5.35rem;
    right: 1.1rem;
    z-index: 1220;
    display: flex;
    flex-direction: column;
    gap: 0.7rem;
    pointer-events: none;
    width: min(370px, calc(100vw - 2rem));
  }
  .ere-notif-toast {
    pointer-events: auto;
    border-radius: 0.85rem;
    border: 1px solid rgba(147, 197, 253, 0.38);
    background: linear-gradient(160deg, #0f172a 0%, #111827 100%);
    color: #e2e8f0;
    box-shadow: 0 16px 36px rgba(2, 6, 23, 0.52);
    padding: 0.72rem 0.8rem;
    transform: translateX(120%);
    opacity: 0;
    transition: transform 0.34s ease, opacity 0.3s ease;
  }
  .ere-notif-toast.is-show {
    transform: translateX(0);
    opacity: 1;
  }
  .ere-notif-toast__head {
    display: flex;
    align-items: center;
    gap: 0.55rem;
  }
  .ere-notif-toast__name {
    margin: 0;
    font-size: 0.82rem;
    font-weight: 800;
    color: #f8fafc;
    line-height: 1.25;
  }
  .ere-notif-toast__sub {
    margin: 0.08rem 0 0;
    font-size: 0.68rem;
    color: rgba(191, 219, 254, 0.9);
    font-weight: 600;
  }
  .ere-notif-toast__msg {
    margin: 0.45rem 0 0;
    font-size: 0.76rem;
    color: rgba(226, 232, 240, 0.92);
    line-height: 1.42;
  }
  .ere-notif-toast__foot {
    margin-top: 0.36rem;
    font-size: 0.68rem;
    color: rgba(148, 163, 184, 0.95);
    font-weight: 700;
  }

  @media (max-width: 520px) {
    .ere-notif__panel { width: 100vw; }
    .ere-notif-toasts { top: 4.9rem; right: 0.6rem; width: calc(100vw - 1.2rem); }
  }

  html[data-student-theme="dark"] .ere-notif__panel {
    background: #0c1220;
    color: #f1f5fb;
    border-left: 1px solid rgba(148, 183, 255, 0.16);
    box-shadow: -22px 0 44px rgba(0, 0, 0, 0.45);
  }
  html[data-student-theme="dark"] .ere-notif__header {
    background: #121a2a;
    border-bottom: 1px solid rgba(148, 183, 255, 0.16);
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .ere-notif__title {
    color: #f1f5fb;
    text-shadow: none;
  }
  html[data-student-theme="dark"] .ere-notif__title i {
    color: #f59e0b;
  }
  html[data-student-theme="dark"] .ere-notif__close {
    border-color: rgba(148, 183, 255, 0.22);
    background: #182236;
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .ere-notif__close:hover {
    background: #22304a;
  }
  html[data-student-theme="dark"] .ere-notif__meta {
    background: #0c1220;
    border-bottom-color: rgba(148, 183, 255, 0.14);
  }
  html[data-student-theme="dark"] .ere-notif__action {
    border-color: rgba(148, 183, 255, 0.2);
    background: #121a2a;
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .ere-notif__action:hover:not(:disabled) {
    border-color: rgba(148, 183, 255, 0.35);
    background: #182236;
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .ere-notif__action--danger {
    color: #fca5a5;
    border-color: rgba(248, 113, 113, 0.32);
  }
  html[data-student-theme="dark"] .ere-notif__action--danger:hover:not(:disabled) {
    background: rgba(127, 29, 29, 0.35);
    border-color: rgba(248, 113, 113, 0.52);
    color: #fecaca;
  }
  html[data-student-theme="dark"] .ere-notif__list {
    background: #0c1220;
  }
  html[data-student-theme="dark"] .ere-notif__item {
    border-color: rgba(148, 183, 255, 0.16);
    background: #121a2a;
    color: #f1f5fb;
    box-shadow: none;
  }
  html[data-student-theme="dark"] .ere-notif__item.is-unread {
    background: #182236;
    border-color: rgba(148, 183, 255, 0.28);
    box-shadow: none;
  }
  html[data-student-theme="dark"] .ere-notif__item.is-read {
    background: #0f1726;
    border-color: rgba(148, 183, 255, 0.1);
  }
  html[data-student-theme="dark"] .ere-notif__actor-name,
  html[data-student-theme="dark"] .ere-notif__item-title {
    color: #f1f5fb;
  }
  html[data-student-theme="dark"] .ere-notif__actor-sub,
  html[data-student-theme="dark"] .ere-notif__item-message {
    color: #93a4be;
  }
  html[data-student-theme="dark"] .ere-notif__state {
    background: #121a2a;
    border-color: rgba(148, 183, 255, 0.2);
    color: #93a4be;
  }
  html[data-student-theme="dark"] .ere-notif--student [data-notification-badge] {
    border-color: #121a2a;
  }
</style>

<script>
  (function() {
    if (window.__ereviewNotifInit) return;
    window.__ereviewNotifInit = true;

    var panel = document.getElementById('ereviewNotificationPanel');
    if (!panel) return;
    panel.hidden = false;
    var closeButtons = panel.querySelectorAll('[data-notification-close]');
    var listEl = panel.querySelector('[data-notification-list]');
    var deleteAllBtn = panel.querySelector('[data-delete-all]');
    var markAllBtn = panel.querySelector('[data-mark-all-read]');
    var tpl = document.getElementById('ereviewNotificationItemTemplate');
    var toastWrap = document.getElementById('ereviewNotificationToasts');
    if (toastWrap) toastWrap.hidden = false;
    var theme = panel.getAttribute('data-theme') || '';
    var csrfToken = panel.getAttribute('data-csrf-token') || '';
    var apiUrl = 'notifications_api';
    var activeToggle = null;
    var hasLoaded = false;
    var inFlight = false;
    var toastQueue = [];
    var toastActive = false;
    var openSwipeWrap = null;

    function escapeHtml(str) {
      return String(str || '').replace(/[&<>"']/g, function(ch) {
        return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch];
      });
    }

    function initials(name) {
      var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
      if (!parts.length) return 'U';
      var a = (parts[0] || '').charAt(0);
      var b = parts.length > 1 ? (parts[parts.length - 1] || '').charAt(0) : '';
      return (a + b).toUpperCase();
    }

    function avatarHtml(actor) {
      if (actor && actor.profile_picture && !actor.use_default_avatar) {
        return '<img src="' + escapeHtml(actor.profile_picture) + '" alt="">';
      }
      return escapeHtml(initials(actor && actor.name ? actor.name : 'User'));
    }

    function actorSub(actor) {
      if (!actor) return '';
      var rt = String(actor.review_type || '').toLowerCase() === 'undergrad' ? 'Undergrad' : 'Reviewee';
      var school = actor.school || 'School not set';
      var email = actor.email || '';
      return [school, rt, email].filter(Boolean).join(' • ');
    }

    function formatNotifTime(createdAt, fallback) {
      var raw = String(createdAt || '').trim();
      if (!raw) return fallback || 'Just now';
      var d = new Date(raw.replace(' ', 'T'));
      if (isNaN(d.getTime())) return fallback || 'Just now';
      var diffSec = Math.floor((Date.now() - d.getTime()) / 1000);
      if (diffSec < 60) return 'Just now';
      if (diffSec < 3600) {
        var mins = Math.floor(diffSec / 60);
        return mins + (mins === 1 ? ' min ago' : ' mins ago');
      }
      if (diffSec < 86400) {
        var hrs = Math.floor(diffSec / 3600);
        return hrs + (hrs === 1 ? ' hr ago' : ' hrs ago');
      }
      return d.toLocaleString([], {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit'
      });
    }

    function closeOpenSwipe(exceptWrap) {
      if (!openSwipeWrap || openSwipeWrap === exceptWrap) return;
      var card = openSwipeWrap.querySelector('.ere-notif__item');
      var del = openSwipeWrap.querySelector('[data-swipe-delete]');
      if (card) card.style.transform = 'translate3d(0, 0, 0)';
      openSwipeWrap.classList.remove('is-swipe-open', 'is-swipe-commit');
      if (del) del.setAttribute('tabindex', '-1');
      openSwipeWrap = null;
    }

    function bindSwipe(wrap, card, delBtn, item) {
      var REVEAL_W = 92;
      var startX = 0;
      var startY = 0;
      var baseOffset = 0;
      var currentX = 0;
      var pointerId = null;
      var dragging = false;
      var lockedHorizontal = false;
      var wasDragged = false;

      function setTranslate(x, immediate) {
        currentX = x;
        card.classList.toggle('is-dragging', !!immediate);
        card.style.transform = 'translate3d(' + x + 'px, 0, 0)';
        var w = wrap.offsetWidth || 320;
        var commitThresh = Math.max(w * 0.58, 175);
        wrap.classList.toggle('is-swipe-commit', x <= -commitThresh);
      }

      function snapOpen() {
        closeOpenSwipe(wrap);
        setTranslate(-REVEAL_W, false);
        wrap.classList.add('is-swipe-open');
        wrap.classList.remove('is-swipe-commit');
        if (delBtn) delBtn.setAttribute('tabindex', '0');
        openSwipeWrap = wrap;
      }

      function snapClosed() {
        setTranslate(0, false);
        wrap.classList.remove('is-swipe-open', 'is-swipe-commit');
        if (delBtn) delBtn.setAttribute('tabindex', '-1');
        if (openSwipeWrap === wrap) openSwipeWrap = null;
      }

      function commitDelete() {
        var w = wrap.offsetWidth || 360;
        wrap.classList.remove('is-swipe-open');
        setTranslate(-w - 24, false);
        if (openSwipeWrap === wrap) openSwipeWrap = null;
        deleteNotification(item.id, wrap, true);
      }

      card.addEventListener('pointerdown', function(ev) {
        if (ev.pointerType === 'mouse' && ev.button !== 0) return;
        closeOpenSwipe(wrap);
        pointerId = ev.pointerId;
        startX = ev.clientX;
        startY = ev.clientY;
        baseOffset = wrap.classList.contains('is-swipe-open') ? -REVEAL_W : 0;
        currentX = baseOffset;
        dragging = true;
        lockedHorizontal = false;
        wasDragged = false;
      });

      card.addEventListener('pointermove', function(ev) {
        if (!dragging || ev.pointerId !== pointerId) return;
        var dx = ev.clientX - startX;
        var dy = ev.clientY - startY;
        if (!lockedHorizontal) {
          if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) {
            dragging = false;
            return;
          }
          if (Math.abs(dx) > 6) {
            lockedHorizontal = true;
            wasDragged = true;
            try { card.setPointerCapture(pointerId); } catch (e1) {}
          } else {
            return;
          }
        }
        var w = wrap.offsetWidth || 320;
        var nextX = baseOffset + dx;
        if (nextX > 0) nextX = 0;
        if (nextX < -w) nextX = -w;
        setTranslate(nextX, true);
      });

      function endDrag(ev) {
        if (!dragging || (ev && ev.pointerId !== pointerId)) return;
        dragging = false;
        card.classList.remove('is-dragging');
        if (lockedHorizontal) {
          try { card.releasePointerCapture(pointerId); } catch (e1) {}
          var w = wrap.offsetWidth || 320;
          var commitThresh = Math.max(w * 0.58, 175);
          if (currentX <= -commitThresh) {
            commitDelete();
          } else if (currentX <= -44) {
            snapOpen();
          } else {
            snapClosed();
          }
        }
        lockedHorizontal = false;
        pointerId = null;
      }

      card.addEventListener('pointerup', endDrag);
      card.addEventListener('pointercancel', endDrag);

      card.addEventListener('click', function(ev) {
        if (wasDragged) {
          wasDragged = false;
          ev.preventDefault();
          ev.stopPropagation();
          return;
        }
        if (wrap.classList.contains('is-swipe-open')) {
          snapClosed();
          return;
        }
        if (!item.is_read) {
          item.is_read = true;
          card.classList.remove('is-unread');
          card.classList.add('is-read');
          markRead(item.id, card);
        }
        if (item.link_url) {
          window.location.href = item.link_url;
        }
      });

      if (delBtn) {
        delBtn.addEventListener('click', function(ev) {
          ev.stopPropagation();
          commitDelete();
        });
      }
    }

    function setState(text) {
      if (!listEl) return;
      listEl.innerHTML = '<div class="ere-notif__state">' + escapeHtml(text) + '</div>';
    }

    function updateBadge(unreadCount) {
      var badges = document.querySelectorAll('[data-notification-badge]');
      var count = Number(unreadCount || 0);
      badges.forEach(function(b) {
        if (count > 0) {
          b.classList.remove('is-empty');
          b.textContent = count > 99 ? '99+' : String(count);
        } else {
          b.classList.add('is-empty');
          b.textContent = '';
        }
      });
    }

    function renderList(items, unreadCount, totalCount) {
      if (!listEl) return;
      openSwipeWrap = null;
      updateBadge(unreadCount);
      var hasItems = Array.isArray(items) && items.length > 0;
      if (deleteAllBtn) deleteAllBtn.disabled = !hasItems;
      if (markAllBtn) markAllBtn.disabled = !hasItems || unreadCount <= 0;
      if (!hasItems) {
        setState('No notifications yet.');
        return;
      }
      listEl.innerHTML = '';

      items.forEach(function(item) {
        var wrap;
        if (tpl && 'content' in tpl) wrap = tpl.content.firstElementChild.cloneNode(true);
        else {
          wrap = document.createElement('div');
          wrap.className = 'ere-notif__swipe-wrap';
          wrap.setAttribute('role', 'listitem');
          wrap.innerHTML = '<div class="ere-notif__swipe-bg" aria-hidden="true"><button type="button" class="ere-notif__swipe-delete-btn" data-swipe-delete tabindex="-1" aria-label="Delete notification"><i class="bi bi-trash3" aria-hidden="true"></i><span>Delete</span></button></div><article class="ere-notif__item"><div class="ere-notif__actor"><span class="ere-notif__avatar" data-actor-avatar>U</span><div class="ere-notif__actor-meta"><p class="ere-notif__actor-name" data-actor-name></p><p class="ere-notif__actor-sub" data-actor-time></p></div></div><h3 class="ere-notif__item-title"></h3><p class="ere-notif__item-message"></p></article>';
        }

        var card = wrap.querySelector('.ere-notif__item');
        var delBtn = wrap.querySelector('[data-swipe-delete]');
        var isRead = !!item.is_read;
        wrap.setAttribute('data-id', String(item.id || '0'));
        card.classList.toggle('is-unread', !isRead);
        card.classList.toggle('is-read', isRead);
        card.querySelector('.ere-notif__item-title').textContent = item.title || 'Notification';
        card.querySelector('.ere-notif__item-message').textContent = item.message || '';

        var actor = item.actor || null;
        var avatar = card.querySelector('[data-actor-avatar]');
        var actorName = card.querySelector('[data-actor-name]');
        var actorTimeEl = card.querySelector('[data-actor-time]');
        if (avatar) avatar.innerHTML = avatarHtml(actor);
        if (actorName) actorName.textContent = actor && actor.name ? actor.name : 'System';
        if (actorTimeEl) actorTimeEl.textContent = formatNotifTime(item.created_at, item.time_label);

        bindSwipe(wrap, card, delBtn, item);
        listEl.appendChild(wrap);
      });
    }

    function enqueueToasts(items) {
      if (theme !== 'admin') return;
      (items || []).forEach(function(item) {
        if (!item || !item.id) return;
        if (item.toast_shown) return;
        if ((item.category || '') !== 'pending_registration') return;
        if (toastQueue.some(function(q) { return q.id === item.id; })) return;
        toastQueue.push(item);
      });
      runToastQueue();
    }

    function markToastShown(notificationId) {
      if (!notificationId) return Promise.resolve();
      return postAction('mark_toast_shown', { notification_id: notificationId }).catch(function() {});
    }

    function runToastQueue() {
      if (toastActive || !toastWrap || !toastQueue.length) return;
      toastActive = true;
      var item = toastQueue.shift();
      var actor = item.actor || {};
      var el = document.createElement('article');
      el.className = 'ere-notif-toast';
      el.innerHTML =
        '<div class="ere-notif-toast__head">' +
          '<span class="ere-notif__avatar">' + avatarHtml(actor) + '</span>' +
          '<div><p class="ere-notif-toast__name">' + escapeHtml(actor.name || item.title || 'Notification') + '</p>' +
          '<p class="ere-notif-toast__sub">' + escapeHtml(actorSub(actor)) + '</p></div>' +
        '</div>' +
        '<p class="ere-notif-toast__msg">' + escapeHtml(item.message || 'New pending registration.') + '</p>' +
        '<p class="ere-notif-toast__foot">' + escapeHtml(item.time_label || 'Just now') + '</p>';
      toastWrap.appendChild(el);
      requestAnimationFrame(function() { el.classList.add('is-show'); });
      markToastShown(item.id).finally(function() {
        setTimeout(function() {
          el.classList.remove('is-show');
          setTimeout(function() {
            if (el.parentNode) el.parentNode.removeChild(el);
            toastActive = false;
            runToastQueue();
          }, 280);
        }, 3800);
      });
    }

    function fetchBadge() {
      return fetch(apiUrl + '?action=badge', { credentials: 'same-origin' })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (!data || !data.ok) return;
          updateBadge(data.unread_count || 0);
        })
        .catch(function() {});
    }

    function fetchList(force) {
      if (inFlight && !force) return Promise.resolve();
      inFlight = true;
      return fetch(apiUrl + '?action=list', { credentials: 'same-origin' })
        .then(function(r) { return r.json(); })
        .then(function(data) {
          if (!data || !data.ok) throw new Error('Failed to load notifications');
          renderList(data.items || [], data.unread_count || 0, data.total_count || 0);
          enqueueToasts(data.items || []);
          hasLoaded = true;
        })
        .catch(function() {
          setState('Unable to load notifications right now.');
        })
        .finally(function() { inFlight = false; });
    }

    function postAction(action, payload) {
      var body = new URLSearchParams();
      body.set('action', action);
      body.set('csrf_token', csrfToken);
      Object.keys(payload || {}).forEach(function(k) { body.set(k, payload[k]); });
      return fetch(apiUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
        body: body.toString()
      }).then(function(r) { return r.json(); });
    }

    function markRead(notificationId, rowEl) {
      if (!notificationId) return;
      postAction('mark_read', { notification_id: notificationId })
        .then(function(data) {
          if (!data || !data.ok) return;
          if (rowEl) {
            rowEl.classList.remove('is-unread');
            rowEl.classList.add('is-read');
          }
          updateBadge(data.unread_count || 0);
          if (markAllBtn) markAllBtn.disabled = (data.unread_count || 0) <= 0;
        });
    }

    function markAllRead() {
      postAction('mark_all_read', {})
        .then(function(data) {
          if (!data || !data.ok) return;
          updateBadge(0);
          fetchList(true);
        });
    }

    function deleteNotification(notificationId, wrapEl, alreadySlid) {
      if (!notificationId) return;
      if (wrapEl && wrapEl.parentNode) {
        var h = wrapEl.offsetHeight;
        wrapEl.style.maxHeight = h + 'px';
        wrapEl.style.opacity = '0';
        setTimeout(function() {
          wrapEl.style.maxHeight = '0';
          wrapEl.style.marginTop = '0';
          wrapEl.style.marginBottom = '0';
        }, alreadySlid ? 140 : 40);
        setTimeout(function() {
          if (wrapEl.parentNode) wrapEl.parentNode.removeChild(wrapEl);
        }, alreadySlid ? 320 : 220);
      }
      postAction('delete', { notification_id: notificationId })
        .then(function(data) {
          if (!data || !data.ok) return;
          updateBadge(data.unread_count || 0);
          fetchList(true);
        });
    }

    function deleteAllNotifications() {
      if (deleteAllBtn) deleteAllBtn.disabled = true;
      postAction('delete_all', {})
        .then(function(data) {
          if (!data || !data.ok) return;
          updateBadge(0);
          fetchList(true);
        });
    }

    function syncButtonState(isOpen) {
      var toggles = document.querySelectorAll('[data-notification-toggle]');
      toggles.forEach(function(btn) {
        btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
      });
      panel.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
    }

    function syncOverlayBodyClass() {
      var msgOpen = !!document.querySelector('.ere-msg.ere-msg--open');
      var notifOpen = !!document.querySelector('.ere-notif.is-open');
      document.body.classList.toggle('ereview-overlay-open', msgOpen || notifOpen);
      if (msgOpen || notifOpen) {
        document.body.classList.remove('student-shell-rail-open');
      }
    }

    function openPanel(btn) {
      activeToggle = btn || null;
      panel.classList.add('is-open');
      syncButtonState(true);
      document.body.style.overflow = 'hidden';
      syncOverlayBodyClass();
      if (!hasLoaded) fetchList(false);
    }

    function closePanel(restoreFocus) {
      panel.classList.remove('is-open');
      syncButtonState(false);
      document.body.style.overflow = '';
      syncOverlayBodyClass();
      if (restoreFocus && activeToggle && typeof activeToggle.focus === 'function') {
        activeToggle.focus();
      }
    }

    document.addEventListener('click', function(e) {
      var toggle = e.target.closest('[data-notification-toggle]');
      if (toggle) {
        e.preventDefault();
        var isOpen = panel.classList.contains('is-open');
        if (isOpen) closePanel(false);
        else openPanel(toggle);
      }
    });

    closeButtons.forEach(function(btn) {
      btn.addEventListener('click', function() { closePanel(true); });
    });
    panel.querySelectorAll('[data-notification-close-link]').forEach(function(a) {
      a.addEventListener('click', function() { closePanel(false); });
    });
    if (deleteAllBtn) {
      deleteAllBtn.addEventListener('click', function() { deleteAllNotifications(); });
    }
    if (markAllBtn) {
      markAllBtn.addEventListener('click', function() { markAllRead(); });
    }

    document.addEventListener('keydown', function(e) {
      if (e.key === 'Escape' && panel.classList.contains('is-open')) {
        closePanel(true);
      }
    });

    // Defer badge poll so first paint is not competing with HTML/CSS parse.
    function scheduleBadgeBoot() {
      fetchBadge();
      setInterval(fetchBadge, 90000);
    }
    if ('requestIdleCallback' in window) {
      requestIdleCallback(scheduleBadgeBoot, { timeout: 4000 });
    } else {
      setTimeout(scheduleBadgeBoot, 2500);
    }
  })();
</script>
