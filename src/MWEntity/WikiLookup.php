<?php

declare( strict_types=1 );

namespace MediaWiki\Extension\CampaignEvents\MWEntity;

use MediaWiki\Config\SiteConfiguration;
use MediaWiki\Extension\CampaignEvents\Event\EventRegistration;
use MediaWiki\Language\MessageLocalizer;
use MediaWiki\WikiMap\WikiMap;
use Wikimedia\ObjectCache\WANObjectCache;

/**
 * This service can be used to obtain a list of valid wiki IDs in the current wiki family, localized names
 * for them when available, and the URLs of their APIs.
 */
class WikiLookup {
	public const SERVICE_NAME = 'CampaignEventsWikiLookup';
	public const OOUI = 'ooui';
	public const CODEX = 'codex';

	public function __construct(
		private readonly SiteConfiguration $siteConfig,
		private readonly WANObjectCache $cache,
		private readonly MessageLocalizer $messageLocalizer,
		private readonly string $languageCode,
	) {
	}

	/** @return list<string> */
	public function getAllWikis(): array {
		$localDatabases = $this->siteConfig->getLocalDatabases();
		if ( !$localDatabases ) {
			// A wiki not using $wgConf. Pretty same to assume it's all alone (T405034).
			return [ WikiMap::getCurrentWikiId() ];
		}
		return array_values( array_unique( $localDatabases ) );
	}

	/**
	 * Return the RestPath ($wgRestPath) configured for the given wiki, or null when it can't be
	 * determined (not running under $wgConf, or the farm doesn't override RestPath per-wiki). Used
	 * to build cross-wiki REST URLs on farms where wikis share a domain but differ by path, where
	 * the local RestPath would be wrong; see T312568.
	 */
	public function getRestPath( string $wikiID ): ?string {
		return $this->getPathSetting( 'wgRestPath', $wikiID );
	}

	/**
	 * Return the ScriptPath ($wgScriptPath) configured for the given wiki, or null when it can't be
	 * determined, like getRestPath(). Used to build the URL of another wiki's api.php.
	 */
	public function getScriptPath( string $wikiID ): ?string {
		return $this->getPathSetting( 'wgScriptPath', $wikiID );
	}

	private function getPathSetting( string $settingName, string $wikiID ): ?string {
		if ( !$this->siteConfig->getLocalDatabases() ) {
			// A wiki not using $wgConf; no per-wiki setting to resolve (T405034).
			return null;
		}
		$path = $this->siteConfig->get( $settingName, $wikiID );
		return is_string( $path ) && $path !== '' ? $path : null;
	}

	/**
	 * @return array<string,string> That maps localized names to wiki IDs, suitable for use
	 * in multiselect widgets.
	 */
	public function getListForSelect(): array {
		/** @return array<string,string> */
		$callback = fn (): array => $this->computeListForSelect();

		return $this->cache->buildGetWithSetCallback()
			->globalKey( 'CampaignEvents-SelectWikiList', $this->languageCode )
			->keepForAnHour()
			->callback( $callback )
			->fetch();
	}

	/** @return array<string,string> */
	private function computeListForSelect(): array {
		$rawMap = array_flip( $this->getLocalizedNames( $this->getAllWikis() ) );
		$ret = [];
		foreach ( $rawMap as $name => $value ) {
			$ret[ htmlspecialchars( $name ) ] = $value;
		}
		return $ret;
	}

	/**
	 * Like {@see self::getLocalizedNames()} for every wiki in {@see self::getAllWikis()}, but cached,
	 * since computing the names for all wikis is expensive on large farms.
	 *
	 * @return array<string,string> Maps wiki IDs to raw names, needs escaping before use in HTML.
	 */
	public function getAllLocalizedNames(): array {
		/** @return array<string,string> */
		$callback = fn (): array => $this->getLocalizedNames( $this->getAllWikis() );

		return $this->cache->buildGetWithSetCallback()
			->globalKey( 'CampaignEvents-AllWikisLocalizedNames', $this->languageCode )
			->keepForAnHour()
			->callback( $callback )
			->fetch();
	}

	/**
	 * URL of the action API (api.php) of each given wiki.
	 *
	 * @param string[] $wikiIDs
	 * @param string $defaultScriptPath Used for wikis whose own ScriptPath can't be determined
	 * @return array<string,string|null> Maps wiki IDs to URLs, or null where the wiki is unknown
	 */
	public function getApiUrls( array $wikiIDs, string $defaultScriptPath ): array {
		$ret = [];
		foreach ( $wikiIDs as $wikiID ) {
			$wiki = WikiMap::getWiki( $wikiID );
			$ret[$wikiID] = $wiki
				? $wiki->getCanonicalServer() . ( $this->getScriptPath( $wikiID ) ?? $defaultScriptPath ) . '/api.php'
				: null;
		}
		return $ret;
	}

