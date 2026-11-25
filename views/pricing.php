<?php layout('layouts/main', ['title' => __('Pricing')]) ?>

<section class="page-hero">
  <h1 data-title="Pricing"><?= __('Pricing') ?></h1>
  <p data-text="Pricing intro"><?= __('Simple, transparent pricing for teams of every size.') ?></p>
</section>

<section class="features">
  <div class="grid">
    <article class="card">
      <h3 data-title="Starter plan"><?= __('Starter') ?></h3>
      <p data-text="Starter price"><strong><?= __('Free') ?></strong></p>
      <p data-text="Starter description"><?= __('Perfect for trying Novel and small personal projects.') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Pro plan"><?= __('Pro') ?></h3>
      <p data-text="Pro price"><strong><?= __('$12 / month') ?></strong></p>
      <p data-text="Pro description"><?= __('For growing teams that need collaboration and faster workflows.') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Business plan"><?= __('Business') ?></h3>
      <p data-text="Business price"><strong><?= __('$29 / month') ?></strong></p>
      <p data-text="Business description"><?= __('Advanced controls, support, and room for your whole organization.') ?></p>
    </article>
  </div>
</section>

<section class="cta">
  <h2 data-title="Pricing CTA title"><?= __('Start building today') ?></h2>
  <p data-text="Pricing CTA text"><?= __('Pick a plan and launch your next page in minutes.') ?></p>
  <a class="btn primary" href="<?= e(url(locale() . '/contact')) ?>" data-href="/contact"><?= __('Contact us') ?></a>
</section>
