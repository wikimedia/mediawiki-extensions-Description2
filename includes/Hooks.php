<?php

namespace MediaWiki\Extension\Description2;

use Config;
use MediaWiki\Content\WikitextContent;
use OutputPage;
use Parser;
use ParserOutput;

/**
 * Description2 – Adds meaningful description <meta> tag to MW pages and into the parser output
 *
 * @file
 * @ingroup Extensions
 * @author Daniel Friesen (http://danf.ca/mw/)
 * @copyright Copyright 2010 – Daniel Friesen
 * @license GPL-2.0-or-later
 * @link https://www.mediawiki.org/wiki/Extension:Description2 Documentation
 */

class Hooks implements
	\MediaWiki\Content\Hook\ContentAlterParserOutputHook,
	\MediaWiki\Hook\ParserFirstCallInitHook,
	\MediaWiki\Hook\OutputPageParserOutputHook
{

	/** @var Config */
	private Config $config;

	/** @var DescriptionProvider */
	private DescriptionProvider $descriptionProvider;

	/** @var int */
	private int $maxChars;

	/**
	 * @param Config $config
	 * @param DescriptionProvider $descriptionProvider
	 */
	public function __construct(
		Config $config,
		DescriptionProvider $descriptionProvider
	) {
		$this->config = $config;
		$this->descriptionProvider = $descriptionProvider;
		$this->maxChars = $this->config->get( 'DescriptionMaxChars' );
	}

	/**
	 * Derive the description from the page's HTML once either parser has
	 * rendered it.
	 *
	 * @link https://www.mediawiki.org/wiki/Manual:Hooks/ContentAlterParserOutput
	 * @param \MediaWiki\Content\Content $content
	 * @param \MediaWiki\Title\Title $title
	 * @param ParserOutput $parserOutput
	 */
	public function onContentAlterParserOutput( $content, $title, $parserOutput ) {
		if ( !( $content instanceof WikitextContent ) || !$parserOutput->hasText() ) {
			return;
		}

		// A {{#description2:}} call on the page takes precedence.
		if ( $parserOutput->getPageProperty( 'description' ) !== null ) {
			return;
		}

		$desc = $this->descriptionProvider->derive( $parserOutput->getContentHolderText() );
		if ( !$desc ) {
			return;
		}

		if ( $this->maxChars > 0 ) {
			$truncated = Description2::getFirstChars( $desc, $this->maxChars );
			if ( $truncated !== $desc ) {
				$desc = $truncated;
				if ( !preg_match( '/\p{P}$/u', $truncated ) ) {
					$desc = $truncated . wfMessage( 'ellipsis' )->text();
				}
			}
		}

		$parserOutput->setPageProperty( 'description', $desc );
	}

	/**
	 * @param Parser $parser The parser.
	 * @return bool
	 */
	public function onParserFirstCallInit( $parser ) {
		if ( !$this->config->get( 'EnableMetaDescriptionFunctions' ) ) {
			// Functions and tags are disabled
			return true;
		}
		$parser->setFunctionHook(
			'description2',
			[ Description2::class, 'parserFunctionCallback' ],
			Parser::SFH_OBJECT_ARGS
		);
		return true;
	}

	/**
	 * @param OutputPage $out The output page to add the meta element to.
	 * @param ParserOutput $parserOutput The parser output to get the description from.
	 */
	public function onOutputPageParserOutput( $out, $parserOutput ): void {
		// Export the description from the main parser output into the OutputPage
		$description = $parserOutput->getPageProperty( 'description' );
		if ( $description !== null ) {
			$out->addMeta( 'description', $description );
		}
	}
}
