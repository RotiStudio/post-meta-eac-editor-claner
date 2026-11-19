<?php
/**
 * RS Sitekit: registers the kit stylesheets and prints the inline data a React admin page needs.
 *
 * This file is part of the kit that is copied into every RotiStudio plugin. Do not edit the copies in other
 * plugins; change the source in RS Sitekit and sync it.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Kit helpers: stylesheet registration, inline strings and the admin page root.
 */
class RSPMEAC_Kit {

	/**
	 * Kit version (the RS Sitekit plugin version it comes from).
	 *
	 * @var string
	 */
	const VERSION = '0.3.3';

	/**
	 * Kit stylesheets and their kit dependencies. Every part depends on `tokens`.
	 *
	 * @var array<string, array<int, string>>
	 */
	const PARTS = array(
		'tokens'  => array(),
		'base'    => array( 'tokens' ),
		'layout'  => array( 'tokens' ),
		'buttons' => array( 'tokens' ),
		'forms'   => array( 'tokens' ),
		'table'   => array( 'tokens' ),
		'notices' => array( 'tokens' ),
		'badges'  => array( 'tokens' ),
		'tabs'    => array( 'tokens' ),
		'pro'     => array( 'tokens', 'badges' ),
		'license' => array( 'tokens', 'badges' ),
	);

	/**
	 * Registers every kit stylesheet under the plugin's own handle prefix.
	 *
	 * Handles are prefixed per plugin, so two plugins with different kit versions never share a handle.
	 *
	 * @param string $handle_prefix Plugin handle prefix, for example `post-meta-eac-rotistudio`.
	 * @param string $kit_url       URL of the plugin's `kit/` folder, with a trailing slash.
	 * @return void
	 */
	public static function register_styles( $handle_prefix, $kit_url ) {
		$rspmeac_suffix = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '.css' : '.min.css';

		foreach ( self::PARTS as $rspmeac_part => $rspmeac_deps ) {
			$rspmeac_handles = array( 'wp-components' );
			foreach ( $rspmeac_deps as $rspmeac_dep ) {
				$rspmeac_handles[] = self::handle( $handle_prefix, $rspmeac_dep );
			}

			wp_register_style(
				self::handle( $handle_prefix, $rspmeac_part ),
				$kit_url . 'css/rsk-' . $rspmeac_part . $rspmeac_suffix,
				$rspmeac_handles,
				self::VERSION
			);
		}
	}

	/**
	 * Enqueues the given kit stylesheets; their dependencies load automatically.
	 *
	 * @param string             $handle_prefix Plugin handle prefix used in register_styles().
	 * @param array<int, string> $parts         Part names from self::PARTS, for example `array( 'layout', 'forms' )`.
	 * @return void
	 */
	public static function enqueue_styles( $handle_prefix, array $parts ) {
		foreach ( $parts as $rspmeac_part ) {
			if ( isset( self::PARTS[ $rspmeac_part ] ) ) {
				wp_enqueue_style( self::handle( $handle_prefix, $rspmeac_part ) );
			}
		}
	}

	/**
	 * Loads the classic editor (TinyMCE and Quicktags) for the ClassicEditor component.
	 *
	 * @return void
	 */
	public static function enqueue_editor() {
		wp_enqueue_editor();
	}

	/**
	 * Loads the WordPress Media Library (the media frame) for the MediaField component.
	 *
	 * @return void
	 */
	public static function enqueue_media() {
		wp_enqueue_media();
	}

