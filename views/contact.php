<?php layout('layouts/main', ['title' => __('Contact')]) ?>
<h1 data-title="Contact"><?= __('Contact') ?></h1>
<?php if ($sent): ?>
  <p class="ok" data-text="Thanks, we got your message"><?= __('Thanks, we got your message') ?></p>
<?php else: ?>
  <p data-text="Contact intro"><?= __('Contact intro') ?></p>
  <form method="post">
    <?= csrf_field() ?>
    <label><span><?= __('Your name') ?></span>
      <input name="name" required>
    </label>
    <label><span><?= __('Your email') ?></span>
      <input name="email" type="email" required>
    </label>
    <label><span><?= __('Your message') ?></span>
      <textarea name="message" required></textarea>
    </label>
    <button type="submit"><?= __('Send') ?></button>
  </form>
<?php endif ?>