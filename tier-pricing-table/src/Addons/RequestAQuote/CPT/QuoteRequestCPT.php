<?php namespace TierPricingTable\Addons\RequestAQuote\CPT;

use Automattic\WooCommerce\Admin\PageController;
use TierPricingTable\Addons\RequestAQuote\QuoteFiles;

class QuoteRequestCPT {

	public const POST_TYPE = 'tpt-quote-request';

	public function __construct() {
		add_action( 'init', array( $this, 'registerPostType' ) );
		add_action( 'admin_menu', array( $this, 'addAdminMenu' ), 99 );
		add_action( 'before_delete_post', array( $this, 'deleteAssociatedFiles' ) );

		// WordPress's edit screen saves posts as "pending" or "draft": a request keeps its own status
		add_filter( 'wp_insert_post_data', array( $this, 'keepRequestStatus' ), 10, 2 );
		add_filter( 'wp_untrash_post_status', array( $this, 'restoreUntrashedStatus' ), 10, 3 );
	}

	/**
	 * @param  array  $data
	 * @param  array  $postarr
	 *
	 * @return array
	 */
	public function keepRequestStatus( $data, $postarr ) {
		if ( ! is_array( $data ) || self::POST_TYPE !== ( $data['post_type'] ?? '' ) || empty( $postarr['ID'] ) ) {
			return $data;
		}

		$statuses = array_keys( self::getStatusLabels() );

		if ( in_array( $data['post_status'] ?? '', array_merge( $statuses, array( 'trash' ) ), true ) ) {
			return $data;
		}

		$current = get_post_status( (int) $postarr['ID'] );

		if ( in_array( $current, $statuses, true ) ) {
			$data['post_status'] = $current;
		}

		return $data;
	}

	/**
	 * A request taken out of the bin gets its status back, not "draft".
	 *
	 * @param  string  $status
	 * @param  int  $postId
	 * @param  string  $previous
	 *
	 * @return string
	 */
	public function restoreUntrashedStatus( $status, $postId = 0, $previous = '' ) {
		if ( self::POST_TYPE === get_post_type( $postId ) && in_array( $previous, array_keys( self::getStatusLabels() ), true ) ) {
			return $previous;
		}

		return $status;
	}

	public function deleteAssociatedFiles( $postId ) {
		if ( get_post_type( $postId ) !== self::POST_TYPE ) {
			return;
		}

		$quote = new \TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest( $postId );
		if ( ! $quote->getId() ) {
			return;
		}

		// only files the form uploaded, which live in the uploads folder
		foreach ( $quote->getCustomFields() as $field ) {
			$filePath = QuoteFiles::getStoredPath( $field );

			if ( $filePath ) {
				wp_delete_file( $filePath );
			}
		}
	}

	public function registerPostType() {
		$labels = array(
			'name'               => _x( 'Quote Requests', 'post type general name', 'tier-pricing-table' ),
			'singular_name'      => _x( 'Quote Request', 'post type singular name', 'tier-pricing-table' ),
			'menu_name'          => _x( 'Quote Requests', 'admin menu', 'tier-pricing-table' ),
			'name_admin_bar'     => _x( 'Quote Request', 'add new on admin bar', 'tier-pricing-table' ),
			'add_new'            => _x( 'Add New', 'quote request', 'tier-pricing-table' ),
			'add_new_item'       => __( 'Add New Quote Request', 'tier-pricing-table' ),
			'new_item'           => __( 'New Quote Request', 'tier-pricing-table' ),
			'edit_item'          => __( 'Edit Quote Request', 'tier-pricing-table' ),
			'view_item'          => __( 'View Quote Request', 'tier-pricing-table' ),
			'all_items'          => __( 'All Quote Requests', 'tier-pricing-table' ),
			'search_items'       => __( 'Search Quote Requests', 'tier-pricing-table' ),
			'not_found'          => __( 'No quote requests found.', 'tier-pricing-table' ),
			'not_found_in_trash' => __( 'No quote requests found in Trash.', 'tier-pricing-table' ),
		);

		$args = array(
			'labels'             => $labels,
			'description'        => __( 'Quote Requests.', 'tier-pricing-table' ),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false, // We will add it manually as a WooCommerce submenu
			'query_var'          => true,
			'rewrite'            => array( 'slug' => 'tpt-quote-request' ),
			// Requests hold customers' names, e-mails and files: only store managers (manage_woocommerce) may
			// see or change them, not every user who can write posts
			'capabilities'       => self::getCapabilities(),
			'map_meta_cap'       => false,
			'has_archive'        => false,
			'hierarchical'       => false,
			'menu_position'      => null,
			// no title field and no WordPress "Custom Fields" box: the request screen shows what the customer sent
			'supports'           => false,
		);

		register_post_type( self::POST_TYPE, $args );
		
		$this->registerPostStatuses();

		// Add this CPT to WC Navigation
		if ( class_exists( PageController::class ) ) {
			PageController::get_instance()->connect_page(
				array(
					'id'        => 'tpt-quote-request',
					'title'     => __( 'Quote Requests', 'tier-pricing-table' ),
					'screen_id' => 'edit-tpt-quote-request',
					'path'      => 'edit.php?post_type=' . self::POST_TYPE,
				)
			);
		}
	}
	
