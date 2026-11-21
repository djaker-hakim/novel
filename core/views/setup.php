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
      <h1>Create first account</h1>
      <p>This account is a designer. Add editors later.</p>
    </div>
    <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="<?= e(url('admin/setup')) ?>">
      <?= csrf_field() ?>
      <label><span>Username</span><input name="username" autocomplete="username" required autofocus></label>
      <label><span>Password (8+ characters)</span><input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
      <label><span>Repeat password</span><input type="password" name="password2" autocomplete="new-password" minlength="8" required></label>
      <button type="submit" class="login-submit">Create account</button>
    </form>
    <div class="login-foot">First-run setup · authorized users only</div>
  </div>
</body>
</html>