	/**
	 * Prints a JavaScript object right before the script (translated strings or page data).
	 *
	 * Translatable text is translated in PHP and handed to the script this way; the script never translates.
	 * `<`, `>` and `&` are encoded, so text from the database (titles, names) can never end the script block.
	 *
	 * @param string               $script_handle Script handle the object belongs to.
	 * @param string               $object_name   Global variable name, prefixed (for example `rsSitekitI18n`).
	 * @param array<string, mixed> $data          Data to print.
	 * @return void
	 */
	public static function add_inline_object( $script_handle, $object_name, array $data ) {
		if ( ! preg_match( '/^[A-Za-z_$][A-Za-z0-9_$]*$/', $object_name ) ) {
			_doing_it_wrong( __METHOD__, esc_html( 'The object name must be a valid JavaScript identifier.' ), '0.1.1' );
			return;
		}

		wp_add_inline_script(
			$script_handle,
			'var ' . $object_name . ' = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';',
			'before'
		);
	}

	/**
	 * Upload limits for the kit's file fields (FileField, DropZoneUpload, MediaField), passed to the script in the
	 * page data.
	 *
	 * By default the hosting's upload limit (`wp_max_upload_size()`) and every file type WordPress allows. A plugin
	 * narrows them per field; a size above the hosting limit is ignored. Files that go to WordPress (Media Library,
	 * validate_upload()) must also be a type WordPress allows; a file only read in the browser (an import) need not.
	 *
	 * @param array<string, mixed> $limits {
	 *     Optional. Narrower limits.
	 *
	 *     @type int      $max_size   Size limit in bytes.
	 *     @type string[] $types      Allowed extensions without the dot, for example `array( 'jpg', 'png' )`.
	 *     @type int      $min_width  Smallest image width in pixels.
	 *     @type int      $min_height Smallest image height in pixels.
	 *     @type int      $max_width  Largest image width in pixels.
	 *     @type int      $max_height Largest image height in pixels.
	 * }
	 * @return array<string, mixed> Limits for the script: `maxSize`, `types`, `minWidth`, `minHeight`, `maxWidth`,
	 *                              `maxHeight` (0 or an empty list: no extra limit).
	 */
	public static function upload_limits( array $limits = array() ) {
		$rspmeac_hosting_limit = (int) wp_max_upload_size();
		$rspmeac_size          = isset( $limits['max_size'] ) ? absint( $limits['max_size'] ) : 0;
		if ( ! $rspmeac_size || ( $rspmeac_hosting_limit && $rspmeac_size > $rspmeac_hosting_limit ) ) {
			$rspmeac_size = $rspmeac_hosting_limit;
		}

		$rspmeac_types = array();
		if ( ! empty( $limits['types'] ) && is_array( $limits['types'] ) ) {
			foreach ( $limits['types'] as $rspmeac_type ) {
				$rspmeac_type = strtolower( ltrim( sanitize_key( (string) $rspmeac_type ), '.' ) );
				if ( '' !== $rspmeac_type ) {
					$rspmeac_types[] = $rspmeac_type;
				}
			}
			$rspmeac_types = array_values( array_unique( $rspmeac_types ) );
		}

		return array(
			'maxSize'   => $rspmeac_size,
			'types'     => $rspmeac_types,
			'minWidth'  => isset( $limits['min_width'] ) ? absint( $limits['min_width'] ) : 0,
			'minHeight' => isset( $limits['min_height'] ) ? absint( $limits['min_height'] ) : 0,
			'maxWidth'  => isset( $limits['max_width'] ) ? absint( $limits['max_width'] ) : 0,
			'maxHeight' => isset( $limits['max_height'] ) ? absint( $limits['max_height'] ) : 0,
		);
	}

