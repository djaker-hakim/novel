<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>First setup · <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body class="login-page">
  <div class="login-card">
    <div class="login-brand">
      <div class="logo"><?= e(strtoupper(substr(config('app_name'), 0, 1))) ?></div>
      <h1>Welcome to <?= e(config('app_name')) ?></h1>
      <p>Create your admin account to get started</p>
    </div>
    <?php if (!empty($error)): ?><p class="err"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="<?= e(url('admin/setup')) ?>">
      <?= csrf_field() ?>
      <label><span>Username</span><input name="username" value="<?= e((string) ($username ?? '')) ?>" autocomplete="username" required autofocus></label>
      <label><span>Password (8+ characters)</span><input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
      <label><span>Repeat password</span><input type="password" name="password2" autocomplete="new-password" minlength="8" required></label>
      <label><span>Database name</span><input name="db_name" value="<?= e((string) ($db_name ?? config('db_name', 'novel'))) ?>" pattern="[A-Za-z_][A-Za-z0-9_]*" required></label>
      <label style="display:flex;gap:.6rem;align-items:flex-start;font-weight:500;color:#334155;margin-bottom:1rem;">
        <input type="checkbox" name="demo" value="1" <?= !empty($demo) ? 'checked' : '' ?> style="width:auto;margin-top:.2rem;box-shadow:none;">
        <span style="display:block;">
          <strong style="display:block;font-size:.85rem;color:#0f172a;">Install demo data</strong>
          <small style="display:block;font-weight:400;color:var(--muted);margin-top:.15rem;">Add sample pages so you can explore the CMS.</small>
        </span>
      </label>
      <button type="submit" class="login-submit">Create account</button>
    </form>
    <div class="login-foot">First-run setup · authorized users only</div>
  </div>
</body>
</html>