import { dispatch } from '@wordpress/data';
import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';
import { PulseIcon } from '../shared/icons';
import '../shared/tokens.css';
import { PulseSidebar } from './components/PulseSidebar';
import './sidebar.css';

const SIDEBAR_NAME = 'wp-pulse-sidebar';
const COMPLEMENTARY_AREA_ID = `wp-pulse/${ SIDEBAR_NAME }`;

function shouldAutoOpenSidebar(): boolean {
	if ( typeof window === 'undefined' ) {
		return false;
	}
	const params = new URLSearchParams( window.location.search );
	return params.get( 'wp_pulse_open' ) === '1' || window.location.hash === '#wp-pulse';
}

function WpPulseEditorPlugin() {
	useEffect( () => {
		if ( ! shouldAutoOpenSidebar() ) {
			return;
		}
		const interfaceDispatch = dispatch( 'core/interface' );
		if ( interfaceDispatch?.enableComplementaryArea ) {
			interfaceDispatch.enableComplementaryArea( 'core', COMPLEMENTARY_AREA_ID );
		}
	}, [] );

	return (
		<>
			<PluginSidebarMoreMenuItem
				target={ SIDEBAR_NAME }
				icon={ <PulseIcon size={ 20 } /> }
			>
				{ __( 'WP Pulse', 'wp-pulse' ) }
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				name={ SIDEBAR_NAME }
				title={ __( 'WP Pulse', 'wp-pulse' ) }
				icon={ <PulseIcon size={ 20 } /> }
			>
				<PulseSidebar />
			</PluginSidebar>
		</>
	);
}

registerPlugin( 'wp-pulse', {
	render: WpPulseEditorPlugin,
	icon: <PulseIcon size={ 20 } />,
} );
