```php
<?php
require_once __DIR__ . '/dashboard.php';

$user = current_user();

if (!$user) {
    header('Location: index.php?page=login');
    exit;
}

$rpsRows = list_rps($user);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard RPS</title>
    <link rel="stylesheet" href="dashboard.css">
</head>
<body>
    <main class="rps-page">
        <?php render_rps_dashboard($user, $rpsRows); ?>
    </main>
</body>
</html>
```