/**
 * @vitest-environment jsdom
 *
 * Markup saved by the 2.0 release candidates carried the engine's base marker class (`bl-tx`,
 * `bl-pad`…) for a value set only on hover or at a breakpoint. WordPress parses it as valid by
 * moving the stray class into `className` (its built-in validation fix, which runs before any
 * deprecation), so the editor takes it out again on open (`withoutLegacyMarkers`) and the next
 * save writes today's markup. This parses real stored markup rather than calling a save directly.
 */
import { describe, expect, it } from 'vitest';
import { cloneBlock, createBlock, parse, serialize } from '@wordpress/blocks';
import { withoutLegacyMarkers } from '@/framework/define-block';

import '@/block-library';

/** A whole class token: `bl-tx` must not match inside `bl-tx--hov`. */
const token = ( cls: string ) => new RegExp( `(?<![\\w-])${ cls }(?![\\w-])` );

/** Today's markup for a block, and the RC form of it with `extra` written after `after`. */
function pair( name: string, attributes: Record< string, unknown >, after: string, extra: string ) {
	const current = serialize( [ createBlock( name, { uniqueId: 'abcd1234', ...attributes } ) ] );
	expect( current ).toContain( after );
	expect( /class="([^"]*)"/.exec( current )?.[ 1 ] ).not.toMatch( token( extra ) );
	return { current, legacy: current.replace( after, `${ after } ${ extra }` ) };
}

describe( 'RC base-marker markup', () => {
	it.each( [
		[ 'blicks/heading', { content: 'Hi', blicks: { 'colors.text': { hover: { base: 'primary' } } } }, 'bl-tx--hov', 'bl-tx' ],
		[ 'blicks/text', { content: 'Hi', blicks: { 'typography.textAlign': { default: { tablet: 'center' } } } }, 'bl-ta--tab', 'bl-ta' ],
		[ 'blicks/box', { blicks: { 'spacing.padding': { hover: { base: { top: '4px', right: '4px', bottom: '4px', left: '4px' } } } } }, 'bl-pad--hov', 'bl-pad' ],
	] )( '%s opens valid and drops the stray class on save', ( name, attributes, after, extra ) => {
		const { current, legacy } = pair( name, attributes, after, extra );
		const [ block ] = parse( legacy );

		expect( block.isValid ).toBe( true );
		// WordPress kept it as a custom class; that is what the editor then removes.
		expect( block.attributes.className ).toMatch( token( extra ) );
		const className = withoutLegacyMarkers( block.attributes );
		expect( className ).toBeUndefined();
		expect( serialize( [ cloneBlock( block, { className } ) ] ) ).toBe( current );
	} );

	it( 'keeps a custom class an author added', () => {
		const { current } = pair( 'blicks/heading', { content: 'Hi', blicks: { 'colors.text': { hover: { base: 'primary' } } } }, 'bl-tx--hov', 'bl-tx' );
		const [ block ] = parse( current.replace( 'bl-tx--hov', 'bl-tx--hov my-own' ) );

		expect( block.isValid ).toBe( true );
		expect( block.attributes.className ).toBe( 'my-own' );
		expect( withoutLegacyMarkers( block.attributes ) ).toBeNull();
		// Next to a stray marker, the author's class survives.
		expect( withoutLegacyMarkers( { ...block.attributes, className: 'my-own bl-tx' } ) ).toBe( 'my-own' );
	} );
} );
