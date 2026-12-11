import { __ } from '@wordpress/i18n';
import { createBlock } from '@wordpress/blocks';
import metadata from './block.json';
import { defineBlock } from '@/framework/define-block';
import { cleanFold, foldClasses } from '@/blocks/shared/fold';
import { AccordionMotion, AccordionSettings, AccordionStyle, AccordionToolbar } from './controls';
import { ITEM_START } from '@/blocks/accordion-item';

const ITEM = 'blicks/accordion-item';

defineBlock( metadata, {
	innerBlocks: {
		allowedBlocks: [ ITEM ],
		// Three items, the first open so there is somewhere to type.
		template: [ [ ITEM, { open: true }, ITEM_START ], [ ITEM, {}, ITEM_START ], [ ITEM, {}, ITEM_START ] ],
		templateLock: false,
	},
	repeater: {
		childBlock: ITEM,
		addLabel: __( 'Add item', 'blicks' ),
		create: () => [ createBlock( ITEM, {}, ITEM_START.map( ( [ name, attributes, inner ] ) => createBlock( name, attributes, inner.map( ( [ n, a ] ) => createBlock( n, a ) ) ) ) ) ],
	},
	panels: {
		Settings: AccordionSettings,
		Style: AccordionStyle,
		Motion: AccordionMotion,
		describe: ( attributes ) => {
			const f = cleanFold( attributes.fold );
			return f.single ? __( 'One at a time', 'blicks' ) : ( { lines: __( 'Lines', 'blicks' ), cards: __( 'Cards', 'blicks' ), plain: __( 'Plain', 'blicks' ) } )[ f.kind ];
		},
	},
	Toolbar: AccordionToolbar,
	render( { attributes, blockProps, children, isEdit } ) {
		const f = cleanFold( attributes.fold );
		return (
			<div { ...blockProps } className={ [ blockProps.className, ...foldClasses( attributes.fold ) ].filter( Boolean ).join( ' ' ) }>
				{ /* The Expand all button is added at render (Fold.php), in the site's language; this is its preview. */ }
				{ isEdit && f.all && (
					<div className="bl-fold__tools" contentEditable={ false }>
						<span className="bl-fold__all">{ __( 'Expand all', 'blicks' ) }</span>
					</div>
				) }
				{ children }
			</div>
		);
	},
} );
