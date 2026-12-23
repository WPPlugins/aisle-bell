<?php
/**
 * Fair waves: size each notification wave to the stock that actually came back.
 *
 * Example: 3 units restocked, 200 people waiting, 2 shoppers per unit.
 * Wave 1 emails the 6 longest-waiting shoppers. If stock is still left after
 * the gap (default 6 hours), the next 6 are emailed, and so on until stock or
 * the waitlist runs out. Shoppers who are not reached stay on the list for the
 * next restock, so nobody is sent to a product that is already gone.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Delivery;

use CleverHooks\AisleBell\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Wave planner.
 */
class Wave_Planner {

	/**
	 * Plan the next wave for a product or variation that is back in stock.
	 *
	 * @param \WC_Product $product      The in-stock product or variation.
	 * @param int         $waiting      Confirmed shoppers waiting.
	 * @param int         $product_id   Parent product ID.
	 * @param int         $variation_id Variation ID or 0.
	 * @return array { size, waiting, stock, per_unit, gap_hours, waves, enabled }
	 */
	public static function plan( $product, $waiting, $product_id, $variation_id ) {
		$waiting  = max( 0, (int) $waiting );
		$managing = $product->managing_stock();
		$stock    = $managing ? max( 0, (int) $product->get_stock_quantity() ) : null;
		$per_unit = max( 1, (int) Settings::get( 'wave_per_unit', 2 ) );
		$gap      = max( 1, (int) Settings::get( 'wave_gap_hours', 6 ) );

		/**
		 * Filter whether fair waves apply to this restock.
		 *
		 * @param bool        $enabled Setting value.
		 * @param \WC_Product $product Product or variation.
		 */
		$enabled = (bool) apply_filters( 'aislebell_fair_waves_enabled', Settings::is_yes( 'fair_waves' ), $product );

		// Waves need a known quantity; "in stock" without stock management means unlimited.
		$size = ( $enabled && null !== $stock ) ? min( $waiting, max( 1, $stock * $per_unit ) ) : $waiting;

		$context = array(
			'product'      => $product,
			'product_id'   => (int) $product_id,
			'variation_id' => (int) $variation_id,
			'stock'        => $stock,
			'waiting'      => $waiting,
			'per_unit'     => $per_unit,
			'enabled'      => $enabled,
		);

		/**
		 * Filter the number of shoppers notified in this wave (add-ons can refine it).
		 *
		 * @param int   $size    Planned wave size.
		 * @param array $context product, product_id, variation_id, stock, waiting, per_unit, enabled.
		 */
		$size = (int) apply_filters( 'aislebell_wave_size', $size, $context );
		$size = max( 0, min( $waiting, $size ) );

		/**
		 * Filter the hours between waves.
		 *
		 * @param int   $gap     Hours.
		 * @param array $context Same as aislebell_wave_size.
		 */
		$gap = max( 1, (int) apply_filters( 'aislebell_wave_gap_hours', $gap, $context ) );

		return array(
			'size'      => $size,
			'waiting'   => $waiting,
			'stock'     => $stock,
			'per_unit'  => $per_unit,
			'gap_hours' => $gap,
			'waves'     => $size > 0 && $waiting > $size,
			'enabled'   => $enabled,
		);
	}
}
