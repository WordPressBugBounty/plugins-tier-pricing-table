<?php namespace TierPricingTable;

use WC_Product;

class PricingRule {
	
	protected ?int $minimum = null;
	protected ?bool $mixAndMatchMinQuantity = null;
	protected array $rules = array();

	/**
	 * The tiers in the store's currency while $rules holds them converted (see convertRules()).
	 *
	 * @var array|null
	 */
	protected ?array $storeCurrencyRules = null;

	protected string $type = 'fixed';
	protected int $productId;
	
	protected ?WC_product $product = null;
	
	public string $provider = 'product';
	public array $providerData = array();
	
	protected array $modificationLog = array();
	
	public array $data = array();
	
	public array $customColumnsData = array();
	
	public array $pricingData = array(
		'regular_price' => null,
		'sale_price'    => null,
		'discount'      => null,
		'pricing_type'  => null, // fixed or percentage
		'tax_status'    => null,
		'tax_class'     => null,
	);
	
	public function __construct( $productOrId ) {
		if ( $productOrId instanceof WC_Product ) {
			$this->product   = $productOrId;
			$this->productId = $productOrId->get_id();
		} else {
			$this->productId = intval( $productOrId );
		}
	}
	
	public function getProductId(): int {
		return $this->productId;
	}
	
	public function getProduct(): ?WC_Product {
		if ( $this->product === null ) {
			$product       = wc_get_product( $this->productId );
			$this->product = $product ?: null;
		}
		
		return $this->product;
	}
	
	public function getMinimum( $forceValue = false ): ?int {
		
		if ( $forceValue ) {
			return $this->minimum ?: 1;
		}
		
		return $this->minimum;
	}
	
	public function setMinimum( ?int $minimum ) {
		$this->minimum = $minimum > 0 ? $minimum : null;
	}
	
	public function isMixAndMatchMinQuantity(): ?bool {
		if ( $this->mixAndMatchMinQuantity ) {
			$product = $this->getProduct();
			if ( ! $product || ( ! $product->is_type( 'variable' ) && ! $product->is_type( 'variation' ) ) ) {
				return false;
			}
		}
		
		return $this->mixAndMatchMinQuantity;
	}
	
	public function setMixAndMatchMinQuantity( ?bool $mixAndMatch ) {
		$this->mixAndMatchMinQuantity = $mixAndMatch;
	}
	
	public function getRules(): array {
		return $this->rules;
	}
	
	public function setRules( array $rules ) {
		$this->rules = $rules;

		$this->storeCurrencyRules = null;
	}

	/**
	 * Convert the tiers into the shopper's currency (a currency switcher integration does it), keeping them as they
	 * were in the store's currency for getInStoreCurrency().
	 *
	 * @param  callable  $convert  Gets a tier's value (price or amount), returns it converted.
	 */
	public function convertRules( callable $convert ) {
		$storeCurrencyRules = $this->storeCurrencyRules ?? $this->rules;

		$this->rules = array_map( $convert, $this->rules );

		$this->storeCurrencyRules = $storeCurrencyRules;
	}

	/**
	 * The pricing rule with its tiers in the store's currency, as they were before convertRules(). A switcher that
	 * converts the cart price itself must get the cart price in the store's currency, so the cart prices from this.
	 */
	public function getInStoreCurrency(): PricingRule {
		if ( null === $this->storeCurrencyRules ) {
			return $this;
		}

		$pricingRule = clone $this;
		$pricingRule->setRules( $this->storeCurrencyRules );

		return $pricingRule;
	}

	public function getType(): string {
		return $this->type;
	}
	
	public function setType( string $type ) {
		$this->type = in_array( $type, PriceManager::getPricingTypes(), true ) ? $type : 'fixed';
	}
	
	public function isPercentage(): bool {
		return $this->getType() === 'percentage';
	}
	
	public function isFixed(): bool {
		return $this->getType() === 'fixed';
	}
	
	/**
	 * Tiers that take an amount off the product price per unit ("amount off").
	 */
	public function isAmount(): bool {
		return $this->getType() === 'amount';
	}

	/**
	 * The pricing was set for the shopper: by their role or for them as a customer. A global rule set to keep the
	 * product's own settings keeps this pricing, whether or not it has tiers.
	 */
	public function isSetForShopper(): bool {
		return in_array( $this->provider, array( 'role-based', 'user-based' ), true );
	}
	
	public function getTierPrice( $quantity, bool $withTaxes = true, $place = 'shop', ?bool $round = null ) {
		return PriceManager::getPriceByRules( $quantity, $this->getProductId(), 'view', $place, $withTaxes, $this,
			$round );
	}
	
	public function logPricingModification( string $modification ) {
		$this->modificationLog[] = $modification;
	}
	
	public function getPricingLog(): array {
		return $this->modificationLog;
	}
}
