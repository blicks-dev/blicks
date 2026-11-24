import { __ } from '@wordpress/i18n';
import type { PanelProps } from '@/framework/inspector-v2/InspectorV2';
import { Sec, Switch } from '@/framework/inspector-v2/kit';

export function AccordionItemSettings( { attributes, setAttributes }: PanelProps ) {
	return (
		<Sec title={ __( 'Opening', 'blicks' ) } icon="unfold_more" value={ attributes.open ? __( 'Open', 'blicks' ) : __( 'Closed', 'blicks' ) }>
			<Switch
				label={ __( 'Open when the page loads', 'blicks' ) }
				hint={ __( 'Give it an HTML anchor under More and a link to #that-anchor opens it and scrolls to it.', 'blicks' ) }
				checked={ !! attributes.open }
				onChange={ ( open ) => setAttributes( { open } ) }
			/>
		</Sec>
	);
}
