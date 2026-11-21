<?php layout('layouts/main', ['title' => __('Home')]) ?>
<section class="hero">
  <div class="hero-text">
    <h1 data-title="Welcome to our site"><?= __('Welcome to our site') ?></h1>
    <p data-text="Hero intro"><?= __('Hero intro') ?></p>
    <div class="hero-actions">
      <a class="btn primary" href="<?= e(url(__('/contact'))) ?>" data-href="/contact"><?= __('Get started') ?></a>
      <a class="btn ghost" href="<?= e(url(locale() . '/about')) ?>" data-href="/about"><?= __('Learn more') ?></a>
    </div>
  </div>
  <img data-img="Hero image" src="<?= e(url(__('Hero image'))) ?>" alt="<?= e(__('Hero image alt')) ?>">
</section>

<section class="features">
  <h2 data-title="Features title"><?= __('Features title') ?></h2>
  <div class="grid">
    <article class="card">
      <h3 data-title="Feature one title"><?= __('Feature one title') ?></h3>
      <p data-text="Feature one text"><?= __('Feature one text') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Feature two title"><?= __('Feature two title') ?></h3>
      <p data-text="Feature two text"><?= __('Feature two text') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Feature three title"><?= __('Feature three title') ?></h3>
      <p data-text="Feature three text"><?= __('Feature three text') ?></p>
    </article>
  </div>
</section>

<section class="cta">
  <h2 data-title="CTA title"><?= __('CTA title') ?></h2>
  <p data-text="CTA text"><?= __('CTA text') ?></p>
  <a class="btn primary" href="<?= e(url(__('/contact'))) ?>" data-href="/contact"><?= __('Contact us') ?></a>
</section>