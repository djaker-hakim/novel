<?php
$navPath = \Novel\Core\Router::$currentPath ?? '/';
$sideAttrs = static function (string $path) use ($navPath): string {
    $active = $path === '/admin'
        ? $navPath === '/admin'
        : ($navPath === $path || str_starts_with($navPath, $path . '/'));
    return 'class="side-link' . ($active ? ' active' : '') . '"' . ($active ? ' aria-current="page"' : '');
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Admin') ?> · <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
<?php if (($bodyClass ?? '') === 'admin code'): ?>
<link rel="stylesheet" href="https://unpkg.com/monaco-editor@0.52.2/min/vs/editor/editor.main.css">
<?php endif ?>
<link rel="stylesheet" href="<?= e(asset('vendor/quill.snow.css')) ?>">
<script>window.CMS = <?= json_encode(['base' => base_url(), 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<div id="cms-toasts" class="toasts" x-data="cmsToasts()" aria-live="polite" x-cloak>
  <template x-for="t in items" :key="t.id">
    <div class="toast" :class="'toast-' + t.kind"
         x-transition:enter="toast-enter" x-transition:enter-start="toast-enter-start" x-transition:enter-end="toast-enter-end"
         x-transition:leave="toast-leave" x-transition:leave-start="toast-leave-start" x-transition:leave-end="toast-leave-end">
      <span class="toast-icon" x-text="icons[t.kind]" aria-hidden="true"></span>
      <div class="toast-text">
        <strong x-text="labels[t.kind]"></strong>
        <span x-text="t.text"></span>
      </div>
      <button type="button" class="toast-close" @click="dismiss(t.id)" aria-label="Dismiss notification">×</button>
    </div>
  </template>
</div>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <a class="brand" href="<?= e(url('admin')) ?>">
      <span class="brand-logo"><?= e(strtoupper(substr(config('app_name'), 0, 1))) ?></span>
      <span class="brand-name"><?= e(config('app_name')) ?></span>
      <span class="brand-tag">admin</span>
    </a>
  </div>
  <?php if (\Novel\Core\Auth::check()): $u = \Novel\Core\Auth::user(); ?>
    <nav class="side-nav">
      <a href="<?= e(url('admin')) ?>" <?= $sideAttrs('/admin') ?>><span class="side-icon">🏠</span><span class="side-label">Dashboard</span></a>
      <a href="<?= e(url('admin/lang')) ?>" <?= $sideAttrs('/admin/lang') ?>><span class="side-icon">🌐</span><span class="side-label">Translations</span></a>
      <?php if (\Novel\Core\Auth::hasRole(['admin', 'designer'])): ?>
        <a href="<?= e(url('admin/pages')) ?>" <?= $sideAttrs('/admin/pages') ?>><span class="side-icon">📄</span><span class="side-label">Pages</span></a>
      <?php endif ?>
      <?php if (\Novel\Core\Auth::hasRole(['admin'])): ?>
        <a href="<?= e(url('admin/users')) ?>" <?= $sideAttrs('/admin/users') ?>><span class="side-icon">👥</span><span class="side-label">Users</span></a>
      <?php endif ?>
      <a href="<?= e(url('admin/media')) ?>" <?= $sideAttrs('/admin/media') ?>><span class="side-icon">🖼️</span><span class="side-label">Media</span></a>
      <a href="<?= e(url('admin/views')) ?>" <?= $sideAttrs('/admin/views') ?>><span class="side-icon">🎨</span><span class="side-label">Page editor</span></a>
      <?php if (\Novel\Core\Auth::hasRole(['admin', 'designer'])): ?>
        <a href="<?= e(url('admin/code')) ?>" <?= $sideAttrs('/admin/code') ?>><span class="side-icon">💻</span><span class="side-label">Code editor</span></a>
        <a href="<?= e(url('admin/ai')) ?>" <?= $sideAttrs('/admin/ai') ?>><span class="side-icon">✨</span><span class="side-label">AI Mode</span></a>
      <?php endif ?>
      <?php if (\Novel\Core\Auth::hasRole(['admin'])): ?>
        <a href="<?= e(url('admin/settings')) ?>" <?= $sideAttrs('/admin/settings') ?>><span class="side-icon">⚙️</span><span class="side-label">Settings</span></a>
      <?php endif ?>
      <a href="<?= e(url('en')) ?>" class="side-link" target="_blank" rel="noopener"><span class="side-icon">↗</span><span class="side-label">View site</span></a>
    </nav>
    <div class="side-user">
      <a class="side-user-row" href="<?= e(url('admin/profile')) ?>">
        <span class="side-avatar"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></span>
        <div class="side-user-info">
          <strong><?= e($u['name']) ?></strong>
          <small><?= e($u['role']) ?></small>
        </div>
      </a>
      <form method="post" action="<?= e(url('admin/logout')) ?>"><?= csrf_field() ?><button type="submit" class="side-signout"><span class="side-icon">🚪</span><span class="side-label">Sign out</span></button></form>
    </div>
  <?php endif ?>
</aside>
<div class="main-content" id="mainContent">
  <div class="main-toolbar">
    <button class="mobile-toggle" id="mobileToggle" type="button">☰ Menu</button>
  </div>