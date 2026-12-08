<?php
/**
 * Tests of the safe unserialize and the search & replace walker.
 *
 * @package PostMetaEAC_RotiStudio
 */

namespace RotiStudio\PostMetaEacRotistudio\Tests\Unit;

use RSPMEAC_Value_Replacer;

/**
 * RSPMEAC_Value_Replacer.
 */
final class ValueReplacerTest extends TestCase {

	public function test_plain_string_is_replaced() {
		$result = RSPMEAC_Value_Replacer::replace( 'hello world', 'hello', 'bye', false );

		$this->assertSame(
			array(
				'ok'      => true,
				'changed' => true,
				'value'   => 'bye world',
			),
			$result
		);
	}

	public function test_string_without_match_is_unchanged() {
		$result = RSPMEAC_Value_Replacer::replace( 'hello', 'xyz', 'bye', false );

		$this->assertTrue( $result['ok'] );
		$this->assertFalse( $result['changed'] );
		$this->assertSame( 'hello', $result['value'] );
	}

	public function test_array_values_are_replaced_but_keys_are_kept_without_key_mode() {
		$result = RSPMEAC_Value_Replacer::replace( array( 'hello' => 'hello', 'k' => array( 'hello' ) ), 'hello', 'bye', false );

		$this->assertSame( array( 'hello' => 'bye', 'k' => array( 'bye' ) ), $result['value'] );
	}

	public function test_array_keys_are_replaced_in_key_mode() {
		$result = RSPMEAC_Value_Replacer::replace( array( 'hello' => 'hello', 'k' => array( 'hello' ) ), 'hello', 'bye', true );

		$this->assertSame( array( 'bye' => 'bye', 'k' => array( 'bye' ) ), $result['value'] );
	}

	/**
	 * Arrays whose renamed keys would collide.
	 *
	 * @return array
	 */
	public function provide_key_collisions() {
		return array(
			'two keys become one'           => array( array( 'a' => 'x', 'b' => 'y' ), 'a', 'b' ),
			'renamed key becomes numeric 1' => array( array( '1' => 'x', 'a1' => 'y' ), 'a', '' ),
		);
	}

	/**
	 * A key collision skips the whole row instead of losing data.
	 *
	 * @dataProvider provide_key_collisions
	 *
	 * @param array  $value   Value.
	 * @param string $search  Search.
	 * @param string $replace Replace.
	 */
	public function test_key_collision_skips_the_row( $value, $search, $replace ) {
		$result = RSPMEAC_Value_Replacer::replace( $value, $search, $replace, true );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( $value, $result['value'] );
	}

	public function test_serialized_string_inside_is_rewritten_with_valid_lengths() {
		$result = RSPMEAC_Value_Replacer::replace( serialize( array( 'deep' => 'hello' ) ), 'hello', 'bye!', false );

		$this->assertTrue( $result['changed'] );
		$this->assertSame( 'a:1:{s:4:"deep";s:4:"bye!";}', $result['value'] );
		$this->assertSame( array( 'deep' => 'bye!' ), unserialize( $result['value'] ) );
	}

	public function test_object_skips_the_row() {
		$object = RSPMEAC_Value_Replacer::unserialize( 'O:8:"stdClass":1:{s:1:"a";s:5:"hello";}' );
		$result = RSPMEAC_Value_Replacer::replace( array( 'o' => $object['value'] ), 'hello', 'bye', false );

		$this->assertFalse( $result['ok'] );
	}

	public function test_unreadable_serialized_string_skips_the_row() {
		$result = RSPMEAC_Value_Replacer::replace( array( 'a:1:{s:1:"a";s:9:"short";}' ), 'short', 'long', false );

		$this->assertFalse( $result['ok'] );
	}

	public function test_too_deep_nesting_skips_the_row() {
		$value = 'x';
		for ( $i = 0; $i < 40; $i++ ) {
			$value = array( $value );
		}

		$this->assertFalse( RSPMEAC_Value_Replacer::replace( $value, 'x', 'y', false )['ok'] );
	}

	public function test_too_many_nodes_skip_the_row() {
		$value = array_fill( 0, RSPMEAC_Value_Replacer::MAX_NODES + 1, 'x' );

		$this->assertFalse( RSPMEAC_Value_Replacer::replace( $value, 'x', 'y', false )['ok'] );
	}

	public function test_too_many_bytes_skip_the_row() {
		$value = array( str_repeat( 'x', RSPMEAC_Value_Replacer::MAX_BYTES ), 'x' );

		$this->assertFalse( RSPMEAC_Value_Replacer::replace( $value, 'x', 'y', false )['ok'] );
	}

	public function test_non_string_scalars_are_never_replaced() {
		$this->assertSame( 42, RSPMEAC_Value_Replacer::replace( 42, '4', '5', false )['value'] );
		$this->assertNull( RSPMEAC_Value_Replacer::replace( null, 'a', 'b', false )['value'] );
	}

	/**
	 * Raw values and their unserialize result.
	 *
	 * @return array
	 */
	public function provide_unserialize() {
		return array(
			'plain text'          => array( 'plain', true, 'plain' ),
			'serialized false'    => array( 'b:0;', true, false ),
			'serialized array'    => array( 'a:2:{i:0;i:1;i:1;i:2;}', true, array( 1, 2 ) ),
			'wrong string length' => array( 'a:1:{s:1:"a";s:9:"short";}', false, false ),
		);
	}

	/**
	 * Unserialize keeps plain text and reports unreadable payloads.
	 *
	 * @dataProvider provide_unserialize
	 *
	 * @param string $raw      Raw value.
	 * @param bool   $ok       Expected ok flag.
	 * @param mixed  $expected Expected value.
	 */
	public function test_unserialize( $raw, $ok, $expected ) {
		$result = RSPMEAC_Value_Replacer::unserialize( $raw );

		$this->assertSame( $ok, $result['ok'] );
		$this->assertSame( $expected, $result['value'] );
	}

	public function test_unserialize_never_instantiates_classes() {
		$result = RSPMEAC_Value_Replacer::unserialize( 'O:8:"stdClass":0:{}' );

		$this->assertInstanceOf( '__PHP_Incomplete_Class', $result['value'] );
	}
}
