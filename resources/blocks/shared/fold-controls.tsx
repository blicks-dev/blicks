import { __ } from '@wordpress/i18n';
import { Row, SegIcons, SegText, Sec, Steps, Switch, type Option } from '@/framework/inspector-v2/kit';
import { cleanFold, foldPatch, type Fold } from './fold';

const KINDS: Option[] = [ [ 'lines', __( 'Lines', 'blicks' ) ], [ 'cards', __( 'Cards', 'blicks' ) ], [ 'plain', __( 'Plain', 'blicks' ) ] ];
const ICONS: Option[] = [
	[ 'chevron', __( 'Chevron', 'blicks' ), 'M6 9l6 6 6-6' ],
	[ 'plus', __( 'Plus and minus', 'blicks' ), 'M12 5v14M5 12h14' ],
	[ 'none', __( 'No icon', 'blicks' ), 'M5 5l14 14M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z' ],
];
const SIDES: Option[] = [ [ 'start', __( 'Left', 'blicks' ) ], [ 'end', __( 'Right', 'blicks' ) ] ];
const GAPS: Option[] = [ [ '', __( 'None', 'blicks' ) ], [ 'small', __( 'Small', 'blicks' ) ], [ 'medium', __( 'Medium', 'blicks' ) ], [ 'large', __( 'Large', 'blicks' ) ] ];
const named = ( list: Option[], v: string ) => String( list.find( ( q ) => q[ 0 ] === v )?.[ 1 ] ?? '' );

interface FoldProps {
	value: unknown;
	onChange: ( fold: Partial< Fold > ) => void;
	/** How many items there are now (the Accordion's children); unknown for a Loop. */
	count?: number;
	/** The section's title, where Kind is taken: a Loop's Kind is its card design. */
	title?: string;
}

/** Kind: the look of the rows and their icon. */
export function FoldKind( { value, onChange, title }: FoldProps ) {
	const f = cleanFold( value );
	const set = ( patch: Partial< Fold > ) => onChange( foldPatch( { ...f, ...patch } ) );
	return (
		<Sec title={ title ?? __( 'Kind', 'blicks' ) } icon="category" value={ named( KINDS, f.kind ) }>
			<Row label={ __( 'Look', 'blicks' ) } set={ f.kind !== 'lines' }>
				<SegText label={ __( 'Look', 'blicks' ) } options={ KINDS } value={ f.kind } onChange={ ( kind ) => set( { kind: kind as Fold[ 'kind' ] } ) } />
			</Row>
			<Row label={ __( 'Icon', 'blicks' ) } set={ f.icon !== 'chevron' }>
				<SegIcons label={ __( 'Icon', 'blicks' ) } options={ ICONS } value={ f.icon } onChange={ ( icon ) => set( { icon: icon as Fold[ 'icon' ] } ) } />
			</Row>
			{ f.icon !== 'none' && (
				<Row label={ __( 'Icon side', 'blicks' ) } set={ f.side !== 'end' }>
					<SegText label={ __( 'Icon side', 'blicks' ) } options={ SIDES } value={ f.side } onChange={ ( side ) => set( { side: side as Fold[ 'side' ] } ) } />
				</Row>
			) }
			<Row label={ __( 'Space between', 'blicks' ) } stack hint="gap" set={ !! f.gap } note={ f.gap ? undefined : ( f.kind === 'cards' ? __( 'Cards keep a small gap.', 'blicks' ) : __( 'Rows touch, divided by their lines.', 'blicks' ) ) }>
				<Steps label={ __( 'Space between', 'blicks' ) } options={ GAPS } value={ f.gap } onChange={ ( gap ) => set( { gap: gap as Fold[ 'gap' ] } ) } />
			</Row>
		</Sec>
	);
}

/** Opening: how items open, and the Expand all button. */
export function FoldOpening( { value, onChange }: FoldProps ) {
	const f = cleanFold( value );
	const set = ( patch: Partial< Fold > ) => onChange( foldPatch( { ...f, ...patch } ) );
	return (
		<Sec title={ __( 'Opening', 'blicks' ) } icon="unfold_more" value={ f.single ? __( 'One at a time', 'blicks' ) : __( 'Any', 'blicks' ) }>
			<Switch label={ __( 'One open at a time', 'blicks' ) } hint={ f.single ? __( 'Opening an item closes the one that was open.', 'blicks' ) : __( 'Items open and close on their own.', 'blicks' ) } checked={ f.single } onChange={ ( single ) => set( { single } ) } />
			<Switch label={ __( 'First item open', 'blicks' ) } hint={ __( 'How the page loads. Visitors can still close it.', 'blicks' ) } checked={ f.first } onChange={ ( first ) => set( { first } ) } />
			<Switch label={ __( 'Expand all button', 'blicks' ) } hint={ __( 'Above the items. While everything is open, any number stay open.', 'blicks' ) } checked={ f.all } onChange={ ( all ) => set( { all } ) } />
		</Sec>
	);
}

/** The FAQ switch, for Meaning and access. */
export function FoldFaq( { value, onChange, count }: FoldProps ) {
	const f = cleanFold( value );
	const n = typeof count === 'number' ? count : null;
	return (
		<Switch
			label={ __( 'Mark up as FAQ for search', 'blicks' ) }
			hint={ f.faq
				? ( n !== null ? __( 'Adds FAQPage data with each title as a question and its panel as the answer. Use once per page.', 'blicks' ) : __( 'Adds FAQPage data with each item’s title and panel. Use once per page.', 'blicks' ) )
				: __( 'Off: no search data is added.', 'blicks' ) }
			checked={ f.faq }
			onChange={ ( faq ) => onChange( foldPatch( { ...f, faq } ) ) }
		/>
	);
}
