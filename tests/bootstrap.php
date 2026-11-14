<?php
/**
 * PHPUnit bootstrap.
 *
 * The unit tests run without WordPress: Brain Monkey provides the hook API and
 * each test stubs the WordPress functions it needs (see tests/Unit/TestCase.php).
 *
 * @package PostMetaEAC_RotiStudio
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'RSPMEAC_TESTS_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'RSPMEAC_TESTS_PLUGIN_URL', 'https://example.test/wp-content/plugins/' . basename( dirname( __DIR__ ) ) . '/' );

require_once RSPMEAC_TESTS_PLUGIN_DIR . 'vendor/autoload.php';
require_once RSPMEAC_TESTS_PLUGIN_DIR . 'vendor/brain/monkey/inc/patchwork-loader.php';
require_once RSPMEAC_TESTS_PLUGIN_DIR . 'vendor/brain/monkey/inc/wp-hook-functions.php';
require_once RSPMEAC_TESTS_PLUGIN_DIR . 'vendor/brain/monkey/inc/wp-helper-functions.php';
require_once __DIR__ . '/Stubs/wp-functions.php';
require_once __DIR__ . '/Stubs/class-wp-error.php';
require_once __DIR__ . '/Stubs/class-fake-wpdb.php';
require_once __DIR__ . '/Stubs/class-wp-rest.php';

require_once RSPMEAC_TESTS_PLUGIN_DIR . 'post-meta-eac-rotistudio.php';
rspmeac_load_services();
