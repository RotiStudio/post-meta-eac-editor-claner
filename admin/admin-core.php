<?php
/**
 * Admin menu registration, asset loading, AJAX handling and page rendering.
 *
 * @package PostMetaEAC_RotiStudio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read and sanitize the overview table orderby / order query args.
 *
 * Default: meta key ascending (matches the SQL overview ORDER BY).
 *
 * @return array{0: string, 1: string} orderby and order (asc|desc).
 */
function rspmeac_get_table_order() {
	$rspmeac_allowed_orderby = array( 'meta_key', 'source', 'count', 'size' );

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table sort, no state change.
	$rspmeac_orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'meta_key';
	if ( ! in_array( $rspmeac_orderby, $rspmeac_allowed_orderby, true ) ) {
		$rspmeac_orderby = 'meta_key';
	}

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table sort, no state change.
	$rspmeac_order = isset( $_GET['order'] ) ? strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : 'asc';
	if ( ! in_array( $rspmeac_order, array( 'asc', 'desc' ), true ) ) {
		$rspmeac_order = 'asc';
	}

	return array( $rspmeac_orderby, $rspmeac_order );
}

/**
 * Build the URL for a sortable column header click.
 *
 * First click on Count / Size prefers DESC (highest first); Meta Key and Source prefer ASC.
 * Clicking the active column toggles direction. Resets to page 1.
 *
 * @param string $column          Column slug: meta_key, source, count, or size.
 * @param string $current_orderby Active orderby.
 * @param string $current_order   Active order.
 * @return string URL.
 */
function rspmeac_get_sortable_header_url( $column, $current_orderby, $current_order ) {
	$rspmeac_defaults = array(
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sort column slug, not a database query argument.
		'meta_key' => 'asc',
		'source'   => 'asc',
		'count'    => 'desc',
		'size'     => 'desc',
	);

	if ( $column === $current_orderby ) {
		$rspmeac_next_order = ( 'asc' === $current_order ) ? 'desc' : 'asc';
	} else {
		$rspmeac_next_order = isset( $rspmeac_defaults[ $column ] ) ? $rspmeac_defaults[ $column ] : 'asc';
	}

	return remove_query_arg(
		'paged',
		add_query_arg(
			array(
				'orderby' => $column,
				'order'   => $rspmeac_next_order,
			)
		)
	);
}

/**
 * Read and sanitize overview table filter query args.
 *
 * Text searches require at least 2 characters; shorter values are ignored.
 *
 * @return array{
 *     meta_key_search: string,
 *     post_type_search: string,
 *     source: string,
 *     post_type: string
 * }
 */
