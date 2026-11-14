<?php
/**
 * Admin page of the plugin: menu, assets and the React app root.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's admin page (Tools > Post Meta EAC), a React app built from RS Sitekit.
 *
 * One page with tabs (?tab=dashboard|settings|help); the app switches tabs
 * without reloading. The Post Meta table tab still renders the PHP table
 * (admin/page-dashboard.php) until it is rebuilt in React.
 *
 * @internal
 */
final class RSPMEAC_Admin {

	/**
	 * Page slug.
	 */
	const PAGE_SLUG = 'rspmeac-main';

	/**
	 * Hook suffix of the page.
	 */
	const HOOK_SUFFIX = 'tools_page_rspmeac-main';

	/**
	 * Script and style handle prefix.
	 */
	const HANDLE = 'post-meta-eac-rotistudio';

	/**
	 * Tabs of the plugin's own app.
	 */
	const TABS = array( 'dashboard', 'settings', 'help' );

	/**
	 * Hook the admin page in.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 10 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( RSPMEAC_PATH . 'post-meta-eac-rotistudio.php' ), array( __CLASS__, 'action_links' ), 10 );
	}

	/**
	 * URL of a tab of the page.
	 *
	 * @param string $tab Tab id.
	 * @return string Admin URL.
	 */
	public static function tab_url( $tab = 'dashboard' ) {
		$rspmeac_url = admin_url( 'tools.php?page=' . self::PAGE_SLUG );

		return 'dashboard' === $tab ? $rspmeac_url : add_query_arg( 'tab', $tab, $rspmeac_url );
	}

	/**
	 * Current tab from the request (read-only page state).
	 *
	 * @return string Tab id; unknown tabs give 'dashboard'.
	 */
	public static function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab choice, no state change.
		$rspmeac_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';

