/**
 * The meta operations: their names and confirmation texts.
 */

import { t } from '../strings';

const LABELS = {
	delete: 'actionDelete',
	delete_value: 'actionDeleteValue',
	overwrite: 'actionOverwrite',
	search_replace_value: 'actionSearchReplace',
	search_replace_value_and_key: 'actionSearchReplace',
	refresh: 'actionRefresh',
};

const CONFIRMATIONS = {
	delete: 'confirmDelete',
	delete_value: 'confirmDeleteValue',
	overwrite: 'confirmOverwrite',
	search_replace_value: 'confirmSearchReplaceValue',
	search_replace_value_and_key: 'confirmSearchReplaceValueAndKey',
};

/**
 * Name of an action (also the label of its confirm button).
 *
 * @param {string} action Action type.
 * @return {string} Name.
 */
export function actionLabel( action ) {
	return t( LABELS[ action ] || action );
}

/**
 * Confirmation sentence of an action on one meta key.
 *
 * @param {string} action Action type.
 * @return {string} Sentence.
 */
export function confirmationText( action ) {
	return t( CONFIRMATIONS[ action ] || 'confirmDelete' );
}
