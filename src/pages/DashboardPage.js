/**
 * Post Meta table tab: overview of every meta key with search, filters, sorting, paging, and the operations.
 */

import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import {
	ButtonWithReason,
	Card,
	DataTable,
	DisclosurePanel,
	DisclosureToggle,
	DismissibleNotice,
	EmptyState,
	IconActions,
	Pagination,
	Progress,
	Stack,
} from '../../kit/js/components';
import { t, pageData, fill, formatNumber } from '../strings';
import { request, errorMessage } from '../api';
import { useSnackbar } from '../snackbar';
import { onDashboardChanged } from '../dashboard-state';
import useMetaTable from '../hooks/useMetaTable';
import useBatchRunner from '../hooks/useBatchRunner';
import AdvancedSearch from '../dashboard/AdvancedSearch';
import InlineEdit from '../dashboard/InlineEdit';
import ConfirmOperation from '../dashboard/ConfirmOperation';
import { actionLabel } from '../dashboard/actions';

const EMPTY = 'rspmeac_empty';
const MIN_LENGTH = pageData( 'filterMinLength' ) || 2;

// A site administrator may stop another user's operation (checked on the server too).
const canReleaseKeys = true === pageData( 'canReleaseKeys' );

// Overwrite and search and replace need unfiltered_html (checked on the server too).
const canWriteValues = true === pageData( 'canWriteValues' );

/**
 * Label of a value-writing action, with the reason when the user may not run it.
 *
 * @param {string} key String key of the action name.
 * @return {string} Label.
 */
function writeLabel( key ) {
	return canWriteValues
		? t( key )
		: fill( t( 'actionNeedsUnfilteredHtml' ), t( key ) );
}

/**
 * Text filter of a column that applies after a short pause (and only from the minimum length).
 *
 * @param {Object}                  props
 * @param {string}                  props.label    Field label.
 * @param {string}                  props.value    Applied value.
 * @param {(value: string) => void} props.onChange Applies a value.
 * @return {Element} Field.
 */
function TextFilter( { label, value, onChange } ) {
	const [ text, setText ] = useState( value );
	// The latest handler, so a parent re-render does not restart the pause.
	const apply = useRef( onChange );
	apply.current = onChange;

	useEffect( () => {
		const timer = setTimeout( () => {
			const next = text.trim().length >= MIN_LENGTH ? text.trim() : '';
			if ( next !== value ) {
				apply.current( next );
			}
		}, 400 );

		return () => clearTimeout( timer );
	}, [ text, value ] );

	return (
		<TextControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			type="search"
			label={ label }
			help={ t( 'helpFilterMinLength' ) }
			value={ text }
			onChange={ setText }
		/>
	);
}

/**
 * Select filter of a column built from the facet values.
 *
 * @param {Object}                  props
 * @param {string}                  props.label    Field label.
 * @param {string}                  props.value    Applied value.
 * @param {Object}                  props.facet    `{ values, has_empty }`.
 * @param {(value: string) => void} props.onChange Applies a value.
 * @return {Element} Field.
 */
function SelectFilter( { label, value, facet, onChange } ) {
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			value={ value }
			options={ [
				{ value: '', label: t( 'optionAll' ) },
				...( facet && facet.has_empty
					? [ { value: EMPTY, label: t( 'optionNoValue' ) } ]
					: [] ),
				...( facet
					? facet.values.map( ( item ) => ( {
							value: item,
							label: item,
						} ) )
					: [] ),
			] }
			onChange={ onChange }
		/>
	);
}

/**
 * Result notice of the last operation.
 *
 * @param {Object}     props
 * @param {Object}     props.state   Runner state.
 * @param {() => void} props.onClose Clears it.
 * @return {Element|null} Notice.
 */
