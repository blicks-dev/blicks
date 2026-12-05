import { describe, expect, it } from 'vitest';
import { uniqueAnchor } from './model';

describe( 'uniqueAnchor', () => {
	it( 'keeps an address no earlier dialog holds', () => {
		expect( uniqueAnchor( 'size-guide', 'Size guide', 'ab12cd34', [ 'other' ], [ 'size-guide' ] ) ).toBe( 'size-guide' );
	} );

	it( 'names a new dialog from its title, clear of every other dialog', () => {
		expect( uniqueAnchor( '', 'Size guide', 'ab12cd34', [ 'size-guide' ], [ 'size-guide-2' ] ) ).toBe( 'size-guide-3' );
		expect( uniqueAnchor( '', '', 'ab12cd34', [], [] ) ).toBe( 'ab12cd34' );
	} );

	it( 'renames only the later of two copies, without stacking suffixes', () => {
		// The copy that comes first keeps its address; the second counts up from the bare name.
		expect( uniqueAnchor( 'hi', 'Hi', 'aaaa', [], [ 'hi' ] ) ).toBe( 'hi' );
		expect( uniqueAnchor( 'hi', 'Hi', 'bbbb', [ 'hi' ], [] ) ).toBe( 'hi-2' );
		expect( uniqueAnchor( 'hi-2', 'Hi', 'cccc', [ 'hi', 'hi-2' ], [] ) ).toBe( 'hi-3' );
	} );

	it( 'lets the first claimant keep its address when a copy is pasted above it', () => {
		// The copy sits first in the post, but the original claimed `hi` earlier in the session.
		expect( uniqueAnchor( 'hi', 'Hi', 'copy', [], [ 'hi' ], 'theirs' ) ).toBe( 'hi-2' );
		expect( uniqueAnchor( 'hi', 'Hi', 'orig', [ 'hi' ], [], 'mine' ) ).toBe( 'hi' );
	} );

	it( 'settles: re-running on the result changes nothing', () => {
		// Two pasted copies of `hi` after an original: simulate the editor re-running each in order.
		let anchors = [ 'hi', 'hi', 'hi' ];
		for ( let round = 0; round < 5; round++ ) {
			anchors = anchors.map( ( current, i ) => uniqueAnchor( current, 'Hi', `id${ i }`, anchors.slice( 0, i ), anchors.slice( i + 1 ) ) );
		}
		expect( anchors ).toEqual( [ 'hi', 'hi-2', 'hi-3' ] );
		const again = anchors.map( ( current, i ) => uniqueAnchor( current, 'Hi', `id${ i }`, anchors.slice( 0, i ), anchors.slice( i + 1 ) ) );
		expect( again ).toEqual( anchors );
	} );
} );
