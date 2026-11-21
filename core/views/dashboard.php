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
    <?php if (\Novel\Core\Auth::hasRole(['designer'])): ?>
    <a class="card" href="<?= e(url('admin/views')) ?>">
      <div class="card-icon">🎨</div>
      <h2>Views</h2>
      <p>Edit page templates, data-* fields and PHP code, with a live preview.</p>
    </a>
    <?php endif ?>
  </div>
</main>
<?php partial('_foot') ?>