function OperationNotice( { state, onClose } ) {
	const notify = useSnackbar();
	let status = 'success';
	let text = '';
	let actions = [];

	switch ( state.status ) {
		case 'done':
			text =
				state.skipped > 0
					? fill( t( 'doneSkipped' ), formatNumber( state.skipped ) )
					: t( 'done' );
			break;
		case 'stopped':
			status = 'warning';
			text = t( 'stopped' );
			break;
		case 'failed':
			status = 'error';
			text = fill(
				t( 'failedPosts' ),
				( state.failedIds || [] ).slice( 0, 20 ).join( ', ' )
			);
			break;
		case 'error':
			status = 'error';
			text =
				'busy' === state.code
					? t( 'busyGiveUp' )
					: state.message || t( 'requestFailed' );
			// A site administrator can stop the other operation that holds the key.
			if (
				'rspmeac_operation_conflict' === state.code &&
				state.metaKey &&
				canReleaseKeys
			) {
				actions = [
					{
						label: t( 'releaseKey' ),
						onClick: () =>
							request( '/operations/cancel', {
								method: 'POST',
								data: {
									meta_key: state.metaKey,
									op_id: 'release-key',
									force: true,
								},
							} )
								.then( () => {
									notify( t( 'keyReleased' ) );
									onClose();
								} )
								.catch( ( reason ) =>
									notify(
										errorMessage(
											reason,
											t( 'requestFailed' )
										)
									)
								),
					},
				];
			}
			break;
		default:
			return null;
	}

	return (
		<Notice status={ status } onRemove={ onClose } actions={ actions }>
			{ text }
		</Notice>
	);
}

/**
 * The Post Meta table tab.
 *
 * @return {Element} Page.
 */