function rspmeac_get_table_filters() {
	$rspmeac_filters = array(
		'meta_key_search'  => '',
		'post_type_search' => '',
		'source'           => '',
		'post_type'        => '',
	);

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only GET table filters, no state change.
	if ( isset( $_GET['filter_meta_key'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_meta_key'] ) );
		if ( strlen( $rspmeac_value ) >= 2 ) {
			$rspmeac_filters['meta_key_search'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_post_type_s'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_post_type_s'] ) );
		if ( strlen( $rspmeac_value ) >= 2 ) {
			$rspmeac_filters['post_type_search'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_source'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_source'] ) );
		if ( '' !== $rspmeac_value ) {
			$rspmeac_filters['source'] = $rspmeac_value;
		}
	}

	if ( isset( $_GET['filter_post_type'] ) ) {
		$rspmeac_value = sanitize_text_field( wp_unslash( $_GET['filter_post_type'] ) );
		if ( '' !== $rspmeac_value ) {
			$rspmeac_filters['post_type'] = $rspmeac_value;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	return $rspmeac_filters;
}

/**
 * Read advanced search query args from the request.
 *
 * @return array{
 *     active: bool,
 *     query: string,
 *     in: string,
 *     meta_key: string,
 *     source: string
 * }
 */
function rspmeac_get_advanced_search() {
	$rspmeac_allowed_in = array( 'all', 'meta_key', 'post_type', 'field_content' );
	$rspmeac_search     = array(
		'active'   => false,
		'query'    => '',
		'in'       => 'all',
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Search form field name, not a database query argument.
		'meta_key' => '',
		'source'   => '',
	);

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only advanced search GET args, no state change.
	if ( isset( $_GET['rspmeac_s'] ) ) {
		// Custom sanitize allows serialized fragments; unslash happens inside the helper.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via RSPMEAC_Meta_Query::sanitize_search_query().
		$rspmeac_search['query'] = RSPMEAC_Meta_Query::sanitize_search_query( $_GET['rspmeac_s'] );
	}

	if ( isset( $_GET['rspmeac_s_in'] ) ) {
		$rspmeac_in = sanitize_key( wp_unslash( $_GET['rspmeac_s_in'] ) );
		if ( in_array( $rspmeac_in, $rspmeac_allowed_in, true ) ) {
			$rspmeac_search['in'] = $rspmeac_in;
		}
	}

	if ( isset( $_GET['rspmeac_s_key'] ) ) {
		// Meta key kept verbatim after UTF-8 / tag strip for exact matching; unslash happens inside the helper.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via RSPMEAC_Meta_Query::clean_search_input().
		$rspmeac_key = RSPMEAC_Meta_Query::clean_search_input( $_GET['rspmeac_s_key'] );
		if ( '' !== $rspmeac_key && 'all' !== strtolower( $rspmeac_key ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Assigning search filter value, not a database query argument.
			$rspmeac_search['meta_key'] = $rspmeac_key;
		}
	}

	if ( isset( $_GET['rspmeac_s_source'] ) ) {
		$rspmeac_source = sanitize_text_field( wp_unslash( $_GET['rspmeac_s_source'] ) );
		if ( '' !== $rspmeac_source && 'all' !== strtolower( $rspmeac_source ) ) {
			$rspmeac_search['source'] = $rspmeac_source;
		}
	}
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	$rspmeac_search['active'] = (
		'' !== $rspmeac_search['query']
		|| '' !== $rspmeac_search['meta_key']
		|| '' !== $rspmeac_search['source']
	);

	return $rspmeac_search;
}

/**
 * Render the advanced search form markup (used inside the shared modal).
 *
 * @param array $search            Current search state.
 * @param array $meta_key_options  Meta key suggestions for the searchable field.
 * @param array $source_options    Source select options from RSPMEAC_Meta_Query::source_options().
 * @return void
 */
function rspmeac_render_advanced_search_form( $search, $meta_key_options, $source_options ) {
	$rspmeac_empty       = RSPMEAC_Meta_Query::EMPTY_VALUE;
	$rspmeac_empty_label = __( 'No value', 'post-meta-eac-rotistudio' );
	$rspmeac_action      = admin_url( 'tools.php' );
	?>
	<form method="get" action="<?php echo esc_url( $rspmeac_action ); ?>" class="rspmeac-advanced-search-form" id="rspmeac-advanced-search-form">
		<input type="hidden" name="page" value="rspmeac-main" />
		<?php
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Preserve read-only sort / filter state in GET form.
		if ( ! empty( $_GET['orderby'] ) ) :
			?>
			<input type="hidden" name="orderby" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['orderby'] ) ) ); ?>" />
		<?php endif; ?>
		<?php if ( ! empty( $_GET['order'] ) ) : ?>
			<input type="hidden" name="order" value="<?php echo esc_attr( sanitize_key( wp_unslash( $_GET['order'] ) ) ); ?>" />
		<?php endif; ?>
		<?php
		$rspmeac_preserve_filters = array( 'filter_meta_key', 'filter_source', 'filter_post_type', 'filter_post_type_s' );
		foreach ( $rspmeac_preserve_filters as $rspmeac_preserve_key ) {
			if ( empty( $_GET[ $rspmeac_preserve_key ] ) ) {
				continue;
			}
			$rspmeac_preserve_value = sanitize_text_field( wp_unslash( $_GET[ $rspmeac_preserve_key ] ) );
			if ( '' === $rspmeac_preserve_value ) {
				continue;
			}
			printf(
				'<input type="hidden" name="%1$s" value="%2$s" />' . "\n",
				esc_attr( $rspmeac_preserve_key ),
				esc_attr( $rspmeac_preserve_value )
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>

		<div class="rspmeac-advanced-search-form__row">
			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_in"><?php esc_html_e( 'What do you want to search in?', 'post-meta-eac-rotistudio' ); ?></label>
				<select name="rspmeac_s_in" id="rspmeac_s_in">
					<option value="all" <?php selected( $search['in'], 'all' ); ?>><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="meta_key" <?php selected( $search['in'], 'meta_key' ); ?>><?php esc_html_e( 'Meta Key', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="post_type" <?php selected( $search['in'], 'post_type' ); ?>><?php esc_html_e( 'Post Type', 'post-meta-eac-rotistudio' ); ?></option>
					<option value="field_content" <?php selected( $search['in'], 'field_content' ); ?>><?php esc_html_e( 'Field content', 'post-meta-eac-rotistudio' ); ?></option>
				</select>
			</p>

			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_key"><?php esc_html_e( 'Meta Key', 'post-meta-eac-rotistudio' ); ?></label>
				<?php
				// A searchable field instead of a select: sites can have thousands of
				// meta keys, and every one of them must stay selectable. Empty = all keys.
				?>
				<input
					type="search"
					name="rspmeac_s_key"
					id="rspmeac_s_key"
					list="rspmeac_s_key_list"
					aria-describedby="rspmeac_s_key_help"
					value="<?php echo esc_attr( $search['meta_key'] ); ?>"
					placeholder="<?php esc_attr_e( 'All', 'post-meta-eac-rotistudio' ); ?>"
					autocomplete="off"
				/>
				<datalist id="rspmeac_s_key_list">
					<?php foreach ( $meta_key_options as $rspmeac_key_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_key_option ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
				<span class="description" id="rspmeac_s_key_help"><?php esc_html_e( 'Start typing and pick a key from the list; leave empty to search all keys.', 'post-meta-eac-rotistudio' ); ?></span>
			</p>

			<p class="rspmeac-advanced-search-form__field">
				<label for="rspmeac_s_source"><?php esc_html_e( 'Source', 'post-meta-eac-rotistudio' ); ?></label>
				<select name="rspmeac_s_source" id="rspmeac_s_source">
					<option value=""><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<?php if ( ! empty( $source_options['has_empty'] ) ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_empty ); ?>" <?php selected( $search['source'], $rspmeac_empty ); ?>>
							<?php echo esc_html( $rspmeac_empty_label ); ?>
						</option>
					<?php endif; ?>
					<?php foreach ( $source_options['values'] as $rspmeac_source_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_source_option ); ?>" <?php selected( $search['source'], $rspmeac_source_option ); ?>>
							<?php echo esc_html( $rspmeac_source_option ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>

			<p class="rspmeac-advanced-search-form__field rspmeac-advanced-search-form__field--query">
				<label for="rspmeac_s"><?php esc_html_e( 'Search term', 'post-meta-eac-rotistudio' ); ?></label>
				<input
					type="search"
					name="rspmeac_s"
					id="rspmeac_s"
					value="<?php echo esc_attr( $search['query'] ); ?>"
					maxlength="99"
					autocomplete="off"
				/>
			</p>

			<p class="rspmeac-advanced-search-form__field rspmeac-advanced-search-form__field--submit">
				<label class="screen-reader-text" for="rspmeac_s_submit"><?php esc_html_e( 'Search', 'post-meta-eac-rotistudio' ); ?></label>
				<button type="submit" class="button button-primary" id="rspmeac_s_submit">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<?php esc_html_e( 'Search', 'post-meta-eac-rotistudio' ); ?>
				</button>
			</p>
		</div>
	</form>
	<?php
}

/**
 * Render an overview table column header with optional sort and filters.
 *
 * @param array $args {
 *     Header arguments.
 *
 *     @type string $column           Column slug.
 *     @type string $label            Translated label.
 *     @type string $current_orderby  Active orderby.
 *     @type string $current_order    Active order.
 *     @type bool   $sortable         Whether sort icon is shown.
 *     @type bool   $filter_search    Whether a text search filter is shown.
 *     @type string $filter_search_name GET param name for text search.
 *     @type string $filter_search_value Current text search value.
 *     @type bool   $filter_select    Whether a select filter is shown.
 *     @type string $filter_select_name GET param name for select filter.
 *     @type string $filter_select_value Current select value.
 *     @type array  $filter_select_options From RSPMEAC_Meta_Query::source_options() or post_type_options().
 * }
 * @return void
 */
function rspmeac_render_table_column_header( $args ) {
	$rspmeac_defaults = array(
		'column'                => '',
		'label'                 => '',
		'current_orderby'       => 'meta_key',
		'current_order'         => 'asc',
		'sortable'              => false,
		'filter_search'         => false,
		'filter_search_name'    => '',
		'filter_search_value'   => '',
		'filter_select'         => false,
		'filter_select_name'    => '',
		'filter_select_value'   => '',
		'filter_select_options' => array(
			'values'    => array(),
			'has_empty' => false,
		),
	);
	$args             = wp_parse_args( $args, $rspmeac_defaults );

	$rspmeac_classes = array( 'manage-column', 'rspmeac-table-column' );
	if ( $args['sortable'] ) {
		$rspmeac_classes[] = 'rspmeac-sortable-column';
	}
	if ( $args['filter_search'] || $args['filter_select'] ) {
		$rspmeac_classes[] = 'rspmeac-filterable-column';
	}

	$rspmeac_aria_sort = 'none';
	if ( $args['sortable'] && $args['column'] === $args['current_orderby'] ) {
		$rspmeac_classes[] = 'is-sorted';
		$rspmeac_classes[] = 'is-sorted-' . $args['current_order'];
		$rspmeac_aria_sort = ( 'asc' === $args['current_order'] ) ? 'ascending' : 'descending';
	}

	$rspmeac_empty_label = __( 'No value', 'post-meta-eac-rotistudio' );
	$rspmeac_empty       = RSPMEAC_Meta_Query::EMPTY_VALUE;
	$rspmeac_search_open = ( $args['filter_search'] && '' !== $args['filter_search_value'] );
	$rspmeac_select_open = ( $args['filter_select'] && '' !== $args['filter_select_value'] );
	?>
	<th
		scope="col"
		class="<?php echo esc_attr( implode( ' ', $rspmeac_classes ) ); ?>"
		<?php echo $args['sortable'] ? 'aria-sort="' . esc_attr( $rspmeac_aria_sort ) . '"' : ''; ?>
	>
		<div class="rspmeac-table-column__top">
			<span class="rspmeac-sortable-column__label"><?php echo esc_html( $args['label'] ); ?></span>
			<?php if ( $args['filter_search'] ) : ?>
				<button
					type="button"
					class="rspmeac-column-filter-toggle<?php echo $rspmeac_search_open ? ' is-active' : ''; ?>"
					data-rspmeac-filter-panel="search"
					aria-expanded="<?php echo $rspmeac_search_open ? 'true' : 'false'; ?>"
				>
					<span class="screen-reader-text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: column name */
								__( 'Search %s', 'post-meta-eac-rotistudio' ),
								$args['label']
							)
						);
						?>
					</span>
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<?php if ( $args['filter_select'] ) : ?>
				<button
					type="button"
					class="rspmeac-column-filter-toggle<?php echo $rspmeac_select_open ? ' is-active' : ''; ?>"
					data-rspmeac-filter-panel="select"
					aria-expanded="<?php echo $rspmeac_select_open ? 'true' : 'false'; ?>"
				>
					<span class="screen-reader-text">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: column name */
								__( 'Filter %s', 'post-meta-eac-rotistudio' ),
								$args['label']
							)
						);
						?>
					</span>
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
				</button>
			<?php endif; ?>
			<?php if ( $args['sortable'] ) : ?>
				<?php
				$rspmeac_sort_label = sprintf(
					/* translators: %s: column name */
					__( 'Sort by %s', 'post-meta-eac-rotistudio' ),
					$args['label']
				);
				?>
				<a
					class="rspmeac-sortable-column__link"
					href="<?php echo esc_url( rspmeac_get_sortable_header_url( $args['column'], $args['current_orderby'], $args['current_order'] ) ); ?>"
				>
					<span class="screen-reader-text"><?php echo esc_html( $rspmeac_sort_label ); ?></span>
					<span class="dashicons dashicons-sort" aria-hidden="true"></span>
				</a>
			<?php endif; ?>
		</div>

		<?php if ( $args['filter_search'] ) : ?>
			<div
				class="rspmeac-column-filter rspmeac-column-filter--search"
				data-rspmeac-filter-panel="search"
				<?php echo $rspmeac_search_open ? '' : 'hidden'; ?>
			>
				<label class="screen-reader-text" for="rspmeac-filter-<?php echo esc_attr( $args['filter_search_name'] ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: column name */
							__( 'Search %s', 'post-meta-eac-rotistudio' ),
							$args['label']
						)
					);
					?>
				</label>
				<div class="rspmeac-column-filter__search-wrap">
					<input
						type="search"
						id="rspmeac-filter-<?php echo esc_attr( $args['filter_search_name'] ); ?>"
						class="rspmeac-column-filter-input"
						name="<?php echo esc_attr( $args['filter_search_name'] ); ?>"
						value="<?php echo esc_attr( $args['filter_search_value'] ); ?>"
						minlength="2"
						autocomplete="off"
					/>
					<button type="button" class="rspmeac-column-filter-search-submit" aria-label="<?php esc_attr_e( 'Search', 'post-meta-eac-rotistudio' ); ?>">
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
					</button>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $args['filter_select'] ) : ?>
			<div
				class="rspmeac-column-filter rspmeac-column-filter--select"
				data-rspmeac-filter-panel="select"
				<?php echo $rspmeac_select_open ? '' : 'hidden'; ?>
			>
				<label class="screen-reader-text" for="rspmeac-filter-<?php echo esc_attr( $args['filter_select_name'] ); ?>">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: column name */
							__( 'Filter %s', 'post-meta-eac-rotistudio' ),
							$args['label']
						)
					);
					?>
				</label>
				<select
					id="rspmeac-filter-<?php echo esc_attr( $args['filter_select_name'] ); ?>"
					class="rspmeac-column-filter-select"
					name="<?php echo esc_attr( $args['filter_select_name'] ); ?>"
				>
					<option value=""><?php esc_html_e( 'All', 'post-meta-eac-rotistudio' ); ?></option>
					<?php if ( ! empty( $args['filter_select_options']['has_empty'] ) ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_empty ); ?>" <?php selected( $args['filter_select_value'], $rspmeac_empty ); ?>>
							<?php echo esc_html( $rspmeac_empty_label ); ?>
						</option>
					<?php endif; ?>
					<?php foreach ( $args['filter_select_options']['values'] as $rspmeac_option ) : ?>
						<option value="<?php echo esc_attr( $rspmeac_option ); ?>" <?php selected( $args['filter_select_value'], $rspmeac_option ); ?>>
							<?php echo esc_html( $rspmeac_option ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
	</th>
	<?php
}

