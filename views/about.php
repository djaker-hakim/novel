<?php layout('layouts/main', ['title' => __('About us')]) ?>
<section class="page-hero">
  <h1 data-title="About us"><?= __('About us') ?></h1>
  <p data-text="About intro"><?= __('About intro') ?></p>
</section>

<section class="content">
  <div data-text="About body"><?= __('About body') ?></div>
  <div class="stats">
    <div class="stat"><strong>10+</strong><span><?= __('Years of experience') ?></span></div>
    <div class="stat"><strong>200+</strong><span><?= __('Happy clients') ?></span></div>
    <div class="stat"><strong>50+</strong><span><?= __('Projects delivered') ?></span></div>
  </div>
</section>