<?php namespace TierPricingTable\Services\SystemStatus;

use Exception;
use ReflectionFunction;
use ReflectionMethod;
use TierPricingTable\Addons\AbstractAddon;
use TierPricingTable\Addons\Addons;
use TierPricingTable\Addons\GlobalTieredPricing\CPT\GlobalTieredPricingCPT;
use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;
use TierPricingTable\Addons\NonLoggedInUsers\GuestScope;
use TierPricingTable\Core\Install;
use TierPricingTable\Core\ServiceContainerTrait;
use TierPricingTable\Settings\Sections\GeneralSection\GeneralSection;
use TierPricingTable\TierPricingTablePlugin;

/**
 * What the plugin adds to WooCommerce → Status: the few facts support asks for first, so a pasted system report
 * answers them. A row has a label, a help text, a value and a state: "ok" and "warning" get WooCommerce's marks,
 * "info" is plain text.
 *
 * Nothing private goes in: no licence keys, no customer names or e-mail addresses, no paths outside the site.
 */
class StatusReport {

	use ServiceContainerTrait;

	/**
	 * WooCommerce's price hooks: code from other plugins or the theme on them can change what the plugin calculates.
	 */
	const PRICE_HOOKS = array(
		'woocommerce_product_get_price',
		'woocommerce_product_get_regular_price',
		'woocommerce_product_get_sale_price',
		'woocommerce_product_variation_get_price',
		'woocommerce_product_variation_get_regular_price',
		'woocommerce_product_variation_get_sale_price',
		'woocommerce_variation_prices_price',
		'woocommerce_variation_prices_regular_price',
		'woocommerce_variation_prices_sale_price',
		'woocommerce_get_variation_prices_hash',
		'woocommerce_get_price_html',
		'woocommerce_before_calculate_totals',
		'woocommerce_cart_item_price',
	);

	/**
	 * Blocks of a block theme's product page template the pricing layout works with.
	 */
	const PRODUCT_BLOCKS = array(
		'woocommerce/legacy-template'               => 'Classic product template',
		'woocommerce/add-to-cart-with-options'      => 'Add to Cart with Options',
		'woocommerce/add-to-cart-form'              => 'Add to Cart form',
		'woocommerce/product-price'                 => 'Product Price',
		'tiered-pricing-table/tiered-pricing-block' => 'Tiered pricing block',
	);

	/**
	 * @return array<int, array{label: string, help: string, value: string, state: string}>
	 */
	public function getRows(): array {
		$rows = array(
			$this->getVersionRow(),
			$this->getEditionRow(),
			$this->getCacheRow(),
		);

		$off = array();

		foreach ( Addons::getAll() as $addon ) {
			if ( ! $addon->isEnabled() ) {
				$off[] = $addon->getName();
			}
		}

		$rows[] = self::row( 'Modules off', 'Modules switched off under Settings → Advanced → Modules: their features do not run.', self::listing( $off, 'none' ) );

		$rows[] = $this->getRulesRow();
		$rows[] = $this->getVisitorsRow();
		$rows[] = $this->getProductPageRow();

		$overrides = $this->getTemplateOverrides();

		$rows[] = self::row( 'Template overrides', 'The plugin\'s templates the theme replaces (in its tiered-pricing-table folder).',
			self::listing( $overrides, 'none' ), $overrides ? 'info' : 'ok' );

		$ownHooks = array_filter( array_keys( (array) ( $GLOBALS['wp_filter'] ?? array() ) ), function ( $hook ) {
			return 0 === strpos( (string) $hook, 'tiered_pricing_table/' );
		} );

		$own = $this->getHookedCode( array_values( $ownHooks ) );

		$rows[] = self::row( 'Code on the plugin\'s hooks', 'Other plugins, the theme or snippets that change the plugin through its hooks (tiered_pricing_table/…), as registered in the admin: code added only on storefront pages is not listed.',
			self::listing( $own, 'none' ), $own ? 'info' : 'ok' );

		$prices = $this->getHookedCode( self::PRICE_HOOKS, array( 'woocommerce' ) );

		$rows[] = self::row( 'Other code on prices', 'Other plugins, the theme or snippets on WooCommerce\'s price hooks, as registered in the admin: code added only on storefront pages is not listed.',
			self::listing( $prices, 'none' ), $prices ? 'info' : 'ok' );

		return $rows;
	}

