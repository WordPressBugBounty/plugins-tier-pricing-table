<?php namespace TierPricingTable\Core;

/**
 * Reads the plugin's options in one query when a request starts.
 *
 * Most settings keep their defaults and were never saved, and WordPress asks the database once for every option it
 * does not know, so a page used to run a query for each unsaved setting the plugin read (dozens on a product page).
 * Here the options that exist go into WordPress's options cache, and an option the plugin asks for later that is not
 * among them is put in WordPress's own "not an option" cache: WordPress then answers with the default, as it would after
 * its query. Options added or deleted during the request are followed.
 *
 * With a persistent object cache WordPress keeps both caches between requests already, so nothing is done.
 */
class OptionsPrimer {

	/**
	 * Option names that start with one of these belong to the plugin.
	 */
	const PREFIXES = array( 'tier_pricing_table', 'tiered_pricing_', 'tpt_', '_tpt_' );

	/**
	 * The plugin's options that exist, by name; null until init() ran.
	 *
	 * @var array<string, true>|null
	 */
	protected static $existing = null;

	/**
	 * The site the options were read for: after switch_to_blog() another site's options are left to WordPress.
	 *
	 * @var int
	 */
	protected static $blogId = 0;

	public static function init() {
		global $wpdb;

		if ( null !== self::$existing || ! isset( $wpdb ) || wp_installing() || wp_using_ext_object_cache() ) {
			return;
		}

		$alloptions = wp_load_alloptions();
		$existing   = array();

		foreach ( array_keys( (array) $alloptions ) as $name ) {
			if ( self::isOwn( (string) $name ) ) {
				$existing[ (string) $name ] = true;
			}
		}

		$where = implode( ' OR ', array_map( function ( $prefix ) use ( $wpdb ) {
			return $wpdb->prepare( 'option_name LIKE %s', $wpdb->esc_like( $prefix ) . '%' );
		}, self::PREFIXES ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- prepared above
		$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE {$where}" );

		// a failed query: WordPress asks for each option as it always did
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			return;
		}

		foreach ( $rows as $row ) {
			$existing[ $row->option_name ] = true;

			if ( ! isset( $alloptions[ $row->option_name ] ) ) {
				wp_cache_add( $row->option_name, $row->option_value, 'options' );
			}
		}

		self::$existing = $existing;
		self::$blogId   = get_current_blog_id();

		add_filter( 'pre_option', array( __CLASS__, 'markMissing' ), 1, 2 );
		add_action( 'added_option', array( __CLASS__, 'followAdded' ) );
		add_action( 'deleted_option', array( __CLASS__, 'followDeleted' ) );
	}

	/**
	 * An option of the plugin that was never saved: WordPress answers it from its "not an option" cache.
	 *
	 * @param  mixed  $pre
	 * @param  mixed  $option
	 *
	 * @return mixed
	 */
	public static function markMissing( $pre, $option ) {
		// called for every option WordPress reads: the plugin's names start with "t" or "_", most others do not
		$first = is_string( $option ) && '' !== $option ? $option[0] : '';

		if ( false !== $pre || ( 't' !== $first && '_' !== $first ) || null === self::$existing || isset( self::$existing[ $option ] ) || ! self::isOwn( $option ) ) {
			return $pre;
		}

		if ( get_current_blog_id() !== self::$blogId ) {
			return $pre;
		}

		$notOptions = wp_cache_get( 'notoptions', 'options' );
		$notOptions = is_array( $notOptions ) ? $notOptions : array();

		if ( ! isset( $notOptions[ $option ] ) ) {
			$notOptions[ $option ] = true;
			wp_cache_set( 'notoptions', $notOptions, 'options' );
		}

		return $pre;
	}

	/**
	 * @param  mixed  $option
	 */
	public static function followAdded( $option ) {
		if ( null !== self::$existing && self::isOwn( (string) $option ) && get_current_blog_id() === self::$blogId ) {
			self::$existing[ (string) $option ] = true;
		}
	}

	/**
	 * @param  mixed  $option
	 */
	public static function followDeleted( $option ) {
		if ( null !== self::$existing && get_current_blog_id() === self::$blogId ) {
			unset( self::$existing[ (string) $option ] );
		}
	}

	protected static function isOwn( string $option ): bool {
		foreach ( self::PREFIXES as $prefix ) {
			if ( 0 === strpos( $option, $prefix ) ) {
				return true;
			}
		}

		return false;
	}
}
