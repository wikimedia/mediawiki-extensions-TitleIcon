import path from 'node:path';
import { createApiClient } from 'wdio-mediawiki/Api.js';
import * as Util from 'wdio-mediawiki/Util.js';
import TestPage from '../pageobjects/test.page.js';
import { uploadFile } from '../upload.js';

const fixture = path.resolve( Util.dirname( import.meta.url ), '../fixtures/TitleIconTest.png' );

describe( 'TitleIcon', () => {
	let api;

	before( async () => {
		api = await createApiClient();
	} );

	it( 'shows file, OOUI and unicode title icons', async () => {
		const fileName = `${ Util.getTestString( 'TitleIcon-' ) }.png`;
		await uploadFile( api, fileName, fixture );

		const pageName = Util.getTestString( 'TitleIcon-' );
		const emoji = '\u{1F469}\u{1F3FE}\u200D\u{1F4BB}';
		await api.edit(
			pageName,
			`{{#titleicon_file:${ fileName }}}` +
			'{{#titleicon_ooui:wikiText.svg}}' +
			'{{#titleicon_unicode:&#x1F469;&#x1F3FE;&zwj;&#x1F4BB;}}'
		);

		await TestPage.openTitle( pageName );

		await expect( await TestPage.fileIcon ).toExist();
		await expect( await TestPage.oouiIcon ).toExist();

		const linkTexts = await TestPage.iconLinks.map( ( link ) => link.getText() );
		await expect( linkTexts ).toContain( emoji );
	} );

} );
