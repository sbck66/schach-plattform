<?php
declare(strict_types=1);

use Schach\{Http, Maintenance, Version};

require __DIR__ . '/../_intern/app/bootstrap.php';

Http::json([
    'app' => SCHACH_APP_ID,
    'version' => Version::current(),
    'maintenance' => Maintenance::active(),
]);
