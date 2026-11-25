/**
 * @vitest-environment jsdom
 *
 * What `save()` writes for the block variants the PHP serializer reproduces.
 *
 * Agents write pages through MCP, and the server has no JavaScript runtime, so
 * `src/Ai/Spec/SpecSerializer.php` writes block markup itself. That is a second implementation of
 * every block's `save()`, and the only thing that makes keeping two defensible is a test that holds
 * them to the same bytes. The goldens in `__golden__/` do part of that — but each holds one default
 * instance, which for an Image is an empty delimiter.
 *
 * So this file records the variants that matter in `tests/fixtures/serializer-cases.json`: each
 * case is the spec an agent would send and the markup the real `save()` produced for it. The PHP
 * integration suite (`SerializerCasesTest`) asserts the server writes the same bytes.
 *
 * The file is checked, not regenerated, on a normal run: a change to a block's `save()` fails here
 * first. Rewrite it deliberately with `BLICKS_WRITE_SERIALIZER_CASES=1 pnpm vitest run
 * resources/blocks/serializer-cases.test.tsx`, then make the PHP side match.
 */

import { describe, expect, it } from 'vitest';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { serialize } from '@wordpress/blocks';

import '@/block-library';
import { createFixtureBlock, type FixtureNode } from './block-fixtures';

interface Case {
	title: string;
	block: FixtureNode;
}

const img = 'https://example.test/wp-content/uploads/photo.jpg';

/** Every block carries a fixed `uniqueId`, as stored content always does. */
function block( name: string, uniqueId: string, attributes: Record< string, unknown > = {}, innerBlocks: FixtureNode[] = [] ): FixtureNode {
	return { name: `blicks/${ name }`, attributes: { uniqueId, ...attributes }, innerBlocks };
}

