/**
 * Post Meta Editor and Cleaner - Admin script.
 *
 * Batched AJAX processing of post meta operations.
 */

/* global jQuery, rspmeacData */

( function ( $ ) {
	'use strict';

	// Do not initialize twice if the script happens to be loaded twice.
	if ( window.rspmeacScriptLoaded ) {
		return;
	}
	window.rspmeacScriptLoaded = true;

	// Prevents multiple bulk operations from running in parallel.
	let bulkActionRunning = false;

	// Number of automatic retries after a failed/lost request or a busy meta
	// key. The server stores a per-operation checkpoint and runs one batch per
	// meta key at a time, so resending the same batch is safe.
	const MAX_RETRIES = 3;

	// Wait before a retry: after a lost request, and when the meta key is busy
	// (the first attempt of a batch whose response was lost may still run).
	const RETRY_DELAY = 2000;
	const BUSY_RETRY_DELAY = 5000;

	// A busy key usually frees up when the running batch finishes, which can
	// take a while for large batches: wait up to 12 x 5 seconds.
	const MAX_BUSY_RETRIES = 12;

	/**
	 * Generate a unique operation id for one logical operation.
	 *
	 * The id is sent with every batch, so the server can lock the meta key
	 * against concurrent operations and resume retried batches from its
	 * stored checkpoint.
	 *
	 * @return {string} Operation id.
	 */
	function generateOpId() {
		return 'op' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 10 );
	}

	/**
	 * Read the error message of a failed AJAX response.
	 *
	 * @param {Object} response AJAX response.
	 * @return {string} Server message, or the generic error text.
	 */
	function getResponseMessage( response ) {
		return response && response.data && response.data.message
			? response.data.message
			: rspmeacData.i18n.error;
	}

	/**
	 * Format an integer for progress display (locale-aware when available).
	 *
	 * @param {number} value Number to format.
	 * @return {string} Formatted number.
	 */
	function formatProgressNumber( value ) {
		const number = parseInt( value, 10 ) || 0;
		if ( window.Intl && 'function' === typeof Intl.NumberFormat ) {
			return new Intl.NumberFormat().format( number );
		}
		return String( number );
	}

	/**
	 * Build the unified progress label: Processing: 34% (4200 / 12344).
	 *
	 * @param {number} completed Completed items.
	 * @param {number} total     Total items.
	 * @return {string} Progress text.
	 */
	function formatProcessingProgress( completed, total ) {
		const safeTotal = Math.max( 0, parseInt( total, 10 ) || 0 );
		let safeCompleted = Math.max( 0, parseInt( completed, 10 ) || 0 );
		if ( safeTotal > 0 ) {
			safeCompleted = Math.min( safeCompleted, safeTotal );
		}
		const percent = safeTotal > 0
			? Math.min( 100, Math.round( ( safeCompleted / safeTotal ) * 100 ) )
			: 0;

		return rspmeacData.i18n.processingProgress
			.replace( '%1$d', String( percent ) )
			.replace( '%2$s', formatProgressNumber( safeCompleted ) )
			.replace( '%3$s', formatProgressNumber( safeTotal ) )
			.replace( /%%/g, '%' );
	}

	/**
	 * Render progress text with a spinner into a status element.
	 *
	 * @param {Object} statusEl  jQuery status element.
	 * @param {number} completed Completed items.
	 * @param {number} total     Total items.
	 * @return {void}
	 */
	function renderProcessingProgress( statusEl, completed, total ) {
		statusEl
			.empty()
			.text( formatProcessingProgress( completed, total ) )
			.append( ' ' )
			.append( $( '<span class="spinner is-active rspmeac-status-spinner"></span>' ) );
	}

	/**
	 * Batched AJAX processing for a single meta key.
	 *
	 * @param {string}   metaKey    Meta key name.
	 * @param {string}   actionType Action type (delete|delete_value|overwrite|search_replace_value|search_replace_value_and_key).
	 * @param {number}   cursor     Keyset cursor (last processed post ID).
	 * @param {Object}   statusEl   jQuery element for status display.
	 * @param {Function} callback   Callback on completion (optional).
	 * @param {Object}   extraData  Additional POST data (optional).
	 * @param {string}   opId       Operation id (optional, generated when missing).
	 * @param {number}   retryCount Internal retry counter (optional).
	 */
	function processMeta( metaKey, actionType, cursor, statusEl, callback, extraData, opId, retryCount ) {
		if ( ! opId ) {
			opId = generateOpId();
		}
		if ( ! retryCount ) {
			retryCount = 0;
		}

		// Only paint the initial progress shell once; later batches keep the
		// previous percentage visible until the next response arrives.
		if (
			0 === cursor &&
			! retryCount &&
			! ( extraData && 'function' === typeof extraData._onProgress )
		) {
			renderProcessingProgress( statusEl, 0, 0 );
		}

		const postData = {
			action: 'rspmeac_process_meta',
			nonce: rspmeacData.nonces.process,
			meta_key: metaKey,
			action_type: actionType,
			cursor,
			op_id: opId,
		};

		if ( extraData ) {
			$.extend( postData, extraData );
			// Internal client-side counters / callbacks, not server parameters.
			delete postData._skippedTotal;
			delete postData._onProgress;
		}

		/**
		 * Retry the same batch a few times after a lost request or a busy key.
		 * The server-side checkpoint guarantees that rows already processed
		 * by a batch whose response was lost are not processed again.
		 *
		 * @param {string} message Status text while waiting.
		 * @param {number} delay   Wait in milliseconds.
		 * @param {number} limit   Maximum number of retries.
		 * @return {boolean} False when no retry is left.
		 */
		function retryLater( message, delay, limit ) {
			if ( retryCount >= limit ) {
				return false;
			}
			statusEl.text( message );
			setTimeout( function () {
				processMeta( metaKey, actionType, cursor, statusEl, callback, extraData, opId, retryCount + 1 );
			}, delay );
			return true;
		}

		/**
		 * Handle a failed or lost request.
		 */
		function handleFailure() {
			if ( retryLater( rspmeacData.i18n.retrying, RETRY_DELAY, MAX_RETRIES ) ) {
				return;
			}
			statusEl.text( rspmeacData.i18n.error );
			if ( 'function' === typeof callback ) {
				callback( false );
			}
		}

		$.post(
			rspmeacData.ajaxUrl,
			postData,
			function ( response ) {
				if ( ! response.success ) {
					const isBusy = !! ( response.data && response.data.busy );

					if ( isBusy && retryLater( getResponseMessage( response ), BUSY_RETRY_DELAY, MAX_BUSY_RETRIES ) ) {
						return;
					}
					// Server-side validation/lock/DB error (or a key that stayed
					// busy): show the final message and stop, do not retry blindly.
					statusEl.text( isBusy ? rspmeacData.i18n.busyGiveUp : getResponseMessage( response ) );
					if ( 'function' === typeof callback ) {
						callback( false, response.data );
					}
					return;
				}

				const data = response.data;
				const total = 'undefined' !== typeof data.total ? parseInt( data.total, 10 ) : 0;
				const completed = 'undefined' !== typeof data.completed ? parseInt( data.completed, 10 ) : 0;

				if ( extraData && 'function' === typeof extraData._onProgress ) {
					extraData._onProgress( completed, total );
				} else {
					renderProcessingProgress( statusEl, completed, total );
				}

				// Accumulate skipped row count across batches.
				const skippedTotal =
					( extraData && extraData._skippedTotal ? extraData._skippedTotal : 0 ) +
					( data.skipped || 0 );

				if ( data.has_more ) {
					const nextExtra = $.extend( {}, extraData, { _skippedTotal: skippedTotal } );
					// Keyset cursor from the server: retries can never step
					// backwards, batches can never skip or repeat posts.
					processMeta( metaKey, actionType, data.next_cursor, statusEl, callback, nextExtra, opId, 0 );
					return;
				}

				if ( skippedTotal > 0 ) {
					statusEl.text( rspmeacData.i18n.doneSkipped.replace( '%d', skippedTotal ) );
				} else {
					statusEl.text( rspmeacData.i18n.done );
				}
				if ( 'function' === typeof callback ) {
					callback( true, data );
				}
			}
		).fail( handleFailure );
	}

	/**
	 * Apply refreshed overview row data to a table row.
	 *
	 * @param {Object} $row    jQuery row element.
	 * @param {Object} rowData Payload from the refresh AJAX response.
	 * @return {void}
	 */
	function applyOverviewRowData( $row, rowData ) {
		if ( ! rowData || ! rowData.exists ) {
			$row.next( 'tr.rspmeac-inline-edit-row' ).remove();
			$row.fadeOut( 400, function () {
				$( this ).remove();
				syncSelectionState();
			} );
			return;
		}

		const $cells = $row.children( 'td' );
		const $countCell = $cells.eq( 3 );

		$cells.eq( 1 ).text( rowData.source || '' );
		$cells.eq( 2 ).text( rowData.post_types || '' );

		$countCell.empty().append( $( '<strong></strong>' ).text( rowData.count || '0' ) );
		if ( rowData.count_details ) {
			$countCell.append( '<br>' ).append( $( '<small></small>' ).text( rowData.count_details ) );
		}

		$cells.eq( 4 ).text( rowData.size || '' );
		$cells.eq( 5 ).text( rowData.sample || '' );
		$row.find( 'input[type="checkbox"]' ).prop( 'checked', false );
		syncSelectionState();
	}

	/**
	 * Request fresh overview row data for the given meta keys.
	 *
	 * @param {Array} metaKeys Array of meta keys.
	 * @return {Object} jqXHR.
	 */
	function fetchOverviewRows( metaKeys ) {
		return $.post( rspmeacData.ajaxUrl, {
			action: 'rspmeac_refresh_meta_overview',
			nonce: rspmeacData.nonces.refresh,
			meta_keys: metaKeys,
		} );
	}

	/**
	 * Apply a refresh response to the affected table rows.
	 *
	 * @param {Array}  metaKeys Array of meta keys.
	 * @param {Object} rowMap   Map of meta key => jQuery row.
	 * @param {Object} response AJAX response.
	 * @return {void}
	 */
	function applyOverviewRows( metaKeys, rowMap, response ) {
		const rows = response.data && response.data.rows ? response.data.rows : {};

		metaKeys.forEach( function ( key ) {
			if ( rowMap[ key ] ) {
				applyOverviewRowData( rowMap[ key ], rows[ key ] );
			}
		} );
	}

	/**
	 * Refresh rows after an operation without touching the status message.
	 *
	 * Runs after success and after failure too, so rows already processed
	 * before an error also show their current counts, size and sample.
	 *
	 * @param {Array}  metaKeys Array of meta keys.
	 * @param {Object} rowMap   Map of meta key => jQuery row.
	 * @return {void}
	 */
	function refreshRowsQuietly( metaKeys, rowMap ) {
		fetchOverviewRows( metaKeys ).done( function ( response ) {
			if ( response && response.success ) {
				applyOverviewRows( metaKeys, rowMap, response );
			}
		} );
	}

	/**
	 * Build a meta key => row map that is safe for any key (no prototype).
	 *
	 * @return {Object} Empty map.
	 */
	function createRowMap() {
		return Object.create( null );
	}

	/**
	 * Update a table row after an operation on its meta key finished.
	 *
	 * The final batch response carries the refreshed row (the server already
	 * refreshed the overview cache), so no extra scan is needed. Only when
	 * that response is missing (lost request, validation error) the row is
	 * fetched separately.
	 *
	 * @param {string} metaKey Meta key.
	 * @param {Object} $row    jQuery data row.
	 * @param {Object} data    Response data of the last batch (optional).
	 * @return {void}
	 */
	function updateRowAfterOperation( metaKey, $row, data ) {
		if ( ! $row || ! $row.length ) {
			return;
		}

		if ( data && data.row ) {
			applyOverviewRowData( $row, data.row );
			return;
		}

		const rowMap = createRowMap();
		rowMap[ metaKey ] = $row;
		refreshRowsQuietly( [ metaKey ], rowMap );
	}

	/**
	 * Refresh overview data for selected meta keys only (bulk Refresh data).
	 *
	 * @param {Array}    metaKeys Array of meta keys.
	 * @param {Object}   statusEl jQuery status element.
	 * @param {Object}   rowMap   Map of meta key => jQuery row.
	 * @param {Function} onDone   Completion callback.
	 * @return {void}
	 */
	function refreshSelectedOverview( metaKeys, statusEl, rowMap, onDone ) {
		const total = metaKeys.length;

		renderProcessingProgress( statusEl, 0, total );

		fetchOverviewRows( metaKeys )
			.done( function ( response ) {
				if ( ! response.success ) {
					statusEl.text( getResponseMessage( response ) );
					onDone( false );
					return;
				}

				renderProcessingProgress( statusEl, total, total );
				applyOverviewRows( metaKeys, rowMap, response );
				onDone( true );
			} )
			.fail( function () {
				statusEl.text( rspmeacData.i18n.error );
				onDone( false );
			} );
	}

	/**
	 * Run a bulk action on multiple meta keys sequentially.
	 *
	 * @param {Array}    metaKeys   Array of meta keys.
	 * @param {string}   actionType Action type.
	 * @param {Object}   statusEl   jQuery element for status display.
	 * @param {Object}   rowMap     Map of meta key => jQuery row.
	 * @param {Function} onDone     Callback when everything is finished.
	 */
	function processBulkAction( metaKeys, actionType, statusEl, rowMap, onDone ) {
		let index = 0;
		let bulkTotal = 0;
		let finishedBefore = 0;
		let keyTotals = {};

		/**
		 * Paint overall bulk progress into the shared status element.
		 *
		 * @param {number} currentKeyCompleted Completed posts for the active key.
		 * @return {void}
		 */
		function renderBulkProgress( currentKeyCompleted ) {
			renderProcessingProgress(
				statusEl,
				finishedBefore + ( parseInt( currentKeyCompleted, 10 ) || 0 ),
				bulkTotal
			);
		}

		/**
		 * Process the next meta key in the bulk queue.
		 *
		 * @return {void}
		 */
		function processNext() {
			if ( index >= metaKeys.length ) {
				onDone( true );
				return;
			}

			const metaKey = metaKeys[ index ];
			renderBulkProgress( 0 );

			processMeta(
				metaKey,
				actionType,
				0,
				statusEl,
				function ( success, data ) {
					// Every finished key updates its row right away, also the
					// one that stopped with an error (partly processed).
					updateRowAfterOperation( metaKey, rowMap[ metaKey ], data );

					if ( ! success ) {
						onDone( false );
						return;
					}
					finishedBefore += keyTotals[ metaKey ] || ( data && data.total ? parseInt( data.total, 10 ) : 0 );
					index++;
					processNext();
				},
				{
					_onProgress( completed ) {
						renderBulkProgress( completed );
					},
				}
			);
		}

		renderProcessingProgress( statusEl, 0, 0 );

		$.post( rspmeacData.ajaxUrl, {
			action: 'rspmeac_count_meta_operations',
			nonce: rspmeacData.nonces.count,
			action_type: actionType,
			meta_keys: metaKeys,
		} )
			.done( function ( response ) {
				if ( ! response.success ) {
					statusEl.text( getResponseMessage( response ) );
					onDone( false );
					return;
				}

				keyTotals = response.data.totals || {};
				bulkTotal = parseInt( response.data.total, 10 ) || 0;
				renderBulkProgress( 0 );
				processNext();
			} )
			.fail( function () {
				statusEl.text( rspmeacData.i18n.error );
				onDone( false );
			} );
	}

	/**
	 * Show / hide the spinner next to the Apply buttons.
	 *
	 * @param {boolean} show Whether to show or hide the spinner.
	 */
	function toggleSpinners( show ) {
		$( '.rspmeac-bulk-spinner' ).toggleClass( 'is-active', show );
	}

	/**
	 * Update the Apply buttons' state based on the current selection.
	 */
	function updateApplyButtons() {
		const checked = $( 'input[name="meta_keys[]"]:checked' ).length;
		$( '#doaction, #doaction2' ).prop( 'disabled', 0 === checked );
	}

	/**
	 * Sync the Select All checkbox and the Apply buttons with the row checkboxes.
	 */
	function syncSelectionState() {
		const total = $( 'input[name="meta_keys[]"]' ).length;
		const checked = $( 'input[name="meta_keys[]"]:checked' ).length;

		$( '#cb-select-all-1' )
			.prop( 'checked', total > 0 && checked === total )
			.prop( 'indeterminate', checked > 0 && checked < total );

		updateApplyButtons();
	}

	$( function () {
		// Explicit overview scan: disable the control and show wait copy while
		// the long request runs (large WooCommerce catalogs can take several minutes).
		$( document ).on(
			'click',
			'a[href*="rspmeac_build="], a[href*="rspmeac_refresh="]',
			function () {
				const $link = $( this );

				if ( $link.hasClass( 'is-busy' ) ) {
					return false;
				}

				$link.addClass( 'is-busy' ).attr( 'aria-disabled', 'true' );

				if ( $link.hasClass( 'rspmeac-overview-empty__button' ) ) {
					$link.find( '.dashicons' ).remove();
					$link.text( rspmeacData.i18n.readingData );
				} else {
					$link.attr( 'title', rspmeacData.i18n.readingData );
				}
			}
		);

		// Settings page: confirm before the cached index is cleared.
		$( document ).on( 'submit', '.rspmeac-reset-overview-form', function ( e ) {
			// eslint-disable-next-line no-alert -- Intentional confirmation dialog.
			if ( ! window.confirm( rspmeacData.i18n.confirmResetOverview ) ) {
				e.preventDefault();
			}
		} );

		// Add spinner elements next to the Apply buttons.
		$( '#doaction, #doaction2' ).after( '<span class="spinner rspmeac-bulk-spinner"></span>' );

		// Apply buttons start disabled - nothing is selected yet.
		$( '#doaction, #doaction2' ).prop( 'disabled', true );

		// Block form submit - every operation is handled via AJAX.
		$( '#rspmeac-meta-form' ).on( 'submit', function ( e ) {
			e.preventDefault();
		} );

		/**
		 * Rebuild the current admin URL with column filter query args and reload.
		 *
		 * Full page GET navigation - no AJAX.
		 *
		 * @return {void}
		 */
		function applyTableFilters() {
			const url = new URL( window.location.href );
			const minLength = parseInt( rspmeacData.filterMinLength, 10 ) || 2;

			$( '.rspmeac-column-filter-input' ).each( function () {
				const name = this.name;
				const value = String( $( this ).val() ).trim();

				if ( value.length >= minLength ) {
					url.searchParams.set( name, value );
				} else {
					url.searchParams.delete( name );
				}
			} );

			$( '.rspmeac-column-filter-select' ).each( function () {
				const name = this.name;
				const value = $( this ).val();

				if ( value ) {
					url.searchParams.set( name, value );
				} else {
					url.searchParams.delete( name );
				}
			} );

			url.searchParams.delete( 'paged' );
			window.location.href = url.toString();
		}

		// Toggle text/select filter panels under column headers.
		$( document ).on( 'click', '.rspmeac-column-filter-toggle', function ( e ) {
			e.preventDefault();

			const $button = $( this );
			const panelType = $button.attr( 'data-rspmeac-filter-panel' );
			const $th = $button.closest( 'th' );
			const $panel = $th.find(
				'.rspmeac-column-filter[data-rspmeac-filter-panel="' + panelType + '"]'
			);
			const willOpen = $panel.prop( 'hidden' );

			$panel.prop( 'hidden', ! willOpen );
			$button.attr( 'aria-expanded', willOpen ? 'true' : 'false' );
			$button.toggleClass( 'is-active', willOpen );

			if ( willOpen ) {
				$panel.find( 'input, select' ).first().trigger( 'focus' );
			}
		} );

		// Submit text filters via the search icon inside the field.
		$( document ).on( 'click', '.rspmeac-column-filter-search-submit', function ( e ) {
			e.preventDefault();
			applyTableFilters();
		} );

		// Enter in a filter search field also applies filters.
		$( document ).on( 'keydown', '.rspmeac-column-filter-input', function ( e ) {
			if ( 'Enter' === e.key ) {
				e.preventDefault();
				applyTableFilters();
			}
		} );

		// Select filters apply immediately on change.
		$( document ).on( 'change', '.rspmeac-column-filter-select', function () {
			applyTableFilters();
		} );

		// Toggle the advanced search panel under the Search button.
		$( '#rspmeac-toggle-advanced-search' ).on( 'click', function () {
			const $button = $( this );
			const $panel = $( '#rspmeac-advanced-search-panel' );
			const willOpen = $panel.prop( 'hidden' );

			$panel.prop( 'hidden', ! willOpen );
			$button.attr( 'aria-expanded', willOpen ? 'true' : 'false' );
			$button.toggleClass( 'is-active', willOpen );

			if ( willOpen ) {
				$panel.find( 'select, input' ).first().trigger( 'focus' );
			}
		} );

		// Select All checkbox.
		$( '#cb-select-all-1' ).on( 'change', function () {
			$( 'input[name="meta_keys[]"]' ).prop( 'checked', $( this ).prop( 'checked' ) );
			updateApplyButtons();
		} );

		// Individual checkboxes: update the Select All state and the buttons.
		$( document ).on( 'change', 'input[name="meta_keys[]"]', syncSelectionState );

		// Bulk action buttons.
		$( '#doaction, #doaction2' ).off( 'click.rspmeac' ).on( 'click.rspmeac', function ( e ) {
			e.stopImmediatePropagation();

			if ( bulkActionRunning ) {
				return;
			}

			const selectedAction = $( this ).is( '#doaction' )
				? $( '#bulk-action-selector-top' ).val()
				: $( '#bulk-action-selector-bottom' ).val();

			if ( '-1' === selectedAction ) {
				// eslint-disable-next-line no-alert -- Intentional user warning.
				window.alert( rspmeacData.i18n.selectAction );
				return;
			}

			const checkedItems = $( 'input[name="meta_keys[]"]:checked' );

			if ( 0 === checkedItems.length ) {
				return;
			}

			const confirmMsg = rspmeacData.i18n.confirmBulk.replace( '%d', checkedItems.length );

			// eslint-disable-next-line no-alert -- Intentional confirmation dialog.
			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			bulkActionRunning = true;

			// Collect the affected rows for the DOM update.
			const rowMap = createRowMap();
			const metaKeys = [];
			checkedItems.each( function () {
				const key = $( this ).val();
				metaKeys.push( key );
				rowMap[ key ] = $( this ).closest( 'tr' );
			} );

			// Disable the buttons and start the spinner.
			$( '#doaction, #doaction2' ).prop( 'disabled', true );
			toggleSpinners( true );

			// Remove any existing status notice and create a new one.
			$( '.rspmeac-bulk-status' ).remove();
			const $statusDiv = $( '<div class="notice notice-info rspmeac-bulk-status"><p></p></div>' );
			$( '#rspmeac-meta-form' ).prepend( $statusDiv );
			const statusEl = $statusDiv.find( 'p' );

			/**
			 * Shared bulk completion: reset controls and show result notice.
			 *
			 * On failure the status already holds the specific error message
			 * (lock conflict, failed post IDs, connection error), so it is kept.
			 *
			 * @param {boolean} success Whether the bulk action succeeded.
			 * @return {void}
			 */
			function finishBulkAction( success ) {
				bulkActionRunning = false;
				$( '#doaction, #doaction2' ).prop( 'disabled', false );
				toggleSpinners( false );

				if ( ! success ) {
					$statusDiv.removeClass( 'notice-info' ).addClass( 'notice-error' );
					return;
				}

				$statusDiv.removeClass( 'notice-info' ).addClass( 'notice-success' );
				statusEl.text( rspmeacData.i18n.done );

				$( '#cb-select-all-1' ).prop( 'checked', false ).prop( 'indeterminate', false );
				checkedItems.prop( 'checked', false );
				updateApplyButtons();
			}

			if ( 'refresh' === selectedAction ) {
				refreshSelectedOverview( metaKeys, statusEl, rowMap, finishBulkAction );
				return;
			}

			// Rows update in place as each key finishes (deleted keys disappear).
			processBulkAction( metaKeys, selectedAction, statusEl, rowMap, finishBulkAction );
		} );

		// Toggle Edit / Delete action selects in the merged Actions column.
		$( document ).on( 'click', '.rspmeac-action-toggle', function ( e ) {
			e.preventDefault();

			const $button = $( this );
			const panelType = $button.attr( 'data-rspmeac-action-panel' );
			const $cell = $button.closest( '.rspmeac-row-actions' );
			const $panel = $cell.find( '.rspmeac-action-panel--' + panelType );
			const willOpen = $panel.prop( 'hidden' );

			$cell.find( '.rspmeac-action-panel' ).prop( 'hidden', true );
			$cell.find( '.rspmeac-action-toggle' )
				.removeClass( 'is-active' )
				.attr( 'aria-expanded', 'false' );

			if ( willOpen ) {
				$panel.prop( 'hidden', false );
				$button.addClass( 'is-active' ).attr( 'aria-expanded', 'true' );
				$panel.find( 'select' ).trigger( 'focus' );
			}
		} );

		// Delete actions dropdown - run the delete when an option is selected.
		$( document ).on( 'change', '.rspmeac-delete-actions-select', function () {
			const $select = $( this );
			const action = $select.val();
			// .attr() keeps the value as a verbatim string; .data() would
			// type-cast keys such as "null", "true" or JSON-looking strings
			// and their AJAX validation would then fail.
			const metaKey = $select.attr( 'data-key' );
			const statusEl = $select.closest( 'td' ).find( '.rspmeac-meta-status-delete' );
			const $row = $select.closest( 'tr' );

			if ( '' === action ) {
				return;
			}

			const confirmMsg = 'delete_value' === action
				? rspmeacData.i18n.confirmDeleteValue
				: rspmeacData.i18n.confirmDelete;

			// eslint-disable-next-line no-alert -- Intentional confirmation dialog.
			if ( ! window.confirm( confirmMsg ) ) {
				$select.val( '' );
				return;
			}

			$select.prop( 'disabled', true );

			processMeta( metaKey, action, 0, statusEl, function ( success, data ) {
				$select.prop( 'disabled', false ).val( '' );
				updateRowAfterOperation( metaKey, $row, data );
			} );
		} );

		/**
		 * Close all inline-edit rows and clear their inputs.
		 */
		function closeAllInlineEdits() {
			$( '.rspmeac-inline-edit-row, .rspmeac-inline-edit-overwrite, .rspmeac-inline-edit-search-replace' ).prop( 'hidden', true );
			$( '.rspmeac-input-new-value, .rspmeac-input-search, .rspmeac-input-replace' ).val( '' );
			$( '.rspmeac-meta-status-edit' ).text( '' );
		}

		// Edit actions dropdown - open the inline edit panel on selection.
		$( document ).on( 'change', '.rspmeac-edit-actions-select', function () {
			const $select = $( this );
			const action = $select.val();
			// Use DOM traversal instead of an attribute selector to avoid breakage
			// when the meta key contains CSS-special characters (quotes, brackets…).
			const $editRow = $select.closest( 'tr' ).next( '.rspmeac-inline-edit-row' );

			if ( '' === action ) {
				return;
			}

			$select.val( '' );

			closeAllInlineEdits();
			$editRow.prop( 'hidden', false );

			if ( 'overwrite' === action ) {
				$editRow.find( '.rspmeac-inline-edit-overwrite' ).prop( 'hidden', false );
				$editRow.find( '.rspmeac-input-new-value' ).trigger( 'focus' );
			} else {
				$editRow.data( 'searchReplaceAction', action );
				$editRow.find( '.rspmeac-inline-edit-search-replace' ).prop( 'hidden', false );
				$editRow.find( '.rspmeac-input-search' ).trigger( 'focus' );
			}
		} );

		/**
		 * Run an edit operation from an inline edit row.
		 *
		 * @param {Object} $editRow   jQuery inline edit row.
		 * @param {string} actionType Action type.
		 * @param {Object} extraData  Additional POST data.
		 * @return {void}
		 */
		function runInlineEdit( $editRow, actionType, extraData ) {
			const metaKey = $editRow.attr( 'data-key' );
			const statusEl = $editRow.find( '.rspmeac-meta-status-edit' ).filter( function () {
				return ! $( this ).parent().prop( 'hidden' );
			} );
			const $buttons = $editRow.find( 'button' );

			$buttons.prop( 'disabled', true );

			processMeta( metaKey, actionType, 0, statusEl, function ( success, data ) {
				$buttons.prop( 'disabled', false );
				updateRowAfterOperation( metaKey, $editRow.prev( 'tr' ), data );
				if ( success ) {
					setTimeout( closeAllInlineEdits, 1000 );
				}
			}, extraData );
		}

		// Apply Overwrite.
		$( document ).on( 'click', '.rspmeac-apply-overwrite', function () {
			const $editRow = $( this ).closest( '.rspmeac-inline-edit-row' );

			// eslint-disable-next-line no-alert -- Intentional confirmation dialog.
			if ( ! window.confirm( rspmeacData.i18n.confirmOverwrite ) ) {
				return;
			}

			runInlineEdit( $editRow, 'overwrite', {
				new_value: $editRow.find( '.rspmeac-input-new-value' ).val(),
			} );
		} );

		// Apply Search & Replace.
		$( document ).on( 'click', '.rspmeac-apply-search-replace', function () {
			const $editRow = $( this ).closest( '.rspmeac-inline-edit-row' );
			const action = $editRow.data( 'searchReplaceAction' ) || 'search_replace_value';
			const searchValue = $editRow.find( '.rspmeac-input-search' ).val();
			const confirmMsg = 'search_replace_value_and_key' === action
				? rspmeacData.i18n.confirmSearchReplaceValueAndKey
				: rspmeacData.i18n.confirmSearchReplaceValue;

			if ( '' === searchValue ) {
				$editRow.find( '.rspmeac-input-search' ).trigger( 'focus' );
				return;
			}

			// eslint-disable-next-line no-alert -- Intentional confirmation dialog.
			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			runInlineEdit( $editRow, action, {
				search_value: searchValue,
				replace_value: $editRow.find( '.rspmeac-input-replace' ).val(),
			} );
		} );

		// Cancel inline edit.
		$( document ).on( 'click', '.rspmeac-cancel-inline-edit', function () {
			closeAllInlineEdits();
		} );
	} );
}( jQuery ) );
