<!doctype html>
<html lang="<?= e(locale()) ?>" dir="<?= e(text_dir()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? config('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(asset('site.css')) ?>">
<script defer src="<?= e(asset('vendor/alpine.min.js')) ?>"></script>
</head>
<body>
<?php partial('partials/header') ?>
<main class="page"><?= $content ?></main>
<?php partial('partials/footer') ?>
</body>
</html>
