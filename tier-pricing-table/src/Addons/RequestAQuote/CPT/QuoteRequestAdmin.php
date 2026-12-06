<?php namespace TierPricingTable\Addons\RequestAQuote\CPT;

use TierPricingTable\Addons\RequestAQuote\Models\QuoteRequest;
use TierPricingTable\Addons\RequestAQuote\QuoteFiles;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteLinks;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteOrder;
use TierPricingTable\Addons\RequestAQuote\Quotes\QuoteService;
use TierPricingTable\TierPricingTablePlugin;

class QuoteRequestAdmin {

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'addMetaBoxes' ), 10, 2 );
		add_action( 'save_post', array( $this, 'savePost' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'adminAssets' ) );

		add_filter( 'manage_' . QuoteRequestCPT::POST_TYPE . '_posts_columns', array( $this, 'setCustomColumns' ) );
		add_action( 'manage_' . QuoteRequestCPT::POST_TYPE . '_posts_custom_column', array( $this, 'customColumnData' ),
				10, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'addProductsFilter' ) );
		add_action( 'pre_get_posts', array( $this, 'filterByProduct' ) );

		add_filter( 'bulk_actions-edit-' . QuoteRequestCPT::POST_TYPE, array( $this, 'registerBulkActions' ) );
		add_filter( 'handle_bulk_actions-edit-' . QuoteRequestCPT::POST_TYPE, array( $this, 'processBulkActions' ), 10,
				3 );
		add_action( 'admin_notices', array( $this, 'bulkActionNotices' ) );

		// the request screen: opening a request reads it, and it starts with the request's number
		add_action( 'load-post.php', array( $this, 'markReadOnOpen' ) );
		add_action( 'edit_form_top', array( $this, 'renderHeading' ) );

		// the list: no Quick Edit, the number first, sorting, search by number
		add_filter( 'post_row_actions', array( $this, 'removeQuickEdit' ), 10, 2 );
		add_filter( 'list_table_primary_column', array( $this, 'setPrimaryColumn' ), 10, 2 );
		add_filter( 'manage_edit-' . QuoteRequestCPT::POST_TYPE . '_sortable_columns', array( $this, 'setSortableColumns' ) );
		add_action( 'pre_get_posts', array( $this, 'searchByNumber' ) );
		add_action( 'admin_notices', array( $this, 'conversionNotices' ) );

		QuoteFiles::registerDownloadHandler();
	}

	public function adminAssets() {
		global $post_type;
		if ( QuoteRequestCPT::POST_TYPE === $post_type ) {
			wp_enqueue_style( 'tpt-quote-admin', plugins_url( '../assets/css/admin-quote-request.css', __FILE__ ),
					array(), TierPricingTablePlugin::VERSION );

			// live totals while prices are typed, and a question before an order is created
			wp_enqueue_script( 'tpt-quote-admin', plugins_url( '../assets/js/admin-quote-request.js', __FILE__ ),
					array(), TierPricingTablePlugin::VERSION, true );
			wp_localize_script( 'tpt-quote-admin', 'tptQuoteAdmin', array(
					'currency'       => array(
							'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
							'format'            => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
							'decimals'          => wc_get_price_decimals(),
							'decimalSeparator'  => wc_get_price_decimal_separator(),
							'thousandSeparator' => wc_get_price_thousand_separator(),
					),
					'confirmConvert' => __( 'Create a quote from this request? Unsaved changes to quantities and prices are saved first.', 'tier-pricing-table' ),
			) );
		}
	}

	public function addMetaBoxes( $postType = '', $post = null ) {
		$isList = $post instanceof \WP_Post && QuoteRequestCPT::POST_TYPE === $post->post_type && ( new QuoteRequest( $post ) )->isList();

		add_meta_box( 'tier_pricing_table_quote_details', __( 'Customer Request', 'tier-pricing-table' ),
				array( $this, 'renderDetailsMetaBox' ), QuoteRequestCPT::POST_TYPE, 'normal', 'high' );

		add_meta_box( 'tier_pricing_table_quote_product', $isList ? __( 'Requested items', 'tier-pricing-table' ) : __( 'Requested item', 'tier-pricing-table' ),
				array( $this, 'renderProductMetaBox' ), QuoteRequestCPT::POST_TYPE, 'normal', 'high' );

		add_meta_box( 'tier_pricing_table_quote_customer', __( 'Customer', 'tier-pricing-table' ), array( $this, 'renderCustomerMetaBox' ),
				QuoteRequestCPT::POST_TYPE, 'side', 'high' );

		add_meta_box( 'tier_pricing_table_quote_notes', __( 'Notes', 'tier-pricing-table' ), array( $this, 'renderNotesMetaBox' ),
				QuoteRequestCPT::POST_TYPE, 'side', 'default' );

		add_meta_box( 'tier_pricing_table_quote_actions', __( 'Quote Actions', 'tier-pricing-table' ),
				array( $this, 'renderActionsMetaBox' ), QuoteRequestCPT::POST_TYPE, 'side', 'high' );

		add_meta_box( 'tier_pricing_table_quote_history', __( 'History', 'tier-pricing-table' ), array( $this, 'renderHistoryMetaBox' ),
				QuoteRequestCPT::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Every step of the request, newest first: received, quote sent, reminders, accepted, declined (with the
	 * customer's reason), expired.
	 */
	public function renderHistoryMetaBox( $post ) {
		$quote   = new QuoteRequest( $post );
		$history = array_reverse( $quote->getHistory() );

		if ( ! $history ) {
			?>
			<p class="description" style="margin: 0;">
				<?php
					/* translators: 1: date, 2: time */
					echo esc_html( sprintf( __( 'Received on %1$s at %2$s.', 'tier-pricing-table' ), get_the_date( '', $post ), get_the_time( '', $post ) ) );
				?>
			</p>
			<?php
			return;
		}
		?>
		<ol class="tpt-quote-history">
			<?php foreach ( $history as $entry ) : ?>
				<?php
				$user = ! empty( $entry['user'] ) ? get_userdata( (int) $entry['user'] ) : false;
				?>
				<li class="by-<?php echo esc_attr( (string) ( $entry['by'] ?? 'system' ) ); ?>">
					<span class="tpt-quote-history__note"><?php echo esc_html( (string) ( $entry['note'] ?? '' ) ); ?></span>
					<span class="tpt-quote-history__time">
						<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $entry['time'] ?? 0 ) ) ); ?>
						<?php if ( $user ) : ?>
							&middot; <?php echo esc_html( $user->display_name ); ?>
						<?php endif; ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	/**
	 * Opening a new request marks it as read, so the unread count goes down by itself. "Mark as Unread" in the
	 * list brings it back.
	 */
	public function markReadOnOpen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- opening a screen, not a form submission
		$postId = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;

		if ( ! $postId || QuoteRequestCPT::POST_TYPE !== get_post_type( $postId ) || 'unread' !== get_post_status( $postId ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$quote = new QuoteRequest( $postId );
		$quote->setStatus( QuoteRequestCPT::STATUS_READ );

		// only the first time: "Mark as Unread" and opening it again add nothing
		if ( ! in_array( 'read', wp_list_pluck( $quote->getHistory(), 'event' ), true ) ) {
			$quote->addHistory( 'read', __( 'Opened by the store.', 'tier-pricing-table' ) );
		}

		$quote->save();
	}

	/**
	 * The top of the request screen: the number the customer was given, what they asked for and when.
	 *
	 * @param  \WP_Post  $post
	 */
	public function renderHeading( $post ) {
		if ( ! $post instanceof \WP_Post || QuoteRequestCPT::POST_TYPE !== $post->post_type ) {
			return;
		}

		$quote   = new QuoteRequest( $post );
		$product = $quote->isList() ? null : wc_get_product( $quote->getProductId() );
		$subject = $quote->isList() ? $quote->getSummaryName() : ( $product ? $product->get_name() : '' );
		?>
		<div class="tpt-quote-heading">
			<h2>
				<?php
					/* translators: %s: request number */
					echo esc_html( sprintf( __( 'Request #%s', 'tier-pricing-table' ), $post->ID ) );
				?>
			</h2>
			<p>
				<?php if ( '' !== (string) $subject ) : ?>
					<?php echo esc_html( $subject ); ?>
					&middot;
				<?php endif; ?>
				<?php
					/* translators: 1: date, 2: time */
					echo esc_html( sprintf( __( 'received %1$s at %2$s', 'tier-pricing-table' ), get_the_date( '', $post ), get_the_time( '', $post ) ) );
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Notes only the store sees.
	 */
	public function renderNotesMetaBox( $post ) {
		$quote = new QuoteRequest( $post );
		?>
		<label class="screen-reader-text" for="tier_pricing_table_quote_note"><?php esc_html_e( 'Notes', 'tier-pricing-table' ); ?></label>
		<textarea name="tier_pricing_table_quote_note" id="tier_pricing_table_quote_note" rows="5" style="width: 100%;"
		          placeholder="<?php esc_attr_e( 'For you and your team: what was agreed, when to follow up.', 'tier-pricing-table' ); ?>"><?php echo esc_textarea( (string) $quote->getMeta( '_internal_note' ) ); ?></textarea>
		<p class="description" style="margin: 6px 0 0;"><?php esc_html_e( 'The customer never sees these notes.', 'tier-pricing-table' ); ?></p>
		<?php
	}

	public function removeQuickEdit( $actions, $post ) {
		if ( $post instanceof \WP_Post && QuoteRequestCPT::POST_TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'] );

			if ( isset( $actions['edit'] ) ) {
				$actions['edit'] = '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Open', 'tier-pricing-table' ) . '</a>';
			}
		}

		return $actions;
	}

	public function setPrimaryColumn( $default, $screenId ) {
		return 'edit-' . QuoteRequestCPT::POST_TYPE === $screenId ? 'request' : $default;
	}

	public function setSortableColumns( $columns ) {
		$columns['request']  = 'ID';
		$columns['received'] = 'date';

		return $columns;
	}

	/**
	 * Searching "#123" or "123" in the list finds that request.
	 *
	 * @param  \WP_Query  $query
	 */
	public function searchByNumber( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || QuoteRequestCPT::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}

		$search = trim( (string) $query->get( 's' ) );

		if ( preg_match( '/^#?(\d+)$/', $search, $match ) && QuoteRequestCPT::POST_TYPE === get_post_type( (int) $match[1] ) ) {
			$query->set( 'p', (int) $match[1] );
			$query->set( 's', '' );
		}
	}

	/**
	 * What the customer filled in, and where the request came from.
	 */
	public function renderDetailsMetaBox( $post ) {
		$quote   = new QuoteRequest( $post );
		$answers = array();

		foreach ( $quote->getCustomFields() as $key => $fieldData ) {
			if ( ! is_array( $fieldData ) ) {
				$fieldData = array( 'value' => $fieldData );
			}

			$type  = (string) ( $fieldData['type'] ?? 'text' );
			$label = ! empty( $fieldData['label'] ) ? (string) $fieldData['label'] : ucfirst( str_replace( '_', ' ', (string) $key ) );
			$value = isset( $fieldData['value'] ) && is_scalar( $fieldData['value'] ) ? trim( (string) $fieldData['value'] ) : '';
			$href  = '';
			$file  = false;

			if ( 'file' === $type && '' !== $value ) {
				// files are private: store managers download them through WordPress
				$value = QuoteFiles::getFileName( $fieldData );
				$file  = true;
				$href  = QuoteFiles::getStoredPath( $fieldData ) ? QuoteFiles::getDownloadUrl( (int) $post->ID, (string) $key ) : '';
			} elseif ( 'date' === $type && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) && false !== strtotime( $value ) ) {
				// in the store's date format
				$value = date_i18n( (string) get_option( 'date_format' ), strtotime( $value . ' 12:00:00' ) );
			} elseif ( is_email( $value ) ) {
				$href = 'mailto:' . $value;
			} elseif ( preg_match( '/^\+?[0-9][0-9 ()\-.]{5,}$/', $value ) && false !== stripos( (string) $key . ' ' . $label, 'phone' ) ) {
				$href = 'tel:' . preg_replace( '/[^0-9+]/', '', $value );
			} elseif ( preg_match( '#^https?://#i', $value ) && wp_http_validate_url( $value ) ) {
				$href = $value;
			}

			$answers[] = array(
				'label' => $label,
				'value' => $value,
				// long answers run across the box
				'wide'  => 'textarea' === $type || strlen( $value ) > 60,
				'href'  => $href,
				'file'  => $file,
			);
		}

		$formName = '';
		$formUrl  = '';
		$formId   = $quote->getMeta( '_form_id' );

		if ( $formId ) {
			$form = \TierPricingTable\Addons\RequestAQuote\Models\RequestQuoteForm::get( (string) $formId );

			if ( $form ) {
				$formName = $form->getName() ?: __( 'Unnamed Form', 'tier-pricing-table' );
				$formUrl  = admin_url( 'admin.php?page=wc-settings&tab=tiered_pricing_table_settings&section=request-a-quote&form_id=' . rawurlencode( (string) $formId ) );
			}
		}

		if ( ! $formId && $quote->getOrderId() && in_array( 'quote_created', wp_list_pluck( array_slice( $quote->getHistory(), 0, 1 ), 'event' ), true ) ) {
			$source = __( 'Started by the store on the order screen', 'tier-pricing-table' );
		} else {
			$source = $quote->isList() ? __( 'Sent from the quote list', 'tier-pricing-table' ) : __( 'Sent for one product', 'tier-pricing-table' );
		}

		\TierPricingTable\Addons\RequestAQuote\Quotes\QuoteViews::include( 'admin/request-answers.php', array(
			'answers'  => $answers,
			'formName' => $formName,
			'formUrl'  => $formUrl,
			'source'   => $source,
		) );
	}

	/**
	 * The requested products, laid out like WooCommerce's order items, with the Create quote bar below.
	 */
	public function renderProductMetaBox( $post ) {
		$quote  = new QuoteRequest( $post );
		$isList = $quote->isList();
		$lines  = array();

		foreach ( $quote->getItems() as $index => $item ) {
			$product = wc_get_product( $item['product_id'] );
			$editId  = $product ? ( $product->get_parent_id() ?: $product->get_id() ) : 0;
			$price   = $item['price'];
			$name    = '' !== $item['name'] ? $item['name'] : ( $product ? $product->get_name() : '' );

			// a variation's options, unless the name already shows them ("Hoodie (Blue, Large)")
			$attributes = '';

			if ( $product && $product->is_type( 'variation' ) ) {
				$attributes = wp_strip_all_tags( (string) wc_get_formatted_variation( $product, true, true, false ) );

				if ( '' !== $attributes && false !== strpos( $name, $attributes ) ) {
					$attributes = '';
				}
			}

			$lines[] = array(
				'product'    => $product,
				'name'       => '' !== $name ? $name : __( 'Unknown product', 'tier-pricing-table' ),
				'url'        => $editId ? (string) get_edit_post_link( $editId ) : '',
				'image'      => $product ? $product->get_image( array( 38, 38 ) ) : '',
				'sku'        => '' !== $item['sku'] ? $item['sku'] : ( $product ? (string) $product->get_sku() : '' ),
				'attributes' => $attributes,
				'quantity'   => $item['quantity'],
				'price'      => $price,
				'total'      => is_numeric( $price ) ? (float) $price * $item['quantity'] : null,
				// the field names savePost() reads: one product, or each line of a quote list request
				'qtyName'    => $isList ? 'tier_pricing_table_quote_items[' . $index . '][quantity]' : 'tier_pricing_table_quote_quantity',
				'priceName'  => $isList ? 'tier_pricing_table_quote_items[' . $index . '][price]' : 'tier_pricing_table_quote_price',
			);
		}

		if ( ! $lines ) {
			?>
			<p class="tpt-quote-items__none"><?php esc_html_e( 'Product not found.', 'tier-pricing-table' ); ?></p>
			<?php
			return;
		}

		ob_start();
		$this->renderConversion( $quote );
		$actions = (string) ob_get_clean();

		\TierPricingTable\Addons\RequestAQuote\Quotes\QuoteViews::include( 'admin/request-items.php', array(
			'lines'   => $lines,
			'locked'  => (bool) $quote->getOrderId(),
			'total'   => $quote->getItemsTotal(),
			'actions' => $actions,
		) );
	}

	/**
	 * The Create quote button, or where the quote stands: prepared, sent, accepted or ordered.
	 */
	protected function renderConversion( QuoteRequest $quote ) {
		// the order's own edit link: orders are not posts when WooCommerce stores them in its own tables (HPOS)
		$order = $quote->getOrderId() ? QuoteOrder::get( $quote->getOrderId() ) : null;
		?>
		<div class="tpt-quote-items__bar">
			<?php if ( $order ) : ?>
				<div>
					<p class="tpt-quote-summary">
						<?php if ( $order->has_status( QuoteOrder::STATUS ) && ! QuoteOrder::isSent( $order ) ) : ?>
							<?php
								/* translators: %s: order number */
								echo esc_html( sprintf( __( 'Quote prepared as order #%s, not sent yet. Check the prices, shipping and tax there, then send it.', 'tier-pricing-table' ), $order->get_order_number() ) );
							?>
						<?php elseif ( $order->has_status( QuoteOrder::STATUS ) ) : ?>
							<?php
							$validUntil = QuoteOrder::getValidUntil( $order );
							echo esc_html( '' !== $validUntil
								/* translators: 1: quote number, 2: total, 3: date */
								? sprintf( __( 'Quote #%1$s sent: %2$s, valid until %3$s.', 'tier-pricing-table' ), $quote->getId(), wp_strip_all_tags( $order->get_formatted_order_total() ), QuoteOrder::formatDate( $validUntil ) )
								/* translators: 1: quote number, 2: total */
								: sprintf( __( 'Quote #%1$s sent: %2$s, no end date.', 'tier-pricing-table' ), $quote->getId(), wp_strip_all_tags( $order->get_formatted_order_total() ) ) );
							?>
						<?php else : ?>
							<?php
								/* translators: 1: order number, 2: order status, 3: total */
								echo esc_html( sprintf( __( 'Order #%1$s: %2$s, %3$s.', 'tier-pricing-table' ), $order->get_order_number(), wc_get_order_status_name( $order->get_status() ), wp_strip_all_tags( $order->get_formatted_order_total() ) ) );
							?>
						<?php endif; ?>
					</p>
					<?php if ( QuoteOrder::isSent( $order ) ) : ?>
						<a href="<?php echo esc_url( QuoteLinks::getViewUrl( $order ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View the quote as the customer sees it', 'tier-pricing-table' ); ?></a>
					<?php endif; ?>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">
					<?php echo $order->has_status( QuoteOrder::STATUS ) ? esc_html__( 'Open the quote', 'tier-pricing-table' ) : esc_html__( 'Open the order', 'tier-pricing-table' ); ?>
				</a>
			<?php elseif ( $quote->getOrderId() ) : ?>
				<p style="margin: 0;">
					<?php
						/* translators: %s: order number */
						echo esc_html( sprintf( __( 'Order #%s no longer exists.', 'tier-pricing-table' ), $quote->getOrderId() ) );
					?>
				</p>
			<?php else : ?>
				<p class="tpt-quote-items__bar-text">
					<?php esc_html_e( 'Creates the quote as a WooCommerce order in the Quote status. Change products, prices, shipping and tax there, then send it to the customer to accept and pay.', 'tier-pricing-table' ); ?>
				</p>
				<input type="submit" name="tpt_create_quote" class="button button-primary"
				       value="<?php esc_attr_e( 'Create quote', 'tier-pricing-table' ); ?>">
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The statuses the store can choose by hand. "Quote sent", "Accepted", "Ordered", "Declined" and "Expired"
	 * come from the quote itself; "Rejected" withdraws an open quote.
	 *
	 * @return string[]
	 */
	protected function getManualStatuses( QuoteRequest $quote ): array {
		$current = (string) $quote->getStatus();
		$order   = $quote->getOrderId() ? QuoteOrder::get( $quote->getOrderId() ) : null;

		if ( ! $order ) {
			$statuses = array( QuoteRequestCPT::STATUS_UNREAD, QuoteRequestCPT::STATUS_READ, QuoteRequestCPT::STATUS_REJECTED );
		} elseif ( $order->has_status( array( QuoteOrder::STATUS, 'pending', 'failed' ) ) ) {
			$statuses = array( QuoteRequestCPT::STATUS_REJECTED );
		} else {
			$statuses = array();
		}

		return array_values( array_unique( array_merge( array( $current ), $statuses ) ) );
	}

	public function renderActionsMetaBox( $post ) {
		$quote = new QuoteRequest( $post );
		wp_nonce_field( 'tier_pricing_table_quote_save_product', 'tier_pricing_table_quote_nonce' );
		?>
		<div class="submitbox" id="submitpost">
			<div id="minor-publishing">
				<div style="padding: 10px;">
					<label for="tier_pricing_table_quote_status"
					       style="font-weight: 600; display: block; margin-bottom: 5px;"><?php esc_html_e( 'Status:',
								'tier-pricing-table' ); ?></label>
					<select name="tier_pricing_table_quote_status" id="tier_pricing_table_quote_status" style="width: 100%;">
						<?php foreach ( $this->getManualStatuses( $quote ) as $statusKey ) : ?>
							<option value="<?php echo esc_attr( $statusKey ); ?>" <?php selected( $quote->getStatus(), $statusKey ); ?>><?php echo esc_html( QuoteRequestCPT::getStatusLabel( $statusKey ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php if ( $quote->getOrderId() && in_array( QuoteRequestCPT::STATUS_REJECTED, $this->getManualStatuses( $quote ), true ) && QuoteRequestCPT::STATUS_REJECTED !== $quote->getStatus() ) : ?>
						<p class="description" style="margin: 6px 0 0;"><?php esc_html_e( 'Rejected cancels the quote, so the customer can no longer accept it.', 'tier-pricing-table' ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div id="major-publishing-actions"
			     style="display: flex; justify-content: space-between; align-items: center;">
				<div id="delete-action">
					<a class="submitdelete deletion"
					   href="<?php echo esc_url( get_delete_post_link( $post->ID ) ); ?>"><?php esc_html_e( 'Move to Trash', 'tier-pricing-table' ); ?></a>
				</div>
				<div id="publishing-action">
					<span class="spinner"></span>
					<input type="submit" name="save" id="publish" class="button button-large"
					       value="<?php esc_attr_e( 'Save Quote', 'tier-pricing-table' ); ?>">
				</div>
			</div>
		</div>
		<?php
	}

	public function renderCustomerMetaBox( $post ) {
		$quote        = new QuoteRequest( $post );
		$userId       = $quote->getUserId();
		$email        = $quote->getCustomerEmail();
		$customFields = $quote->getCustomFields();

		$name = '';
		$user = null;

		if ( $userId ) {
			$user = get_userdata( $userId );
			if ( $user ) {
				$name  = $user->display_name;
				$email = $user->user_email ?: $email;
			}
		}

		if ( ! $name ) {
			// Try to find name in custom fields
			foreach ( $customFields as $k => $field ) {
				$fieldKey = strtolower( $k );
				if ( strpos( $fieldKey, 'name' ) !== false || strpos( $fieldKey, 'first_name' ) !== false ) {
					$name = is_array( $field ) ? ( $field['value'] ?? '' ) : $field;
					break;
				}
			}
			if ( ! $name ) {
				$name = __( 'Guest', 'tier-pricing-table' );
			}
		}

		$avatarUrl = get_avatar_url( $userId ?: $email, array( 'size' => 160 ) );
		?>
		<div class="tpt-quote-customer-widget" style="text-align: center; padding: 10px 0;">
			<div class="tpt-avatar-wrapper" style="margin-bottom: 15px;">
				<?php if ( $userId && $user ) : ?>
					<img src="<?php echo esc_url( $avatarUrl ); ?>" alt="Avatar"
					     style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover;">
				<?php else : ?>
					<div style="width: 80px; height: 80px; border-radius: 50%; background: #f0f0f1; display: inline-flex; align-items: center; justify-content: center; margin: 0 auto; border: 1px solid #c3c4c7;">
						<span class="dashicons dashicons-admin-users"
						      style="font-size: 40px; width: 40px; height: 40px; color: #8c8f94;"></span>
					</div>
				<?php endif; ?>
			</div>

			<div style="font-size: 16px; font-weight: 600; color: #1d2327; margin-bottom: 5px;">
				<?php echo esc_html( $name ); ?>
			</div>

			<?php if ( $email ) : ?>
				<div style="font-size: 13px; color: #50575e; margin-bottom: 12px; word-break: break-all;">
					<?php echo esc_html( $email ); ?>
				</div>
				<?php
					/* translators: %s: request number */
					$replySubject = sprintf( __( 'Your quote request #%s', 'tier-pricing-table' ), $post->ID );
				?>
				<a href="<?php echo esc_url( 'mailto:' . $email . '?subject=' . rawurlencode( $replySubject ) ); ?>" class="button"
				   style="width: 100%; text-align: center; display: block; margin-bottom: 8px;">
					<?php esc_html_e( 'Reply by e-mail', 'tier-pricing-table' ); ?>
				</a>
			<?php endif; ?>

			<?php if ( $userId && $user ) : ?>
				<a href="<?php echo esc_url( get_edit_user_link( $userId ) ); ?>" class="button"
				   style="width: 100%; text-align: center; display: block; padding: 4px 0;">
					<?php esc_html_e( 'View Profile', 'tier-pricing-table' ); ?>
				</a>
			<?php else : ?>
				<div style="background: #f0f0f1; color: #3c434a; padding: 8px; border-radius: 4px; font-weight: 500; text-align: center; border: 1px solid #c3c4c7; display: flex; justify-content: center; align-items: center; gap: 8px;">
					<span class="dashicons dashicons-admin-users"
					      style="font-size: 18px; line-height: 1; width: 18px; height: 18px; color: #8c8f94;"></span>
					<span><?php esc_html_e( 'Guest User', 'tier-pricing-table' ); ?></span>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function savePost( $post_id, $post ) {
		if ( get_post_type( $post_id ) !== QuoteRequestCPT::POST_TYPE ) {
			return;
		}

		if ( ! isset( $_POST['tier_pricing_table_quote_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tier_pricing_table_quote_nonce'] ) ),
						'tier_pricing_table_quote_save_product' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$quote = new QuoteRequest( $post_id );

		// once there is a quote, its order holds the quantities and prices: the request's own lines stay as asked
		$linesLocked = (bool) $quote->getOrderId();

		// a quote list request: each product's quantity and unit price (the products themselves stay)
		if ( ! $linesLocked && $quote->isList() && isset( $_POST['tier_pricing_table_quote_items'] ) && is_array( $_POST['tier_pricing_table_quote_items'] ) ) {
			$posted = wp_unslash( $_POST['tier_pricing_table_quote_items'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is cleaned below
			$items  = $quote->getItems();

			foreach ( $items as $index => $item ) {
				if ( empty( $posted[ $index ] ) || ! is_array( $posted[ $index ] ) ) {
					continue;
				}

				if ( isset( $posted[ $index ]['quantity'] ) ) {
					$items[ $index ]['quantity'] = max( 1, (int) $posted[ $index ]['quantity'] );
				}

				if ( isset( $posted[ $index ]['price'] ) ) {
					$price = wc_format_decimal( sanitize_text_field( (string) $posted[ $index ]['price'] ) );

					// empty is allowed (not priced yet), a negative price is not
					if ( '' === $price || (float) $price >= 0 ) {
						$items[ $index ]['price'] = $price;
					}
				}
			}

			$quote->setItems( $items );
		}

		if ( ! $linesLocked && ! $quote->isList() && isset( $_POST['tier_pricing_table_quote_price'] ) ) {
			$price = wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['tier_pricing_table_quote_price'] ) ) );

			// empty is allowed (not priced yet), a negative price is not
			if ( '' === $price || (float) $price >= 0 ) {
				$quote->setPrice( $price );
			}
		}

		if ( ! $linesLocked && ! $quote->isList() && isset( $_POST['tier_pricing_table_quote_quantity'] ) ) {
			$quote->setQuantity( (int) $_POST['tier_pricing_table_quote_quantity'] );
		}

		if ( isset( $_POST['tier_pricing_table_quote_note'] ) ) {
			$quote->updateMetaData( '_internal_note', sanitize_textarea_field( wp_unslash( $_POST['tier_pricing_table_quote_note'] ) ) );
		}

		$withdraw = false;

		if ( isset( $_POST['tier_pricing_table_quote_status'] ) ) {
			$status  = sanitize_key( wp_unslash( $_POST['tier_pricing_table_quote_status'] ) );
			$current = (string) $quote->getStatus();

			if ( $status !== $current && in_array( $status, $this->getManualStatuses( $quote ), true ) ) {
				$quote->setStatus( $status );
				/* translators: 1: old status, 2: new status */
				$quote->addHistory( 'status_changed', sprintf( __( 'Status changed from %1$s to %2$s.', 'tier-pricing-table' ), QuoteRequestCPT::getStatusLabel( $current ), QuoteRequestCPT::getStatusLabel( $status ) ) );

				// a rejected request takes its open quote with it
				$withdraw = QuoteRequestCPT::STATUS_REJECTED === $status && $quote->getOrderId();
			}
		}

		// Create quote: the request's products become a WooCommerce order in the Quote status
		if ( isset( $_POST['tpt_create_quote'] ) && ! $quote->getOrderId() ) {
			remove_action( 'save_post', array( $this, 'savePost' ), 10 );

			// quantities, prices and notes changed on the screen first
			$quote->save();

			$order = ( new QuoteService() )->createQuoteOrder( new QuoteRequest( $quote->getId() ) );

			if ( is_wp_error( $order ) ) {
				$problem = $order->get_error_code();

				add_filter( 'redirect_post_location', function ( $location ) use ( $problem ) {
					return add_query_arg( 'tpt_quote_conversion_error', $problem, remove_query_arg( 'message', $location ) );
				} );

				return;
			}

			add_filter( 'redirect_post_location', function () use ( $order ) {
				return $order->get_edit_order_url();
			} );

			return;
		}

		$quote->save();

		if ( $withdraw ) {
			( new QuoteService() )->withdraw( $quote );
		}
	}

	public function setCustomColumns( $columns ) {
		$columns = array(
				'cb'       => '<input type="checkbox" />',
				'request'  => __( 'Request', 'tier-pricing-table' ),
				'customer' => __( 'Customer', 'tier-pricing-table' ),
				'product'  => __( 'Products', 'tier-pricing-table' ),
				'value'    => __( 'Value', 'tier-pricing-table' ),
				'status'   => __( 'Status', 'tier-pricing-table' ),
				'received' => __( 'Received', 'tier-pricing-table' ),
		);

		return $columns;
	}

	public function customColumnData( $column, $post_id ) {
		$quote                = new QuoteRequest( $post_id );

		switch ( $column ) {
			case 'request':
				// the number the customer was given; bold while unread
				?>
				<a class="row-title" href="<?php echo esc_url( (string) get_edit_post_link( $post_id ) ); ?>"
				   style="font-weight: <?php echo 'unread' === $quote->getStatus() ? '700' : '400'; ?>;">#<?php echo esc_html( $post_id ); ?></a>
				<?php
				break;

			case 'customer':
				$name = $quote->getCustomerName();
				$email        = $quote->getCustomerEmail();
				?>
				<?php echo esc_html( $name ); ?><br>
				<?php if ( $email ) : ?>
				<a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a>
			<?php endif; ?>
				<?php
				break;

			case 'product':
				// every product with its quantity; a long list is cut after three
				$items = $quote->getItems();
				$shown = array_slice( $items, 0, 3 );
				$more  = count( $items ) - count( $shown );

				if ( empty( $items ) ) {
					echo '&mdash;';
					break;
				}

				foreach ( $shown as $item ) :
					?>
					<div><?php echo esc_html( $item['name'] ); ?> &times; <?php echo esc_html( $item['quantity'] ); ?></div>
					<?php
				endforeach;

				if ( $more > 0 ) :
					?>
					<small>
						<?php
						// translators: %d: number of other products.
						echo esc_html( sprintf( _n( '+ %d more product', '+ %d more products', $more, 'tier-pricing-table' ), $more ) );
						?>
					</small>
					<?php
				endif;
				break;

			case 'value':
				// the quote's total once there is one; before that, quantity times unit price once every line has a price
				$order = $quote->getOrderId() ? QuoteOrder::get( $quote->getOrderId() ) : null;

				if ( $order ) {
					echo wp_kses_post( $order->get_formatted_order_total() );

					$validUntil = QuoteOrder::getValidUntil( $order );

					if ( '' !== $validUntil && $order->has_status( QuoteOrder::STATUS ) ) {
						/* translators: %s: date */
						echo '<br><small>' . esc_html( sprintf( __( 'valid until %s', 'tier-pricing-table' ), QuoteOrder::formatDate( $validUntil ) ) ) . '</small>';
					}

					break;
				}

				$total = $quote->getItemsTotal();

				echo null !== $total ? wp_kses_post( wc_price( $total ) ) : '&mdash;';
				break;

			case 'received':
				echo esc_html( get_the_date( '', $post_id ) );
				?>
				<br><small><?php echo esc_html( get_the_time( '', $post_id ) ); ?></small>
				<?php
				break;

			case 'status':
				$status = (string) $quote->getStatus();
				$label  = QuoteRequestCPT::getStatusLabel( $status );
				?>
				<mark class="tpt-quote-status status-<?php echo esc_attr( $status ); ?>">
					<span><?php echo esc_html( $label ); ?></span></mark>
				<?php
				break;
		}
	}

	public function addProductsFilter() {
		global $typenow;

		if ( QuoteRequestCPT::POST_TYPE === $typenow ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the quote list product filter, read-only
			$selected = isset( $_GET['tpt_product_filter'] ) ? absint( $_GET['tpt_product_filter'] ) : 0;
			?>
			<select name="tpt_product_filter" id="tpt_product_filter" class="wc-product-search" style="width: 250px;"
			        data-allow_clear="true"
			        data-placeholder="<?php esc_attr_e( 'Filter by product', 'tier-pricing-table' ); ?>"
			        data-action="woocommerce_json_search_products_and_variations">
				<option value=""><?php esc_html_e( 'Show all products', 'tier-pricing-table' ); ?></option>
				<?php if ( $selected > 0 ) : ?>
					<?php $product = wc_get_product( $selected ); ?>
					<?php if ( $product ) : ?>
						<option value="<?php echo esc_attr( $selected ); ?>"
						        selected="selected"><?php echo esc_html( wp_strip_all_tags( $product->get_formatted_name() ) ); ?></option>
					<?php endif; ?>
				<?php endif; ?>
			</select>
			<?php
		}
	}

	public function filterByProduct( $query ) {
		global $pagenow;

		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the quote list product filter, read-only
		if ( 'edit.php' === $pagenow && isset( $_GET['post_type'] ) && QuoteRequestCPT::POST_TYPE === $_GET['post_type'] && isset( $_GET['tpt_product_filter'] ) && $_GET['tpt_product_filter'] > 0 ) {
			$meta_query = $query->get( 'meta_query' );
			if ( ! is_array( $meta_query ) ) {
				$meta_query = array();
			}

			// the request's product, or any product of a quote list request
			$meta_query[] = array(
					'relation' => 'OR',
					array(
							'key'     => '_product_id',
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the quote list product filter, read-only
							'value'   => absint( $_GET['tpt_product_filter'] ),
							'compare' => '=',
					),
					array(
							'key'     => QuoteRequest::ITEM_PRODUCT_META,
							// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the quote list product filter, read-only
							'value'   => absint( $_GET['tpt_product_filter'] ),
							'compare' => '=',
					),
			);

			$query->set( 'meta_query', $meta_query );
		}
	}

	public function registerBulkActions( $bulk_actions ) {
		// "Edit" opens WordPress's bulk editor (status, author), which means nothing for requests
		unset( $bulk_actions['edit'] );

		$bulk_actions['tpt_mark_unread']   = __( 'Mark as Unread', 'tier-pricing-table' );
		$bulk_actions['tpt_mark_read']     = __( 'Mark as Read', 'tier-pricing-table' );
		$bulk_actions['tpt_mark_rejected'] = __( 'Mark as Rejected', 'tier-pricing-table' );

		return $bulk_actions;
	}

	public function processBulkActions( $redirect_to, $doaction, $post_ids ) {
		if ( ! in_array( $doaction, array( 'tpt_mark_unread', 'tpt_mark_read', 'tpt_mark_rejected' ) ) ) {
			return $redirect_to;
		}

		$targets = array(
			'tpt_mark_unread'   => QuoteRequestCPT::STATUS_UNREAD,
			'tpt_mark_read'     => QuoteRequestCPT::STATUS_READ,
			'tpt_mark_rejected' => QuoteRequestCPT::STATUS_REJECTED,
		);

		$changed = 0;
		foreach ( $post_ids as $post_id ) {
			$quote  = new QuoteRequest( $post_id );
			$status = $targets[ $doaction ];

			// only the statuses the request's own screen offers: a sent quote is not "unread" again
			if ( ! $quote->getId() || $status === $quote->getStatus() || ! in_array( $status, $this->getManualStatuses( $quote ), true ) ) {
				continue;
			}

			$previous = (string) $quote->getStatus();

			$quote->setStatus( $status );
			/* translators: 1: old status, 2: new status */
			$quote->addHistory( 'status_changed', sprintf( __( 'Status changed from %1$s to %2$s.', 'tier-pricing-table' ), QuoteRequestCPT::getStatusLabel( $previous ), QuoteRequestCPT::getStatusLabel( $status ) ) );
			$quote->save();

			if ( QuoteRequestCPT::STATUS_REJECTED === $status ) {
				( new QuoteService() )->withdraw( $quote );
			}

			$changed ++;
		}

		$redirect_to = add_query_arg( 'tpt_bulk_changed', $changed, $redirect_to );
		$redirect_to = add_query_arg( 'tpt_bulk_action', $doaction, $redirect_to );

		return $redirect_to;
	}

	/**
	 * Why Convert to Order stopped, on the quote edit screen.
	 */
	public function conversionNotices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the notice after a redirect, read-only
		if ( empty( $_GET['tpt_quote_conversion_error'] ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || QuoteRequestCPT::POST_TYPE !== $screen->post_type ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the notice after a redirect, read-only
		$problem = sanitize_key( wp_unslash( $_GET['tpt_quote_conversion_error'] ) );

		if ( 'price_required' === $problem ) {
			$message = __( 'Enter a unit price for every product, then click Create quote again. Your other changes are saved.', 'tier-pricing-table' );
		} elseif ( 'product_missing' === $problem ) {
			$message = __( 'A product in this request no longer exists, so no quote can be made from it.', 'tier-pricing-table' );
		} else {
			return;
		}

		echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	public function bulkActionNotices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the counts WordPress passes back after a bulk action, read-only
		if ( ! empty( $_REQUEST['tpt_bulk_changed'] ) && ! empty( $_REQUEST['tpt_bulk_action'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the counts WordPress passes back after a bulk action, read-only
			$changed = absint( $_REQUEST['tpt_bulk_changed'] );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the counts WordPress passes back after a bulk action, read-only
			$action  = sanitize_text_field( wp_unslash( $_REQUEST['tpt_bulk_action'] ) );

			if ( 'tpt_mark_unread' === $action ) {
				// translators: %s: number of quotes.
				$message = sprintf( _n( '%s quote marked as unread.', '%s quotes marked as unread.', $changed,
						'tier-pricing-table' ), $changed );
			} elseif ( 'tpt_mark_read' === $action ) {
				// translators: %s: number of quotes.
				$message = sprintf( _n( '%s quote marked as read.', '%s quotes marked as read.', $changed,
						'tier-pricing-table' ), $changed );
			} elseif ( 'tpt_mark_rejected' === $action ) {
				// translators: %s: number of quotes.
				$message = sprintf( _n( '%s quote marked as rejected.', '%s quotes marked as rejected.', $changed,
						'tier-pricing-table' ), $changed );
			} else {
				return;
			}

			echo '<div id="message" class="updated notice is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
	}
}