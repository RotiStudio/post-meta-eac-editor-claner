<?php
/**
 * Minimal stand-ins for the REST API classes.
 *
 * @package PostMetaEAC_RotiStudio
 */

/**
 * WP_REST_Server stand-in: the method constants.
 */
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}

/**
 * WP_REST_Request stand-in: parameters and headers.
 */
class WP_REST_Request implements ArrayAccess {

	/**
	 * Parameters.
	 *
	 * @var array
	 */
	private $params;

	/**
	 * Headers (lower-case names).
	 *
	 * @var array
	 */
	private $headers;

	/**
	 * Constructor.
	 *
	 * @param array $params  Parameters.
	 * @param array $headers Headers.
	 */
	public function __construct( array $params = array(), array $headers = array() ) {
		$this->params  = $params;
		$this->headers = array_change_key_case( $headers );
	}

	/**
	 * Header value.
	 *
	 * @param string $name Header name.
	 * @return string|null
	 */
	public function get_header( $name ) {
		$name = strtolower( $name );
		return isset( $this->headers[ $name ] ) ? $this->headers[ $name ] : null;
	}

	/**
	 * Parameter value.
	 *
	 * @param string $name Parameter name.
	 * @return mixed
	 */
	public function get_param( $name ) {
		return isset( $this->params[ $name ] ) ? $this->params[ $name ] : null;
	}

	/**
	 * ArrayAccess.
	 *
	 * @param mixed $offset Offset.
	 * @return bool
	 */
	#[\ReturnTypeWillChange]
	public function offsetExists( $offset ) {
		return isset( $this->params[ $offset ] );
	}

	/**
	 * ArrayAccess.
	 *
	 * @param mixed $offset Offset.
	 * @return mixed
	 */
	#[\ReturnTypeWillChange]
	public function offsetGet( $offset ) {
		return $this->get_param( $offset );
	}

	/**
	 * ArrayAccess.
	 *
	 * @param mixed $offset Offset.
	 * @param mixed $value  Value.
	 * @return void
	 */
	#[\ReturnTypeWillChange]
	public function offsetSet( $offset, $value ) {
		$this->params[ $offset ] = $value;
	}

	/**
	 * ArrayAccess.
	 *
	 * @param mixed $offset Offset.
	 * @return void
	 */
	#[\ReturnTypeWillChange]
	public function offsetUnset( $offset ) {
		unset( $this->params[ $offset ] );
	}
}