/**
 * Register admin menu item under Tools menu, and hidden Help and Settings pages.
 *
 * @return void
 */
function rspmeac_register_admin_menu() {
	add_management_page(
		__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
		__( 'Post Meta EAC', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-main',
		'rspmeac_render_dashboard_page'
	);

	add_submenu_page(
		'',
		__( 'Settings', 'post-meta-eac-rotistudio' ),
		__( 'Settings', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-settings',
		'rspmeac_render_settings_page'
	);

	add_submenu_page(
		'',
		__( 'Help', 'post-meta-eac-rotistudio' ),
		__( 'Help', 'post-meta-eac-rotistudio' ),
		rspmeac_get_capability(),
		'rspmeac-help',
		'rspmeac_render_help_page'
	);
}
add_action( 'admin_menu', 'rspmeac_register_admin_menu', 10 );

// Saving the settings group through options.php requires the plugin
// capability instead of the core default 'manage_options'.
add_filter( 'option_page_capability_rspmeac_settings_group', 'rspmeac_get_capability', 10 );

// Make sure the option rows exist (without autoload) before the settings
// form can be saved, also on sites where the plugin was never activated
// directly (for example network activation).
add_action( 'load-admin_page_rspmeac-settings', 'rspmeac_add_default_options', 10 );

/**
 * Set admin page title for hidden submenu pages (parent '') so core admin-header does not pass null to strip_tags().
 *
 * @return void
 */
function rspmeac_set_hidden_admin_page_title() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Title only, page context.
	$rspmeac_page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	$rspmeac_titles = array(
		'rspmeac-settings' => __( 'Settings', 'post-meta-eac-rotistudio' ),
		'rspmeac-help'     => __( 'Help', 'post-meta-eac-rotistudio' ),
	);
	if ( isset( $rspmeac_titles[ $rspmeac_page ] ) ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads $title in admin-header.php; hidden pages (parent '') never set it.
		$GLOBALS['title'] = $rspmeac_titles[ $rspmeac_page ];
	}
}
add_action( 'load-admin_page_rspmeac-settings', 'rspmeac_set_hidden_admin_page_title', 10 );
add_action( 'load-admin_page_rspmeac-help', 'rspmeac_set_hidden_admin_page_title', 10 );

/**
 * Load admin CSS and JS only on plugin pages.
 *
 * Translated strings, nonces and settings are handed to the script as an
 * inline object printed right before it, so the script loads in the header.
 *
 * @param string $hook_suffix The current admin page hook suffix.
 * @return void
 */
function rspmeac_enqueue_admin_assets( $hook_suffix ) {
	$rspmeac_plugin_pages = array(
		'tools_page_rspmeac-main',
		'admin_page_rspmeac-settings',
		'admin_page_rspmeac-help',
	);

	if ( ! in_array( $hook_suffix, $rspmeac_plugin_pages, true ) ) {
		return;
	}

	wp_enqueue_style(
		'rspmeac-admin-style',
		RSPMEAC_URL . 'admin/css/admin-style.css',
		array(),
		filemtime( RSPMEAC_PATH . 'admin/css/admin-style.css' )
	);

	wp_enqueue_script(
		'rspmeac-admin-script',
		RSPMEAC_URL . 'admin/js/admin-script.js',
		array( 'jquery' ),
		filemtime( RSPMEAC_PATH . 'admin/js/admin-script.js' ),
		false
	);

	$rspmeac_script_data = array(
		'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
		'nonces'          => array(
			'process' => wp_create_nonce( 'rspmeac_process_meta' ),
			'refresh' => wp_create_nonce( 'rspmeac_refresh_meta_overview' ),
			'count'   => wp_create_nonce( 'rspmeac_count_meta_operations' ),
		),
		'i18n'            => array(
			/* translators: 1: percentage, 2: completed items, 3: total items. */
			'processingProgress'              => __( 'Processing: %1$d%% (%2$s / %3$s)', 'post-meta-eac-rotistudio' ),
			'done'                            => __( 'Done!', 'post-meta-eac-rotistudio' ),
			/* translators: %d: number of skipped rows. */
			'doneSkipped'                     => __( 'Done! Skipped rows: %d (objects, unreadable serialized data and key conflicts are left untouched).', 'post-meta-eac-rotistudio' ),
			'error'                           => __( 'An error occurred.', 'post-meta-eac-rotistudio' ),
			'retrying'                        => __( 'Connection problem, retrying…', 'post-meta-eac-rotistudio' ),
			'busyGiveUp'                      => __( 'Another batch is still running on this meta key. Please wait a few minutes, refresh the page and try again.', 'post-meta-eac-rotistudio' ),
			'confirmDelete'                   => __( 'Are you sure you want to delete this meta key and all its values for all posts? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmDeleteValue'              => __( 'Are you sure you want to clear the values of this meta key for all posts? The key itself will remain. Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			/* translators: %d: number of selected items. */
			'confirmBulk'                     => __( 'Are you sure you want to perform this action on %d selected items?', 'post-meta-eac-rotistudio' ),
			'selectAction'                    => __( 'Please select an action.', 'post-meta-eac-rotistudio' ),
			'confirmOverwrite'                => __( 'Are you sure you want to overwrite and replace the full post meta field content? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmSearchReplaceValue'       => __( 'Are you sure you want to perform search & replace on all values (values only) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmSearchReplaceValueAndKey' => __( 'Are you sure you want to perform search & replace on all values and keys (name and value) for this meta key? Trashed and auto-draft posts are not affected.', 'post-meta-eac-rotistudio' ),
			'confirmResetOverview'            => __( 'Clear the cached post meta index and return to the Read data screen?', 'post-meta-eac-rotistudio' ),
			'readingData'                     => __( 'Reading data… Please wait, this may take several minutes on large sites.', 'post-meta-eac-rotistudio' ),
		),
		'filterMinLength' => 2,
	);

	wp_add_inline_script(
		'rspmeac-admin-script',
		'var rspmeacData = ' . wp_json_encode( $rspmeac_script_data ) . ';',
		'before'
	);
}
add_action( 'admin_enqueue_scripts', 'rspmeac_enqueue_admin_assets', 10 );

/**
 * Define admin header navigation links.
 *
 * @return array Slug => label pairs.
 */
function rspmeac_get_admin_nav_links() {
	return array(
		'rspmeac-main'     => __( 'Post Meta table', 'post-meta-eac-rotistudio' ),
		'rspmeac-settings' => __( 'Settings', 'post-meta-eac-rotistudio' ),
		'rspmeac-help'     => __( 'Help', 'post-meta-eac-rotistudio' ),
	);
}

/**
 * Build the canonical admin URL for a plugin page.
 *
 * The main page is registered under Tools, so its canonical URL uses
 * tools.php (this also keeps the Tools menu highlighted). The hidden
 * Settings and Help pages are only reachable via admin.php.
 *
 * @param string $slug Page slug.
 * @return string Admin URL for the page.
 */
function rspmeac_get_admin_page_url( $slug ) {
	$parent = ( 'rspmeac-main' === $slug ) ? 'tools.php' : 'admin.php';

	return admin_url( $parent . '?page=' . $slug );
}

/**
 * Determine the current admin page slug.
 *
 * @return string The current page slug.
 */
function rspmeac_get_current_page_slug() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page identification, no state change.
	return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
}

/**
 * Render admin page wrapper with unified header.
 *
 * @param string $page_file The page file name to load (e.g. 'page-dashboard.php').
 * @return void
 */
function rspmeac_render_admin_wrapper( $page_file ) {
	$rspmeac_nav_links          = rspmeac_get_admin_nav_links();
	$rspmeac_current_slug       = rspmeac_get_current_page_slug();
	$rspmeac_admin_screen_title = get_admin_page_title();
	?>
	<h1 class="rspmeac-screen-title"><?php esc_html_e( 'Post Meta EAC', 'post-meta-eac-rotistudio' ); ?></h1>
	<div class="wrap rspmeac-admin-wrap">
		<h2 class="rspmeac-hidden-title"><?php echo esc_html( is_string( $rspmeac_admin_screen_title ) ? $rspmeac_admin_screen_title : '' ); ?></h2>

		<div class="rspmeac-admin-header">
			<h1 class="rspmeac-admin-title"><?php esc_html_e( 'Post Meta Editor and Cleaner by RotiStudio', 'post-meta-eac-rotistudio' ); ?></h1>

			<nav class="rspmeac-admin-nav">
				<?php
				foreach ( $rspmeac_nav_links as $rspmeac_slug => $rspmeac_label ) {
					$rspmeac_url          = rspmeac_get_admin_page_url( $rspmeac_slug );
					$rspmeac_active_class = ( $rspmeac_current_slug === $rspmeac_slug ) ? ' rspmeac-admin-nav-active' : '';

					printf(
						'<a href="%s" class="rspmeac-admin-nav-link%s">%s</a>',
						esc_url( $rspmeac_url ),
						esc_attr( $rspmeac_active_class ),
						esc_html( $rspmeac_label )
					);
				}
				?>
			</nav>
		</div>

		<div class="rspmeac-admin-content">
			<?php
			require RSPMEAC_PATH . 'admin/' . $page_file;
			?>
		</div>

		<div class="rspmeac-admin-footer">
			<?php
			printf(
				'%s - %s - by RotiStudio.com - <a href="%s" target="_blank" rel="noopener">%s</a>',
				esc_html__( 'Post Meta Editor and Cleaner by RotiStudio', 'post-meta-eac-rotistudio' ),
				esc_html( RSPMEAC_VERSION ),
				esc_url( RSPMEAC_PLUGIN_URI ),
				esc_html( RSPMEAC_PLUGIN_URI )
			);
			?>
		</div>
	</div>
	<?php
}

/**
 * Render the pagination controls of the overview table.
 *
 * Shared by the top and bottom table navigation, so the markup exists only
 * once. Only the top instance renders the 'table-paging' id to avoid
 * duplicated ids in the document.
 *
 * @param int    $current_page Current page number.
 * @param int    $total_pages  Total number of pages.
 * @param int    $total_items  Total number of meta keys.
 * @param string $which        Position: 'top' or 'bottom'.
 * @return void
 */
function rspmeac_render_pagination( $current_page, $total_pages, $total_items, $which ) {
	if ( $total_pages <= 1 ) {
		return;
	}
	?>
	<div class="tablenav-pages">
		<span class="displaying-num">
			<?php
			printf(
				/* translators: %s: number of items */
				esc_html( _n( '%s item', '%s items', $total_items, 'post-meta-eac-rotistudio' ) ),
				'<span class="total-items">' . esc_html( number_format_i18n( $total_items ) ) . '</span>'
			);
			?>
		</span>
		<span class="pagination-links">
			<?php
			// First/Previous.
			if ( $current_page > 1 ) {
				printf(
					'<a class="first-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', 1 ) ),
					esc_html__( 'First page', 'post-meta-eac-rotistudio' ),
					'«'
				);
				printf(
					'<a class="prev-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', max( 1, $current_page - 1 ) ) ),
					esc_html__( 'Previous page', 'post-meta-eac-rotistudio' ),
					'‹'
				);
			} else {
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>';
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>';
			}

			// Current page info.
			echo '<span class="screen-reader-text">' . esc_html__( 'Current Page', 'post-meta-eac-rotistudio' ) . '</span>';
			printf(
				'<span %s class="paging-input">',
				( 'top' === $which ) ? 'id="table-paging"' : ''
			);
			$rspmeac_paging_text = sprintf(
				/* translators: 1: current page number, 2: total pages. */
				__( '%1$s of %2$s', 'post-meta-eac-rotistudio' ),
				number_format_i18n( $current_page ),
				number_format_i18n( $total_pages )
			);
			echo '<span class="tablenav-paging-text">' . esc_html( $rspmeac_paging_text ) . '</span>';
			echo '</span>';

			// Next/Last.
			if ( $current_page < $total_pages ) {
				printf(
					'<a class="next-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', min( $total_pages, $current_page + 1 ) ) ),
					esc_html__( 'Next page', 'post-meta-eac-rotistudio' ),
					'›'
				);
				printf(
					'<a class="last-page button" href="%s"><span class="screen-reader-text">%s</span><span aria-hidden="true">%s</span></a>',
					esc_url( add_query_arg( 'paged', $total_pages ) ),
					esc_html__( 'Last page', 'post-meta-eac-rotistudio' ),
					'»'
				);
			} else {
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
				echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>';
			}
			?>
		</span>
	</div>
	<?php
}

