<footer class="site">
  <div class="footer-grid">
    <div>
      <h3 data-title="Footer about title"><?= __('Footer about title') ?></h3>
      <p data-text="Footer about text"><?= __('Footer about text') ?></p>
    </div>
    <div>
      <h3 data-title="Footer links title"><?= __('Footer links title') ?></h3>
      <ul>
        <li><a href="<?= e(url(locale())) ?>"><?= __('Home') ?></a></li>
        <li><a href="<?= e(url(locale() . '/about')) ?>"><?= __('About') ?></a></li>
        <li><a href="<?= e(url(locale() . '/contact')) ?>"><?= __('Contact') ?></a></li>
      </ul>
    </div>
  </div>
  <p class="copy" data-text="Copyright :year Your company"><?= __('Copyright :year Your company', ['year' => date('Y')]) ?></p>
</footer>