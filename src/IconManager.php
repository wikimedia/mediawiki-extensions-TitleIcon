<?php

/*
 * Copyright (c) 2013-2016 The MITRE Corporation
 *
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

use HtmlArmor;
use MediaWiki\Config\Config;
use MediaWiki\Json\JsonCodec;
use MediaWiki\Language\Language;
use MediaWiki\Linker\Linker;
use MediaWiki\Linker\LinkRenderer;
use MediaWiki\MainConfigNames;
use MediaWiki\Message\Message;
use MediaWiki\Page\PageIdentity;
use MediaWiki\Page\PageProps;
use MediaWiki\Page\PageReference;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserFactory;
use MediaWiki\Parser\Sanitizer;
use Mediawiki\Title\Title;
use MediaWiki\Title\TitleParser;
use RepoGroup;

class IconManager {
	/** @var Icon[][] array indexed by page name of title icons that are defined on that page */
	private array $icons = [];

	public const HIDE_PROPERTY_NAME = 'hidetitleicon';

	private const HIDE_PAGE = 'page';
	private const HIDE_CATEGORY = 'category';
	private const HIDE_NAMESPACE = 'namespace';

	/** @var true[][] array indexed by page name of the hide flags set by #hidetitleicon on that page */
	private $hidden = [];

	public function __construct(
		private readonly Config $config,
		private readonly ParserFactory $parserFactory,
		private readonly TitleParser $titleParser,
		private readonly Language $contentLanguage,
		private readonly PageProps $pageProps,
		private readonly RepoGroup $repoGroup,
		private readonly LinkRenderer $linkRenderer,
		private readonly JsonCodec $jsonCodec,
		private readonly SMWInterface $smwInterface,
	) {
	}

	/**
	 * @param PageReference $page
	 * @return PageIdentity[]
	 */
	private function getCategories( PageReference $page ): array {
		$result = [];
		$categories = Title::castFromPageReference( $page )->getParentCategories();
		foreach ( $categories as $category => $article ) {
			$result[] = Title::newFromLinkTarget( $this->titleParser->parseTitle( $category ) );
		}
		return $result;
	}

	/**
	 * @param PageIdentity $page
	 * @return Icon[]
	 */
	public function getIcons( PageIdentity $page ): array {
		$key = self::getKeyForPage( $page );
		if ( !isset( $this->icons[$key] ) ) {
			$this->icons[$key] = [];
		}

		/** @var PageReference[] $queryTargets */
		$queryTargets = [];

		$hidden = $this->getHiddenFlags( $page );

		if ( !isset( $hidden[self::HIDE_PAGE] ) ) {
			$queryTargets[] = $page;
			$this->queryPagePropsIcons( $page );
		} else {
			$this->icons[$key] = [];
		}

		if ( !isset( $hidden[self::HIDE_CATEGORY] ) ) {
			$categories = $this->getCategories( $page );
			foreach ( $categories as $category ) {
				$queryTargets[] = $category;
				$this->queryPagePropsIcons( $category );
				$categoryKey = self::getKeyForPage( $category );
				if ( isset( $this->icons[$categoryKey] ) ) {
					foreach ( $this->icons[$categoryKey] as $icon ) {
						$this->addIcon( $page, $icon );
					}
				}
			}
		}

		if ( !isset( $hidden[self::HIDE_NAMESPACE] ) ) {
			$namespaceText = $this->contentLanguage->getNsText( $page->getNamespace() );
			if ( $namespaceText === '' ) {
				$namespaceText = Message::newFromKey( 'Blanknamespace' )->plain();
			}
			$namespacePage = Title::newFromText( $namespaceText, NS_PROJECT );
			// if the Blanknamespace message contains invalid characters (e.g. in the x-xss language),
			// $namespacePage is null as the title is invalid
			if ( $namespacePage !== null ) {
				$queryTargets[] = $namespacePage;
				$this->queryPagePropsIcons( $namespacePage );
				$namespaceKey = self::getKeyForPage( $namespacePage );
				if ( isset( $this->icons[$namespaceKey] ) ) {
					foreach ( $this->icons[$namespaceKey] as $icon ) {
						$this->addIcon( $page, $icon );
					}
				}
			}
		}

		foreach ( $queryTargets as $queryTarget ) {
			$smwIcons = $this->smwInterface->getPropertyValues(
				$queryTarget,
				$this->config->get( 'TitleIcon_TitleIconPropertyName' )
			);
			foreach ( $smwIcons as $smwIcon ) {
				$this->addIcon(
					$page,
					new Icon( $queryTarget, $smwIcon, Icon::ICON_TYPE_FILE )
				);
			}
		}

		return $this->icons[$key];
	}

	private function queryPagePropsIcons( PageIdentity $page ): void {
		$icons = $this->pageProps->getProperties( $page, Icon::ICON_PROPERTY_NAME );
		$pageId = $page->getId();
		if ( $icons && isset( $icons[$pageId] ) ) {
			$icons = $this->jsonCodec->deserialize( $icons[$pageId] );
			if ( $icons ) {
				foreach ( $icons as $icon ) {
					// TODO: Temporary compatibility for MediaWiki <1.40, see T312589
					if ( !( $icon instanceof Icon ) ) {
						$icon = $this->jsonCodec->deserialize( $icon );
					}
					if ( $icon ) {
						$this->addIcon( $page, $icon );
					}
				}
			}
		}
	}

	public function parseIcons( ?PageReference $source, string $type, ?string $icon, ?PageReference $link ) {
		if ( !$source || !$icon ) {
			return;
		}

		$this->addIcon( $source, new Icon( $source, $icon, $type, $link ) );
	}

	public function saveIcons( Parser $parser ): void {
		$title = Title::castFromPageReference( $parser->getPage() );
		if ( $title ) {
			$key = self::getKeyForPage( $title );
			if ( isset( $this->icons[$key] ) ) {
				$parser->getOutput()->setPageProperty(
					Icon::ICON_PROPERTY_NAME,
					$this->jsonCodec->serialize( $this->icons[$key] )
				);
			}
		}
	}

	private function addIcon( PageReference $source, Icon $icon ): void {
		$key = self::getKeyForPage( $source );
		if ( !isset( $this->icons[$key] ) ) {
			$this->icons[$key] = [];
		}
		foreach ( $this->icons[$key] as $savedIcon ) {
			if ( $icon->getType() === $savedIcon->getType() && $icon->getIcon() === $savedIcon->getIcon() ) {
				return;
			}
		}
		$this->icons[$key][] = $icon;
	}

	public function getHTML( PageReference $source ): string {
		$key = self::getKeyForPage( $source );
		if ( !isset( $this->icons[$key] ) ) {
			return '';
		}
		$icons = $this->icons[$key];
		$iconhtml = '';
		foreach ( $icons as $icon ) {
			switch ( $icon->getType() ) {
				case Icon::ICON_TYPE_FILE:
					$iconhtml .= $this->getFileIconHTML( $icon );
					break;
				case Icon::ICON_TYPE_OOUI:
					$iconhtml .= $this->getOOUIIconHTML( $icon );
					break;
				case Icon::ICON_TYPE_UNICODE:
					$iconhtml .= $this->getUnicodeIconHTML( $icon );
			}
		}
		return $iconhtml;
	}

	/**
	 * Saves the page's hide flags as each one is parsed, since Parsoid does not run ParserAfterParse.
	 *
	 * @param Parser $parser
	 * @param string|null $flag 'page', 'category', 'namespace', or 'all'
	 */
	public function hideTitleIcon( Parser $parser, ?string $flag ): void {
		$flags = self::parseHideFlag( $flag );
		if ( !$flags ) {
			return;
		}
		$key = self::getKeyForPage( $parser->getPage() );
		$this->hidden[$key] = ( $this->hidden[$key] ?? [] ) + $flags;
		ksort( $this->hidden[$key] );
		$parser->getOutput()->setPageProperty(
			self::HIDE_PROPERTY_NAME,
			implode( ',', array_keys( $this->hidden[$key] ) )
		);
	}

	/**
	 * @param string|null $flag
	 * @return true[] the hide flags that $flag sets, as keys
	 */
	private static function parseHideFlag( ?string $flag ): array {
		switch ( $flag ) {
			case self::HIDE_PAGE:
			case self::HIDE_CATEGORY:
			case self::HIDE_NAMESPACE:
				return [ $flag => true ];
			case 'all':
				return [ self::HIDE_PAGE => true, self::HIDE_CATEGORY => true, self::HIDE_NAMESPACE => true ];
		}
		return [];
	}

	/**
	 * @param PageIdentity $page
	 * @return true[] the hide flags set on $page by #hidetitleicon or the SMW hide property, as keys
	 */
	private function getHiddenFlags( PageIdentity $page ): array {
		$hidden = [];
		$properties = $this->pageProps->getProperties( $page, self::HIDE_PROPERTY_NAME );
		$pageId = $page->getId();
		if ( isset( $properties[$pageId] ) ) {
			foreach ( explode( ',', $properties[$pageId] ) as $flag ) {
				$hidden += self::parseHideFlag( $flag );
			}
		}
		$results = $this->smwInterface->getPropertyValues(
			$page,
			$this->config->get( 'TitleIcon_HideTitleIconPropertyName' )
		);
		foreach ( $results as $result ) {
			$hidden += self::parseHideFlag( $result );
		}
		return $hidden;
	}

	private function getFileIconHTML( Icon $icon ): string {
		$filename = $icon->getIcon();
		$filetitle = Title::newFromText( $filename, NS_FILE );
		$imagefile = $this->repoGroup->findFile( $filetitle );

		if ( $imagefile === false ) {
			return '';
		}

		if ( $this->config->get( 'TitleIcon_UseFileNameAsToolTip' ) ) {
			$tooltip = $filename;
			if ( strpos( $tooltip, '.' ) !== false ) {
				$tooltip = substr( $tooltip, 0, strpos( $tooltip, '.' ) );
			}
		} else {
			$tooltip = $icon->getSource();
		}

		$linkTarget = $icon->getLink();
		if ( !$linkTarget ) {
			$linkTarget = $icon->getSource();
		}

		$frameParams = [
			'link-title' => Title::castFromPageReference( $linkTarget ),
			'alt' => $tooltip,
			'title' => $tooltip
		];

		$handlerParams = [
			'width' => '36',
			'height' => '36'
		];

		return Linker::makeImageLink(
			$this->parserFactory->getMainInstance(),
			$filetitle,
			$imagefile,
			$frameParams,
			$handlerParams
			) . "\u{00A0}";
	}

	private function getOOUIIconHTML( Icon $icon ): string {
		$linkTitle = $icon->getLink();
		if ( !$linkTitle ) {
			$linkTitle = $icon->getSource();
		}
		$scriptPath = $this->config->has( MainConfigNames::ScriptPath )
			? $this->config->get( MainConfigNames::ScriptPath )
			: '';
		$url = $scriptPath . '/resources/lib/ooui/themes/wikimediaui/images/icons/' . $icon->getIcon();
		return $this->linkRenderer->makeLink(
			$linkTitle,
			new HtmlArmor( Linker::makeExternalImage( $url ) )
		) . "\u{00A0}";
	}

	private function getUnicodeIconHTML( Icon $icon ): string {
		$linkTitle = $icon->getLink();
		if ( !$linkTitle ) {
			$linkTitle = $icon->getSource();
		}
		return $this->linkRenderer->makeLink(
			$linkTitle,
			Sanitizer::decodeCharReferences( $icon->getIcon() )
		) . "\u{00A0}";
	}

	private static function getKeyForPage( PageReference $page ): string {
		return 'ns' . $page->getNamespace() . ':' . $page->getDBkey();
	}
}
