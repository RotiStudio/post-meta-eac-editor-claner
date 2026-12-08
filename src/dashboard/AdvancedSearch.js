/**
 * Advanced search panel: where to search, an exact meta key, a source, and the search term.
 */

import { useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	ComboboxControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import {
	AsyncCombobox,
	ButtonRow,
	Grid,
	KitIcon,
} from '../../kit/js/components';
import { t, pageData } from '../strings';
import { request } from '../api';

const EMPTY = 'rspmeac_empty';

/**
 * The search form.
 *
 * @param {Object}                    props
 * @param {Object}                    props.query    Current query.
 * @param {Object}                    props.facets   Filter choices `{ sources: { values, has_empty } }`.
 * @param {(changes: Object) => void} props.onSearch Applies the search.
 * @return {Element} Form.
 */
export default function AdvancedSearch( { query, facets, onSearch } ) {
	const [ searchIn, setSearchIn ] = useState( query.search_in );
	const [ metaKey, setMetaKey ] = useState( query.search_key );
	const [ source, setSource ] = useState( query.search_source );
	const [ term, setTerm ] = useState( query.search );

	const sourceOptions = [
		...( facets && facets.sources.has_empty
			? [ { value: EMPTY, label: t( 'optionNoValue' ) } ]
			: [] ),
		...( facets
			? facets.sources.values.map( ( value ) => ( {
					value,
					label: value,
				} ) )
			: [] ),
	];

	const submit = ( event ) => {
		event.preventDefault();
		onSearch( {
			search_in: searchIn,
			search_key: metaKey || '',
			search_source: source || '',
			search: term,
		} );
	};

	const reset = () => {
		setSearchIn( 'all' );
		setMetaKey( '' );
		setSource( '' );
		setTerm( '' );
		onSearch( {
			search_in: 'all',
			search_key: '',
			search_source: '',
			search: '',
		} );
	};

	return (
		<form onSubmit={ submit } className="rspmeac-search">
			<Grid columns="2">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ t( 'labelSearchIn' ) }
					value={ searchIn }
					options={ [
						{ value: 'all', label: t( 'searchInAll' ) },
						{ value: 'meta_key', label: t( 'searchInMetaKey' ) },
						{ value: 'post_type', label: t( 'searchInPostType' ) },
						{
							value: 'field_content',
							label: t( 'searchInFieldContent' ),
						},
					] }
					onChange={ setSearchIn }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="search"
					label={ t( 'labelSearchTerm' ) }
					value={ term }
					maxLength={ pageData( 'searchMaxLength' ) || 99 }
					onChange={ setTerm }
				/>
				<AsyncCombobox
					label={ t( 'labelSearchKey' ) }
					help={ t( 'helpSearchKey' ) }
					value={ metaKey }
					onChange={ ( value ) => setMetaKey( value || '' ) }
					fetchOptions={ ( text ) =>
						request(
							addQueryArgs( '/meta-keys/suggest', {
								search: text,
								selected: metaKey,
							} )
						)
					}
					loadingLabel={ t( 'tableLoading' ) }
				/>
				<ComboboxControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ t( 'labelSearchSource' ) }
					value={ source }
					options={ sourceOptions }
					onChange={ ( value ) => setSource( value || '' ) }
				/>
			</Grid>
			<ButtonRow>
				<Button
					variant="secondary"
					type="submit"
					icon={ <KitIcon icon="search" /> }
					__next40pxDefaultSize
				>
					{ t( 'buttonSearch' ) }
				</Button>
				<Button
					variant="tertiary"
					onClick={ reset }
					__next40pxDefaultSize
				>
					{ t( 'buttonCancel' ) }
				</Button>
			</ButtonRow>
		</form>
	);
}