/**
 * Handle explicit overview build / full refresh before any dashboard output.
 *
 * Cold page views no longer run the expensive scan. The user must click
 * "Read data" (or "Refresh all data") so the wait is intentional.
 *
 * @return void
 */
function rspmeac_handle_overview_build() {
	$rspmeac_is_build   = isset( $_GET['rspmeac_build'], $_GET['_wpnonce'] );
	$rspmeac_is_refresh = isset( $_GET['rspmeac_refresh'], $_GET['_wpnonce'] );

	if ( ! $rspmeac_is_build && ! $rspmeac_is_refresh ) {
		return;
	}

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		return;
	}

	$rspmeac_nonce = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) );

	if ( $rspmeac_is_build && ! wp_verify_nonce( $rspmeac_nonce, 'rspmeac_build' ) ) {
		return;
	}

	if ( $rspmeac_is_refresh && ! wp_verify_nonce( $rspmeac_nonce, 'rspmeac_refresh' ) ) {
		return;
	}

	// A full refresh simply overwrites the cache when the scan finishes, so
	// the current table stays usable if another rebuild is already running.
	RSPMEAC_API::rebuild_overview();

	wp_safe_redirect(
		remove_query_arg(
			array(
				'rspmeac_build',
				'rspmeac_refresh',
				'_wpnonce',
			)
		)
	);
	exit;
}
add_action( 'load-tools_page_rspmeac-main', 'rspmeac_handle_overview_build', 10 );

