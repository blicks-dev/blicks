/**
 * The fold: the settings an Accordion and a Loop in its Accordion layout share, and the classes
 * they put on their wrapper. Mirrored by `src/Blocks/Fold.php`, which applies the rest at render:
 * the group `name` that makes items open one at a time, the first item opened, the Expand all
 * button and the FAQ data. Saved markup holds only the classes below, so changing a setting never
 * invalidates the items saved inside.
 */

export type FoldKind = 'lines' | 'cards' | 'plain';
export type FoldIcon = 'chevron' | 'plus' | 'none';
export type FoldSide = 'end' | 'start';
export type FoldGap = '' | 'small' | 'medium' | 'large';

export interface Fold {
	kind: FoldKind;
	icon: FoldIcon;
	side: FoldSide;
	/** Space between the items. '' is the kind's own: none for Lines and Plain, medium for Cards. */
	gap: FoldGap;
	/** One open at a time (the items share a `<details name>`). */
	single: boolean;
	/** The first item opens when the page loads. */
	first: boolean;
	/** An Expand all button above the items. */
	all: boolean;
	/** FAQPage data for search engines, from each title and panel. */
	faq: boolean;
}

export const FOLD_DEFAULTS: Fold = { kind: 'lines', icon: 'chevron', side: 'end', gap: '', single: false, first: false, all: false, faq: false };

const KINDS: FoldKind[] = [ 'lines', 'cards', 'plain' ];
const ICONS: FoldIcon[] = [ 'chevron', 'plus', 'none' ];
const SIDES: FoldSide[] = [ 'end', 'start' ];
const GAPS: FoldGap[] = [ '', 'small', 'medium', 'large' ];

const pick = < T extends string >( list: T[], value: unknown, fallback: T ): T => ( list.includes( value as T ) ? ( value as T ) : fallback );

/** A stored fold, every key checked and defaulted. */
export function cleanFold( value: unknown ): Fold {
	const v = ( value && typeof value === 'object' ? value : {} ) as Partial< Record< keyof Fold, unknown > >;
	return {
		kind: pick( KINDS, v.kind, FOLD_DEFAULTS.kind ),
		icon: pick( ICONS, v.icon, FOLD_DEFAULTS.icon ),
		side: pick( SIDES, v.side, FOLD_DEFAULTS.side ),
		gap: pick( GAPS, v.gap, FOLD_DEFAULTS.gap ),
		single: v.single === true,
		first: v.first === true,
		all: v.all === true,
		faq: v.faq === true,
	};
}

/** Only the keys that differ from the defaults, so a stored fold stays small. */
export function foldPatch( fold: Fold ): Partial< Fold > {
	const out: Partial< Fold > = {};
	( Object.keys( FOLD_DEFAULTS ) as Array< keyof Fold > ).forEach( ( k ) => {
		if ( fold[ k ] !== FOLD_DEFAULTS[ k ] ) ( out as Record< string, unknown > )[ k ] = fold[ k ];
	} );
	return out;
}

/** The wrapper's classes: `bl-fold` and one per look setting. */
export function foldClasses( value: unknown ): string[] {
	const f = cleanFold( value );
	return [ 'bl-fold', `bl-fold--${ f.kind }`, `bl-fold--icon-${ f.icon }`, `bl-fold--side-${ f.side }`, f.gap ? `bl-fold--gap-${ f.gap }` : '' ].filter( Boolean );
}
