<?php
/**
 * Back-in-stock email, sent through the WooCommerce mailer.
 *
 * @package AisleBell
 */

namespace CleverHooks\AisleBell\Delivery;

use CleverHooks\AisleBell\Storefront\Links;

defined( 'ABSPATH' ) || exit;

/**
 * Restock email.
 */
class Email_Restock extends \WC_Email {

	/**
	 * Waitlist row being sent.
	 *
	 * @var object|null
	 */
	public $waitlist_row;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'aislebell_restock';
		$this->title          = __( 'AisleBell: back in stock', 'aisle-bell' );
		$this->description    = __( 'Sent to shoppers on a waitlist when their item is available again.', 'aisle-bell' );
		$this->customer_email = true;
		$this->template_html  = '';
		$this->template_plain = '';
		$this->placeholders   = array(
			'{product_name}' => '',
			'{product_url}'  => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '{product_name} is available again', 'aisle-bell' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'It is back: {product_name}', 'aisle-bell' );
	}

	/**
	 * Subject, filterable by add-ons.
	 *
	 * @return string
	 */
	public function get_subject() {
		/**
		 * Filter the restock email subject.
		 *
		 * @param string $subject Subject.
		 * @param object $row     Waitlist row.
		 */
		return apply_filters( 'aislebell_email_subject', parent::get_subject(), $this->waitlist_row );
	}

	/**
	 * Product for the current row.
	 *
	 * @return \WC_Product|false
	 */
	private function product() {
		if ( ! $this->waitlist_row ) {
			return false;
		}
		$id = ! empty( $this->waitlist_row->variation_id ) ? (int) $this->waitlist_row->variation_id : (int) $this->waitlist_row->product_id;
		return wc_get_product( $id );
	}

	/**
	 * Send to one shopper. Each message has exactly one recipient.
	 *
	 * @param object $row Waitlist row.
	 * @return bool Whether the mailer accepted the message.
	 */
	public function trigger( $row ) {
		$this->setup_locale();
		$this->waitlist_row = $row;
		$this->recipient    = isset( $row->email ) ? sanitize_email( $row->email ) : '';
		$product            = $this->product();
		$ok                 = false;

		if ( ! $product ) {
			Send_Log::on_mail_failed( new \WP_Error( 'aislebell_no_product', __( 'The product no longer exists', 'aisle-bell' ) ) );
		} elseif ( ! $this->is_enabled() ) {
			Send_Log::on_mail_failed( new \WP_Error( 'aislebell_disabled', __( 'This email is switched off in WooCommerce > Settings > Emails', 'aisle-bell' ) ) );
		} elseif ( $this->get_recipient() ) {
			$this->placeholders['{product_name}'] = $product->get_name();
			$this->placeholders['{product_url}']  = $product->get_permalink();
			$ok                                   = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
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
		$product = $this->product();
		$name    = $product ? $product->get_name() : '';
		$unsub   = Links::unsubscribe_url( $this->waitlist_row->token );

		$html = '<p>' . esc_html(
			sprintf(
				/* translators: %s: product name. */
				__( 'You asked us to let you know when %s was available. It is in stock right now, and stock may be limited.', 'aisle-bell' ),
				$name
			)
		) . '</p>';
		if ( $product ) {
			$html .= '<p><a href="' . esc_url( $product->get_permalink() ) . '" style="display:inline-block;padding:10px 18px;background:#0f766e;color:#fff;text-decoration:none;border-radius:4px;">' . esc_html__( 'See it in the store', 'aisle-bell' ) . '</a></p>';
		}
		$html .= '<p style="font-size:12px;color:#666;">' . esc_html__( 'This is the only email you will get about this item.', 'aisle-bell' ) . ' <a href="' . esc_url( $unsub ) . '">' . esc_html__( 'Leave this waitlist', 'aisle-bell' ) . '</a></p>';

		/**
		 * Filter the restock email HTML (discount codes, translations, branding).
		 *
		 * @param string            $html    Body.
		 * @param object            $row     Row.
		 * @param \WC_Product|false $product Product.
		 */
		$html = apply_filters( 'aislebell_email_content_html', $html, $this->waitlist_row, $product );

		return $this->wrap_html( $html );
	}

	/**
	 * Wrap a body in the WooCommerce email header/footer.
	 *
	 * @param string $body Body HTML.
	 * @return string
	 */
	private function wrap_html( $body ) {
		ob_start();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email template hook.
		do_action( 'woocommerce_email_header', $this->get_heading(), $this );
		$header = ob_get_clean();
		ob_start();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email template hook.
		do_action( 'woocommerce_email_footer', $this );
		$footer = ob_get_clean();
		return $header . $body . $footer;
	}

	/**
	 * Plain-text body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		$product = $this->product();
		$lines   = array(
			sprintf(
				/* translators: %s: product name. */
				__( 'You asked us to let you know when %s was available. It is in stock right now, and stock may be limited.', 'aisle-bell' ),
				$product ? $product->get_name() : ''
			),
		);
		if ( $product ) {
			$lines[] = $product->get_permalink();
		}
		$lines[] = __( 'Leave this waitlist:', 'aisle-bell' ) . ' ' . Links::unsubscribe_url( $this->waitlist_row->token );

		/**
		 * Filter the restock email plain text.
		 *
		 * @param string            $text    Body.
		 * @param object            $row     Row.
		 * @param \WC_Product|false $product Product.
		 */
		return apply_filters( 'aislebell_email_content_plain', implode( "\n\n", $lines ), $this->waitlist_row, $product );
	}

	/**
	 * Settings fields under WooCommerce > Settings > Emails.
	 */
	public function init_form_fields() {
		/* translators: %s: list of placeholders. */
		$help              = sprintf( __( 'You can use: %s', 'aisle-bell' ), '{product_name}, {product_url}, {site_title}' );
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
				'desc_tip'    => true,
				'description' => $help,
				'placeholder' => $this->get_default_subject(),
				'default'     => '',
			),
			'heading'    => array(
				'title'       => __( 'Heading', 'aisle-bell' ),
				'type'        => 'text',
				'desc_tip'    => true,
				'description' => $help,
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
