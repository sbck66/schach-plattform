<?php
declare(strict_types=1);

use Schach\{Auth, Http, Maintenance, Version};

require __DIR__ . '/../_intern/app/bootstrap.php';

Auth::requireApi();

Http::json([
    'app' => SCHACH_APP_ID,
    'version' => Version::current(),
    'maintenance' => Maintenance::active(),
]);
