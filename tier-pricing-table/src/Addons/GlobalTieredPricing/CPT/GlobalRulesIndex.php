<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT;

/**
 * The ids of the published pricing rules that are not suspended, kept in an autoloaded option: a request learns which
 * rules there are, or that there are none, without a database query. The list depends on a rule's status and its
 * suspension only, so it is cleared when a rule is published, unpublished, trashed, restored or deleted, and when a
 * rule is suspended or reactivated; the next request that needs it builds it again. The rules themselves (tiers,
 * products, schedule) are always read from the rules.
 *
 * The list is also built again after an hour: a change that bypassed the hooks (rules edited by an older version of
 * the plugin, a database edited directly) is picked up without anyone clearing it.
 */
class GlobalRulesIndex {

	const OPTION = 'tpt_global_rule_ids';

	/**
	 * How long a built list is used before it is built again, in seconds.
	 */
	const LIFETIME = HOUR_IN_SECONDS;

	/**
	 * @return int[]
	 */
	public static function getIds( string $postType ): array {
		$stored = get_option( self::OPTION, null );

		if ( is_array( $stored ) && isset( $stored['ids'], $stored['built'] ) && is_array( $stored['ids'] ) && time() - (int) $stored['built'] < self::LIFETIME ) {
			return array_values( array_map( 'intval', $stored['ids'] ) );
		}

		$ids = array_values( array_map( 'intval', get_posts( GlobalRulesQuery::args( $postType ) ) ) );

		update_option( self::OPTION, array( 'ids' => $ids, 'built' => time() ), true );

		return $ids;
	}

	public static function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * Clear the list whenever it may change.
	 */
	public static function watch( string $postType ) {
		add_action( 'transition_post_status', function ( $newStatus, $oldStatus, $post ) use ( $postType ) {
			if ( $newStatus !== $oldStatus && $post instanceof \WP_Post && $postType === $post->post_type ) {
				self::clear();
			}
		}, 10, 3 );

		add_action( 'deleted_post', function ( $postId, $post = null ) use ( $postType ) {
			if ( $post instanceof \WP_Post ? $postType === $post->post_type : $postType === get_post_type( $postId ) ) {
				self::clear();
			}
		}, 10, 2 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, function ( $metaId, $objectId, $metaKey ) {
				if ( '_tpt_is_suspended' === $metaKey ) {
					self::clear();
				}
			}, 10, 3 );
		}
	}
}
