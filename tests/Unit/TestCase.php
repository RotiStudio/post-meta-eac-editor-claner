<?php
/**
 * Base test case with the Brain Monkey lifecycle.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use Brain\Monkey;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use RotiStudio\PostMetaEacRotistudio\Tests\Stubs\Fake_Wpdb;

/**
 * Sets up and tears down Brain Monkey around every test, so WordPress
 * functions can be stubbed without loading WordPress.
 */
abstract class TestCase extends PHPUnitTestCase {

	/**
	 * Sets up Brain Monkey.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Monkey\Functions\stubTranslationFunctions();
		Monkey\Functions\when( 'wp_generate_password' )->justReturn( 'abcdefghijkl' );
		Monkey\Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		$this->reset_static( 'RSPMEAC_Lock', 'held', array() );
		$this->reset_static( 'RSPMEAC_Lock', 'shutdown_registered', true );
		$this->reset_static( 'RSPMEAC_Sources', 'map', null );
		$this->reset_static( 'RSPMEAC_Sources', 'resolved', array() );
		$this->reset_static( 'RSPMEAC_Meta_Query', 'field_search_wait', 10.0 );
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * Sets a private static property of a plugin class.
	 *
	 * @param string $class_name Class name.
	 * @param string $property   Property name.
	 * @param mixed  $value      New value.
	 * @return void
	 */
	protected function reset_static( $class_name, $property, $value ) {
		$reflection = new \ReflectionProperty( $class_name, $property );
		if ( PHP_VERSION_ID < 80100 ) {
			// Needed for private properties before PHP 8.1 (deprecated since 8.5).
			$reflection->setAccessible( true );
		}
		$reflection->setValue( null, $value );
	}

	/**
	 * Installs a fresh in-memory $wpdb.
	 *
	 * @return Fake_Wpdb
	 */
	protected function fake_wpdb() {
		$GLOBALS['wpdb'] = new Fake_Wpdb();

		return $GLOBALS['wpdb'];
	}

	/**
	 * Tears down Brain Monkey.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		// Mockery expectations (Functions\expect()) count as assertions.
		$this->addToAssertionCount( \Mockery::getContainer()->mockery_getExpectationCount() );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Makes get_option() return the given values, and the default for any other option.
	 *
	 * @param array<string, mixed> $options Option values keyed by name.
	 * @return void
	 */
	protected function set_options( array $options ) {
		Monkey\Functions\when( 'get_option' )->alias(
			static function ( $name, $fallback = false ) use ( $options ) {
				return array_key_exists( $name, $options ) ? $options[ $name ] : $fallback;
			}
		);
	}
}
