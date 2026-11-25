<?php layout('layouts/main', ['title' => __('Services')]) ?>

<section class="page-hero">
  <h1 data-title="Services"><?= __('Services') ?></h1>
  <p data-text="Services intro"><?= __('Everything you need to publish and manage content with confidence.') ?></p>
</section>

<section class="content">
  <div class="grid">
    <article class="card">
      <h3 data-title="Service one title"><?= __('Content editing') ?></h3>
      <p data-text="Service one text"><?= __('Edit text, images, and links visually right on the page.') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Service two title"><?= __('Multilingual sites') ?></h3>
      <p data-text="Service two text"><?= __('Manage translations and localized routes from one place.') ?></p>
    </article>
    <article class="card">
      <h3 data-title="Service three title"><?= __('Custom pages') ?></h3>
      <p data-text="Service three text"><?= __('Create dynamic CMS pages with scripts and templates.') ?></p>
    </article>
  </div>
</section>
