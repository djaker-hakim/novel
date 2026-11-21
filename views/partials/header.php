<header class="site">
  <a class="brand" href="<?= e(url(locale())) ?>"><?= __('Site name') ?></a>
  <nav>
    <a href="<?= e(url(locale())) ?>"><?= __('Home') ?></a>
    <a href="<?= e(url(locale() . '/about')) ?>"><?= __('About') ?></a>
    <a href="<?= e(url(locale() . '/contact')) ?>"><?= __('Contact') ?></a>
  </nav>
</header>