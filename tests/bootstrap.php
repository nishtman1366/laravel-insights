<?php

$hostAutoload = dirname(__DIR__, 3).'/vendor/autoload.php';

if (is_file($hostAutoload)) {
    require $hostAutoload;
}

// The host autoloader supplies Laravel Foundation and Config for integration
// tests, but its classmap may contain an older installed package copy. Register
// this checkout's namespaces with precedence so tests exercise package source.
$packageLoader = new \Composer\Autoload\ClassLoader();
$packageLoader->addPsr4('Nishtman\\LaravelInsights\\', dirname(__DIR__).'/src');
$packageLoader->addPsr4('Nishtman\\LaravelInsights\\Tests\\', __DIR__);
$packageLoader->register(true);
