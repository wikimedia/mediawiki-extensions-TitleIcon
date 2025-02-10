import { config as wdioDefaults } from 'wdio-mediawiki/wdio-defaults.conf.js';

export const config = {
	...wdioDefaults,
	// Accept the self-signed certificate of a local Canasta wiki
	capabilities: wdioDefaults.capabilities.map( ( c ) => ( { ...c, acceptInsecureCerts: true } ) )
};