	/**
	 * The version, the version the store started with and when the plugin was first activated: "8.4.10 (installed
	 * with 8.4.1; activated 2026-08-02)". No commas: the report copy breaks values at them.
	 */
	protected function getVersionRow(): array {
		$installed = Install::getInstalledVersion();
		$time      = TierPricingTablePlugin::getPluginActivationDate();
		$details   = array();

		if ( '' !== $installed && '0' !== $installed ) {
			$details[] = 'installed with ' . $installed;
		}

		if ( $time ) {
			$details[] = 'activated ' . gmdate( 'Y-m-d', $time );
		}

		return self::row( 'Version', 'The plugin version, the version it was first installed with, and when it was first activated.',
			TierPricingTablePlugin::VERSION . ( $details ? ' (' . implode( '; ', $details ) . ')' : '' ) );
	}

	protected function getEditionRow(): array {
		$help = 'The edition the store runs and the state of its licence (never the licence key).';

		if ( ! function_exists( 'tpt_fs' ) ) {
			return self::row( 'Edition', $help, 'Free' );
		}

		$fs = tpt_fs();

		if ( ! method_exists( $fs, 'is_premium' ) || ! $fs->is_premium() ) {
			return self::row( 'Edition', $help, 'Free' );
		}

		if ( method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
			return self::row( 'Edition', $help, 'Premium (trial)', 'ok' );
		}

		if ( $fs->can_use_premium_code() ) {
			return self::row( 'Edition', $help, 'Premium with an active licence', 'ok' );
		}

		return self::row( 'Edition', $help, 'Premium code without an active licence: the premium features are off', 'warning' );
	}

	protected function getCacheRow(): array {
		$help = 'The plugin keeps calculated prices for shop pages (Settings → Advanced → Cache).';

		if ( ! $this->getContainer()->getCache()->isEnabled() ) {
			return self::row( 'Price cache', $help, 'off' );
		}

		return self::row( 'Price cache', $help, wp_using_ext_object_cache() ? 'on (in the object cache)' : 'on' );
	}

	/**
	 * The published rules by kind, as the rules list names them: "10 pricing rules; 2 cart rules", and those not in
	 * force: "(1 scheduled + 2 expired)".
	 */
	protected function getRulesRow(): array {
		$rules = $this->getRules();
		$help  = 'The published pricing rules (product prices), cart rules (cart discounts, free shipping, order minimums) and offers (BOGO & gifts). In brackets: rules that are not in force now.';

		if ( ! $rules ) {
			return self::row( 'Pricing rules', $help, 'none' );
		}

		$cart   = 0;
		$offers = 0;
		$paused = array();

		foreach ( $rules as $rule ) {
			if ( $rule->isOrderRule() ) {
				$cart ++;
			} elseif ( $rule->isBogoRule() ) {
				$offers ++;
			}

			$status = $rule->getEffectiveStatus();

			if ( 'active' !== $status ) {
				$paused[ $status ] = ( $paused[ $status ] ?? 0 ) + 1;
			}
		}

		$value = self::count( count( $rules ) - $cart - $offers, 'pricing rule', 'pricing rules' ) . '; ' . self::count( $cart, 'cart rule', 'cart rules' );

		// offers only once a store has one, so the row reads as before for everyone else
		if ( $offers ) {
			$value .= '; ' . self::count( $offers, 'BOGO offer', 'BOGO offers' );
		}

		if ( $paused ) {
			$value .= ' (' . implode( ' + ', array_map( function ( $status, $count ) {
				return $count . ' ' . $status;
			}, array_keys( $paused ), $paused ) ) . ')';
		}

		return self::row( 'Pricing rules', $help, $value );
	}

