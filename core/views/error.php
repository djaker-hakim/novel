<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= (int) $status ?> · <?= e(config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('admin/admin.css')) ?>">
</head>
<body>
<main class="narrow">
  <h1><?= (int) $status ?></h1>
  <p><?= e($message) ?></p>
  <p><a href="<?= e(url('')) ?>">Back to the home page</a></p>
</main>
</body>
</html>