	/**
	 * Like {@see self::getApiUrls()} for every wiki in {@see self::getAllWikis()}, but cached, since
	 * resolving every wiki of a large farm on each request is expensive.
	 *
	 * @param string $defaultScriptPath Used for wikis whose own ScriptPath can't be determined
	 * @return array<string,string|null> Maps wiki IDs to URLs, or null where the wiki is unknown
	 */
	public function getAllApiUrls( string $defaultScriptPath ): array {
		/** @return array<string,string|null> */
		$callback = fn (): array => $this->getApiUrls( $this->getAllWikis(), $defaultScriptPath );

		return $this->cache->buildGetWithSetCallback()
			->globalKey( 'CampaignEvents-AllWikisApiUrls', $defaultScriptPath )
			->keepForAnHour()
			->callback( $callback )
			->fetch();
	}

	/**
	 * @param string[] $wikiIDs
	 * @return array<string,string> Raw names, needs escaping before use in HTML.
	 */
	public function getLocalizedNames( array $wikiIDs ): array {
		$ret = [];
		foreach ( $wikiIDs as $dbname ) {
			// Do not check the database, or this would become really expensive when done for many wikis.
			// The `project-localized-name-*` messages are defined in the WikimediaMessages extension for WMF wikis.
			// See T378611 for having this in core.
			$localizedNameMsg = $this->messageLocalizer->msg( 'project-localized-name-' . $dbname )
				->useDatabase( false );
			$ret[$dbname] = $localizedNameMsg->exists() ? $localizedNameMsg->text() : $dbname;
		}
		return $ret;
	}

	/**
	 * This code will not behave as expected outside of production, if we require something more
	 * robust, we can steal the sitematrix implementation which uses values from $wgConf
	 *
	 * @param string[]|true $wikiIDs
	 * @param string $renderer must be one of Wikilookup::OOUI or Wikilookup::CODEX
	 */
	public function getWikiIcon( array|bool $wikiIDs, string $renderer = self::OOUI ): string {
		$defaultIcon = $renderer === self::OOUI ?
			'logoWikimedia' :
			'logo-wikimedia';
		if ( $wikiIDs === EventRegistration::ALL_WIKIS ) {
			return $defaultIcon;
		}
		// The 'wiki' is order sensitive as it is a final fall-through case
		$wikiIcons = $renderer === self::OOUI ?
			$this->getOouiIcons() :
			$this->getCodexIcons();
		$matchedSuffixes = [];
		foreach ( $wikiIDs as $dbname ) {
			foreach ( array_keys( $wikiIcons ) as $suffix ) {
				if ( str_ends_with( $dbname, $suffix ) ) {
					$matchedSuffixes[$suffix] = true;
					break;
				}
			}
		}
		if ( count( $matchedSuffixes ) !== 1 ) {
			return $defaultIcon;
		}
		$foundSuffix = key( $matchedSuffixes );
		return $wikiIcons[$foundSuffix];
	}

	/**
	 * @return string[]
	 */
	public function getOouiIcons(): array {
		return [
			'commonswiki' => 'logoWikimediaCommons',
			'metawiki' => 'logoMetaWiki',
			'wikibooks' => 'logoWikibooks',
			'wikidatawiki' => 'logoWikidata',
			'wikifunctionswiki' => 'logoWikifunctions',
			'wikinews' => 'logoWikinews',
			'wikiquote' => 'logoWikiquote',
			'wikisource' => 'logoWikisource',
			'specieswiki' => 'logoWikispecies',
			'wikiversity' => 'logoWikiversity',
			'wikivoyage' => 'logoWikivoyage',
			'wiktionary' => 'logoWiktionary',
			'officewiki' => 'logoWikimedia',
			'mediawikiwiki' => 'logoMediaWiki',
			'wiki' => 'logoWikipedia',
		];
	}

	/** @return array<string,string> */
	private function getCodexIcons(): array {
		return [
			'commonswiki' => 'logo-wikimedia-commons',
			'metawiki' => 'logo-meta-wiki',
			'wikibooks' => 'logo-wikibooks',
			'wikidatawiki' => 'logo-wikidata',
			'wikifunctionswiki' => 'logo-wikifunctions',
			'wikinews' => 'logo-wikinews',
			'wikiquote' => 'logo-wikiquote',
			'wikisource' => 'logo-wikisource',
			'specieswiki' => 'logo-wikispecies',
			'wikiversity' => 'logo-wikiversity',
			'wikivoyage' => 'logo-wikivoyage',
			'wiktionary' => 'logo-wiktionary',
			'officewiki' => 'logo-wikimedia',
			'mediawikiwiki' => 'logo-media-wiki',
			'wiki' => 'logo-wikipedia',
		];
	}
}