	/**
	 * @return GlobalPricingRule[]
	 */
	protected function getRules(): array {
		$ids = get_posts( array(
			'post_type'        => GlobalTieredPricingCPT::SLUG,
			'post_status'      => 'publish',
			'numberposts'      => - 1,
			'fields'           => 'ids',
		) );

		$rules = array();

		foreach ( (array) $ids as $id ) {
			try {
				$rules[] = GlobalPricingRule::build( (int) $id );
			} catch ( Exception $e ) {
				continue;
			}
		}

		return $rules;
	}

	protected function getVisitorsRow(): array {
		$help = 'What visitors who are not logged in can do (Settings → Wholesale → Guests).';

		if ( ! AbstractAddon::isAddonEnabled( 'non-logged-in-users', true ) ) {
			return self::row( 'Visitors', $help, 'see prices and can buy' );
		}

		$limits = array();

		if ( GuestScope::isHidePricesOn() ) {
			$limits[] = 'prices hidden';
		}

		if ( GuestScope::isPreventPurchaseOn() ) {
			$limits[] = 'buying needs a login';
		}

		if ( ! $limits ) {
			return self::row( 'Visitors', $help, 'see prices and can buy' );
		}

		$value = implode( ' and ', $limits ) . ( GuestScope::isSelected() ? ' for the chosen products and categories' : ' for every product' );
		$roles = GuestScope::getPriceRoles();

		if ( $roles ) {
			$value .= '; logged-in customers see prices only with the roles ' . implode( ' + ', $roles );
		}

		return self::row( 'Visitors', $help, $value );
	}

	/**
	 * The pricing layout and where it goes, and the product template it goes in.
	 */
	protected function getProductPageRow(): array {
		$help     = 'The pricing layout and its position (Settings → General → Layout), and the product page template with the blocks the layout works with.';
		$settings = $this->getContainer()->getSettings();

		if ( 'yes' !== $settings->get( 'display', 'yes' ) ) {
			$layout = 'pricing hidden';
		} else {
			$type     = (string) $settings->get( 'display_type', 'table' );
			$layouts  = TierPricingTablePlugin::getAvailablePricingLayouts();
			$position = (string) $settings->get( 'position_hook', GeneralSection::DEFAULT_POSITION_HOOK );

			$layout = ( isset( $layouts[ $type ] ) ? wp_strip_all_tags( (string) $layouts[ $type ] ) : $type )
			          . ( GeneralSection::NONE_POSITION === $position ? ' placed by a shortcode, block or widget' : ' at ' . $position );
		}

		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() || ! function_exists( 'get_block_template' ) ) {
			$override = locate_template( array( 'woocommerce/single-product.php', 'woocommerce/content-single-product.php' ) );

			return self::row( 'Product page', $help, $layout . '; classic template' . ( $override ? ' replaced by the theme (' . basename( $override ) . ')' : '' ) );
		}

		$template = get_block_template( get_stylesheet() . '//single-product' );

		if ( ! $template ) {
			$template = get_block_template( 'woocommerce/woocommerce//single-product' );
		}

		if ( ! $template ) {
			return self::row( 'Product page', $help, $layout . '; block theme without a product template', 'warning' );
		}

		$source  = 'custom' === ( $template->source ?? '' ) ? 'edited in the Site Editor' : ( 'plugin' === ( $template->source ?? '' ) ? 'WooCommerce\'s' : 'the theme\'s' );
		$content = self::expandBlocks( (string) $template->content );
		$blocks  = array();

		foreach ( self::PRODUCT_BLOCKS as $name => $label ) {
			if ( preg_match( '#<!-- wp:' . preg_quote( $name, '#' ) . '(\s|/?-->)#', $content ) ) {
				$blocks[] = $label;
			}
		}

