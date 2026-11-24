/**
 * The `accordion` behaviour: the `blicks/accordion` Interactivity store, for the Expand all button
 * `Fold.php` writes at render. See ./accordion-core.ts for what it does.
 *
 *   <div class="bl-fold__tools">
 *     <button class="bl-fold__all" hidden
 *             data-wp-interactive="blicks/accordion"
 *             data-wp-init="callbacks.show"           shown once the behaviour runs
 *             data-wp-on--click="actions.toggle">…</button>
 *   </div>
 */
import { getElement, store } from '@wordpress/interactivity';
import * as core from './accordion-core';

store( 'blicks/accordion', {
	actions: {
		toggle() {
			const wrapper = core.wrapperOf( getElement().ref );
			if ( wrapper ) core.toggleAll( wrapper );
		},
	},
	callbacks: {
		show() {
			const button = getElement().ref as HTMLElement | null;
			const wrapper = core.wrapperOf( button );
			if ( ! button || ! wrapper ) return;
			button.hidden = false;
			core.synced( wrapper );
			// A visitor opening or closing items by hand keeps the button's words true.
			wrapper.addEventListener( 'toggle', () => core.synced( wrapper ), true );
		},
	},
} );