	/**
	 * Every capability of the post type, all granted by manage_woocommerce (administrators and shop managers).
	 *
	 * @return array<string, string>
	 */
	public static function getCapabilities(): array {
		$capabilities = array();

		foreach ( array(
			'edit_post',
			'read_post',
			'delete_post',
			'edit_posts',
			'edit_others_posts',
			'delete_posts',
			'publish_posts',
			'read_private_posts',
			'read',
			'delete_private_posts',
			'delete_published_posts',
			'delete_others_posts',
			'edit_private_posts',
			'edit_published_posts',
			'create_posts',
		) as $capability ) {
			$capabilities[ $capability ] = 'manage_woocommerce';
		}

		// requests come from customers: nobody adds one by hand (no "Add New" in the admin)
		$capabilities['create_posts'] = 'do_not_allow';

		return $capabilities;
	}

	/*
	 * Request statuses. The first four keep the names they had before quotes could be sent, so requests saved by
	 * older versions read the same; "converted" now means the request became an order ("Ordered").
	 */
	const STATUS_UNREAD   = 'unread';
	const STATUS_READ     = 'read';
	const STATUS_SENT     = 'tpt-quote-sent';
	const STATUS_ACCEPTED = 'tpt-accepted';
	const STATUS_ORDERED  = 'converted';
	const STATUS_DECLINED = 'tpt-declined';
	const STATUS_EXPIRED  = 'tpt-expired';
	const STATUS_REJECTED = 'rejected';

	/**
	 * Every request status with its name, in the order a request goes through them.
	 *
	 * @return array<string, string>
	 */
	public static function getStatusLabels(): array {
		return array(
			self::STATUS_UNREAD   => _x( 'Unread', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_READ     => _x( 'Read', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_SENT     => _x( 'Quote sent', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_ACCEPTED => _x( 'Accepted', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_ORDERED  => _x( 'Ordered', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_DECLINED => _x( 'Declined', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_EXPIRED  => _x( 'Expired', 'quote request status', 'tier-pricing-table' ),
			self::STATUS_REJECTED => _x( 'Rejected', 'quote request status', 'tier-pricing-table' ),
		);
	}

	public static function getStatusLabel( string $status ): string {
		return self::getStatusLabels()[ $status ] ?? $status;
	}

	private function registerPostStatuses() {
		$counts = array(
			// translators: %s: number of requests.
			self::STATUS_UNREAD   => _n_noop( 'Unread <span class="count">(%s)</span>', 'Unread <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_READ     => _n_noop( 'Read <span class="count">(%s)</span>', 'Read <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_SENT     => _n_noop( 'Quote sent <span class="count">(%s)</span>', 'Quote sent <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_ACCEPTED => _n_noop( 'Accepted <span class="count">(%s)</span>', 'Accepted <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_ORDERED  => _n_noop( 'Ordered <span class="count">(%s)</span>', 'Ordered <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_DECLINED => _n_noop( 'Declined <span class="count">(%s)</span>', 'Declined <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_EXPIRED  => _n_noop( 'Expired <span class="count">(%s)</span>', 'Expired <span class="count">(%s)</span>', 'tier-pricing-table' ),
			// translators: %s: number of requests.
			self::STATUS_REJECTED => _n_noop( 'Rejected <span class="count">(%s)</span>', 'Rejected <span class="count">(%s)</span>', 'tier-pricing-table' ),
		);

		foreach ( self::getStatusLabels() as $status => $label ) {
			register_post_status( $status, array(
				'label'                     => $label,
				// the request post type itself is private: "public" only lets its own list show these statuses
				'public'                    => true,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => $counts[ $status ],
			) );
		}
	}

	public function addAdminMenu() {
		$unreadCount = wp_count_posts( self::POST_TYPE )->unread ?? 0;

		$menuTitle = __( 'Quote Requests', 'tier-pricing-table' );
		
		if ( $unreadCount > 0 ) {
			// translators: %s: number of unread requests.
			$menuTitle .= ' <span class="update-plugins count-' . esc_attr( $unreadCount ) . '"><span class="plugin-count" aria-hidden="true">' . number_format_i18n( $unreadCount ) . '</span><span class="screen-reader-text">' . sprintf( _n( '%s unread request', '%s unread requests', $unreadCount, 'tier-pricing-table' ), number_format_i18n( $unreadCount ) ) . '</span></span>';
		}

		add_submenu_page(
			'woocommerce',
			__( 'Quote Requests', 'tier-pricing-table' ),
			$menuTitle,
			'manage_woocommerce',
			'edit.php?post_type=' . self::POST_TYPE
		);
	}
}