export default function DashboardPage() {
	const notify = useSnackbar();
	const [ overview, setOverview ] = useState(
		pageData( 'overview' ) || { has_data: false, is_rebuilding: false }
	);
	const [ isReading, setIsReading ] = useState( false );
	const [ pageError, setPageError ] = useState( '' );
	const [ showBackup, setShowBackup ] = useState(
		! pageData( 'backupNoticeDismissed' )
	);
	const [ selected, setSelected ] = useState( [] );
	const [ bulkAction, setBulkAction ] = useState( '' );
	const [ isSearchOpen, setIsSearchOpen ] = useState( null );
	const [ editing, setEditing ] = useState( null );
	// The detail row keeps its form while it collapses after closing.
	const [ lastEditing, setLastEditing ] = useState( null );
	useEffect( () => {
		if ( editing ) {
			setLastEditing( editing );
		}
	}, [ editing ] );
	const [ job, setJob ] = useState( null );

	const table = useMetaTable( overview.has_data );
	const { patchRows, reload, update } = table;

	const onRows = useCallback(
		( rows ) => {
			patchRows( rows );
			const gone = rows
				.filter( ( row ) => ! row.exists )
				.map( ( row ) => row.meta_key );
			if ( gone.length ) {
				setSelected( ( list ) =>
					list.filter( ( key ) => ! gone.includes( key ) )
				);
			}
		},
		[ patchRows ]
	);
	const runner = useBatchRunner( { onRows } );
	const isRunning = 'running' === runner.state.status;

	// The data changed on another tab (index cleared, page size changed).
	useEffect(
		() =>
			onDashboardChanged( () => {
				request( '/overview' )
					.then( ( status ) => {
						setOverview( status );
						if ( status.has_data ) {
							reload();
						}
					} )
					.catch( () => {} );
			} ),
		[ reload ]
	);

	// While another request reads the data, check every 5 seconds whether it has finished.
	useEffect( () => {
		if ( ! overview.is_rebuilding || isReading ) {
			return undefined;
		}
		const timer = setInterval( () => {
			request( '/overview' )
				.then( ( status ) => {
					setOverview( status );
					if ( ! status.is_rebuilding && status.has_data ) {
						reload();
					}
				} )
				.catch( () => {} );
		}, 5000 );

		return () => clearInterval( timer );
	}, [ overview.is_rebuilding, isReading, reload ] );

	// The selection and the open form belong to the rows of the current page.
	useEffect( () => {
		setSelected( [] );
		setEditing( null );
	}, [ table.query ] );

	// After every load only rows that are on the page stay selected, so a bulk action
	// never touches a key the user cannot see.
	useEffect( () => {
		if ( ! table.result ) {
			return;
		}
		const shown = table.result.items.map( ( item ) => item.meta_key );
		setSelected( ( list ) =>
			list.filter( ( key ) => shown.includes( key ) )
		);
	}, [ table.result ] );

	// The index was cleared elsewhere (another tab or another admin): show the empty state.
	useEffect( () => {
		if ( table.error && 'rspmeac_overview_missing' === table.error.code ) {
			request( '/overview' )
				.then( setOverview )
				.catch( () => {} );
		}
	}, [ table.error ] );

	// When an operation ends, the focus goes to the content instead of the vanished
	// Stop button.
	const wasRunning = useRef( false );
	useEffect( () => {
		const running = 'running' === runner.state.status;
		const main = document.querySelector( '.rsk-page' );
		const active = main ? main.ownerDocument.activeElement : null;
		if (
			wasRunning.current &&
			! running &&
			main &&
			( ! active || main.ownerDocument.body === active )
		) {
			main.focus( { preventScroll: true } );
		}
		wasRunning.current = running;
	}, [ runner.state.status ] );

	const readData = () => {
		setIsReading( true );
		setPageError( '' );
		setOverview( ( current ) => ( { ...current, is_rebuilding: true } ) );
		request( '/overview/rebuild', { method: 'POST' } )
			.then( ( status ) => {
				setOverview( status );
				reload();
			} )
			.catch( ( reason ) => {
				if ( reason && 'rspmeac_rebuild_running' === reason.code ) {
					setOverview( ( current ) => ( {
						...current,
						is_rebuilding: true,
					} ) );
					return;
				}
				// The scan may still be running on the server (proxy timeout): check its state.
				request( '/overview' )
					.then( setOverview )
					.catch( () => {} );
				setPageError( errorMessage( reason, t( 'requestFailed' ) ) );
			} )
			.finally( () => setIsReading( false ) );
	};

	const start = ( nextJob ) => {
		setEditing( null );
		if ( 'refresh' === nextJob.action ) {
			runner.run( nextJob ).then( ( finished ) => {
				if ( finished && 'refreshed' === finished.status ) {
					notify( t( 'rowsRefreshed' ) );
				}
			} );
			return;
		}
		setJob( nextJob );
	};

	const confirmJob = () => {
		const current = job;
		setJob( null );
		runner.run( current ).then( ( finished ) => {
			if ( ! finished ) {
				return;
			}
			// Unfinished keys stay selected after a stop or a failure.
			if ( 'done' === finished.status ) {
				setSelected( [] );
			}
			// Deleted keys change the pages and the filter choices.
			if ( 'delete' === current.action ) {
				reload();
			}
		} );
	};

	// Actions wait while a reading or another operation runs.
	const busyReason = ( () => {
		if ( isReading || overview.is_rebuilding ) {
			return isReading ? t( 'readingData' ) : t( 'rebuildRunning' );
		}
		return isRunning ? t( 'operationRunning' ) : '';
	} )();

	const backupNotice = showBackup ? (
		<DismissibleNotice
			status="warning"
			dismissLabel={ t( 'backupDismissLabel' ) }
			modalTitle={ t( 'backupModalTitle' ) }
			modalText={ t( 'backupModalText' ) }
			acknowledgeLabel={ t( 'backupAcknowledge' ) }
			closeLabel={ t( 'dialogCloseLabel' ) }
			onDismiss={ () => {
				setShowBackup( false );
				request( '/notices/backup', { method: 'DELETE' } ).catch(
					() => {}
				);
				document
					.querySelector( '.rsk-page' )
					?.focus( { preventScroll: true } );
			} }
		>
			{ t( 'backupNotice' ) }
		</DismissibleNotice>
	) : null;

	if ( ! overview.has_data ) {
		return (
			<Stack>
				{ backupNotice }
				{ pageError ? (
					<Notice
						status="error"
						onRemove={ () => setPageError( '' ) }
					>
						{ pageError }
					</Notice>
				) : null }
				<Card>
					<EmptyState
						text={ t( 'emptyNotLoaded' ) }
						action={
							<ButtonWithReason
								variant="primary"
								className="rsk-button-large"
								disabledReason={ busyReason }
								isBusy={ isReading }
								onClick={ readData }
								__next40pxDefaultSize
							>
								{ t( 'buttonReadData' ) }
							</ButtonWithReason>
						}
					/>
					{ isReading ? (
						<p className="rspmeac-reading" role="status">
							<Spinner /> { t( 'readingData' ) }
						</p>
					) : null }
				</Card>
			</Stack>
		);
	}

	const { query, result } = table;
	const facets = result ? result.facets : null;
	const sortDirection = 'desc' === query.order ? 'descending' : 'ascending';
	// The search panel is open at first while a search is active.
	const searchOpen =
		null === isSearchOpen
			? '' !== query.search ||
				'' !== query.search_key ||
				'' !== query.search_source
			: isSearchOpen;
	const total = result ? result.total : 0;
	// The count follows the rows removed by an operation without loading the page again.
	const totalLabel = fill(
		1 === total ? t( 'itemsOne' ) : t( 'itemsMany' ),
		formatNumber( total )
	);

	const columnFilter = ( labelKey, control, active ) => ( {
		filterLabel: fill( t( 'filterColumn' ), t( labelKey ) ),
		filterActiveLabel: fill( t( 'filterColumnActive' ), t( labelKey ) ),
		isFiltered: active,
		filter: control,
	} );

	const columns = [
		{
			key: 'meta_key',
			label: t( 'columnMetaKey' ),
			isSortable: true,
			...columnFilter(
				'columnMetaKey',
				<TextFilter
					label={ t( 'labelKeyContains' ) }
					value={ query.filter_meta_key }
					onChange={ ( value ) =>
						update( { filter_meta_key: value } )
					}
				/>,
				'' !== query.filter_meta_key
			),
			render: ( row ) => (
				<span className="rspmeac-key">{ row.meta_key }</span>
			),
		},
		{
			key: 'source',
			label: t( 'columnSource' ),
			isSortable: true,
			...columnFilter(
				'columnSource',
				<SelectFilter
					label={ t( 'columnSource' ) }
					value={ query.filter_source }
					facet={ facets && facets.sources }
					onChange={ ( value ) => update( { filter_source: value } ) }
				/>,
				'' !== query.filter_source
			),
		},
		{
			key: 'post_types',
			label: t( 'columnPostType' ),
			...columnFilter(
				'columnPostType',
				<>
					<SelectFilter
						label={ t( 'columnPostType' ) }
						value={ query.filter_post_type }
						facet={ facets && facets.post_types }
						onChange={ ( value ) =>
							update( { filter_post_type: value } )
						}
					/>
					<TextFilter
						label={ t( 'labelPostTypeContains' ) }
						value={ query.filter_post_type_s }
						onChange={ ( value ) =>
							update( { filter_post_type_s: value } )
						}
					/>
				</>,
				'' !== query.filter_post_type || '' !== query.filter_post_type_s
			),
			render: ( row ) => row.post_types.join( ', ' ),
		},
		{
			key: 'count',
			label: t( 'columnCount' ),
			className: 'rspmeac-number',
			isSortable: true,
			render: ( row ) => (
				<>
					<strong>{ row.count_label }</strong>
					{ row.count_details ? (
						<small className="rspmeac-count-details">
							{ row.count_details }
						</small>
					) : null }
				</>
			),
		},
		{
			key: 'size',
			label: t( 'columnSize' ),
			className: 'rspmeac-number',
			isSortable: true,
			render: ( row ) => (
				<span className="rspmeac-nowrap">{ row.size_label }</span>
			),
		},
		{
			key: 'sample',
			label: t( 'columnSample' ),
			render: ( row ) => (
				<span className="rspmeac-sample">{ row.sample }</span>
			),
		},
		{
			key: 'actions',
			label: t( 'columnActions' ),
			className: 'rsk-table__actions',
			render: ( row ) => (
				<IconActions
					actions={ [
						{
							label: writeLabel( 'actionOverwrite' ),
							icon: 'edit',
							disabled: '' !== busyReason || ! canWriteValues,
							onClick: () =>
								setEditing( {
									key: row.id,
									mode: 'overwrite',
								} ),
						},
						{
							label: writeLabel( 'actionSearchReplace' ),
							icon: 'controls-repeat',
							disabled: '' !== busyReason || ! canWriteValues,
							onClick: () =>
								setEditing( { key: row.id, mode: 'replace' } ),
						},
						{
							label: t( 'actionRefresh' ),
							icon: 'update',
							disabled: '' !== busyReason,
							onClick: () =>
								start( {
									action: 'refresh',
									metaKeys: [ row.id ],
								} ),
						},
						{
							label: t( 'actionDeleteValue' ),
							icon: 'brush',
							fallbackIcon: 'trash',
							isDestructive: true,
							disabled: '' !== busyReason,
							onClick: () =>
								start( {
									action: 'delete_value',
									metaKeys: [ row.id ],
								} ),
						},
						{
							label: t( 'actionDelete' ),
							icon: 'trash',
							isDestructive: true,
							disabled: '' !== busyReason,
							onClick: () =>
								start( {
									action: 'delete',
									metaKeys: [ row.id ],
								} ),
						},
					] }
				/>
			),
		},
	];

	const rows = result
		? result.items.map( ( item ) => ( { ...item, id: item.meta_key } ) )
		: [];

	const progress = runner.state;
	const percent =
		isRunning && progress.total
			? Math.floor( ( 100 * progress.completed ) / progress.total )
			: 0;

	return (
		<Stack>
			{ backupNotice }
			{ pageError ? (
				<Notice status="error" onRemove={ () => setPageError( '' ) }>
					{ pageError }
				</Notice>
			) : null }
			{ table.error && 'rspmeac_overview_missing' !== table.error.code ? (
				<Notice status="error" isDismissible={ false }>
					{ errorMessage( table.error, t( 'requestFailed' ) ) }
				</Notice>
			) : null }
			<OperationNotice state={ runner.state } onClose={ runner.clear } />

			<Card
				title={ t( 'tableTitle' ) }
				aside={
					<span className="rsk-muted rsk-table-tools__count">
						{ selected.length > 0
							? fill(
									t( 'selectedAndTotal' ),
									formatNumber( selected.length ),
									totalLabel
								)
							: totalLabel }
					</span>
				}
			>
				{ isRunning && 'refresh' !== progress.action ? (
					<div className="rspmeac-running" aria-busy="true">
						<p className="screen-reader-text" role="status">
							{ fill(
								t( 'operationStarted' ),
								actionLabel( progress.action ),
								progress.metaKey
							) }
						</p>
						<Progress
							label={ fill(
								t( 'progressLabel' ),
								actionLabel( progress.action ),
								progress.metaKey
							) }
							value={ progress.completed || 0 }
							max={ Math.max( 1, progress.total || 0 ) }
							valueText={ fill(
								t( 'progressValue' ),
								formatNumber( percent ),
								formatNumber( progress.completed || 0 ),
								formatNumber( progress.total || 0 )
							) }
							isRunning
						/>
						{ progress.waiting ? (
							<p className="rsk-help" role="status">
								{ 'busy' === progress.waiting
									? t( 'busyWaiting' )
									: t( 'retrying' ) }
							</p>
						) : null }
						<Button
							variant="secondary"
							onClick={ runner.stop }
							disabled={ progress.stopping }
							__next40pxDefaultSize
						>
							{ progress.stopping
								? t( 'stopping' )
								: t( 'stopAfterBatch' ) }
						</Button>
					</div>
				) : null }

				<div className="rsk-table-tools">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ t( 'labelBulkActions' ) }
						hideLabelFromVision
						value={ bulkAction }
						options={ [
							{ value: '', label: t( 'bulkActions' ) },
							{ value: 'refresh', label: t( 'bulkRefresh' ) },
							{ value: 'delete', label: t( 'bulkDelete' ) },
							{
								value: 'delete_value',
								label: t( 'bulkDeleteValue' ),
							},
						] }
						onChange={ setBulkAction }
					/>
					<ButtonWithReason
						variant="secondary"
						disabledReason={
							busyReason ||
							( 0 === selected.length || '' === bulkAction
								? t( 'selectAction' )
								: '' )
						}
						onClick={ () =>
							start( { action: bulkAction, metaKeys: selected } )
						}
						__next40pxDefaultSize
					>
						{ t( 'buttonApply' ) }
					</ButtonWithReason>
					<div className="rsk-table-tools__end">
						<DisclosureToggle
							label={ t( 'searchPanel' ) }
							startIcon="search"
							isOpen={ searchOpen }
							controls="rspmeac-search-panel"
							onToggle={ () => setIsSearchOpen( ! searchOpen ) }
						/>
						<ButtonWithReason
							variant="secondary"
							disabledReason={ busyReason }
							isBusy={ isReading }
							onClick={ readData }
							__next40pxDefaultSize
						>
							{ t( 'buttonRefreshAll' ) }
						</ButtonWithReason>
					</div>
				</div>

				<DisclosurePanel
					id="rspmeac-search-panel"
					isOpen={ searchOpen }
				>
					<AdvancedSearch
						query={ query }
						facets={ facets }
						onSearch={ update }
					/>
				</DisclosurePanel>

				<DataTable
					isMiddle
					columns={ columns }
					rows={ rows }
					sort={ { key: query.orderby, direction: sortDirection } }
					onSort={ ( key ) => {
						const isCurrent = key === query.orderby;
						// Count and Size start with the largest, the text columns with A.
						const first =
							'count' === key || 'size' === key ? 'desc' : 'asc';
						update( {
							orderby: key,
							order: isCurrent
								? ( 'asc' === query.order && 'desc' ) || 'asc'
								: first,
						} );
					} }
					selected={ selected }
					onSelect={ setSelected }
					selectAllLabel={ t( 'selectAllLabel' ) }
					rowLabel={ ( row ) =>
						fill( t( 'selectRowLabel' ), row.meta_key )
					}
					expandedRowId={ editing ? editing.key : undefined }
					renderExpanded={ ( row ) => {
						const form = editing || lastEditing;
						if ( ! form ) {
							return null;
						}

						return (
							<InlineEdit
								key={ row.id + form.mode }
								metaKey={ row.id }
								mode={ form.mode }
								onCancel={ () => setEditing( null ) }
								onSubmit={ ( { action, values } ) =>
									start( {
										action,
										metaKeys: [ row.id ],
										values,
									} )
								}
							/>
						);
					} }
					isCompact
					emptyText={ t( 'tableNoMatch' ) }
					isLoading={ table.isLoading }
					loadingLabel={ t( 'tableLoading' ) }
				/>

				<Pagination
					current={ query.page }
					total={ result ? result.pages : 0 }
					onChange={ table.setPage }
					label={ t( 'paginationLabel' ) }
					previousLabel={ t( 'paginationPrevious' ) }
					nextLabel={ t( 'paginationNext' ) }
					pageLabel={ ( number ) =>
						fill( t( 'pageNumber' ), formatNumber( number ) )
					}
					jumpLabel={ t( 'jumpLabel' ) }
					jumpButtonLabel={ t( 'jumpButton' ) }
				/>
			</Card>

			{ job ? (
				<ConfirmOperation
					job={ job }
					onConfirm={ confirmJob }
					onCancel={ () => setJob( null ) }
				/>
			) : null }
		</Stack>
	);
}
