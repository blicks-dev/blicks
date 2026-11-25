import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { defineBlock } from '@/framework/define-block';
import { AccordionItemSettings } from './controls';
import { AccordionMotion, AccordionStyle } from '@/blocks/accordion/controls';

/** What a new item starts with: a title holding a Heading, a panel holding a Text. */
export const ITEM_START: Array< [ string, Record< string, unknown >, Array< [ string, Record< string, unknown > ] > ] > = [
	[ 'blicks/accordion-title', {}, [ [ 'blicks/heading', { level: 3, placeholder: __( 'Add a title…', 'blicks' ) } ] ] ],
	[ 'blicks/accordion-panel', {}, [ [ 'blicks/text', { placeholder: __( 'Type / to add any block: text, a list, an image, a button.', 'blicks' ) } ] ] ],
];

/**
 * An item is `<details>` on the page and a plain `<div>` in the editor: a `<details>` there would
 * toggle when a space is typed in its title, and draw the browser's own "Details" label while its
 * title is a div. It is open in the editor while it, or anything in it, is selected, or when it is
 * set to open when the page loads. `data-bl-active` lets the "When open" styles show there too.
 */
function EditItem( { blockProps, children, clientId, open }: { blockProps: any; children: React.ReactNode; clientId: string; open: boolean } ) {
	const editing = useSelect( ( select: any ) => {
		const store = select( 'core/block-editor' );
		return store.isBlockSelected( clientId ) || store.hasSelectedInnerBlock( clientId, true );
	}, [ clientId ] );
	const isOpen = open || editing;
	return (
		<div { ...blockProps } data-bl-open={ isOpen ? '' : undefined } data-bl-active={ isOpen ? '' : undefined }>
			{ children }
		</div>
	);
}

defineBlock( metadata, {
	innerBlocks: {
		allowedBlocks: [ 'blicks/accordion-title', 'blicks/accordion-panel' ],
		// Always a title and a panel; what goes inside each is free. The template names no blocks inside
		// them: a locked template re-applies its nested blocks on every load, so an emptied panel came
		// back with a Text. A new item brings its Heading and Text from the Accordion ({@see ITEM_START}).
		template: [ [ 'blicks/accordion-title' ], [ 'blicks/accordion-panel' ] ],
		templateLock: 'all',
	},
	panels: {
		Settings: AccordionItemSettings,
		Style: AccordionStyle,
		Motion: AccordionMotion,
		describe: ( attributes ) => ( attributes.open ? __( 'Opens with the page', 'blicks' ) : '' ),
	},
	render( { attributes, blockProps, children, isEdit, clientId } ) {
		const className = [ blockProps.className, 'bl-group--card' ].filter( Boolean ).join( ' ' );
		if ( isEdit ) {
			return <EditItem blockProps={ { ...blockProps, className } } clientId={ String( clientId ) } open={ !! attributes.open }>{ children }</EditItem>;
		}
		// `name` (one at a time) and the first item's `open` come from the Accordion at render: Fold.php.
		return (
			<details { ...blockProps } className={ className } open={ attributes.open ? true : undefined }>
				{ children }
			</details>
		);
	},
} );
