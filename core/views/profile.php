<?php partial('_head', ['title' => 'Profile', 'bodyClass' => 'admin profile']) ?>
<main class="wrap" x-data="profileEditor(<?= e(json_encode(['user' => $profile], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE)) ?>)" x-cloak>
  <div class="page-head">
    <div>
      <h1>Profile</h1>
      <p class="hint">Manage your account details. Leave the new password blank to keep your current password.</p>
    </div>
  </div>

  <form class="settings-form" @submit.prevent="save()">
    <section class="settings-card">
      <div class="settings-card-head">
        <h2>Account</h2>
        <p class="hint">Your username and email are used for signing in and account identification.</p>
      </div>
      <div class="settings-grid">
        <label>Username
          <input type="text" x-model="form.username" autocomplete="username" maxlength="40" required>
        </label>
        <label>Email <span class="hint" style="display:inline;margin:0">(optional)</span>
          <input type="email" x-model="form.email" autocomplete="email" placeholder="you@example.com">
        </label>
        <label>Role <span class="hint" style="display:inline;margin:0">(read-only)</span>
          <input type="text" :value="form.role" disabled>
        </label>
      </div>
    </section>

    <section class="settings-card">
      <div class="settings-card-head">
        <h2>Password</h2>
        <p class="hint">Set a new password only if you want to change it. Current password is required when changing your password.</p>
      </div>
      <div class="settings-grid">
        <label>New password
          <input type="password" x-model="form.password" autocomplete="new-password" minlength="8" placeholder="Leave blank to keep current password">
        </label>
        <label>Current password
          <input type="password" x-model="form.current_password" autocomplete="current-password" placeholder="Required when setting a new password">
        </label>
      </div>
    </section>

    <p class="err" x-show="err" x-text="err"></p>
    <div class="row" style="justify-content:flex-end">
      <button type="submit" class="primary" :disabled="saving" x-text="saving ? 'Saving…' : 'Save profile'"></button>
    </div>
  </form>
</main>
<?php partial('_foot', ['bodyClass' => 'admin profile']) ?>
