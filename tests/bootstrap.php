<?php

require dirname(__DIR__, 3).'/vendor/autoload.php';

$packageAutoload = dirname(__DIR__).'/vendor/autoload.php';

if (is_file($packageAutoload)) {
    require $packageAutoload;
}
