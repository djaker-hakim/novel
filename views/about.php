<?php layout('layouts/main', ['title' => __('About us')]) ?>
<section>
  <h1 data-text="About us"><?= __('About us') ?></h1>
  <div data-rich="About body"><?= __('About body') ?></div>
  <p><small data-text="Updated in :year"><?= __('Updated in :year', ['year' => $year]) ?></small></p>
</section>
