<?php

declare(strict_types=1);

if (! defined('AAUTH_VERSION')) {
    define('AAUTH_VERSION', '0.3.0');
}

if (! defined('AAUTH_WEIBO_PATH')) {
    define('AAUTH_WEIBO_PATH', dirname(__DIR__) . '/');
}

$coreDir = dirname(__DIR__) . '/../aauth';

require_once $coreDir . '/vendor/autoload.php';
require_once $coreDir . '/tests/wp-stubs.php';
require_once $coreDir . '/tests/Social/FakeSocialWpdb.php';
require_once __DIR__ . '/FakeHttpClient.php';

spl_autoload_register(
    static function (string $class): void {
        $prefix = 'AAuthWeibo\\';

        if (! str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relative) . '.php';

        if (is_readable($file)) {
            require $file;
        }
    }
);

\AAuth\Social\CoreApi::registerSchema(\AAuthWeibo\Plugin::definitions());
