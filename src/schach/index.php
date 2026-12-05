<?php
declare(strict_types=1);

use Schach\{Config, Maintenance, Version};

require __DIR__ . '/_intern/app/bootstrap.php';

if (Maintenance::active()) {
    Maintenance::renderPage();
    exit;
}
if (!Config::exists()) {
    header('Location: install/', true, 302);
    exit;
}

// Ab Version 0.2 liefert der Build hier die Spiel-Oberfläche (app.html) aus.
$app = __DIR__ . '/app.html';
if (is_file($app)) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    readfile($app);
    exit;
}

header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Schach</title>
    <style>
        body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f4f1ea;color:#222}
        main{text-align:center;padding:2rem}h1{font-size:2rem;margin:.2em 0}.figur{font-size:4rem}
    </style>
</head>
<body>
<main>
    <div class="figur" aria-hidden="true">&#9822;</div>
    <h1>Schach</h1>
    <p>Hier entsteht eine Plattform zum Spielen gegen den Computer, zur Partieanalyse und zum Eröffnungstraining.</p>
    <p><small>Version <?= e(Version::current()) ?></small></p>
</main>
</body>
</html>
