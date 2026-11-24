import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { defineBlock } from '@/framework/define-block';
import { AccordionMotion, AccordionStyle } from '@/blocks/accordion/controls';

defineBlock( metadata, {
	innerBlocks: {
		template: [ [ 'blicks/text', { placeholder: __( 'Type / to add any block: text, a list, an image, a button.', 'blicks' ) } ] ],
		templateLock: false,
	},
	appender: 'ghost',
	panels: {
		Style: AccordionStyle,
		Motion: AccordionMotion,
	},
	render( { blockProps, children } ) {
		return <div { ...blockProps }>{ children }</div>;
	},
} );
