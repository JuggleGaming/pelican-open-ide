<?php

use Composer\Autoload\ClassLoader;

/** @var ClassLoader $loader */
$loader = require dirname(__DIR__, 3) . '/vendor/autoload.php';
$loader->addPsr4('JuggleGaming\\OpenInIde\\', dirname(__DIR__) . '/src');
$loader->addPsr4('JuggleGaming\\OpenInIde\\Tests\\', __DIR__);
