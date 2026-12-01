<?php

/*
 * Permission is hereby granted, free of charge, to any person obtaining a
 * copy of this software and associated documentation files (the "Software"),
 * to deal in the Software without restriction, including without limitation
 * the rights to use, copy, modify, merge, publish, distribute, sublicense,
 * and/or sell copies of the Software, and to permit persons to whom the
 * Software is furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING
 * FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
 * DEALINGS IN THE SOFTWARE.
 */

namespace MediaWiki\Extension\TitleIcon;

use MediaWiki\Hook\ParserFirstCallInitHook;
use MediaWiki\Page\PageReference;
use MediaWiki\Page\PageReferenceValue;
use MediaWiki\Parser\Parser;
use MediaWiki\Title\MalformedTitleException;
use MediaWiki\Title\TitleParser;

class InitHookHandler implements ParserFirstCallInitHook {
	public function __construct(
		private readonly IconManager $iconManager,
		private readonly TitleParser $titleParser,
	) {
	}

	/**
	 * @param Parser $parser
	 * @return bool|void
	 */
	public function onParserFirstCallInit( $parser ) {
		$parser->setFunctionHook(
			'hidetitleicon',
			$this->hideTitleIcon( ... )
		);
		$parser->setFunctionHook(
			'titleicon_file',
			$this->handleFile( ... )
		);
		$parser->setFunctionHook(
			'titleicon_ooui',
			$this->handleOOUI( ... )
		);
		$parser->setFunctionHook(
			'titleicon_unicode',
			$this->handleUnicode( ... )
		);
	}

	/**
	 * @param Parser $parser
	 * @param string|null $flag 'page', 'category', 'namespace', or 'all'
	 */
	private function hideTitleIcon( Parser $parser, ?string $flag = null ) {
		$this->iconManager->hideTitleIcon( $parser, $flag );
	}

	private function handleFile( Parser $parser, ?string $icon = null, ?string $link = null ) {
		$this->parseIcons( $parser, Icon::ICON_TYPE_FILE, $icon, $link );
	}

	private function handleOOUI( Parser $parser, ?string $icon = null, ?string $link = null ) {
		$this->parseIcons( $parser, Icon::ICON_TYPE_OOUI, $icon, $link );
	}

	private function handleUnicode( Parser $parser, ?string $icon = null, ?string $link = null ) {
		$this->parseIcons( $parser, Icon::ICON_TYPE_UNICODE, $icon, $link );
	}

	/**
	 * Saves the icons as each one is parsed, since Parsoid does not run ParserAfterParse.
	 */
	private function parseIcons( Parser $parser, string $type, ?string $icon, ?string $link ) {
		$this->iconManager->parseIcons( $parser->getPage(), $type, $icon, $this->linkToPageReference( $link ) );
		$this->iconManager->saveIcons( $parser );
	}

	private function linkToPageReference( ?string $link ): ?PageReference {
		if ( $link ) {
			try {
				$title = $this->titleParser->parseTitle( $link );
				return PageReferenceValue::localReference( $title->getNamespace(), $title->getDBkey() );
			} catch ( MalformedTitleException ) {
				return null;
			}
		}
		return null;
	}
}
