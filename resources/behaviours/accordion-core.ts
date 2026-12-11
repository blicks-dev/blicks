/**
 * The `accordion` behaviour as plain functions: the Expand all button of an Accordion, or of a Loop
 * in its Accordion layout. Opening and closing an item needs no script — each is the browser's own
 * `<details>`, and one-at-a-time is their shared `name`. Only Expand all needs this: the browser
 * closes the others when an item with a `name` opens, so while everything is open the items lose
 * their `name` (kept in `data-bl-name`), and get it back on Close all.
 *
 * The button is the first `.bl-fold__all` inside a `.bl-fold` wrapper; the wrapper's items are the
 * `details.bl-accordion-item` whose nearest `.bl-fold` is that wrapper, so an Accordion inside a
 * panel keeps its own. `data-bl-all-open` on the wrapper switches the button's words.
 */

export const WRAPPER = '.bl-fold';
export const ITEM = 'details.bl-accordion-item';

export function wrapperOf( el: Element | null | undefined ): HTMLElement | null {
	return ( el?.closest?.( WRAPPER ) as HTMLElement | null ) ?? null;
}

/** The wrapper's own items, not those of an Accordion nested in one of them. */
export function itemsOf( wrapper: HTMLElement ): HTMLDetailsElement[] {
	return Array.from( wrapper.querySelectorAll< HTMLDetailsElement >( ITEM ) ).filter( ( d ) => wrapperOf( d ) === wrapper );
}

export function allOpen( wrapper: HTMLElement ): boolean {
	const items = itemsOf( wrapper );
	return items.length > 0 && items.every( ( d ) => d.open );
}

/** Opens every item, or closes them all when they already are open. Returns whether all are open now. */
export function toggleAll( wrapper: HTMLElement ): boolean {
	const items = itemsOf( wrapper );
	const open = ! allOpen( wrapper );
	items.forEach( ( d ) => {
		if ( open ) {
			const name = d.getAttribute( 'name' );
			if ( name ) {
				d.dataset.blName = name;
				d.removeAttribute( 'name' );
			}
			d.open = true;
		} else {
			d.open = false;
			if ( d.dataset.blName ) {
				d.setAttribute( 'name', d.dataset.blName );
				delete d.dataset.blName;
			}
		}
	} );
	wrapper.toggleAttribute( 'data-bl-all-open', open );
	wrapper.querySelector( '.bl-fold__all' )?.setAttribute( 'aria-pressed', String( open ) );
	return open;
}

/** After a visitor closes one item by hand, the button offers Expand all again. */
export function synced( wrapper: HTMLElement ): void {
	const open = allOpen( wrapper );
	wrapper.toggleAttribute( 'data-bl-all-open', open );
	wrapper.querySelector( '.bl-fold__all' )?.setAttribute( 'aria-pressed', String( open ) );
}
