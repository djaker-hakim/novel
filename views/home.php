<?php layout('layouts/main', ['title' => __('Welcome to our site')]) ?>
<section class="hero">
  <h1 data-title="Welcome to our site"><?= __('Welcome to our site') ?></h1>
  <p data-text="Hero intro"><?= __('Hero intro') ?></p>
  <p data-text="Hello, :name"><?= __('Hello, :name I need you', ['name' => $name]) ?></p>
  <p data-text="You have :count products"><?= __('You have :count products', ['count' => $products]) ?></p>

  <img data-img="Hero image"
       src="<?= e(url(__('Hero image'))) ?>" alt="<?= e(__('Hero image alt')) ?>" width="600" height="360">

  <a class="btn" href="<?= e(url(__('/contact'))) ?>" data-href="/contact"><?= __('Contact us') ?></a>
</section>