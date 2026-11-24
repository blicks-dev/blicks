import { describe, expect, it } from 'vitest';
import { cleanFold, foldClasses, foldPatch, FOLD_DEFAULTS } from './fold';

describe( 'fold settings', () => {
	it( 'defaults anything unknown or missing', () => {
		expect( cleanFold( undefined ) ).toEqual( FOLD_DEFAULTS );
		expect( cleanFold( { kind: 'tabs', icon: 'arrow', side: 'top', gap: 'huge', single: 'yes', first: 1 } ) ).toEqual( FOLD_DEFAULTS );
		expect( cleanFold( { kind: 'cards', icon: 'plus', side: 'start', gap: 'small', single: true, first: true, all: true, faq: true } ) ).toEqual( { kind: 'cards', icon: 'plus', side: 'start', gap: 'small', single: true, first: true, all: true, faq: true } );
	} );

	it( 'stores only what differs from the defaults', () => {
		expect( foldPatch( FOLD_DEFAULTS ) ).toEqual( {} );
		expect( foldPatch( { ...FOLD_DEFAULTS, kind: 'plain', faq: true } ) ).toEqual( { kind: 'plain', faq: true } );
	} );

	it( 'names the look in classes, as Fold::classes() does', () => {
		expect( foldClasses( {} ) ).toEqual( [ 'bl-fold', 'bl-fold--lines', 'bl-fold--icon-chevron', 'bl-fold--side-end' ] );
		expect( foldClasses( { kind: 'cards', icon: 'none', side: 'start', gap: 'large' } ) ).toEqual( [ 'bl-fold', 'bl-fold--cards', 'bl-fold--icon-none', 'bl-fold--side-start', 'bl-fold--gap-large' ] );
	} );
} );
