<?php
/**
 * Waitlist form. Contains no nonce or per-visitor data, so cached pages keep working.
 *
 * @package AisleBell
 * @var int    $product_id   Product ID.
 * @var int    $variation_id Variation ID.
 * @var bool   $visible      Visible on load.
 * @var array  $settings     Settings.
 * @var string $placement    product|shortcode.
 * @var string $trap_field   Spam-trap field name.
 */

defined( 'ABSPATH' ) || exit;

$aislebell_uid = 'aislebell-' . $product_id . '-' . wp_rand( 1000, 9999 );
?>
<section class="aislebell-form" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"<?php echo $visible ? '' : ' hidden'; ?> aria-labelledby="<?php echo esc_attr( $aislebell_uid ); ?>-title">
	<p class="aislebell-form__title" id="<?php echo esc_attr( $aislebell_uid ); ?>-title"><?php echo esc_html__( 'Sold out for now', 'aisle-bell' ); ?></p>
	<p class="aislebell-form__hint"><?php echo esc_html__( 'Leave your email and we will send one message when it is back.', 'aisle-bell' ); ?></p>
	<form class="aislebell-form__fields" novalidate>
		<input type="hidden" name="product_id" value="<?php echo esc_attr( (string) $product_id ); ?>" />
		<input type="hidden" name="variation_id" class="aislebell-variation-id" value="<?php echo esc_attr( (string) $variation_id ); ?>" />
		<input type="hidden" name="preferred_channel" value="email" class="aislebell-preferred-channel" />
		<input type="hidden" name="placement" value="<?php echo esc_attr( $placement ); ?>" />
		<div class="aislebell-trap" aria-hidden="true">
			<label for="<?php echo esc_attr( $aislebell_uid ); ?>-trap"><?php echo esc_html__( 'Leave this field empty', 'aisle-bell' ); ?></label>
			<input type="text" id="<?php echo esc_attr( $aislebell_uid ); ?>-trap" name="<?php echo esc_attr( $trap_field ); ?>" value="" tabindex="-1" autocomplete="off" />
		</div>
		<div class="aislebell-form__row">
			<label class="screen-reader-text" for="<?php echo esc_attr( $aislebell_uid ); ?>-email"><?php echo esc_html__( 'Email address', 'aisle-bell' ); ?></label>
			<input type="email" id="<?php echo esc_attr( $aislebell_uid ); ?>-email" name="email" class="aislebell-email" autocomplete="email" placeholder="<?php echo esc_attr( $settings['email_placeholder'] ); ?>" required />
			<button type="submit" class="button aislebell-submit"><?php echo esc_html( $settings['button_label'] ); ?></button>
		</div>
		<?php
		/**
		 * Extra fields (add-ons). Free prints nothing.
		 *
		 * @param int   $product_id   Product.
		 * @param int   $variation_id Variation.
		 * @param array $settings     Settings.
		 */
		do_action( 'aislebell_form_fields', $product_id, $variation_id, $settings );
		?>
		<?php if ( 'yes' === $settings['require_consent'] ) : ?>
			<p class="aislebell-consent">
				<label>
					<input type="checkbox" name="consent" value="1" class="aislebell-consent-input" />
					<span><?php echo esc_html( $settings['consent_text'] ); ?></span>
				</label>
			</p>
		<?php else : ?>
			<input type="hidden" name="consent" value="0" />
		<?php endif; ?>
		<p class="aislebell-message" role="status" aria-live="polite" hidden></p>
	</form>
</section>