	/**
	 * Checks an uploaded file on the server against limits from upload_limits(), for a plugin's own upload route
	 * (the browser checks are only a convenience). Call it after the capability and nonce checks, before the file
	 * is moved or read.
	 *
	 * @param array<string, mixed> $file   One uploaded file (`$_FILES['field']` or an entry of
	 *                                     `WP_REST_Request::get_file_params()`): `name`, `tmp_name`, `size`, `error`.
	 * @param array<string, mixed> $limits Limits from upload_limits().
	 * @return true|WP_Error True when the file is allowed.
	 */
	public static function validate_upload( array $file, array $limits ) {
		$rspmeac_name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		$rspmeac_path = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';

		if ( ! empty( $file['error'] ) || '' === $rspmeac_path || ! is_uploaded_file( $rspmeac_path ) ) {
			return new WP_Error( 'rsk_upload_failed', __( 'The file could not be uploaded. Try again.', 'post-meta-eac-rotistudio' ) );
		}

		$rspmeac_size = (int) filesize( $rspmeac_path );
		if ( ! empty( $limits['maxSize'] ) && $rspmeac_size > (int) $limits['maxSize'] ) {
			return new WP_Error(
				'rsk_upload_too_large',
				/* translators: %s: size limit, for example "2 MB". */
				sprintf( __( 'The file is larger than the %s limit.', 'post-meta-eac-rotistudio' ), size_format( (int) $limits['maxSize'] ) )
			);
		}

		$rspmeac_check = wp_check_filetype_and_ext( $rspmeac_path, $rspmeac_name );
		$rspmeac_ext   = $rspmeac_check['ext'] ? strtolower( (string) $rspmeac_check['ext'] ) : '';
		if ( '' === $rspmeac_ext || ( ! empty( $limits['types'] ) && ! in_array( $rspmeac_ext, (array) $limits['types'], true ) ) ) {
			return new WP_Error( 'rsk_upload_type', __( 'This file type is not allowed here.', 'post-meta-eac-rotistudio' ) );
		}

		$rspmeac_dimensions = array( 'minWidth', 'minHeight', 'maxWidth', 'maxHeight' );
		$rspmeac_has_limit  = false;
		foreach ( $rspmeac_dimensions as $rspmeac_key ) {
			$rspmeac_has_limit = $rspmeac_has_limit || ! empty( $limits[ $rspmeac_key ] );
		}
		if ( $rspmeac_has_limit && 0 === strpos( (string) $rspmeac_check['type'], 'image/' ) ) {
			$rspmeac_image = wp_getimagesize( $rspmeac_path );
			if ( ! $rspmeac_image ) {
				return new WP_Error( 'rsk_upload_type', __( 'This file type is not allowed here.', 'post-meta-eac-rotistudio' ) );
			}
			list( $rspmeac_width, $rspmeac_height ) = $rspmeac_image;
			if ( ( ! empty( $limits['minWidth'] ) && $rspmeac_width < $limits['minWidth'] ) || ( ! empty( $limits['minHeight'] ) && $rspmeac_height < $limits['minHeight'] ) ) {
				return new WP_Error(
					'rsk_upload_too_small',
					/* translators: 1: smallest width, 2: smallest height, in pixels. */
					sprintf( __( 'The image must be at least %1$s × %2$s pixels.', 'post-meta-eac-rotistudio' ), number_format_i18n( (int) $limits['minWidth'] ), number_format_i18n( (int) $limits['minHeight'] ) )
				);
			}
			if ( ( ! empty( $limits['maxWidth'] ) && $rspmeac_width > $limits['maxWidth'] ) || ( ! empty( $limits['maxHeight'] ) && $rspmeac_height > $limits['maxHeight'] ) ) {
				return new WP_Error(
					'rsk_upload_too_big',
					/* translators: 1: largest width, 2: largest height, in pixels. */
					sprintf( __( 'The image must be at most %1$s × %2$s pixels.', 'post-meta-eac-rotistudio' ), number_format_i18n( (int) $limits['maxWidth'] ), number_format_i18n( (int) $limits['maxHeight'] ) )
				);
			}
		}

		return true;
	}

	/**
	 * The Dashicons the kit components draw (KitIcon).
	 */
	const ICONS = array( 'warning', 'lock', 'info-outline', 'yes-alt', 'no-alt', 'trash', 'plus-alt2', 'filter', 'media-default', 'upload', 'arrow-up-alt2', 'arrow-down-alt2', 'arrow-left-alt2', 'arrow-right-alt2' );