const CASES: Case[] = [
	{ title: 'image without a picture', block: block( 'image', 'a1000001' ) },
	{ title: 'image, plain', block: block( 'image', 'a1000002', { url: img, alt: 'A hill at dusk' } ) },
	{ title: 'image, ratio and focus', block: block( 'image', 'a1000003', { url: img, aspectRatio: '16/9', objectFit: 'cover', focus: '50% 20%' } ) },
	{ title: 'image, contain ignores focus', block: block( 'image', 'a1000004', { url: img, aspectRatio: '4/3', objectFit: 'contain', focus: '50% 20%' } ) },
	{ title: 'image, linked to a page in a new tab', block: block( 'image', 'a1000005', { url: img, linkTo: 'custom', href: 'https://example.test/about?a=1&b=2', linkTarget: '_blank' } ) },
	{ title: 'image, linked to itself', block: block( 'image', 'a1000006', { url: img, linkTo: 'media' } ) },
	{ title: 'image, unsafe link dropped', block: block( 'image', 'a1000007', { url: img, linkTo: 'custom', href: 'data:text/html,hi' } ) },
	{ title: 'image, caption below', block: block( 'image', 'a1000008', { url: img, caption: 'Taken <strong>early</strong>' } ) },
	{ title: 'image, caption over with a shade', block: block( 'image', 'a1000009', { url: img, caption: 'Over', capPos: 'over', capAlign: 'center', dim: 'medium' } ) },
	{ title: 'image, width and line-up', block: block( 'image', 'a100000a', { url: img, width: 'md', lineUp: 'end', phoneFull: false } ) },
	{ title: 'image, typed width and hover', block: block( 'image', 'a100000b', { url: img, width: '50%', hover: 'zoom' } ) },
	{ title: 'image, decorative and eager', block: block( 'image', 'a100000c', { url: img, alt: 'ignored', decorative: true, eager: true } ) },
	{ title: 'image, adjustments', block: block( 'image', 'a100000d', { url: img, adjust: { b: 120, c: 90, s: 0, blur: 2 } } ) },
	{ title: 'image, styled', block: block( 'image', 'a100000e', { url: img, blicks: { 'border.radius': { default: { base: 'lg' } } } } ) },
	{
		title: 'buttons, a link with an apostrophe and an icon button',
		block: block( 'buttons', 'c1000001', {}, [
			block( 'button', 'c1000002', { text: 'Read O\'Brien', url: '/o\'brien?x=1&y=2', linkTarget: '_blank', rel: 'noopener' } ),
			block( 'button', 'c1000003', { size: 'icon', icon: 'search', label: 'Search', variant: 'ghost' } ),
		] ),
	},
	{ title: 'icon, filled', block: block( 'icon', 'd1000001', { icon: 'heart', filled: true, label: 'Liked' } ) },
	{ title: 'icon, a turned link', block: block( 'icon', 'd1000002', { icon: 'arrowRight', url: 'https://example.test/next', linkTarget: '_blank', turn: 90, flipH: true, size: '3vw' } ) },
	{ title: 'icon, unlabelled', block: block( 'icon', 'd1000003', { icon: 'bolt', size: '32', strokeWidth: 1.5 } ) },
	{ title: 'button, full width with a trailing icon', block: block( 'buttons', 'c1000004', {}, [ block( 'button', 'c1000005', { text: 'Go', width: 'full', icon: 'arrowRight', iconPosition: 'trailing', variant: 'outline', size: 'lg' } ) ] ) },
	{ title: 'button, label mode with an icon size', block: block( 'buttons', 'c1000006', {}, [ block( 'button', 'c1000007', { text: 'Plan', icon: 'map', iconSize: '18', blicks: { 'layout.gapColumn': { default: { base: '10px' } } } } ) ] ) },
	{
		title: 'button, blocks mode with a dot, a label and meta text',
		block: block( 'button', 'c1000008', { content: 'blocks', url: '/keynote', variant: 'secondary' }, [
			block( 'box', 'c1000009', { tag: 'span', blicks: { 'layout.width': { default: { base: '8px' } } } } ),
			block( 'text', 'c100000a', { content: 'Product <strong>launch</strong>', tag: 'span' } ),
			block( 'icon', 'c100000b', { icon: 'arrowRight', size: '1em' } ),
		] ),
	},
	{
		title: 'button, blocks mode without a link, holding an inline image',
		block: block( 'button', 'c100000c', { content: 'blocks' }, [
			block( 'image', 'c100000d', { url: img, alt: 'Ada', inline: true, aspectRatio: '1/1', caption: 'dropped', linkTo: 'media' } ),
			block( 'text', 'c100000e', { content: 'Ada', tag: 'span' } ),
		] ),
	},
	{
		title: 'box side by side holding a heading and text',
		block: block( 'box', 'e2000001', { blicks: {
			'layout.display': { default: { base: 'flex' } },
			'layout.flexDirection': { default: { base: 'row' } },
			'layout.gapColumn': { default: { base: 'lg' } },
		} }, [
			block( 'heading', 'e2000002', { content: 'Hello & welcome', level: 3 } ),
			block( 'text', 'e2000003', { content: 'One <em>line</em>.' } ),
		] ),
	},
	{
		title: 'box, a card holding a heading',
		block: block( 'box', 'f1000001', { kind: 'card', tag: 'article', blicks: { 'spacing.padding': { default: { base: '24px' } } } }, [
			block( 'heading', 'f1000002', { content: 'Kinds', level: 3 } ),
		] ),
	},
	{ title: 'box, layers', block: block( 'box', 'f1000003', { layers: true } ) },
	{ title: 'box, a badge', block: block( 'box', 'f1000004', { kind: 'badge', text: 'New <strong>in</strong> v2' } ) },
	{ title: 'box, a linked badge', block: block( 'box', 'f1000005', { kind: 'badge', text: 'Docs', href: '/docs?a=1&b=2', linkTarget: '_blank', rel: 'noopener', linkLabel: 'Read the docs' } ) },
	{ title: 'box, a divider', block: block( 'box', 'f1000006', { kind: 'divider' } ) },
	{ title: 'box, a spacer', block: block( 'box', 'f1000007', { kind: 'spacer', blicks: { 'layout.height': { default: { base: '48px' } } } } ) },
	{
		title: 'box, a linked panel',
		block: block( 'box', 'f1000008', { kind: 'panel', href: 'https://example.test/o\'brien', linkTarget: '_blank', linkLabel: 'Open' }, [
			block( 'text', 'f1000009', { content: 'Whole panel is a link.' } ),
		] ),
	},
	{ title: 'box, an unknown kind and tag fall back', block: block( 'box', 'f100000a', { kind: 'bogus', tag: 'figure' } ) },
	{
		title: 'loop, a bento of cards with bound fields',
		block: block( 'loop', 'g1000001', {
			data: JSON.stringify( [ { title: 'Arc "floor" lamp', price: 189, photo: img }, { title: 'Oak <side> table', price: 240, photo: img } ] ),
			layout: 'bento',
			bento: { tiles: [ '2x2', '1x1' ], rowHeight: 200, repeat: true },
			rules: [ { when: { field: 'price', op: 'gt', value: '200' }, then: [ { card: 'highlight' } ] } ],
			emptyText: 'Nothing -- yet',
		}, [
			block( 'box', 'g1000002', { kind: 'card', tag: 'article' }, [
				block( 'image', 'g1000003', { url: img, metadata: { bindings: { url: { source: 'blicks/item', args: { key: 'photo' } }, alt: { source: 'blicks/item', args: { key: 'title' } } } } } ),
				block( 'heading', 'g1000004', { content: 'Title', level: 3, metadata: { bindings: { content: { source: 'blicks/item', args: { key: 'title' } } } } } ),
				block( 'text', 'g1000005', { content: '$0', metadata: { bindings: { content: { source: 'blicks/item', args: { key: 'price', format: 'currency', formatArg: '$' } } } } } ),
			] ),
		] ),
	},
	{
		title: 'loop, an endpoint in a list',
		block: block( 'loop', 'g1000006', { source: 'endpoint', endpoint: 'shop', path: 'data.items', layout: 'list', limit: 4 }, [
			block( 'text', 'g1000007', { content: 'Name', metadata: { bindings: { content: { source: 'blicks/item', args: { key: 'name', fallback: 'Unnamed' } } } } } ),
		] ),
	},
	{ title: 'button, opens a dialog', block: block( 'buttons', 'c2000001', {}, [ block( 'button', 'c2000002', { text: 'Size guide', action: 'dialog', dialog: 'size-guide', url: 'https://example.test/ignored' } ) ] ) },
	{ title: 'button, closes its dialog', block: block( 'buttons', 'c2000003', {}, [ block( 'button', 'c2000004', { text: 'No thanks', action: 'close' } ) ] ) },
	{ title: 'button, open dialog with none chosen is a plain button', block: block( 'buttons', 'c2000005', {}, [ block( 'button', 'c2000006', { text: 'Open', action: 'dialog' } ) ] ) },
	{ title: 'dialog, modal default', block: block( 'dialog', 'd1000001', { anchor: 'newsletter' }, [ block( 'text', 'd1000002', { content: 'Hello' } ) ] ) },
	{ title: 'dialog, drawer from the start, light backdrop, no close button', block: block( 'dialog', 'd1000003', { anchor: 'menu', kind: 'drawer', side: 'start', backdrop: 'light', blur: true, closeButton: false } ) },
	{ title: 'dialog, top modal, sheet on phones, named, scale, focus close', block: block( 'dialog', 'd1000004', { anchor: 'offer', place: 'top', phone: 'full', label: 'Offer & terms', motion: 'scale', focus: 'close', closeLabel: 'Fermer' } ) },
	{ title: 'dialog, non-modal sheet that ignores outside clicks', block: block( 'dialog', 'd1000005', { anchor: 'cookies', kind: 'sheet', modal: false, outsideCloses: false, backdrop: 'light' } ) },
	{ title: 'dialog, no anchor falls back to its id', block: block( 'dialog', 'd1000006', { kind: 'full', motion: 'none' } ) },
	{ title: 'menu link, plain', block: block( 'menu-link', 'e1000001', { label: 'Pricing', url: '/pricing' } ) },
	{ title: 'menu link, icon, description, badge, new tab', block: block( 'menu-link', 'e1000002', { label: 'Docs', description: 'Guides & <em>reference</em>', url: 'https://example.test/docs?a=1&b=2', linkTarget: '_blank', rel: 'noopener', icon: 'book-open', badge: 'R&D <beta>' } ) },
	{ title: 'menu link, no link yet', block: block( 'menu-link', 'e1000003', { label: 'Soon' } ) },
	{
		title: 'image, bound to a Loop field with no picture yet',
		block: block( 'image', 'a100000f', { aspectRatio: '4/3', metadata: { bindings: { url: { source: 'blicks/item', args: { key: 'featured_image' } }, alt: { source: 'blicks/item', args: { key: 'featured_image_alt' } } } } } ),
	},
	{
		title: 'image, bound picture and link',
		block: block( 'image', 'a1000010', { aspectRatio: '3/4', linkTo: 'custom', metadata: { bindings: { url: { source: 'blicks/item', args: { key: 'image' } }, href: { source: 'blicks/item', args: { key: 'url' } } } }, blicks: { 'border.radius': { default: { base: '12px' } } } } ),
	},
	{
		title: 'image, bound link over a real picture',
		block: block( 'image', 'a1000011', { url: img, metadata: { bindings: { href: { source: 'blicks/item', args: { key: 'url' } } } } } ),
	},
	{
		title: 'button, link and label bound to a Loop field',
		block: block( 'button', 'c1000010', { text: 'View trip', metadata: { bindings: { url: { source: 'blicks/item', args: { key: 'url' } } } } } ),
	},
	{ title: 'text, saved as a quote', block: block( 'text', 'm1000001', { tag: 'blockquote', content: 'Our guide knew every teahouse owner by name. &amp; more' } ) },
	{ title: 'text, fine print', block: block( 'text', 'm1000002', { tag: 'small', content: 'Prices are per person.' } ) },
	{
		title: 'accordion, lines, first item saved open',
		block: block( 'accordion', 'k1000001', {}, [
			block( 'accordion-item', 'k1000011', { open: true }, [ block( 'accordion-title', 'k1000012', {}, [ block( 'heading', 'k1000013', { level: 3, content: 'Can I travel solo?' } ) ] ), block( 'accordion-panel', 'k1000014', {}, [ block( 'text', 'k1000015', { content: 'Yes. Around half come alone.' } ) ] ) ] ),
			block( 'accordion-item', 'k1000021', {}, [ block( 'accordion-title', 'k1000022', {}, [ block( 'heading', 'k1000023', { level: 3, content: 'How fit?' } ) ] ), block( 'accordion-panel', 'k1000024', {}, [ block( 'text', 'k1000025', { content: 'Each trip shows a level &amp; its days.' } ) ] ) ] ),
		] ),
	},
	{
		title: 'accordion, cards, plus icon on the left, gap, one at a time, FAQ',
		block: block( 'accordion', 'k1000002', { fold: { kind: 'cards', icon: 'plus', side: 'start', gap: 'small', single: true, first: true, all: true, faq: true } }, [
			block( 'accordion-item', 'k1000031', {}, [ block( 'accordion-title', 'k1000032', {}, [ block( 'heading', 'k1000033', { level: 3, content: 'Which permits?' } ) ] ), block( 'accordion-panel', 'k1000034', {}, [ block( 'text', 'k1000035', { content: 'It depends on the trek.' } ) ] ) ] ),
		] ),
	},
	{
		title: 'accordion title with a badge box beside its heading, styled',
		block: block( 'accordion-title', 'k1000004', { blicks: { 'layout.gapColumn': { default: { base: '12px' } } } }, [ block( 'box', 'k1000005', { kind: 'badge' }, [ block( 'text', 'k1000006', { content: 'Day 1' } ) ] ), block( 'heading', 'k1000007', { level: 3, content: 'Arrive' } ) ] ),
	},
	{
		title: 'steps, across with a current step, label and status',
		block: block( 'steps', 'h1000001', { current: 2, markerColour: 'primary', lineColour: '#E1E4E8', markerSize: 125, gap: 'roomy' }, [
			block( 'step', 'h1000002', { state: 'done' }, [ block( 'heading', 'h1000003', { level: 3, content: 'Book' } ) ] ),
			block( 'step', 'h1000004', { state: 'cur', label: 'Day <em>1</em>', status: 'Now & next <soon>' }, [ block( 'heading', 'h1000005', { level: 3, content: 'Meet' } ), block( 'text', 'h1000006', { content: 'At the hotel.' } ) ] ),
			block( 'step', 'h1000007', { state: 'next', icon: 'flag' }, [ block( 'heading', 'h1000008', { level: 3, content: 'Home' } ) ] ),
		] ),
	},
	{
		title: 'steps, down with icons, square plain markers, dashed, labels, no tick',
		block: block( 'steps', 'h1000009', { layout: 'down', marker: 'icons', icon: 'map-pin', markerShape: 'square', line: 'dashed', labels: true, tickDone: false }, [
			block( 'step', 'h100000a', { label: 'Week 1' }, [ block( 'text', 'h100000b', { content: 'Arrive' } ) ] ),
		] ),
	},
	{
		title: 'steps, plain outlined zero-padded numbers, not joined, styled',
		block: block( 'steps', 'h100000c', { markerShape: 'plain', outline: true, numbering: '01', join: false, line: 'dashed', blicks: { 'layout.gapRow': { default: { base: '24px' } } } }, [
			block( 'step', 'h100000d', {}, [ block( 'heading', 'h100000e', { level: 4, content: 'One' } ) ] ),
		] ),
	},
	{ title: 'list, plain bullets', block: block( 'list', 'f1000001', {}, [ block( 'list-item', 'f1000002', { content: 'Pack a <strong>light</strong> jacket' } ) ] ) },
	{
		title: 'list, icons in a row with a separator, item icons and states',
		block: block( 'list', 'f1000003', { kind: 'icons', icon: 'check', arrange: 'row', separator: 'dot', gap: 'roomy', markerColour: 'accent', markerBehind: 'circle', lines: true }, [
			block( 'list-item', 'f1000004', { content: '12 travellers max', icon: 'users' } ),
			block( 'list-item', 'f1000005', { content: 'Protected', icon: 'shield-check', markerColour: '#0F766E', state: 'hi' } ),
			block( 'list-item', 'f1000006', { content: 'Unknown icon', icon: 'no-such-icon' } ),
		] ),
	},
	{
		title: 'list, numbered outline, reversed from 5, with a nested list and detail',
		block: block( 'list', 'f1000007', { kind: 'numbers', numbering: '1.1', start: 5, reversed: true, innerMono: true, innerMarkerColour: 'primary' }, [
			block( 'list-item', 'f1000008', { content: 'Arrive', desc: 'Kathmandu, <em>day one</em>' }, [
				block( 'list', 'f1000009', { kind: 'numbers', nested: true }, [ block( 'list-item', 'f100000a', { content: 'Transfer' } ) ] ),
			] ),
			block( 'list-item', 'f100000b', { content: 'Skipped', state: 'out' } ),
		] ),
	},
	{
		title: 'list, cards in three columns, sized and spaced markers',
		block: block( 'list', 'f100000c', { kind: 'plain', arrange: 'cols', columns: 3, look: 'cards', cardFill: 'background', cardCorners: 'lg', markerSize: 150, markerSpace: 4, content: 'titled', strikeDone: true }, [
			block( 'list-item', 'f100000d', { content: 'Card', state: 'done' } ),
		] ),
	},
	{ title: 'list, styled', block: block( 'list', 'f100000e', { kind: 'bullets', bullet: 'chevron', blicks: { 'spacing.margin': { default: { base: { top: '0', bottom: '0' } } } } }, [ block( 'list-item', 'f100000f', { content: 'One' } ) ] ) },
];

const FILE = resolve( __dirname, '../../tests/fixtures/serializer-cases.json' );

function record(): Array< Case & { markup: string } > {
	return CASES.map( ( c ) => ( { ...c, markup: serialize( [ createFixtureBlock( c.block ) ] ) } ) );
}

describe( 'serializer cases', () => {
	const actual = record();

	if ( process.env.BLICKS_WRITE_SERIALIZER_CASES ) {
		writeFileSync( FILE, JSON.stringify( actual, null, '\t' ) + '\n' );
	}

	it( 'has a recorded file', () => {
		expect( existsSync( FILE ), 'run with BLICKS_WRITE_SERIALIZER_CASES=1 to record it' ).toBe( true );
	} );

	it.each( actual.map( ( c ) => [ c.title, c ] as const ) )( '%s', ( title, c ) => {
		const recorded = JSON.parse( readFileSync( FILE, 'utf8' ) ) as Array< Case & { markup: string } >;
		const match = recorded.find( ( r ) => r.title === title );

		expect( match?.block, 'the case changed; re-record deliberately' ).toEqual( c.block );
		expect( c.markup, 'save() no longer writes the recorded markup; the PHP serializer must change with it' ).toBe( match?.markup );
	} );
} );