		return in_array( $rspmeac_tab, self::TABS, true ) ? $rspmeac_tab : 'dashboard';
	}

	/**
	 * Register the page under Tools.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_management_page(
			__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
			__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
			rspmeac_get_capability(),
			self::PAGE_SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Load the app, the kit styles and the page data on the plugin page only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ) {
		if ( self::HOOK_SUFFIX !== $hook_suffix ) {
			return;
		}

		$rspmeac_asset_file = RSPMEAC_PATH . 'build/index.asset.php';
		if ( ! file_exists( $rspmeac_asset_file ) ) {
			return;
		}
		$rspmeac_asset = require $rspmeac_asset_file;

		wp_enqueue_script(
			self::HANDLE,
			RSPMEAC_URL . 'build/index.js',
			$rspmeac_asset['dependencies'],
			$rspmeac_asset['version'],
			array( 'in_footer' => false )
		);

		wp_enqueue_style( 'wp-components' );
		RSPMEAC_Kit::register_styles( self::HANDLE, RSPMEAC_URL . 'kit/' );
		RSPMEAC_Kit::enqueue_styles( self::HANDLE, array( 'base', 'layout', 'buttons', 'forms', 'table', 'notices', 'badges' ) );

		$rspmeac_min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) ? '' : '.min';
		wp_enqueue_style(
			self::HANDLE . '-admin',
			RSPMEAC_URL . 'admin/css/post-meta-eac-rotistudio-admin' . $rspmeac_min . '.css',
			array( self::HANDLE . '-kit-base' ),
			RSPMEAC_VERSION
		);

		RSPMEAC_Kit::add_inline_object( self::HANDLE, 'rspmeacI18n', require RSPMEAC_PATH . 'admin/strings.php' );
		RSPMEAC_Kit::add_inline_object( self::HANDLE, 'rspmeacApp', self::page_data() );

		// The Post Meta table tab still uses the PHP table and its script.
		if ( 'dashboard' === self::current_tab() ) {
			rspmeac_enqueue_legacy_dashboard_assets();
		}
	}

	/**
	 * Render the app root, and the PHP table on the Post Meta table tab.
	 *
	 * @return void
	 */
	public static function render() {
		RSPMEAC_Kit::render_root(
			'rspmeac-root',
			__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
			__( 'Loading…', 'post-meta-eac-rotistudio' )
		);

		if ( ! file_exists( RSPMEAC_PATH . 'build/index.asset.php' ) ) {
			wp_admin_notice(
				__( 'The admin screen of Post Meta EAC is missing its built files. Reinstall the plugin.', 'post-meta-eac-rotistudio' ),
				array( 'type' => 'error' )
			);
		}

		// Visible without JavaScript; the app moves it under its header.
		if ( 'dashboard' === self::current_tab() ) {
			echo '<div id="rspmeac-legacy-dashboard" class="rspmeac-admin-wrap rspmeac-admin-content">';
			require RSPMEAC_PATH . 'admin/page-dashboard.php';
			echo '</div>';
		}
	}

	/**
	 * Header menu items: the plugin's tabs, then any added by an add-on.
	 *
	 * @return array[] Items { id, label, href, isPro }.
	 */
	private static function menu_items() {
		$rspmeac_items = array(
			array(
				'id'    => 'dashboard',
				'label' => __( 'Post Meta table', 'post-meta-eac-rotistudio' ),
				'href'  => self::tab_url( 'dashboard' ),
			),
			array(
				'id'    => 'settings',
				'label' => __( 'Settings', 'post-meta-eac-rotistudio' ),
				'href'  => self::tab_url( 'settings' ),
			),
			array(
				'id'    => 'help',
				'label' => __( 'Help', 'post-meta-eac-rotistudio' ),
				'href'  => self::tab_url( 'help' ),
			),
		);

		/**
		 * Filters the menu items of the plugin page header.
		 *
		 * An add-on appends its own pages; an item whose id is not one of the
		 * plugin's tabs is a plain link (its page loads normally).
		 *
		 * @since 2.0.0
		 *
		 * @param array[] $items Items { id: string, label: string, href: string, isPro?: bool }.
		 */
		$rspmeac_filtered = apply_filters( 'rspmeac_admin_menu_items', $rspmeac_items );
		$rspmeac_clean    = array();
		$rspmeac_seen     = array();

		foreach ( is_array( $rspmeac_filtered ) ? $rspmeac_filtered : $rspmeac_items as $rspmeac_item ) {
			if ( ! is_array( $rspmeac_item ) || empty( $rspmeac_item['id'] ) || empty( $rspmeac_item['label'] ) || empty( $rspmeac_item['href'] ) ) {
				continue;
			}
			$rspmeac_id = sanitize_key( $rspmeac_item['id'] );
			if ( isset( $rspmeac_seen[ $rspmeac_id ] ) ) {
				continue;
			}
			$rspmeac_seen[ $rspmeac_id ] = true;
			$rspmeac_clean[]             = array(
				'id'    => $rspmeac_id,
				'label' => wp_strip_all_tags( (string) $rspmeac_item['label'] ),
				'href'  => esc_url_raw( (string) $rspmeac_item['href'] ),
				'isPro' => ! empty( $rspmeac_item['isPro'] ),
			);
		}

		return $rspmeac_clean;
	}

	/**
	 * Data of the page for the app (no secrets; the REST nonce comes from core).
	 *
	 * @return array<string, mixed>
	 */
	private static function page_data() {
		return array(
			'tabs'          => self::TABS,
			'menuItems'     => self::menu_items(),
			/* translators: %s: version number. */
			'versionLabel'  => sprintf( __( 'Version %s', 'post-meta-eac-rotistudio' ), RSPMEAC_VERSION ),
			/* translators: %s: version number. */
			'footerText'    => sprintf( __( 'Post Meta Editor and Cleaner %s by RotiStudio', 'post-meta-eac-rotistudio' ), RSPMEAC_VERSION ),
			'pluginUri'     => RSPMEAC_PLUGIN_URI,
			'settings'      => RSPMEAC_API::get_settings(),
			'processSpeeds' => RSPMEAC_Settings::PROCESS_SPEEDS,
			'itemsPerPage'  => array(
				'min' => RSPMEAC_Settings::MIN_ITEMS_PER_PAGE,
				'max' => RSPMEAC_Settings::MAX_ITEMS_PER_PAGE,
			),
		);
	}

	/**
	 * Links on the Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$rspmeac_links = array(
			sprintf( '<a href="%s">%s</a>', esc_url( self::tab_url( 'dashboard' ) ), esc_html__( 'Post Meta list', 'post-meta-eac-rotistudio' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( self::tab_url( 'settings' ) ), esc_html__( 'Settings', 'post-meta-eac-rotistudio' ) ),
			sprintf( '<a href="%s">%s</a>', esc_url( self::tab_url( 'help' ) ), esc_html__( 'Help', 'post-meta-eac-rotistudio' ) ),
		);

		return array_merge( $rspmeac_links, $links );
	}
}
