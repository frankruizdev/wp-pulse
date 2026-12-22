import { InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { registerBlockType, type BlockEditProps } from '@wordpress/blocks';
import { PanelBody, ToggleControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { PulseIcon } from '../../src-js/shared/icons';
import metadata from './block.json';
import './editor.css';
import './style.css';

export interface HealthBadgeAttributes extends Record<string, unknown> {
	demoMode: boolean;
	expandedByDefault: boolean;
}

function HealthBadgeEdit( {
	attributes,
	setAttributes,
}: BlockEditProps<HealthBadgeAttributes> ) {
	const blockProps = useBlockProps( {
		className: 'wp-pulse-badge-block wp-pulse-badge-block--editor',
	} );

	const demoMode = Boolean( attributes.demoMode );
	const expandedByDefault = Boolean( attributes.expandedByDefault );

	return (
		<>
			<InspectorControls>
				<PanelBody
					title={ __( 'Health Badge Settings', 'wp-pulse' ) }
					initialOpen
				>
					<ToggleControl
						label={ __( 'Show in public demo mode', 'wp-pulse' ) }
						help={ __(
							'By default, this badge only renders for logged-in editors with permission to edit the post. Enable only for public showcases on published posts.',
							'wp-pulse'
						) }
						checked={ demoMode }
						onChange={ ( value ) => setAttributes( { demoMode: value } ) }
						__nextHasNoMarginBottom
					/>
					<ToggleControl
						label={ __( 'Expanded by default', 'wp-pulse' ) }
						help={ __(
							'Open the audit breakdown drawer automatically when the page loads.',
							'wp-pulse'
						) }
						checked={ expandedByDefault }
						onChange={ ( value ) =>
							setAttributes( { expandedByDefault: value } )
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>

			<div { ...blockProps }>
				<div className="wp-pulse-pill wp-pulse-pill--editor-preview">
					<span className="wp-pulse-pill__main">
						<span
							className="wp-pulse-pill__dot wp-pulse-pill__dot--healthy"
							aria-hidden="true"
						/>
						<span className="wp-pulse-pill__brand">
							{ __( 'WP Pulse', 'wp-pulse' ) }
						</span>
						<span className="wp-pulse-pill__divider" aria-hidden="true" />
						<span className="wp-pulse-pill__score wp-pulse-pill__score--healthy">
							{ __( 'Live Audit Badge', 'wp-pulse' ) }
						</span>
					</span>
					<span className="wp-pulse-pill__summary">
						{ demoMode
							? __( 'Public demo mode enabled', 'wp-pulse' )
							: __( 'Visible to editors only', 'wp-pulse' ) }
					</span>
				</div>
			</div>
		</>
	);
}

registerBlockType<HealthBadgeAttributes>( metadata.name, {
	icon: <PulseIcon size={ 20 } />,
	edit: HealthBadgeEdit,
	save: () => null,
} );
