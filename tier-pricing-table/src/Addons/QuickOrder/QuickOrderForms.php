<?php namespace TierPricingTable\Addons\QuickOrder;

/**
 * Several quick order forms. The form a store sets up first is the main form: its settings are the Quick Order
 * options as they have always been, and the block or shortcode without a form shows it. Other forms are kept
 * together in one option, each with its own id (never reused), name and settings: who can use it, its products,
 * its columns, texts and the rest of the form settings. The on/off switch and the My Account tab are shared.
 *
 * A form runs by standing in for the main form's options while it renders and during its own requests: the
 * settings are read through the same getters (pre_option filters), so every check and query follows the form.
 */
class QuickOrderForms {

	/**
	 * The main form's id.
	 */
	const MAIN = 0;

	/**
	 * The query parameter that names the form in the form's requests.
	 */
	const REQUEST_PARAM = 'tpt_qo_form';

	/**
	 * The settings a form has of its own (the customizer's options without the shared My Account tab).
	 */
	const FORM_KEYS = array(
		'audience',
		'roles',
		'denied_message',
		'start',
		'layout',
		'grid_columns',
		'sheet_page_size',
		'sheet_order',
		'product_scope',
		'categories',
		'products',
		'columns',
		'paste',
		'next_tier',
		'qty_buttons',
		'minimum_hold',
		'after_add',
		'text_add_to_cart',
		'text_search',
		'text_empty',
		'text_product',
		'text_quantity',
		'text_price',
		'text_total',
	);

	/**
	 * The form running now (null: the main form, as without forms).
	 *
	 * @var int|null
	 */
	protected static $current = null;

	/**
	 * The stand-in filters of the form running now, so a run of the main form inside it can lift them.
	 *
	 * @var array<string, callable>
	 */
	protected static $activeFilters = array();

	/**
	 * Ids given to forms added in this save, by the key the settings screen used for them.
	 *
	 * @var array<string, int>
	 */
	protected static $assignedIds = array();

	public static function getOptionId(): string {
		return QuickOrderSettingsSection::getOptionID( 'forms' );
	}

	protected static function getCounterOptionId(): string {
		return QuickOrderSettingsSection::getOptionID( 'forms_last_id' );
	}

	/**
	 * Adding forms needs the premium version. Forms saved before keep working and can be changed or deleted.
	 */
	public static function canAddForms(): bool {
		return tpt_fs()->can_use_premium_code();
	}

	/* --- reading ---------------------------------------------------------------------------------- */

	/**
	 * The other forms, as stored: id, name, page (the page made for it) and values (key => string).
	 *
	 * @return array<int, array{id: int, name: string, page: int, values: array<string, string>}>
	 */
	public static function getAll(): array {
		$stored = get_option( self::getOptionId(), array() );
		$forms  = array();

		if ( ! is_array( $stored ) ) {
			return $forms;
		}

		foreach ( $stored as $form ) {
			if ( ! is_array( $form ) || empty( $form['id'] ) ) {
				continue;
			}

			$id = absint( $form['id'] );

			$forms[ $id ] = array(
				'id'     => $id,
				'name'   => (string) ( $form['name'] ?? '' ),
				'page'   => absint( $form['page'] ?? 0 ),
				'values' => is_array( $form['values'] ?? null ) ? array_map( 'strval', array_filter( $form['values'], 'is_scalar' ) ) : array(),
			);
		}

		return $forms;
	}

	public static function get( int $id ): ?array {
		return self::getAll()[ $id ] ?? null;
	}

	/**
	 * A saved form, the main form, or a form added in the save that runs now (WooCommerce stores the options only
	 * after every field is cleaned).
	 */
	public static function exists( int $id ): bool {
		return self::MAIN === $id || null !== self::get( $id ) || ( $id > 0 && in_array( $id, self::$assignedIds, true ) );
	}

	public static function hasOtherForms(): bool {
		return (bool) self::getAll();
	}

	/**
	 * The main form's name, shown when there are several forms.
	 */
	public static function getMainName(): string {
		$name = trim( (string) QuickOrderSettingsSection::get( 'name', '' ) );

		return '' !== $name ? $name : self::getDefaultMainName();
	}

	public static function getDefaultMainName(): string {
		return __( 'Quick order form', 'tier-pricing-table' );
	}

	public static function getName( int $id ): string {
		if ( self::MAIN === $id ) {
			return self::getMainName();
		}

		$form = self::get( $id );

		return $form && '' !== $form['name'] ? $form['name'] : sprintf( /* translators: %d: form number */ __( 'Quick order form %d', 'tier-pricing-table' ), $id );
	}

