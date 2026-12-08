/**
 * Confirmation of an operation in a Modal, with a dry-run preview of what would change.
 */

import { useEffect, useRef, useState } from '@wordpress/element';
import { Button, Modal, Notice, Spinner } from '@wordpress/components';
import { ButtonRow, Progress } from '../../kit/js/components';
import { t, fill, formatNumber } from '../strings';
import { request, errorMessage } from '../api';
import { actionLabel, confirmationText } from './actions';

/**
 * Preview of one meta key: the first batch at once, every batch on request.
 *
 * @param {Object} props
 * @param {Object} props.job Operation: `{ action, metaKeys: [ key ], values }`.
 * @return {Element} Preview.
 */
function KeyPreview( { job } ) {
	const [ first, setFirst ] = useState( null );
	const [ all, setAll ] = useState( null );
	const [ error, setError ] = useState( '' );
	const cancelled = useRef( false );

	const operation = {
		meta_key: job.metaKeys[ 0 ],
		action: job.action,
		...job.values,
	};

	useEffect( () => {
		cancelled.current = false;
		request( '/operations/preview', {
			method: 'POST',
			data: { ...operation, preview_limit: 5 },
		} )
			.then( ( result ) => ! cancelled.current && setFirst( result ) )
			.catch(
				( reason ) =>
					! cancelled.current &&
					setError( errorMessage( reason, t( 'requestFailed' ) ) )
			);

		return () => {
			cancelled.current = true;
		};
		// The job does not change while the dialog is open.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	const checkAll = async () => {
		let cursor = 0;
		let completed = 0;
		let changed = 0;
		let skipped = 0;
		setAll( { running: true, completed: 0, total: first.total } );
		try {
			for (;;) {
				const result = await request( '/operations/preview', {
					method: 'POST',
					data: { ...operation, cursor, completed, preview_limit: 0 },
				} );
				if ( cancelled.current ) {
					return;
				}
				changed += result.batch.changed;
				skipped += result.batch.skipped;
				cursor = result.cursor;
				completed = result.completed;
				setAll( {
					running: 'continue' === result.status,
					completed,
					total: result.total,
					changed,
					skipped,
				} );
				if ( 'continue' !== result.status ) {
					return;
				}
			}
		} catch ( reason ) {
			if ( cancelled.current ) {
				return;
			}
			setAll( null );
			setError( errorMessage( reason, t( 'requestFailed' ) ) );
		}
	};

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}

	if ( ! first ) {
		return (
			<p className="rspmeac-preview__loading">
				<Spinner /> { t( 'previewChecking' ) }
			</p>
		);
	}

	const isComplete = 'continue' !== first.status;
	const changed = all && ! all.running ? all.changed : first.batch.changed;
	const skipped = all && ! all.running ? all.skipped : first.batch.skipped;

	return (
		<div className="rspmeac-preview" aria-live="polite">
			<p>{ fill( t( 'previewPosts' ), formatNumber( first.total ) ) }</p>
			{ isComplete || ( all && ! all.running ) ? (
				<p>
					{ 0 === changed
						? t( 'previewNothing' )
						: fill(
								t( 'previewAllChanged' ),
								formatNumber( changed )
							) }
				</p>
			) : (
				<p>
					{ fill(
						t( 'previewFirstBatch' ),
						formatNumber( first.batch.changed ),
						formatNumber( first.batch.walked )
					) }
				</p>
			) }
			{ skipped > 0 ? (
				<p>
					{ fill( t( 'previewSkipped' ), formatNumber( skipped ) ) }
				</p>
			) : null }

			{ first.preview.length > 0 ? (
				<>
					<p className="rspmeac-preview__heading">
						{ t( 'previewExamples' ) }
					</p>
					<ul className="rspmeac-preview__list">
						{ first.preview.map( ( example ) => (
							<li key={ example.meta_id }>
								<span className="rspmeac-preview__post">
									{ fill(
										t( 'previewPost' ),
										example.post_id
									) }
								</span>
								<code>
									{ '' === example.before
										? t( 'previewEmpty' )
										: example.before }
								</code>
								<span aria-hidden="true"> → </span>
								<code>
									{ null === example.after
										? t( 'previewDeleted' )
										: example.after || t( 'previewEmpty' ) }
								</code>
							</li>
						) ) }
					</ul>
				</>
			) : null }

			{ ! isComplete && ! all ? (
				<Button variant="link" onClick={ checkAll }>
					{ t( 'previewCheckAll' ) }
				</Button>
			) : null }
			{ all && all.running ? (
				<Progress
					label={ t( 'previewChecking' ) }
					value={ all.completed }
					max={ Math.max( 1, all.total ) }
					valueText={ fill(
						t( 'progressValue' ),
						formatNumber(
							Math.floor(
								( 100 * all.completed ) /
									Math.max( 1, all.total )
							)
						),
						formatNumber( all.completed ),
						formatNumber( all.total )
					) }
					isRunning
				/>
			) : null }
		</div>
	);
}

