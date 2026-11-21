<?php layout('layouts/main', ['title' => __('Contact')]) ?>
<section>
  <h1 data-text="Contact"><?= __('Contact') ?></h1>
  <?php if ($sent): ?>
    <p class="ok" data-text="Thanks, we got your message"><?= __('Thanks, we got your message') ?></p>
  <?php else: ?>
  <form method="post" action="<?= e(url(locale() . '/contact')) ?>" class="form">
    <?= csrf_field() ?>
    <label><span data-text="Your name"><?= __('Your name') ?></span>
      <input name="name" required></label>
    <label><span data-text="Your message"><?= __('Your message') ?></span>
      <textarea name="message" rows="5" required></textarea></label>
    <button type="submit" data-text="Send"><?= __('Send') ?></button>
  </form>
  <?php endif ?>
</section>