	/**
	 * Every form by id and name, the main form first (for the block's form picker).
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	public static function getChoices(): array {
		$choices = array(
			array(
				'id'   => self::MAIN,
				'name' => self::getMainName(),
			),
		);

		foreach ( self::getAll() as $form ) {
			$choices[] = array(
				'id'   => $form['id'],
				'name' => self::getName( $form['id'] ),
			);
		}

		return $choices;
	}

	/**
	 * The form a block's or shortcode's attribute names: empty or "main" is the main form, a number is that
	 * form (it may no longer exist), anything else is no form (-1).
	 *
	 * @param  mixed  $value
	 */
	public static function parseId( $value ): int {
		$value = is_scalar( $value ) ? strtolower( trim( (string) $value ) ) : '';

		if ( '' === $value || 'main' === $value || '0' === $value ) {
			return self::MAIN;
		}

		return ctype_digit( $value ) ? (int) $value : - 1;
	}

	/* --- running a form ---------------------------------------------------------------------------- */

	/**
	 * The form running now: its id, or the main form.
	 */
	public static function getCurrentId(): int {
		return null === self::$current ? self::MAIN : self::$current;
	}

	/**
	 * Run a callback with a form's settings in place of the main form's; the main form runs as it is.
	 *
	 * @param  int  $id
	 * @param  callable  $callback
	 *
	 * @return mixed What the callback returns.
	 */
	public static function run( int $id, callable $callback ) {
		$previous        = self::$current;
		$previousFilters = self::$activeFilters;

		if ( self::MAIN === $id ) {
			// inside another form's run: its stand-ins step aside while the main form runs
			self::removeFilters( $previousFilters );
			self::$current       = null;
			self::$activeFilters = array();

			try {
				return $callback();
			} finally {
				self::restoreFilters( $previousFilters );
				self::$current       = $previous;
				self::$activeFilters = $previousFilters;
			}
		}

		$form = self::get( $id );

		if ( ! $form ) {
			return null;
		}

		$filters = self::addFilters( $form );

		self::$current       = $id;
		self::$activeFilters = $filters;

		try {
			return $callback();
		} finally {
			self::removeFilters( $filters );
			self::$current       = $previous;
			self::$activeFilters = $previousFilters;
		}
	}

	/**
	 * A form's request (search, sheet, lookup, add to cart): its settings stand in for the rest of the request.
	 * A form that no longer exists answers no request.
	 */
	public static function activateForRequest() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- names the form; its own checks follow
		if ( ! isset( $_GET[ self::REQUEST_PARAM ] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = self::parseId( sanitize_text_field( wp_unslash( $_GET[ self::REQUEST_PARAM ] ) ) );

		if ( self::MAIN === $id ) {
			return;
		}

		$form = $id > 0 ? self::get( $id ) : null;

		if ( ! $form ) {
			wp_send_json_error( array( 'message' => __( 'The quick order form is not available.', 'tier-pricing-table' ) ), 404 );
		}

		self::$activeFilters = self::addFilters( $form );
		self::$current       = $id;
	}

	/**
	 * The filters that make the options read the form's values; a value the form lacks is the default.
	 *
	 * @return array<string, callable>
	 */
	protected static function addFilters( array $form ): array {
		$defaults = QuickOrderCustomizer::getDefaults();
		$filters  = array();

		foreach ( self::FORM_KEYS as $key ) {
			$value = array_key_exists( $key, $form['values'] ) ? $form['values'][ $key ] : (string) ( $defaults[ $key ] ?? '' );

			$filters[ $key ] = function () use ( $value ) {
				return $value;
			};

			// before the preview's own values (priority 99), which win while the settings screen draws a preview
			add_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( $key ), $filters[ $key ], 20 );
		}

		return $filters;
	}

