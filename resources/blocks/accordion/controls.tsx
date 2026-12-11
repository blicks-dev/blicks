import { useSelect } from '@wordpress/data';
import { ToolbarGroup } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import type { PanelProps } from '@/framework/inspector-v2/InspectorV2';
import { MotionPanel } from '@/framework/inspector-v2/MotionPanel';
import { StylePanel } from '@/framework/inspector-v2/StylePanel';
import { Sec } from '@/framework/inspector-v2/kit';
import { ToolbarChoice } from '@/blocks/shared/toolbar';
import { cleanFold, foldPatch, type Fold } from '@/blocks/shared/fold';
import { FoldFaq, FoldKind, FoldOpening } from '@/blocks/shared/fold-controls';

export function AccordionSettings( { attributes, setAttributes, clientId }: PanelProps ) {
	const count = useSelect( ( select: any ) => ( clientId ? select( 'core/block-editor' ).getBlockCount( clientId ) : 0 ), [ clientId ] );
	const onChange = ( fold: Partial< Fold > ) => setAttributes( { fold } );
	return (
		<>
			<FoldKind value={ attributes.fold } onChange={ onChange } count={ count } />
			<FoldOpening value={ attributes.fold } onChange={ onChange } count={ count } />
			<Sec title={ __( 'Meaning and access', 'blicks' ) } icon="accessibility_new">
				<FoldFaq value={ attributes.fold } onChange={ onChange } count={ count } />
			</Sec>
		</>
	);
}

export function AccordionStyle( { attributes, setAttributes }: PanelProps ) {
	return <StylePanel attributes={ attributes } setAttributes={ setAttributes } kind="box" linked={ false } />;
}

export function AccordionMotion( { attributes, setAttributes }: PanelProps ) {
	return <MotionPanel attributes={ attributes } setAttributes={ setAttributes } linked={ false } kind="box" />;
}

const KINDS: Array< [ string, string ] > = [ [ 'lines', __( 'Lines', 'blicks' ) ], [ 'cards', __( 'Cards', 'blicks' ) ], [ 'plain', __( 'Plain', 'blicks' ) ] ];

/** The Accordion's toolbar: its look and one-at-a-time, the writes its Settings tab makes most. */
export function AccordionToolbar( { attributes, setAttributes }: PanelProps ) {
	const f = cleanFold( attributes.fold );
	const set = ( patch: Partial< Fold > ) => setAttributes( { fold: foldPatch( { ...f, ...patch } ) } );
	return (
		<ToolbarGroup>
			<ToolbarChoice label={ __( 'Look', 'blicks' ) } value={ f.kind } options={ KINDS } onChange={ ( kind ) => set( { kind: kind as Fold[ 'kind' ] } ) } />
			<ToolbarChoice label={ __( 'Opening', 'blicks' ) } value={ f.single ? 'one' : 'any' } options={ [ [ 'any', __( 'Any can be open', 'blicks' ) ], [ 'one', __( 'One open at a time', 'blicks' ) ] ] } onChange={ ( v ) => set( { single: v === 'one' } ) } />
		</ToolbarGroup>
	);
}
