<?php
/**
 * PHPUnit bootstrap.
 *
 * - Unit tests: no PrestaShop needed, the module classes are loaded on their own.
 * - Integration tests: set PS_ROOT_DIR to the root of an installed PrestaShop where the module is installed.
 */

$ps_root_dir = getenv('PS_ROOT_DIR');

if ($ps_root_dir) {
    if (!is_file($ps_root_dir.'/config/config.inc.php')) {
        fwrite(STDERR, 'PS_ROOT_DIR does not point to a PrestaShop installation: '.$ps_root_dir.PHP_EOL);
        exit(1);
    }

    // PrestaShop reads these from the web server, give it sane values in CLI.
    $_SERVER['REQUEST_METHOD'] = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
    $_SERVER['REMOTE_ADDR'] = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

    require_once $ps_root_dir.'/config/config.inc.php';
} elseif (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '0.0.0-unit-tests');
}

require_once dirname(__DIR__).'/bootstrap/autoload.php';

define('LPS_TESTS_FIXTURES_DIR', __DIR__.'/fixtures');