/**
 * Number of posts a bulk action touches.
 *
 * @param {Object} props
 * @param {Object} props.job Operation.
 * @return {Element} Count.
 */
function BulkCount( { job } ) {
	const [ total, setTotal ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		let active = true;
		request( '/operations/count', {
			method: 'POST',
			data: { action: job.action, meta_keys: job.metaKeys },
		} )
			.then( ( result ) => active && setTotal( result.total ) )
			.catch(
				( reason ) =>
					active &&
					setError( errorMessage( reason, t( 'requestFailed' ) ) )
			);

		return () => {
			active = false;
		};
	}, [ job ] );

	// The keys are listed, so the user sees exactly what the action touches.
	const shown = job.metaKeys.slice( 0, 20 );

	return (
		<>
			<ul className="rspmeac-preview__keys">
				{ shown.map( ( key ) => (
					<li key={ key }>
						<code>{ key }</code>
					</li>
				) ) }
			</ul>
			{ job.metaKeys.length > shown.length ? (
				<p>
					{ fill(
						t( 'moreKeys' ),
						formatNumber( job.metaKeys.length - shown.length )
					) }
				</p>
			) : null }
			{ error ? (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) : null }
			{ ! error && null === total ? (
				<p className="rspmeac-preview__loading">
					<Spinner /> { t( 'previewChecking' ) }
				</p>
			) : null }
			{ null !== total ? (
				<p>{ fill( t( 'bulkPosts' ), formatNumber( total ) ) }</p>
			) : null }
		</>
	);
}

/**
 * The confirmation dialog.
 *
 * @param {Object}     props
 * @param {Object}     props.job       Operation: `{ action, metaKeys, values }`.
 * @param {() => void} props.onConfirm Runs the operation.
 * @param {() => void} props.onCancel  Closes the dialog.
 * @return {Element} Modal.
 */
export default function ConfirmOperation( { job, onConfirm, onCancel } ) {
	const isBulk = job.metaKeys.length > 1;

	return (
		<Modal
			title={
				isBulk
					? t( 'dialogTitleBulk' )
					: fill( t( 'dialogTitleKey' ), job.metaKeys[ 0 ] )
			}
			onRequestClose={ onCancel }
			overlayClassName="rsk-portal"
			size="medium"
		>
			<p>
				{ isBulk
					? fill(
							t( 'confirmBulk' ),
							formatNumber( job.metaKeys.length )
						)
					: confirmationText( job.action ) }
			</p>
			{ job.values &&
			job.values.search &&
			'string' === typeof job.values.replace &&
			job.values.replace.includes( job.values.search ) ? (
				<Notice status="warning" isDismissible={ false }>
					{ t( 'warningReplaceContainsSearch' ) }
				</Notice>
			) : null }
			{ isBulk ? <BulkCount job={ job } /> : <KeyPreview job={ job } /> }
			<ButtonRow alignEnd>
				<Button
					variant="tertiary"
					onClick={ onCancel }
					__next40pxDefaultSize
				>
					{ t( 'buttonCancel' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive
					onClick={ onConfirm }
					__next40pxDefaultSize
				>
					{ actionLabel( job.action ) }
				</Button>
			</ButtonRow>
		</Modal>
	);
}
