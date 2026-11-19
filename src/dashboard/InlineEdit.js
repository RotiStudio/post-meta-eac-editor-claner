/**
 * Detail row of a meta key: the form of an overwrite or a search and replace.
 */

import { useState } from '@wordpress/element';
import { Button, CheckboxControl, TextControl } from '@wordpress/components';
import { ButtonRow, Grid } from '../../kit/js/components';
import { t, fill } from '../strings';

/**
 * The inline edit form.
 *
 * @param {Object}                props
 * @param {string}                props.metaKey  Meta key.
 * @param {string}                props.mode     `overwrite` or `replace`.
 * @param {(job: Object) => void} props.onSubmit Called with `{ action, values }`.
 * @param {() => void}            props.onCancel Closes the form.
 * @return {Element} Form.
 */
export default function InlineEdit( { metaKey, mode, onSubmit, onCancel } ) {
	const [ newValue, setNewValue ] = useState( '' );
	const [ search, setSearch ] = useState( '' );
	const [ replace, setReplace ] = useState( '' );
	const [ inKeys, setInKeys ] = useState( false );
	const [ showError, setShowError ] = useState( false );

	const submit = ( event ) => {
		event.preventDefault();
		if ( 'overwrite' === mode ) {
			onSubmit( {
				action: 'overwrite',
				values: { new_value: newValue },
			} );
			return;
		}
		if ( '' === search ) {
			setShowError( true );
			return;
		}
		onSubmit( {
			action: inKeys
				? 'search_replace_value_and_key'
				: 'search_replace_value',
			values: { search, replace },
		} );
	};

	return (
		<form onSubmit={ submit } className="rspmeac-inline-edit">
			{ 'overwrite' === mode ? (
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ fill( t( 'labelNewValue' ), metaKey ) }
					help={ t( 'helpNewValue' ) }
					value={ newValue }
					onChange={ setNewValue }
				/>
			) : (
				<>
					<Grid columns="2">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							className={
								showError && '' === search
									? 'rsk-is-error'
									: undefined
							}
							label={ t( 'labelSearchFor' ) }
							value={ search }
							onChange={ setSearch }
							help={
								showError && '' === search
									? t( 'errorSearchEmpty' )
									: undefined
							}
							aria-invalid={
								showError && '' === search ? 'true' : undefined
							}
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ t( 'labelReplaceWith' ) }
							value={ replace }
							onChange={ setReplace }
						/>
					</Grid>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ t( 'labelReplaceKeys' ) }
						help={ t( 'helpReplaceKeys' ) }
						checked={ inKeys }
						onChange={ setInKeys }
					/>
				</>
			) }
			<ButtonRow>
				<Button variant="secondary" type="submit" __next40pxDefaultSize>
					{ t( 'buttonContinue' ) }
				</Button>
				<Button
					variant="tertiary"
					onClick={ onCancel }
					__next40pxDefaultSize
				>
					{ t( 'buttonCancel' ) }
				</Button>
			</ButtonRow>
		</form>
	);
}