	/**
	 * The WordPress 7.2+ admin icons that replace Dashicons, for KitIcon (setKitIcons() in JavaScript).
	 *
	 * On WordPress 7.2 and later every Dashicon name that core maps to a
	 * `core-admin` icon gets that icon's SVG markup; before 7.2 the result is
	 * empty and the kit keeps drawing Dashicons. $replacements gives another
	 * icon for a Dashicon on 7.2+ only: a registered icon name (for example
	 * `editor-removeformatting` => `core-admin/brush`), or the SVG markup of an
	 * icon core has only in JavaScript (@wordpress/icons), kept in the plugin.
	 *
	 * @param array<int, string>    $dashicons    Dashicon names the plugin's own screens use (without `dashicons-`).
	 * @param array<string, string> $replacements Dashicon name => namespaced icon name or `<svg …>` markup.
	 * @return array<string, string> Dashicon name => SVG markup.
	 */
	public static function icons( array $dashicons = array(), array $replacements = array() ) {
		if ( ! function_exists( 'wp_get_icon' ) || ! class_exists( 'WP_Icons_Registry' ) || ! method_exists( 'WP_Icons_Registry', 'get_admin_icon_name_for_dashicon' ) ) {
			return array();
		}

		$rspmeac_registry = WP_Icons_Registry::get_instance();
		$rspmeac_icons    = array();
		foreach ( array_unique( array_merge( self::ICONS, $dashicons, array_keys( $replacements ) ) ) as $rspmeac_dashicon ) {
			$rspmeac_name = isset( $replacements[ $rspmeac_dashicon ] )
				? $replacements[ $rspmeac_dashicon ]
				: $rspmeac_registry->get_admin_icon_name_for_dashicon( 'dashicons-' . $rspmeac_dashicon );
			if ( ! is_string( $rspmeac_name ) || '' === $rspmeac_name ) {
				continue;
			}
			$rspmeac_svg = 0 === strpos( trim( $rspmeac_name ), '<svg' )
				? trim( $rspmeac_name )
				: trim( (string) wp_get_icon( $rspmeac_name, array( 'size' => null ) ) );
			if ( 0 === strpos( $rspmeac_svg, '<svg' ) ) {
				$rspmeac_icons[ $rspmeac_dashicon ] = $rspmeac_svg;
			}
		}

		return $rspmeac_icons;
	}

	/**
	 * Renders the admin page root the React app mounts into.
	 *
	 * Full width: every plugin that uses the kit saves the full-width setting (FluidWidthToggle) as a plugin option
	 * (`<prefix>_fluid_width`, the same for every user) and passes it as `$is_fluid` on EVERY page of the plugin.
	 *
	 * @param string $root_id      Element ID of the root.
	 * @param string $page_title   Page title for screen readers (and as the WordPress notice anchor).
	 * @param string $loading_text Text shown until the app has loaded.
	 * @param bool   $is_fluid     The saved full-width setting: the page fills the screen (`rsk-app--fluid`).
	 * @return void
	 */
	public static function render_root( $root_id, $page_title, $loading_text, $is_fluid = false ) {
		printf(
			'<div class="wrap rsk-wrap"><h1 class="screen-reader-text">%1$s</h1><div id="%2$s" class="%3$s">%4$s</div></div>',
			esc_html( $page_title ),
			esc_attr( $root_id ),
			$is_fluid ? 'rsk-app rsk-app--fluid' : 'rsk-app',
			esc_html( $loading_text )
		);
	}

	/**
	 * Builds the handle of a kit stylesheet.
	 *
	 * @param string $handle_prefix Plugin handle prefix.
	 * @param string $part          Part name.
	 * @return string Style handle.
	 */
	private static function handle( $handle_prefix, $part ) {
		return $handle_prefix . '-kit-' . $part;
	}
}
