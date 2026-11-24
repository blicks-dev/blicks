import { __ } from '@wordpress/i18n';
import metadata from './block.json';
import { defineBlock } from '@/framework/define-block';
import { AccordionMotion, AccordionStyle } from '@/blocks/accordion/controls';

/** The title is the click target, so nothing that is itself a link or a button goes in it. */
export const TITLE_BLOCKS = [ 'blicks/heading', 'blicks/text', 'blicks/icon', 'blicks/image', 'blicks/box' ];

defineBlock( metadata, {
	innerBlocks: {
		allowedBlocks: TITLE_BLOCKS,
		template: [ [ 'blicks/heading', { level: 3, placeholder: __( 'Add a title…', 'blicks' ) } ] ],
		templateLock: false,
		orientation: 'horizontal',
	},
	panels: {
		Style: AccordionStyle,
		Motion: AccordionMotion,
	},
	render( { blockProps, children, isEdit } ) {
		const icon = <span className="bl-accordion-title__icon" aria-hidden="true" />;
		// A `<summary>` toggles its `<details>` on Space and Enter, so the editor draws a `<div>`.
		return isEdit ? (
			<div { ...blockProps }>{ icon }{ children }</div>
		) : (
			<summary { ...blockProps }>{ icon }{ children }</summary>
		);
	},
} );