		return self::row( 'Product page', $help, $layout . '; block template (' . $source . ') with ' . ( $blocks ? implode( ' + ', $blocks ) : 'none of the add to cart blocks' ) );
	}

	/**
	 * Block markup with the patterns and template parts it uses added, a few levels deep: themes build the product
	 * template from them.
	 */
	protected static function expandBlocks( string $content, int $depth = 0 ): string {
		if ( $depth > 3 || ! preg_match_all( '#<!-- wp:(pattern|template-part) (\{[^}]*\})#', $content, $matches, PREG_SET_ORDER ) ) {
			return $content;
		}

		$added = '';

		foreach ( $matches as $match ) {
			$attributes = json_decode( $match[2], true );
			$slug       = is_array( $attributes ) ? (string) ( $attributes['slug'] ?? '' ) : '';

			if ( '' === $slug ) {
				continue;
			}

			if ( 'pattern' === $match[1] && class_exists( 'WP_Block_Patterns_Registry' ) ) {
				$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( $slug );
				$added  .= is_array( $pattern ) ? (string) ( $pattern['content'] ?? '' ) : '';
			} elseif ( 'template-part' === $match[1] ) {
				$part   = get_block_template( ( $attributes['theme'] ?? get_stylesheet() ) . '//' . $slug, 'wp_template_part' );
				$added .= $part ? (string) $part->content : '';
			}
		}

		return $content . self::expandBlocks( $added, $depth + 1 );
	}

	/**
	 * The plugin's templates the theme (or its parent) replaces.
	 *
	 * @return string[]
	 */
	protected function getTemplateOverrides(): array {
		$found = array();

		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $directory ) {
			$folder = trailingslashit( $directory ) . 'tiered-pricing-table';

			if ( ! is_dir( $folder ) ) {
				continue;
			}

			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ) );

			foreach ( $files as $file ) {
				if ( 'php' === strtolower( $file->getExtension() ) ) {
					$found[] = basename( $directory ) . '/tiered-pricing-table/' . ltrim( str_replace( wp_normalize_path( $folder ), '', wp_normalize_path( $file->getPathname() ) ), '/' );
				}
			}
		}

		sort( $found );

		return array_slice( $found, 0, 40 );
	}

	/**
	 * Code from outside the plugin on the hooks, by where it is: "plugin some-folder: hook + hook". Code in the theme,
	 * a must-use plugin or another file of the site also says where: "theme child: hook (functions.php:12)".
	 *
	 * @param  string[]  $hooks
	 * @param  string[]  $ignoredPlugins  Plugin folders to leave out besides this plugin.
	 *
	 * @return string[]
	 */
	public function getHookedCode( array $hooks, array $ignoredPlugins = array() ): array {
		$own     = wp_normalize_path( $this->getContainer()->getFileManager()->getPluginDirectory() );
		$bySource = array();

		foreach ( $hooks as $hook ) {
			$registered = $GLOBALS['wp_filter'][ $hook ] ?? null;

			if ( ! $registered instanceof \WP_Hook ) {
				continue;
			}

			foreach ( $registered->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$location = self::locate( $callback['function'] ?? null );

					if ( ! $location || 0 === strpos( wp_normalize_path( $location['file'] ), trailingslashit( $own ) ) ) {
						continue;
					}

					$source = self::sourceOf( $location['file'] );

					if ( ! $source || in_array( $source, array_map( function ( $folder ) {
							return 'plugin ' . $folder;
						}, $ignoredPlugins ), true ) ) {
						continue;
					}

					// a plugin is named by its folder; code of the site itself (theme, snippets file) by file and line
					$at = 0 === strpos( $source, 'plugin ' ) ? '' : ' (' . self::shortPath( $location['file'] ) . ':' . $location['line'] . ')';

					$bySource[ $source ][ $hook . $at ] = true;
				}
			}
		}

		$lines = array();

		foreach ( $bySource as $source => $sourceHooks ) {
			$lines[] = $source . ': ' . implode( ' + ', array_keys( $sourceHooks ) );
		}

		return $lines;
	}

	/**
	 * The file a callback is written in.
	 *
	 * @param  mixed  $callback
	 */
	public static function fileOf( $callback ): ?string {
		$location = self::locate( $callback );

		return $location ? $location['file'] : null;
	}

	/**
	 * The file and the line a callback starts at.
	 *
	 * @param  mixed  $callback
	 *
	 * @return array{file: string, line: int}|null
	 */
	public static function locate( $callback ): ?array {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}

			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$reflection = new ReflectionMethod( is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0], (string) $callback[1] );
			} elseif ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
				$reflection = new ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new ReflectionMethod( $callback, '__invoke' );
			} else {
				return null;
			}

			$file = $reflection->getFileName();

			return $file ? array( 'file' => (string) $file, 'line' => (int) $reflection->getStartLine() ) : null;
		} catch ( \ReflectionException $e ) {
			return null;
		}
	}

	/**
	 * A file's path inside its plugin or theme folder, or inside the site.
	 */
	public static function shortPath( string $file ): string {
		$file = wp_normalize_path( $file );

		foreach ( array( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '', function_exists( 'get_theme_root' ) ? get_theme_root() : '' ) as $directory ) {
			$directory = trailingslashit( wp_normalize_path( (string) $directory ) );

			if ( '/' !== $directory && 0 === strpos( $file, $directory ) ) {
				$inside = explode( '/', substr( $file, strlen( $directory ) ), 2 );

				return $inside[1] ?? $inside[0];
			}
		}

		foreach ( array( defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '', defined( 'ABSPATH' ) ? ABSPATH : '' ) as $directory ) {
			$directory = trailingslashit( wp_normalize_path( (string) $directory ) );

			if ( '/' !== $directory && 0 === strpos( $file, $directory ) ) {
				return substr( $file, strlen( $directory ) );
			}
		}

		return basename( $file );
	}

	/**
	 * Where a file belongs: "plugin folder", "must-use plugin file", "theme folder"; null for WordPress itself.
	 * Code run by a snippets plugin is that plugin's.
	 */
	public static function sourceOf( string $file ): ?string {
		$file = wp_normalize_path( $file );

		$places = array(
			'plugin'           => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '',
			'must-use plugin'  => defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '',
			'theme'            => function_exists( 'get_theme_root' ) ? get_theme_root() : '',
		);

		foreach ( $places as $kind => $directory ) {
			$directory = trailingslashit( wp_normalize_path( (string) $directory ) );

			if ( '/' !== $directory && 0 === strpos( $file, $directory ) ) {
				$first = explode( '/', substr( $file, strlen( $directory ) ) )[0];
				$first = preg_replace( '/\(\d+\) : eval\(\)\'d code$/', '', $first );

				return $kind . ' ' . $first;
			}
		}

		$root = defined( 'ABSPATH' ) ? wp_normalize_path( ABSPATH ) : '';

		if ( $root && 0 === strpos( $file, $root ) ) {
			$relative = substr( $file, strlen( $root ) );

			// WordPress itself
			if ( 0 === strpos( $relative, 'wp-includes/' ) || 0 === strpos( $relative, 'wp-admin/' ) ) {
				return null;
			}

			return 'file ' . $relative;
		}

		return 'file ' . basename( $file );
	}

	/* --- helpers ------------------------------------------------------------------------------------------------ */

	/**
	 * @param  string  $label  The label, also the export label ("Tiered Pricing: {label}").
	 * @param  string  $help
	 * @param  string  $value  Plain text.
	 * @param  string  $state  "info", "ok" (a check mark) or "warning" (a warning mark).
	 */
	public static function row( string $label, string $help, string $value, string $state = 'info' ): array {
		return array(
			'label' => $label,
			'help'  => $help,
			'value' => $value,
			'state' => $state,
		);
	}

	public static function count( int $count, string $one, string $many ): string {
		return $count . ' ' . ( 1 === $count ? $one : $many );
	}

	public static function listing( array $items, string $empty ): string {
		$items = array_values( array_filter( array_map( 'strval', $items ), 'strlen' ) );

		return $items ? implode( ', ', $items ) : $empty;
	}
}
