<?php
/**
 * The waitlist form on product pages and via [aislebell_form].
 *
 * The HTML contains nothing user- or time-specific, so it is safe for full-page caches.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Storefront;

use CleverHooks\AisleBell\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Form.
 */
class Form {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'maybe_render_form' ), 31 );
		add_filter( 'woocommerce_available_variation', array( __CLASS__, 'variation_data' ), 10, 3 );
		add_shortcode( 'aislebell_form', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Enqueue on product pages and pages with the shortcode.
	 */
	public static function assets() {
		if ( ! Settings::is_yes( 'enabled' ) || ( ! is_product() && ! self::shortcode_present() ) ) {
			return;
		}
		wp_enqueue_style( 'aislebell-storefront', AISLEBELL_URL . 'assets/css/storefront.css', array(), AISLEBELL_VERSION );
		wp_enqueue_script( 'aislebell-storefront', AISLEBELL_URL . 'assets/js/storefront.js', array( 'jquery' ), AISLEBELL_VERSION, true );
		wp_localize_script(
			'aislebell-storefront',
			'aislebellForm',
			array(
				'restUrl' => esc_url_raw( rest_url( Signup_Endpoint::NAMESPACE_V1 . '/' ) ),
				'minAge'  => Guard::MIN_AGE,
				'i18n'    => array(
					'error'   => __( 'We could not save your request. Please refresh the page and try again.', 'aisle-bell' ),
					'sending' => __( 'Saving…', 'aisle-bell' ),
				),
			)
		);
	}

	/**
	 * Whether the current post contains the shortcode.
	 *
	 * @return bool
	 */
	private static function shortcode_present() {
		global $post;
		return $post instanceof \WP_Post && has_shortcode( $post->post_content, 'aislebell_form' );
	}

	/**
	 * [aislebell_form product_id="123"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts       = shortcode_atts(
			array(
				'product_id' => 0,
			),
			$atts,
			'aislebell_form'
		);
		$product_id = absint( $atts['product_id'] );
		if ( ! $product_id ) {
			global $product;
			$product_id = $product instanceof \WC_Product ? $product->get_id() : 0;
		}
		$item = $product_id ? wc_get_product( $product_id ) : false;
		if ( ! $item || ! Settings::is_yes( 'enabled' ) ) {
			return '';
		}
		$visible = ! $item->is_type( 'variable' ) && ! $item->is_in_stock();
		if ( ! $visible && ! $item->is_type( 'variable' ) ) {
			return '';
		}
		ob_start();
		self::render_form( $product_id, 0, $visible, 'shortcode' );
		return (string) ob_get_clean();
	}

	/**
	 * Print the form under the add-to-cart area when relevant.
	 */
	public static function maybe_render_form() {
		if ( ! Settings::is_yes( 'enabled' ) ) {
			return;
		}
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		if ( $product->is_type( 'simple' ) && Settings::is_yes( 'show_on_simple' ) && ! $product->is_in_stock() ) {
			self::render_form( $product->get_id(), 0, true );
			return;
		}
		if ( $product->is_type( 'variable' ) && Settings::is_yes( 'show_on_variable' ) ) {
			self::render_form( $product->get_id(), 0, false );
		}
	}

	/**
	 * Output the form.
	 *
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @param bool   $visible      Shown straight away (false for variable products until a sold-out option is picked).
	 * @param string $placement    product|shortcode.
	 */
	public static function render_form( $product_id, $variation_id, $visible, $placement = 'product' ) {
		$settings     = Settings::all();
		$product_id   = absint( $product_id );
		$variation_id = absint( $variation_id );
		$placement    = 'shortcode' === $placement ? 'shortcode' : 'product';
		$trap_field   = Guard::TRAP_FIELD;

		ob_start();
		include AISLEBELL_PATH . 'templates/form.php';
		$html = (string) ob_get_clean();

		/**
		 * Filter the form HTML. The result is passed through wp_kses with
		 * Form::allowed_html() before it is printed, so a callback cannot
		 * inject unescaped markup.
		 *
		 * @param string $html         HTML.
		 * @param int    $product_id   Product.
		 * @param int    $variation_id Variation.
		 * @param array  $settings     Settings.
		 */
		echo wp_kses( apply_filters( 'aislebell_form_html', $html, $product_id, $variation_id, $settings ), self::allowed_html() );
	}

	/**
	 * Tags and attributes allowed in the waitlist form (and in HTML added by
	 * the aislebell_form_html filter or aislebell_form_fields). Covers the
	 * free form and the Pro phone / WhatsApp / SMS fields, including data-*
	 * attributes the storefront script reads.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$common = array(
			'class'                => true,
			'id'                   => true,
			'role'                 => true,
			'hidden'               => true,
			'title'                => true,
			'tabindex'             => true,
			'data-*'               => true,
			// wp_kses accepts a data-* wildcard; aria-* must be listed explicitly.
			'aria-hidden'          => true,
			'aria-labelledby'      => true,
			'aria-label'           => true,
			'aria-live'            => true,
			'aria-atomic'          => true,
			'aria-describedby'     => true,
			'aria-invalid'         => true,
			'aria-required'        => true,
			'aria-disabled'        => true,
			'aria-expanded'        => true,
			'aria-controls'        => true,
			'aria-busy'            => true,
			'aria-checked'         => true,
			'aria-current'         => true,
			'aria-haspopup'        => true,
			'aria-pressed'         => true,
			'aria-modal'           => true,
			'aria-errormessage'    => true,
			'aria-roledescription' => true,
		);

		return array(
			'section'  => $common,
			'form'     => array_merge(
				$common,
				array(
					'action'         => true,
					'method'         => true,
					'novalidate'     => true,
					'enctype'        => true,
					'accept-charset' => true,
					'target'         => true,
					'name'           => true,
				)
			),
			'input'    => array_merge(
				$common,
				array(
					'type'         => true,
					'name'         => true,
					'value'        => true,
					'placeholder'  => true,
					'required'     => true,
					'checked'      => true,
					'disabled'     => true,
					'readonly'     => true,
					'autocomplete' => true,
					'min'          => true,
					'max'          => true,
					'maxlength'    => true,
					'pattern'      => true,
					'inputmode'    => true,
					'size'         => true,
					'step'         => true,
				)
			),
			'label'    => array_merge( $common, array( 'for' => true ) ),
			'button'   => array_merge(
				$common,
				array(
					'type'     => true,
					'name'     => true,
					'value'    => true,
					'disabled' => true,
				)
			),
			'p'        => $common,
			'div'      => $common,
			'span'     => $common,
			'a'        => array_merge(
				$common,
				array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				)
			),
			'strong'   => $common,
			'em'       => $common,
			'br'       => array(),
			'small'    => $common,
			'fieldset' => $common,
			'legend'   => $common,
			'ul'       => $common,
			'ol'       => $common,
			'li'       => $common,
		);
	}

	/**
	 * Escape form HTML with the allowed-tags list.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function sanitize_form_html( $html ) {
		return wp_kses( (string) $html, self::allowed_html() );
	}

	/**
	 * Tell the variation picker which options are sold out (no extra queries).
	 *
	 * @param array                 $data      Variation data.
	 * @param \WC_Product_Variable  $product   Parent.
	 * @param \WC_Product_Variation $variation Variation.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		unset( $product );
		$data['aislebell_oos'] = ! $variation->is_in_stock();
		return $data;
	}
}
