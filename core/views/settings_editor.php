<?php partial('_head', ['title' => 'Settings', 'bodyClass' => 'admin settings']) ?>
<main class="wrap" x-data="settingsEditor(<?= e(json_encode(['settings' => $settings], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-init="init()" x-cloak>
  <div class="page-head">
    <div>
      <h1>Settings</h1>
      <p class="hint">Manage application configuration. Changes are saved to <code>storage/app.json</code> and override <code>config.php</code> defaults.</p>
    </div>
  </div>

  <form class="settings-form" @submit.prevent="save()">
    <section class="settings-card">
      <div class="settings-card-head">
        <h2>General</h2>
        <p class="hint">Basic application identity.</p>
      </div>
      <div class="settings-grid">
        <label>App name
          <input type="text" x-model="form.app_name" maxlength="80" required>
        </label>
        <label>Database name <span class="hint" style="display:inline;margin:0">(read-only)</span>
          <input type="text" :value="form.db_name" disabled>
          <span class="hint">Managed during setup. Changing it requires manual migration.</span>
        </label>
      </div>
    </section>

    <section class="settings-card">
      <div class="settings-card-head">
        <h2>Localization</h2>
        <p class="hint">Language codes affect routes, language files, and editor behavior.</p>
      </div>
      <div class="settings-grid">
        <label>Languages
          <input type="text" x-model="form.langs" placeholder="en, fr, ar">
          <span class="hint">Comma or space separated codes. Example: <code>en, fr, ar</code></span>
        </label>
        <label>Default language
          <input type="text" x-model="form.default_lang" placeholder="en">
          <span class="hint">Must be one of the configured languages.</span>
        </label>
        <label>RTL languages
          <input type="text" x-model="form.rtl" placeholder="ar, he, fa, ur">
          <span class="hint">Comma or space separated codes that use right-to-left direction.</span>
        </label>
      </div>
    </section>

    <section class="settings-card">
      <div class="settings-card-head">
        <h2>Uploads &amp; backups</h2>
        <p class="hint">Limits for media uploads and file backup retention.</p>
      </div>
      <div class="settings-grid">
        <label>Upload max size (MB)
          <input type="number" min="0.1" max="100" step="0.1" x-model.number="form.upload_max_mb">
        </label>
        <label>Upload max width (px)
          <input type="number" min="100" max="10000" step="1" x-model.number="form.upload_width">
          <span class="hint">Images wider than this are scaled down when GD is available.</span>
        </label>
        <label>Backups per file
          <input type="number" min="1" max="200" step="1" x-model.number="form.backups">
        </label>
        <label>Rows per page
          <input type="number" min="1" max="500" step="1" x-model.number="form.per_page">
          <span class="hint">Used by paginated admin lists such as the language editor.</span>
        </label>
      </div>
    </section>

    <section class="settings-card">
      <div class="settings-card-head">
        <h2>Developer</h2>
        <p class="hint">Use with care in production.</p>
      </div>
      <div class="settings-grid">
        <label class="settings-check">
          <input type="checkbox" x-model="form.debug">
          <span>
            <strong>Debug mode</strong>
            <span class="hint">Show detailed error messages. Disable in production.</span>
          </span>
        </label>
      </div>
    </section>

    <p class="err" x-show="error" x-text="error"></p>

    <div class="row" style="justify-content:flex-end">
      <button type="button" class="primary" @click="save()" :disabled="saving" x-text="saving ? 'Saving…' : 'Save settings'"></button>
    </div>
  </form>
</main>
<?php partial('_foot', ['bodyClass' => 'admin settings']) ?>
