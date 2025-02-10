import Page from 'wdio-mediawiki/Page.js';

class TestPage extends Page {

	get fileIcon() {
		return $( '#firstHeading a img.mw-file-element' );
	}

	get oouiIcon() {
		return $( '#firstHeading a img[src$="/resources/lib/ooui/themes/wikimediaui/images/icons/wikiText.svg"]' );
	}

	get iconLinks() {
		return $$( '#firstHeading a' );
	}
}

export default new TestPage();
