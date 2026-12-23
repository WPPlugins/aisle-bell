<?php
/**
 * Double opt-in confirmation email.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Delivery;

use CleverHooks\AisleBell\Storefront\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Confirmation email.
 */
class Email_Confirm extends \WC_Email {

	/**
	 * Link token.
	 *
	 * @var string
	 */
	public $token = '';

	/**
	 * Product name for the message.
	 *
	 * @var string
	 */
	public $product_name = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'aislebell_confirm';
		$this->title          = __( 'AisleBell: confirm waitlist', 'aisle-bell' );
		$this->description    = __( 'Sent when double opt-in is on, so shoppers can confirm their waitlist request.', 'aisle-bell' );
		$this->customer_email = true;
		$this->template_html  = '';
		$this->template_plain = '';
		$this->placeholders   = array(
			'{product_name}' => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'One click to join the {product_name} waitlist', 'aisle-bell' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Please confirm', 'aisle-bell' );
	}

	/**
	 * Send.
	 *
	 * @param string $email_addr   Recipient.
	 * @param int    $product_id   Product.
	 * @param int    $variation_id Variation.
	 * @param string $token        Token.
	 * @return bool
	 */
	public function trigger( $email_addr, $product_id, $variation_id, $token ) {
		$this->setup_locale();
		$this->recipient                      = sanitize_email( $email_addr );
		$this->token                          = (string) $token;
		$product                              = wc_get_product( $variation_id ? $variation_id : $product_id );
		$this->product_name                   = $product ? $product->get_name() : '';
		$this->placeholders['{product_name}'] = $this->product_name;
		$ok                                   = false;
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$ok = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
		return $ok;
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		ob_start();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email template hook.
		do_action( 'woocommerce_email_header', $this->get_heading(), $this );
		echo '<p>' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( 'Someone (hopefully you) asked to be told when %s is back in stock. Confirm and we will email you once when it is available.', 'aisle-bell' ),
				$this->product_name
			)
		) . '</p>';
		echo '<p><a href="' . esc_url( Links::confirm_url( $this->token ) ) . '">' . esc_html__( 'Yes, add me to the waitlist', 'aisle-bell' ) . '</a></p>';
		echo '<p style="font-size:12px;color:#666;">' . esc_html__( 'If this was not you, ignore this email and nothing will happen.', 'aisle-bell' ) . '</p>';
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email template hook.
		do_action( 'woocommerce_email_footer', $this );
		return (string) ob_get_clean();
	}

	/**
	 * Plain body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return sprintf(
			/* translators: %s: product name. */
			__( 'Someone (hopefully you) asked to be told when %s is back in stock. Confirm and we will email you once when it is available.', 'aisle-bell' ),
			$this->product_name
		) . "\n\n" . Links::confirm_url( $this->token ) . "\n\n" . __( 'If this was not you, ignore this email and nothing will happen.', 'aisle-bell' );
	}

	/**
	 * Settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'    => array(
				'title'   => __( 'Send this email', 'aisle-bell' ),
				'type'    => 'checkbox',
				'label'   => __( 'On', 'aisle-bell' ),
				'default' => 'yes',
			),
			'subject'    => array(
				'title'       => __( 'Subject line', 'aisle-bell' ),
				'type'        => 'text',
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			),
			'heading'    => array(
				'title'       => __( 'Heading', 'aisle-bell' ),
				'type'        => 'text',
				'placeholder' => $this->get_default_heading(),
				'default'     => '',
			),
			'email_type' => array(
				'title'   => __( 'Format', 'aisle-bell' ),
				'type'    => 'select',
				'default' => 'html',
				'class'   => 'email_type wc-enhanced-select',
				'options' => $this->get_email_type_options(),
			),
		);
	}
}
