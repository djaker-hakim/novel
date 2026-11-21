<header class="site-header" x-data="{ open: false }">
  <a class="brand" href="<?= e(url(locale())) ?>" data-text="Site name"><?= __('Site name') ?></a>
  <button class="burger" type="button" @click="open = !open" aria-label="Menu">☰</button>
  <nav :class="{ open: open }">
    <a href="<?= e(url(locale())) ?>" data-text="Home"><?= __('Home') ?></a>
    <a href="<?= e(url(locale() . '/about')) ?>" data-text="About"><?= __('About') ?></a>
    <a href="<?= e(url(locale() . '/contact')) ?>" data-text="Contact"><?= __('Contact') ?></a>
  </nav>
  <nav class="langs">
    <?php foreach (config('langs') as $l): ?>
      <a href="<?= e(lang_url($l)) ?>"<?= $l === locale() ? ' aria-current="true"' : '' ?>><?= strtoupper($l) ?></a>
    <?php endforeach ?>
  </nav>
</header>