/**
 * Render the Read data / Refresh all data button of the overview.
 *
 * While another overview rebuild holds the lock (it is running, or it was
 * interrupted less than 15 minutes ago), the button is disabled and explains
 * why on hover and focus, so nobody waits minutes for a scan that would be
 * skipped.
 *
 * @param string $action  Query arg and nonce action: 'rspmeac_build' or 'rspmeac_refresh'.
 * @param string $label   Button label (already translated).
 * @param string $icon    Dashicon slug without the "dashicons-" prefix.
 * @param string $classes Extra button classes.
 * @return void
 */
function rspmeac_render_overview_button( $action, $label, $icon, $classes = '' ) {
	$rspmeac_classes = trim( 'button ' . $classes );

	if ( RSPMEAC_Overview::is_rebuilding() ) {
		$rspmeac_help    = __( 'Reading the data is already running, or a previous reading was interrupted. Reload the page in a few minutes, or try again in 15 minutes.', 'post-meta-eac-rotistudio' );
		$rspmeac_help_id = $action . '-locked-help';
		?>
		<span
			class="<?php echo esc_attr( $rspmeac_classes . ' disabled rspmeac-button-locked' ); ?>"
			aria-disabled="true"
			tabindex="0"
			title="<?php echo esc_attr( $rspmeac_help ); ?>"
			aria-describedby="<?php echo esc_attr( $rspmeac_help_id ); ?>"
		>
			<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
			<?php echo esc_html( $label ); ?>
		</span>
		<span class="screen-reader-text" id="<?php echo esc_attr( $rspmeac_help_id ); ?>"><?php echo esc_html( $rspmeac_help ); ?></span>
		<?php
		return;
	}
	?>
	<a href="<?php echo esc_url( wp_nonce_url( add_query_arg( $action, '1' ), $action ) ); ?>" class="<?php echo esc_attr( $rspmeac_classes ); ?>">
		<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
		<?php echo esc_html( $label ); ?>
	</a>
	<?php
}

