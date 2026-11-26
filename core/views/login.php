<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Sign in · <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body class="login-page">
  <div class="login-card">
    <div class="login-brand">
      <div class="logo"><?= e(strtoupper(substr(config('app_name'), 0, 1))) ?></div>
      <h1>Welcome back</h1>
      <p>Sign in to manage <?= e(config('app_name')) ?></p>
    </div>
    <?php if ($error): ?><p class="err"><?= e($error) ?></p><?php endif ?>
    <form method="post" action="<?= e(url('admin/login')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="next" value="<?= e($next) ?>">
      <label><span>Username or email</span><input name="username" autocomplete="username" required autofocus></label>
      <label><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
      <button type="submit" class="login-submit">Sign in</button>
    </form>
    <div class="login-foot">Protected area · authorized users only</div>
  </div>
</body>
</html>