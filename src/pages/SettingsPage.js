/**
 * Settings tab: batch size, rows per page, page width, uninstall behaviour, and clearing the overview index.
 */

import { useState } from '@wordpress/element';
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import {
	ButtonRow,
	Card,
	FieldRow,
	FluidWidthToggle,
	KeepDataToggle,
	SettingsSection,
	Stack,
} from '../../kit/js/components';
import { t, pageData, fill } from '../strings';
import { request, errorMessage } from '../api';
import { useSnackbar } from '../snackbar';
import { notifyDashboardChanged } from '../dashboard-state';

/**
 * Whether the rows-per-page value is a whole number in the allowed range.
 *
 * @param {string} value Field value.
 * @param {Object} range `{ min, max }`.
 * @return {boolean} True when valid.
 */
function isValidItemsPerPage( value, range ) {
	if ( ! /^\d+$/.test( String( value ).trim() ) ) {
		return false;
	}
	const number = Number( value );

	return number >= range.min && number <= range.max;
}

/**
 * The Settings tab.
 *
 * @return {Element} Page.
 */
export default function SettingsPage() {
	const notify = useSnackbar();
	const initial = pageData( 'settings' ) || {};
	const range = pageData( 'itemsPerPage' ) || { min: 10, max: 500 };

	const speeds = pageData( 'processSpeeds' ) || [];
	const [ processSpeed, setProcessSpeed ] = useState(
		speeds.includes( initial.process_speed )
			? String( initial.process_speed )
			: String( speeds[ 0 ] )
	);
	const [ itemsPerPage, setItemsPerPage ] = useState(
		String( initial.items_per_page )
	);
	const [ keepData, setKeepData ] = useState( false !== initial.keep_data );
	const [ fluidWidth, setFluidWidth ] = useState(
		Boolean( initial.fluid_width )
	);
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ showErrors, setShowErrors ] = useState( false );
	const [ isDialogOpen, setIsDialogOpen ] = useState( false );
	const [ isClearing, setIsClearing ] = useState( false );

	const itemsValid = isValidItemsPerPage( itemsPerPage, range );
	const itemsError =
		showErrors && ! itemsValid
			? fill( t( 'errorItemsPerPage' ), range.min, range.max )
			: '';

	const save = ( event ) => {
		event.preventDefault();
		setShowErrors( true );
		if ( ! itemsValid ) {
			document.getElementById( 'rspmeac-items-per-page' )?.focus();
			return;
		}

		setIsSaving( true );
		setError( '' );
		request( '/settings', {
			method: 'POST',
			data: {
				process_speed: Number( processSpeed ),
				items_per_page: Number( itemsPerPage ),
				keep_data: keepData,
				fluid_width: fluidWidth,
			},
		} )
			.then( ( saved ) => {
				if ( saved.items_per_page !== initial.items_per_page ) {
					notifyDashboardChanged();
				}
				setProcessSpeed( String( saved.process_speed ) );
				setItemsPerPage( String( saved.items_per_page ) );
				setKeepData( Boolean( saved.keep_data ) );
				setFluidWidth( Boolean( saved.fluid_width ) );
				setShowErrors( false );
				notify( t( 'settingsSaved' ) );
			} )
			.catch( ( reason ) =>
				setError( errorMessage( reason, t( 'requestFailed' ) ) )
			)
			.finally( () => setIsSaving( false ) );
	};

	const clearIndex = () => {
		// The busy button stays enabled (RS Sitekit shows the red stripes only
		// then), so a second click is ignored here.
		if ( isClearing ) {
			return;
		}
		setIsClearing( true );
		setError( '' );
		request( '/overview', { method: 'DELETE' } )
			.then( () => {
				notifyDashboardChanged();
				notify( t( 'indexCleared' ) );
			} )
			.catch( ( reason ) =>
				setError( errorMessage( reason, t( 'requestFailed' ) ) )
			)
			.finally( () => {
				setIsClearing( false );
				setIsDialogOpen( false );
			} );
	};

	const speedOptions = speeds.map( ( speed ) => ( {
		value: String( speed ),
		label: fill( t( 'optionPostsPerBatch' ), speed ),
	} ) );

	return (
		<Stack>
			{ error ? (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) : null }

			<Card title={ t( 'settingsTitle' ) }>
				<form onSubmit={ save } noValidate>
					<SettingsSection title={ t( 'sectionProcessing' ) }>
						<FieldRow
							label={ t( 'labelProcessSpeed' ) }
							htmlFor="rspmeac-process-speed"
							description={ t( 'helpProcessSpeed' ) }
						>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								id="rspmeac-process-speed"
								label={ t( 'labelProcessSpeed' ) }
								hideLabelFromVision
								value={ processSpeed }
								options={ speedOptions }
								onChange={ setProcessSpeed }
							/>
						</FieldRow>
						<FieldRow
							label={ t( 'labelItemsPerPage' ) }
							htmlFor="rspmeac-items-per-page"
							description={
								itemsError ? undefined : t( 'helpItemsPerPage' )
							}
						>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								id="rspmeac-items-per-page"
								className={
									'rsk-width-xs' +
									( itemsError ? ' rsk-is-error' : '' )
								}
								label={ t( 'labelItemsPerPage' ) }
								hideLabelFromVision
								type="number"
								min={ range.min }
								max={ range.max }
								value={ itemsPerPage }
								onChange={ setItemsPerPage }
								help={ itemsError || undefined }
								aria-invalid={ itemsError ? 'true' : undefined }
							/>
						</FieldRow>
					</SettingsSection>

					<SettingsSection title={ t( 'sectionDisplay' ) }>
						<FieldRow label={ t( 'labelFullWidth' ) }>
							<FluidWidthToggle
								label={ t( 'toggleFullWidth' ) }
								help={ t( 'helpFullWidth' ) }
								checked={ fluidWidth }
								onChange={ setFluidWidth }
							/>
						</FieldRow>
					</SettingsSection>

					<SettingsSection title={ t( 'sectionUninstall' ) }>
						<FieldRow label={ t( 'labelPluginData' ) }>
							<KeepDataToggle
								label={ t( 'labelKeepData' ) }
								help={ t( 'helpKeepData' ) }
								offWarning={ t( 'noteRemoveData' ) }
								checked={ keepData }
								onChange={ setKeepData }
								dialogTitle={ t( 'keepDataDialogTitle' ) }
								dialogText={ t( 'keepDataDialogText' ) }
								confirmLabel={ t( 'keepDataConfirm' ) }
								cancelLabel={ t( 'buttonCancel' ) }
							/>
						</FieldRow>
					</SettingsSection>

					<ButtonRow>
						<Button
							variant="primary"
							type="submit"
							isBusy={ isSaving }
							disabled={ isSaving }
							__next40pxDefaultSize
						>
							{ isSaving
								? t( 'savingSettings' )
								: t( 'buttonSaveSettings' ) }
						</Button>
					</ButtonRow>
				</form>
			</Card>

			<Card
				title={ t( 'sectionIndex' ) }
				description={ t( 'helpIndex' ) }
			>
				<ButtonRow>
					<Button
						variant="secondary"
						onClick={ () => setIsDialogOpen( true ) }
						__next40pxDefaultSize
					>
						{ t( 'buttonClearIndex' ) }
					</Button>
				</ButtonRow>
			</Card>

			{ isDialogOpen ? (
				<Modal
					title={ t( 'dialogClearIndexTitle' ) }
					onRequestClose={ () => setIsDialogOpen( false ) }
					overlayClassName="rsk-portal"
					size="small"
				>
					<p>{ t( 'dialogClearIndexText' ) }</p>
					<ButtonRow alignEnd>
						<Button
							variant="tertiary"
							onClick={ () => setIsDialogOpen( false ) }
							__next40pxDefaultSize
						>
							{ t( 'buttonCancel' ) }
						</Button>
						<Button
							variant="primary"
							isDestructive
							isBusy={ isClearing }
							onClick={ clearIndex }
							__next40pxDefaultSize
						>
							{ isClearing
								? t( 'buttonClearingIndex' )
								: t( 'buttonClearIndex' ) }
						</Button>
					</ButtonRow>
				</Modal>
			) : null }
		</Stack>
	);
}