/**
 * Clear the cached post meta overview from Settings (first-launch state again).
 *
 * Does not run the expensive scan - the dashboard shows the Read data CTA.
 *
 * @return void
 */
function rspmeac_handle_overview_reset() {
	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_die( esc_html__( 'Unauthorized', 'post-meta-eac-rotistudio' ) );
	}

	check_admin_referer( 'rspmeac_reset_overview' );

	RSPMEAC_API::reset_overview();

	wp_safe_redirect( rspmeac_get_admin_page_url( 'rspmeac-main' ) );
	exit;
}
add_action( 'admin_post_rspmeac_reset_overview', 'rspmeac_handle_overview_reset', 10 );

/**
 * Refresh meta keys and return the labelled rows the legacy script expects.
 *
 * @param array $meta_keys Meta keys.
 * @return array<string, array<string, mixed>> Map of meta_key => row payload.
 */
function rspmeac_refresh_rows_payload( $meta_keys ) {
	$rspmeac_rows = array();

	foreach ( RSPMEAC_Overview::refresh_keys( $meta_keys ) as $rspmeac_row ) {
		$rspmeac_rows[ $rspmeac_row['meta_key'] ] = RSPMEAC_Row_Formatter::format_row( $rspmeac_row );
	}

	return $rspmeac_rows;
}

