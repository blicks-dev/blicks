// @vitest-environment jsdom
import { beforeEach, describe, expect, it } from 'vitest';
import { allOpen, itemsOf, synced, toggleAll } from './accordion-core';

const item = ( name = '', open = false, body = '' ) => `<details class="bl-accordion-item"${ name ? ` name="${ name }"` : '' }${ open ? ' open' : '' }><summary>Q</summary><div>${ body }</div></details>`;

let wrapper: HTMLElement;

beforeEach( () => {
	document.body.innerHTML = `<div class="bl-fold"><div class="bl-fold__tools"><button class="bl-fold__all" aria-pressed="false"></button></div>${ item( 'g', true ) }${ item( 'g' ) }${ item( 'g', false, `<div class="bl-fold">${ item( 'inner' ) }</div>` ) }</div>`;
	wrapper = document.querySelector( '.bl-fold' ) as HTMLElement;
} );

describe( 'Expand all', () => {
	it( 'counts only the wrapper’s own items, not a nested Accordion’s', () => {
		expect( itemsOf( wrapper ) ).toHaveLength( 3 );
		expect( itemsOf( wrapper.querySelector( '.bl-fold .bl-fold' ) as HTMLElement ) ).toHaveLength( 1 );
	} );

	it( 'opens every item without a shared name, so the browser closes none', () => {
		expect( toggleAll( wrapper ) ).toBe( true );
		const items = itemsOf( wrapper );
		expect( items.every( ( d ) => d.open ) ).toBe( true );
		expect( items.map( ( d ) => d.getAttribute( 'name' ) ) ).toEqual( [ null, null, null ] );
		expect( wrapper.hasAttribute( 'data-bl-all-open' ) ).toBe( true );
		expect( wrapper.querySelector( '.bl-fold__all' )?.getAttribute( 'aria-pressed' ) ).toBe( 'true' );
		expect( ( wrapper.querySelector( '.bl-fold .bl-fold details' ) as HTMLDetailsElement ).open ).toBe( false );
	} );

	it( 'closes them all and gives back the name', () => {
		toggleAll( wrapper );
		expect( toggleAll( wrapper ) ).toBe( false );
		const items = itemsOf( wrapper );
		expect( items.some( ( d ) => d.open ) ).toBe( false );
		expect( items.map( ( d ) => d.getAttribute( 'name' ) ) ).toEqual( [ 'g', 'g', 'g' ] );
		expect( wrapper.hasAttribute( 'data-bl-all-open' ) ).toBe( false );
	} );

	it( 'offers Expand all again when a visitor closes one by hand', () => {
		toggleAll( wrapper );
		itemsOf( wrapper )[ 1 ].open = false;
		synced( wrapper );
		expect( allOpen( wrapper ) ).toBe( false );
		expect( wrapper.hasAttribute( 'data-bl-all-open' ) ).toBe( false );
		expect( wrapper.querySelector( '.bl-fold__all' )?.getAttribute( 'aria-pressed' ) ).toBe( 'false' );
	} );
} );
