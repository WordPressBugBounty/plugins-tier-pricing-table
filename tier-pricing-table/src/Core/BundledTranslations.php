<?php namespace TierPricingTable\Core;

/**
 * The translations that come with the plugin, also for the stores WordPress would leave without them:
 *
 * - A file in wp-content/languages/plugins (a WordPress.org language pack, a Loco Translate file) replaces the
 *   bundled one, so every string that file does not have yet showed in English. The bundled file is now loaded
 *   right after it and fills those gaps; the strings that file translates keep its wording.
 * - A locale without a file of its own (Deutsch (Sie), Deutsch (Schweiz), Español de México) uses the bundled file
 *   of its language, for the PHP strings and the scripts' strings alike. Chinese is left out: its locales are
 *   written in different scripts.
 */
class BundledTranslations {

	const DOMAIN = 'tier-pricing-table';

	/**
	 * @var string The bundled languages folder, without a trailing slash.
	 */
	protected $directory;

	/**
	 * @var array<string, string> locale => the bundled .mo file for it ('' when there is none)
	 */
	protected $files = array();

	/**
	 * @var bool
	 */
	protected $loading = false;

	public function __construct( string $directory ) {
		$this->directory = rtrim( $directory, '/\\' );

		add_filter( 'override_load_textdomain', array( $this, 'loadWithBundledFile' ), 10, 4 );
		add_filter( 'load_script_translation_file', array( $this, 'getScriptTranslationFile' ), 10, 3 );
	}

	/**
	 * WordPress loads one file for the domain: load that one first (its strings win), then the bundled one.
	 *
	 * @param  bool  $override
	 * @param  string  $domain
	 * @param  string  $mofile
	 * @param  string|null  $locale
	 *
	 * @return bool
	 */
	public function loadWithBundledFile( $override, $domain, $mofile, $locale = null ) {
		if ( $override || self::DOMAIN !== $domain || $this->loading ) {
			return $override;
		}

		$locale  = $locale ? (string) $locale : determine_locale();
		$bundled = $this->getFile( $locale );

		if ( '' === $bundled || $this->isSameFile( (string) $mofile, $bundled ) ) {
			return $override;
		}

		$this->loading = true;

		$loaded = load_textdomain( $domain, $mofile, $locale );
		$loaded = load_textdomain( $domain, $bundled, $locale ) || $loaded;

		$this->loading = false;

		return $loaded;
	}

	/**
	 * A script's strings for a locale without bundled files of its own: the files of its language.
	 *
	 * @param  string|false  $file
	 * @param  string  $handle
	 * @param  string  $domain
	 *
	 * @return string|false
	 */
	public function getScriptTranslationFile( $file, $handle, $domain ) {
		if ( self::DOMAIN !== $domain || ! is_string( $file ) || '' === $file || is_readable( $file ) ) {
			return $file;
		}

		if ( ! $this->isSameFile( dirname( $file ), $this->directory ) ) {
			return $file;
		}

		$locale = determine_locale();
		$prefix = self::DOMAIN . '-' . $locale . '-';
		$name   = basename( $file );

		if ( 0 !== strpos( $name, $prefix ) ) {
			return $file;
		}

		$fallback = $this->getFallbackLocale( $locale );

		if ( '' === $fallback ) {
			return $file;
		}

		$candidate = $this->directory . '/' . self::DOMAIN . '-' . $fallback . '-' . substr( $name, strlen( $prefix ) );

		return is_readable( $candidate ) ? $candidate : $file;
	}

	/**
	 * The bundled .mo file for the locale, or for its language ('' when there is none).
	 */
	public function getFile( string $locale ): string {
		if ( ! array_key_exists( $locale, $this->files ) ) {
			$exact = $this->directory . '/' . self::DOMAIN . '-' . $locale . '.mo';

			if ( is_readable( $exact ) ) {
				$this->files[ $locale ] = $exact;
			} else {
				$fallback = $this->getFallbackLocale( $locale );

				$this->files[ $locale ] = '' !== $fallback ? $this->directory . '/' . self::DOMAIN . '-' . $fallback . '.mo' : '';
			}
		}

		return $this->files[ $locale ];
	}

	/**
	 * The bundled locale of the same language: de_DE for de_DE_formal or de_CH, es_ES for es_MX.
	 */
	public function getFallbackLocale( string $locale ): string {
		$language = strtolower( explode( '_', $locale )[0] );

		if ( '' === $language || 'zh' === $language ) {
			return '';
		}

		$files = glob( $this->directory . '/' . self::DOMAIN . '-*.mo' );

		foreach ( $files ? $files : array() as $file ) {
			$candidate = substr( basename( $file, '.mo' ), strlen( self::DOMAIN ) + 1 );

			if ( $candidate !== $locale && strtolower( explode( '_', $candidate )[0] ) === $language ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Paths that lead to the same file or folder (a symlinked plugins folder gives two spellings of one path).
	 */
	protected function isSameFile( string $first, string $second ): bool {
		$first  = file_exists( $first ) ? realpath( $first ) : $first;
		$second = file_exists( $second ) ? realpath( $second ) : $second;

		return wp_normalize_path( (string) $first ) === wp_normalize_path( (string) $second );
	}
}