/**
 * AJAX handler: refresh overview data for selected meta keys only.
 *
 * @return void
 */
function rspmeac_ajax_refresh_meta_overview() {
	check_ajax_referer( 'rspmeac_refresh_meta_overview', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Meta keys preserved verbatim via rspmeac_normalize_meta_key(); queried via prepared SQL.
	$rspmeac_raw_keys = isset( $_POST['meta_keys'] ) ? wp_unslash( $_POST['meta_keys'] ) : array();
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( ! is_array( $rspmeac_raw_keys ) || empty( $rspmeac_raw_keys ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	// Cap batch size to limit expensive selective scans from a single request.
	$rspmeac_raw_keys = array_slice( $rspmeac_raw_keys, 0, 500 );

	$rspmeac_rows = rspmeac_refresh_rows_payload( $rspmeac_raw_keys );

	wp_send_json_success(
		array(
			'rows'  => $rspmeac_rows,
			'total' => count( $rspmeac_rows ),
		)
	);
}
add_action( 'wp_ajax_rspmeac_refresh_meta_overview', 'rspmeac_ajax_refresh_meta_overview', 10 );

/**
 * AJAX handler: one batch of a post meta delete / edit operation.
 *
 * A thin adapter: it checks the nonce and the capability, reads the request
 * and turns the result of RSPMEAC_API::run_batch() into the JSON shape the
 * admin script expects. Concurrency, checkpoints and resume safety live in
 * RSPMEAC_Operation.
 *
 * @return void
 */
function rspmeac_ajax_process_meta() {
	check_ajax_referer( 'rspmeac_process_meta', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	// Meta keys and values must be preserved verbatim (HTML, percent-encoded
	// sequences, backslashes…), otherwise they no longer match the stored
	// data. The service validates them as UTF-8 only and uses them through
	// $wpdb->prepare() and the meta API. Output is escaped elsewhere.
	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$rspmeac_operation = array(
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Operation field, not a database query argument.
		'meta_key'  => isset( $_POST['meta_key'] ) ? wp_unslash( $_POST['meta_key'] ) : '',
		'action'    => isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : '',
		'op_id'     => isset( $_POST['op_id'] ) ? sanitize_key( wp_unslash( $_POST['op_id'] ) ) : '',
		'cursor'    => isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0,
		'new_value' => isset( $_POST['new_value'] ) ? wp_unslash( $_POST['new_value'] ) : '',
		'search'    => isset( $_POST['search_value'] ) ? wp_unslash( $_POST['search_value'] ) : '',
		'replace'   => isset( $_POST['replace_value'] ) ? wp_unslash( $_POST['replace_value'] ) : '',
	);
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	$rspmeac_result = RSPMEAC_API::run_batch( $rspmeac_operation, array( 'actor' => get_current_user_id() ) );

	if ( is_wp_error( $rspmeac_result ) ) {
		$rspmeac_error = array( 'message' => $rspmeac_result->get_error_message() );
		if ( 'rspmeac_busy' === $rspmeac_result->get_error_code() ) {
			$rspmeac_error['busy'] = true;
		}
		wp_send_json_error( $rspmeac_error );
	}

	$rspmeac_row = null === $rspmeac_result['row'] ? null : RSPMEAC_Row_Formatter::format_row( $rspmeac_result['row'] );

	if ( 'failed' === $rspmeac_result['status'] ) {
		wp_send_json_error(
			array(
				'message'   => sprintf(
					/* translators: %s: comma-separated list of post IDs. */
					__( 'Some items could not be updated (post IDs: %s). The operation has been stopped, no further batches will run.', 'post-meta-eac-rotistudio' ),
					implode( ', ', array_slice( $rspmeac_result['batch']['failed_ids'], 0, 20 ) )
				),
				'failed'    => $rspmeac_result['batch']['failed_ids'],
				'processed' => $rspmeac_result['batch']['processed'],
				'total'     => $rspmeac_result['total'],
				'completed' => $rspmeac_result['completed'],
				'row'       => $rspmeac_row,
			)
		);
	}

	wp_send_json_success(
		array(
			'processed'   => $rspmeac_result['batch']['processed'],
			'skipped'     => $rspmeac_result['batch']['skipped'],
			'has_more'    => $rspmeac_result['has_more'],
			'next_cursor' => $rspmeac_result['cursor'],
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- JSON response key, not a database query argument.
			'meta_key'    => $rspmeac_result['meta_key'],
			'action'      => $rspmeac_result['action'],
			'total'       => $rspmeac_result['total'],
			'completed'   => $rspmeac_result['completed'],
			'row'         => $rspmeac_row,
		)
	);
}
add_action( 'wp_ajax_rspmeac_process_meta', 'rspmeac_ajax_process_meta', 10 );

/**
 * AJAX handler: count posts affected by an operation for one or more meta keys.
 *
 * Used by bulk actions to build an overall progress denominator before batches run.
 *
 * @return void
 */
function rspmeac_ajax_count_meta_operations() {
	check_ajax_referer( 'rspmeac_count_meta_operations', 'nonce' );

	if ( ! current_user_can( rspmeac_get_capability() ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized', 'post-meta-eac-rotistudio' ) ) );
	}

	$rspmeac_action_type = isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : '';

	if ( ! in_array( $rspmeac_action_type, RSPMEAC_Operation::actions(), true ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Meta keys preserved verbatim via rspmeac_normalize_meta_key(); counted via prepared SQL.
	$rspmeac_raw_keys = isset( $_POST['meta_keys'] ) ? wp_unslash( $_POST['meta_keys'] ) : array();
	// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( ! is_array( $rspmeac_raw_keys ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid parameters', 'post-meta-eac-rotistudio' ) ) );
	}

	$rspmeac_count  = RSPMEAC_Operation::count( $rspmeac_action_type, $rspmeac_raw_keys );
	$rspmeac_totals = array();

	// The legacy script expects a map keyed by meta key.
	foreach ( $rspmeac_count['totals'] as $rspmeac_entry ) {
		$rspmeac_totals[ $rspmeac_entry['meta_key'] ] = $rspmeac_entry['total'];
	}

	wp_send_json_success(
		array(
			'totals' => $rspmeac_totals,
			'total'  => $rspmeac_count['total'],
		)
	);
}
add_action( 'wp_ajax_rspmeac_count_meta_operations', 'rspmeac_ajax_count_meta_operations', 10 );

/**
 * Render dashboard (main) page.
 *
 * @return void
 */
function rspmeac_render_dashboard_page() {
	rspmeac_render_admin_wrapper( 'page-dashboard.php' );
}

/**
 * Render settings page.
 *
 * @return void
 */
function rspmeac_render_settings_page() {
	rspmeac_render_admin_wrapper( 'page-settings.php' );
}

/**
 * Render help page.
 *
 * @return void
 */
function rspmeac_render_help_page() {
	rspmeac_render_admin_wrapper( 'page-help.php' );
}

/**
 * Add a Settings link to the plugin's action links on the Plugins list page.
 *
 * @param array $links Existing action links.
 * @return array Modified action links.
 */
function rspmeac_plugin_action_links( $links ) {
	$rspmeac_custom_links = array(
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-main' ) ),
			esc_html__( 'Post Meta list', 'post-meta-eac-rotistudio' )
		),
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-settings' ) ),
			esc_html__( 'Settings', 'post-meta-eac-rotistudio' )
		),
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( rspmeac_get_admin_page_url( 'rspmeac-help' ) ),
			esc_html__( 'Help', 'post-meta-eac-rotistudio' )
		),
	);

	return array_merge( $rspmeac_custom_links, $links );
}
add_filter( 'plugin_action_links_' . plugin_basename( RSPMEAC_PATH . 'post-meta-eac-rotistudio.php' ), 'rspmeac_plugin_action_links', 10 );
