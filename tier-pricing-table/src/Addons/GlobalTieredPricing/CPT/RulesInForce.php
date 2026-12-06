<?php namespace TierPricingTable\Addons\GlobalTieredPricing\CPT;

use TierPricingTable\Addons\GlobalTieredPricing\GlobalPricingRule;

/**
 * Which of the published rules are in force: within their schedule, and changing prices or quantities. A page asks
 * this hundreds of times (every variation price, every price hash), and checking every rule's schedule and settings
 * each time costs real time with many rules, so the answer is kept for the request until the next moment a rule
 * starts or ends.
 *
 * An answer is kept only once WordPress has loaded (wp_loaded): by then every module has added its checks, so an early
 * question never leaves an incomplete answer behind.
 */
class RulesInForce {

	/**
	 * The kept answers per kind of question, with the moment each runs out.
	 *
	 * @var array<string, array{rules: GlobalPricingRule[], until: int}>
	 */
	protected static $kept = array();

	/**
	 * @param  GlobalPricingRule[]  $rules  The published rules, in the order the storefront checks them.
	 * @param  bool  $withValidPricing  Drop rules that change neither prices nor quantity limits.
	 * @param  bool  $onlyWithinSchedule  Drop rules whose start date is still ahead or whose end date has passed.
	 *
	 * @return GlobalPricingRule[]
	 */
	public static function filter( array $rules, bool $withValidPricing, bool $onlyWithinSchedule ): array {
		if ( ! $withValidPricing && ! $onlyWithinSchedule ) {
			return array_values( $rules );
		}

		$now = time();
		$key = ( $withValidPricing ? 'valid' : 'any' ) . '|' . ( $onlyWithinSchedule ? 'now' : 'always' );

		if ( isset( self::$kept[ $key ] ) && $now < self::$kept[ $key ]['until'] ) {
			return self::$kept[ $key ]['rules'];
		}

		$inForce = $rules;

		if ( $onlyWithinSchedule ) {
			$inForce = array_filter( $inForce, function ( GlobalPricingRule $rule ) use ( $now ) {
				return $rule->isWithinSchedule( $now );
			} );
		}

		if ( $withValidPricing ) {
			$inForce = array_filter( $inForce, function ( GlobalPricingRule $rule ) {
				return $rule->isValidPricing();
			} );
		}

		$inForce = array_values( $inForce );

		if ( function_exists( 'did_action' ) && did_action( 'wp_loaded' ) ) {
			self::$kept[ $key ] = array(
				'rules' => $inForce,
				'until' => $onlyWithinSchedule ? self::nextChange( $rules, $now ) : PHP_INT_MAX,
			);
		}

		return $inForce;
	}

	/**
	 * Forget the kept answers: the list of published rules was read again.
	 */
	public static function clear() {
		self::$kept = array();
	}

	/**
	 * The first moment after $now at which one of the rules starts or ends (PHP_INT_MAX when none will).
	 *
	 * @param  GlobalPricingRule[]  $rules
	 */
	public static function nextChange( array $rules, int $now ): int {
		$next = PHP_INT_MAX;

		foreach ( $rules as $rule ) {
			$start = $rule->getStartTimestamp();
			$end   = $rule->getEndTimestamp();

			// a rule starts at its start moment and has ended one second after its end moment
			if ( null !== $start && $start > $now ) {
				$next = min( $next, $start );
			}

			if ( null !== $end && $end + 1 > $now ) {
				$next = min( $next, $end + 1 );
			}
		}

		return $next;
	}
}