	protected static function removeFilters( array $filters ) {
		foreach ( $filters as $key => $filter ) {
			remove_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( $key ), $filter, 20 );
		}
	}

	protected static function restoreFilters( array $filters ) {
		foreach ( $filters as $key => $filter ) {
			add_filter( 'pre_option_' . QuickOrderSettingsSection::getOptionID( $key ), $filter, 20 );
		}
	}

	/* --- saving ------------------------------------------------------------------------------------ */

	/**
	 * The forms after a save of the settings screen. The screen posts only the forms it changed or added, and the
	 * ids it deleted: every other stored form stays as it is stored, so an older settings tab cannot undo or delete
	 * another tab's forms. Ids are kept for saved forms and given to new ones (never one used before); names and
	 * every setting are cleaned like the main form's; pages are kept. A post without a readable list keeps the
	 * stored forms.
	 *
	 * @param  mixed  $raw  The posted JSON: {"forms": [...], "deleted": [ids]}.
	 *
	 * @return array<int, array{id: int, name: string, page: int, values: array<string, string>}>
	 */
	public static function sanitizePosted( $raw ): array {
		$stored  = self::getAll();
		$payload = is_string( $raw ) && '' !== trim( $raw ) ? json_decode( $raw, true ) : null;

		if ( ! is_array( $payload ) || ! isset( $payload['forms'] ) || ! is_array( $payload['forms'] ) ) {
			return array_values( $stored );
		}

		$forms   = $stored;
		$deleted = array_map( 'absint', is_array( $payload['deleted'] ?? null ) ? array_filter( $payload['deleted'], 'is_scalar' ) : array() );

		foreach ( $deleted as $id ) {
			unset( $forms[ $id ] );
		}

		foreach ( $payload['forms'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$key = sanitize_key( (string) ( $item['key'] ?? '' ) );
			$id  = absint( $item['id'] ?? 0 );

			if ( $id && ( ! isset( $stored[ $id ] ) || in_array( $id, $deleted, true ) ) ) {
				// an id this store never gave out, a form another tab deleted, or one deleted in this save
				continue;
			}

			if ( ! $id ) {
				// a new form: only with the premium version
				if ( ! self::canAddForms() ) {
					continue;
				}

				$id = self::nextId();

				if ( '' !== $key ) {
					self::$assignedIds[ $key ] = $id;
				}
			}

			$values = $stored[ $id ]['values'] ?? array();
			$source = is_array( $item['values'] ?? null ) ? $item['values'] : array();

			foreach ( self::FORM_KEYS as $formKey ) {
				if ( array_key_exists( $formKey, $source ) ) {
					$values[ $formKey ] = QuickOrderCustomizer::sanitize( $formKey, $source[ $formKey ] );
				}
			}

			// "Chosen roles" is premium: without it, a form keeps its stored audience (as the main form does)
			if ( QuickOrderSettingsSection::AUDIENCE_ROLES === ( $values['audience'] ?? '' ) && ! QuickOrderSettingsSection::canChooseRoles() ) {
				$values['audience'] = $stored[ $id ]['values']['audience'] ?? QuickOrderSettingsSection::AUDIENCE_LOGGED_IN;
			}

			if ( ! in_array( $values['after_add'] ?? 'stay', array( 'stay', '' ), true ) && ! QuickOrderSettingsSection::canChooseAfterAdd() ) {
				$values['after_add'] = $stored[ $id ]['values']['after_add'] ?? 'stay';
			}

			$name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );

			$forms[ $id ] = array(
				'id'     => $id,
				'name'   => '' !== $name ? $name : ( $stored[ $id ]['name'] ?? '' ),
				'page'   => $stored[ $id ]['page'] ?? 0,
				'values' => $values,
			);
		}

		// every form keeps a name of its own (the main form's included)
		$taken = array( strtolower( self::getMainName() ) );

		foreach ( $forms as $id => $form ) {
			$name = '' !== $form['name'] ? $form['name'] : self::getName( $id );

			if ( in_array( strtolower( $name ), $taken, true ) ) {
				/* translators: 1: form name, 2: form number */
				$name = sprintf( __( '%1$s (form %2$d)', 'tier-pricing-table' ), $name, $id );
			}

			$taken[]               = strtolower( $name );
			$forms[ $id ]['name'] = $name;
		}

		return array_values( $forms );
	}

	/**
	 * The id a form added in this save got, by the key the settings screen used for it.
	 */
	public static function getAssignedId( string $key ): int {
		return self::$assignedIds[ sanitize_key( $key ) ] ?? - 1;
	}

	/**
	 * A form named by the settings screen: "main", a saved form's number, or the key of a form added in this save
	 * (-1: none of these).
	 */
	public static function resolveKey( string $key ): int {
		$key = trim( $key );

		if ( '' === $key || 'main' === $key || '0' === $key ) {
			return self::MAIN;
		}

		return ctype_digit( $key ) ? (int) $key : self::getAssignedId( $key );
	}

	/**
	 * The next form id: one more than any id given before, so a deleted form's id is never used again (a page that
	 * still names it shows nothing rather than another form).
	 */
	protected static function nextId(): int {
		$last = max( 1, (int) get_option( self::getCounterOptionId(), 1 ), ...array_merge( array( 1 ), array_keys( self::getAll() ), array_values( self::$assignedIds ) ) );

		update_option( self::getCounterOptionId(), $last + 1, false );

		return $last + 1;
	}

	/**
	 * Remember the page made for a form.
	 */
	public static function setPage( int $id, int $pageId ) {
		$forms = self::getAll();

		if ( ! isset( $forms[ $id ] ) ) {
			return;
		}

		$forms[ $id ]['page'] = $pageId;

		update_option( self::getOptionId(), array_values( $forms ) );
	}

	/**
	 * The page made for a form ("Create a page with the form"), while it is still there.
	 */
	public static function getPage( int $id ): int {
		if ( self::MAIN === $id ) {
			return QuickOrderDisplay::getFormPage();
		}

		$form   = self::get( $id );
		$pageId = $form ? (int) $form['page'] : 0;

		if ( ! $pageId || ! in_array( get_post_status( $pageId ), array( 'publish', 'private', 'draft' ), true ) ) {
			return 0;
		}

		return $pageId;
	}

	/* --- where forms are placed ------------------------------------------------------------------- */

	/**
	 * Where every form is placed, read once per request: the posts and pages that show each form (by id), and
	 * the forms found in templates, synced patterns and widgets (no link to show for those).
	 *
	 * @var array{posts: array<int, int[]>, elsewhere: array<int, true>}|null
	 */
	protected static $placements = null;

	/**
	 * @return array{posts: array<int, int[]>, elsewhere: array<int, true>}
	 */
	public static function getPlacements(): array {
		if ( null !== self::$placements ) {
			return self::$placements;
		}

		$placements = array(
			'posts'     => array(),
			'elsewhere' => array(),
		);
		$needles    = array( '<!-- wp:' . QuickOrderDisplay::BLOCK, '[' . QuickOrderDisplay::SHORTCODE );
		$seen       = array();

		foreach ( $needles as $needle ) {
			// the content search also matches titles and excerpts: each post is read and parsed once below
			$found = get_posts( array(
				'post_type'        => 'any',
				'post_status'      => array( 'publish', 'private' ),
				's'                => $needle,
				'sentence'         => true,
				'fields'           => 'ids',
				'posts_per_page'   => 500,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			) );

			$templates = get_posts( array(
				'post_type'        => array( 'wp_block', 'wp_template', 'wp_template_part' ),
				'post_status'      => 'publish',
				's'                => $needle,
				'sentence'         => true,
				'fields'           => 'ids',
				'posts_per_page'   => 200,
				'no_found_rows'    => true,
				'suppress_filters' => true,
			) );

			foreach ( array_merge( array_map( 'intval', $found ), array_map( 'intval', $templates ) ) as $postId ) {
				if ( isset( $seen[ $postId ] ) ) {
					continue;
				}

				$seen[ $postId ] = true;
				$viewable        = is_post_type_viewable( (string) get_post_type( $postId ) );

				foreach ( self::getFormIdsInContent( (string) get_post_field( 'post_content', $postId ) ) as $formId ) {
					if ( $viewable ) {
						$placements['posts'][ $formId ][] = $postId;
					} else {
						$placements['elsewhere'][ $formId ] = true;
					}
				}
			}
		}

		// widgets: the block widget, the text and the custom HTML widgets
		foreach ( array( 'widget_block', 'widget_text', 'widget_custom_html' ) as $widgets ) {
			foreach ( (array) get_option( $widgets, array() ) as $widget ) {
				$content = is_array( $widget ) ? (string) ( $widget['content'] ?? $widget['text'] ?? '' ) : '';

				foreach ( '' !== $content ? self::getFormIdsInContent( $content ) : array() as $formId ) {
					$placements['elsewhere'][ $formId ] = true;
				}
			}
		}

		self::$placements = $placements;

		return $placements;
	}

	/**
	 * The forms a post's content shows: the shortcode with its form attribute, the block with its form attribute.
	 *
	 * @return int[] Form ids (the main form is 0).
	 */
	public static function getFormIdsInContent( string $content ): array {
		$ids = array();

		if ( false !== strpos( $content, '[' . QuickOrderDisplay::SHORTCODE ) && preg_match_all( '/' . get_shortcode_regex( array( QuickOrderDisplay::SHORTCODE ) ) . '/', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				// an escaped shortcode ([[...]]) is shown as text
				if ( '[' === $match[1] && ']' === $match[6] ) {
					continue;
				}

				$atts  = shortcode_parse_atts( $match[3] );
				$ids[] = self::parseId( is_array( $atts ) ? ( $atts['form'] ?? '' ) : '' );
			}
		}

		if ( false !== strpos( $content, '<!-- wp:' . QuickOrderDisplay::BLOCK ) && function_exists( 'parse_blocks' ) ) {
			$walk = function ( array $blocks ) use ( &$walk, &$ids ) {
				foreach ( $blocks as $block ) {
					if ( QuickOrderDisplay::BLOCK === ( $block['blockName'] ?? '' ) ) {
						$ids[] = self::parseId( $block['attrs']['form'] ?? '' );
					}

					if ( ! empty( $block['innerBlocks'] ) ) {
						$walk( $block['innerBlocks'] );
					}
				}
			};

			$walk( parse_blocks( $content ) );
		}

		return array_values( array_unique( $ids ) );
	}
}
