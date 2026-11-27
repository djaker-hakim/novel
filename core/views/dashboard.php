<?php partial('_head', ['title' => 'Dashboard']) ?>
<main class="wrap">
  <section class="hero">
    <div>
      <h1>Hello, <?= e($user['name']) ?> 👋</h1>
      <p class="hero-sub">Welcome to the <?= e(config('app_name')) ?> control panel. Pick a section to get started.</p>
    </div>
    <span class="hero-badge"><?= e($user['role']) ?></span>
  </section>

  <div class="cards">
    <a class="card" href="<?= e(url('admin/lang')) ?>">
      <div class="card-icon">🌐</div>
      <h2>Translations</h2>
      <p>Edit the text of the site, one language file at a time.</p>
    </a>
    <?php if (\Novel\Core\Auth::hasRole(['admin', 'designer'])): ?>
    <a class="card" href="<?= e(url('admin/pages')) ?>">
      <div class="card-icon">📄</div>
      <h2>Pages</h2>
      <p>Create and manage CMS pages, routes, and scripts.</p>
    </a>
    <?php endif ?>
    <?php if (\Novel\Core\Auth::hasRole(['admin'])): ?>
    <a class="card" href="<?= e(url('admin/users')) ?>">
      <div class="card-icon">👥</div>
      <h2>Users</h2>
      <p>Manage admin accounts, roles, and passwords.</p>
    </a>
    <?php endif ?>
    <a class="card" href="<?= e(url('admin/media')) ?>">
      <div class="card-icon">🖼️</div>
      <h2>Media</h2>
      <p>Upload, browse, and manage images in the media library.</p>
    </a>
    <a class="card" href="<?= e(url('admin/views')) ?>">
      <div class="card-icon">🎨</div>
      <h2>Page editor</h2>
      <p>Change the values of the editable fields on each page, with a live preview.</p>
    </a>
    <?php if (\Novel\Core\Auth::hasRole(['admin', 'designer'])): ?>
    <a class="card" href="<?= e(url('admin/code')) ?>">
      <div class="card-icon">💻</div>
      <h2>Code editor</h2>
      <p>Edit the PHP templates, data-* fields, and versions of a view.</p>
    </a>
    <a class="card" href="<?= e(url('admin/ai')) ?>">
      <div class="card-icon">✨</div>
      <h2>AI Mode</h2>
      <p>Use an AI agent to create pages, edit views, scripts, assets, and translations.</p>
    </a>
    <?php endif ?>
    <?php if (\Novel\Core\Auth::hasRole(['admin'])): ?>
    <a class="card" href="<?= e(url('admin/settings')) ?>">
      <div class="card-icon">⚙️</div>
      <h2>Settings</h2>
      <p>Configure app name, languages, uploads, backups, and debug mode.</p>
    </a>
    <?php endif ?>
  </div>
</main>
<?php partial('_foot') ?>