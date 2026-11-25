import metadata from './block.json';
import { defineBlock } from '@/framework/define-block';
import { AccordionMotion, AccordionStyle } from '@/blocks/accordion/controls';

defineBlock( metadata, {
	innerBlocks: {
		// No `template`: it would refill an emptied panel on every load. A new item brings its Text.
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
