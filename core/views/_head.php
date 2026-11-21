<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= e($title ?? 'Admin') ?> · <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('vendor/quill.snow.css')) ?>">
<script>window.CMS = <?= json_encode(['base' => base_url(), 'csrf' => csrf_token()], JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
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
      <a href="<?= e(url('admin')) ?>" class="side-link"><span class="side-icon">🏠</span><span class="side-label">Dashboard</span></a>
      <a href="<?= e(url('admin/lang')) ?>" class="side-link"><span class="side-icon">🌐</span><span class="side-label">Translations</span></a>
      <?php if (\Novel\Core\Auth::hasRole(['designer'])): ?><a href="<?= e(url('admin/views')) ?>" class="side-link"><span class="side-icon">🎨</span><span class="side-label">Views</span></a><?php endif ?>
      <a href="<?= e(url('en')) ?>" class="side-link" target="_blank" rel="noopener"><span class="side-icon">↗</span><span class="side-label">View site</span></a>
    </nav>
    <div class="side-user">
      <div class="side-user-row">
        <span class="side-avatar"><?= e(strtoupper(substr($u['name'], 0, 1))) ?></span>
        <div class="side-user-info">
          <strong><?= e($u['name']) ?></strong>
          <small><?= e($u['role']) ?></small>
        </div>
      </div>
      <form method="post" action="<?= e(url('admin/logout')) ?>"><?= csrf_field() ?><button type="submit" class="side-signout"><span class="side-icon">🚪</span><span class="side-label">Sign out</span></button></form>
    </div>
  <?php endif ?>
</aside>
<div class="main-content" id="mainContent">
  <div class="main-toolbar">
    <button class="sidebar-toggle outside" id="sidebarToggle" type="button" aria-label="Toggle sidebar"><span id="sidebarToggleIcon">◀</span></button>
    <button class="mobile-toggle" id="mobileToggle" type="button">☰ Menu</button>
  </div>