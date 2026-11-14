/**
 * Short messages at the bottom of the screen (Snackbar), shared by the pages of the app.
 */

import { createContext, useContext } from '@wordpress/element';

export const SnackbarContext = createContext( () => {} );

/**
 * Returns the function that shows a short message at the bottom of the screen.
 *
 * @return {(text: string) => void} Show a message.
 */
export function useSnackbar() {
	return useContext( SnackbarContext );
}
