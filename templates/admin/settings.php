<?php
/**
 * Settings screen.
 *
 * @package AisleBell
 * @var array      $s          Settings.
 * @var array      $tabs       Tabs.
 * @var string     $current    Current tab.
 * @var array|null $last_sweep Last self-healing check.
 */

defined( 'ABSPATH' ) || exit;

$aislebell_name = 'aislebell_settings';
?>
<div class="wrap aislebell-admin">
	<h1><?php echo esc_html__( 'AisleBell', 'aisle-bell' ); ?></h1>

	<?php if ( count( $tabs ) > 1 ) : ?>
		<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php echo esc_attr__( 'AisleBell sections', 'aisle-bell' ); ?>">
			<?php foreach ( $tabs as $aislebell_tab => $aislebell_label ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=aislebell&tab=' . rawurlencode( $aislebell_tab ) ) ); ?>" class="nav-tab <?php echo $current === $aislebell_tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $aislebell_label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<?php if ( 'settings' === $current ) : ?>
		<div class="aislebell-health">
			<?php if ( $last_sweep ) : ?>
				<?php
				printf(
					/* translators: 1: date/time, 2: products checked, 3: restocks recovered. */
					esc_html__( 'Self-healing check last ran %1$s: %2$d waitlisted items checked, %3$d missed restocks recovered.', 'aisle-bell' ),
					esc_html( $last_sweep['time'] ),
					(int) $last_sweep['checked'],
					(int) $last_sweep['healed']
				);
				?>
			<?php else : ?>
				<?php echo esc_html__( 'The self-healing check has not run yet. It runs hourly through WooCommerce scheduled actions.', 'aisle-bell' ); ?>
			<?php endif; ?>
		</div>

		<form method="post" action="options.php">
			<?php settings_fields( 'aislebell_settings_group' ); ?>

			<h2><?php echo esc_html__( 'Signup form', 'aisle-bell' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Waitlists', 'aisle-bell' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[enabled]" value="yes" <?php checked( $s['enabled'], 'yes' ); ?> /> <?php echo esc_html__( 'Show the form on sold-out products and send restock emails', 'aisle-bell' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Product types', 'aisle-bell' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[show_on_simple]" value="yes" <?php checked( $s['show_on_simple'], 'yes' ); ?> /> <?php echo esc_html__( 'Simple products', 'aisle-bell' ); ?></label><br />
						<label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[show_on_variable]" value="yes" <?php checked( $s['show_on_variable'], 'yes' ); ?> /> <?php echo esc_html__( 'Variable products (form appears when a sold-out option is picked)', 'aisle-bell' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_button_label"><?php echo esc_html__( 'Button text', 'aisle-bell' ); ?></label></th>
					<td><input type="text" class="regular-text" id="aislebell_button_label" name="<?php echo esc_attr( $aislebell_name ); ?>[button_label]" value="<?php echo esc_attr( $s['button_label'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_email_placeholder"><?php echo esc_html__( 'Email placeholder', 'aisle-bell' ); ?></label></th>
					<td><input type="text" class="regular-text" id="aislebell_email_placeholder" name="<?php echo esc_attr( $aislebell_name ); ?>[email_placeholder]" value="<?php echo esc_attr( $s['email_placeholder'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_success_message"><?php echo esc_html__( 'Thank-you message', 'aisle-bell' ); ?></label></th>
					<td>
						<input type="text" class="large-text" id="aislebell_success_message" name="<?php echo esc_attr( $aislebell_name ); ?>[success_message]" value="<?php echo esc_attr( $s['success_message'] ); ?>" />
						<p class="description"><?php echo esc_html__( 'Shown after every accepted signup, including when the address is already on the waitlist, so the form does not reveal whether someone is waiting.', 'aisle-bell' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="description"><?php echo esc_html__( 'The form works behind full-page caches: it fetches a short-lived token only when a shopper starts using it, and blocks bots with a hidden trap field and a rate limit. No CAPTCHA keys or outside services are needed.', 'aisle-bell' ); ?></p>

			<h2><?php echo esc_html__( 'Consent and privacy', 'aisle-bell' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Consent checkbox', 'aisle-bell' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[require_consent]" value="yes" <?php checked( $s['require_consent'], 'yes' ); ?> /> <?php echo esc_html__( 'Shoppers must tick a box before joining', 'aisle-bell' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_consent_text"><?php echo esc_html__( 'Consent wording', 'aisle-bell' ); ?></label></th>
					<td>
						<input type="text" class="large-text" id="aislebell_consent_text" name="<?php echo esc_attr( $aislebell_name ); ?>[consent_text]" value="<?php echo esc_attr( $s['consent_text'] ); ?>" />
						<p class="description"><?php echo esc_html__( 'Every signup keeps a receipt of the exact wording shown and the time it was accepted. Editing this text creates a new version; older receipts keep pointing at the wording those shoppers saw.', 'aisle-bell' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Double opt-in', 'aisle-bell' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[double_optin]" value="yes" <?php checked( $s['double_optin'], 'yes' ); ?> /> <?php echo esc_html__( 'Ask shoppers to confirm by email before they join', 'aisle-bell' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_retention_days"><?php echo esc_html__( 'Delete finished requests after', 'aisle-bell' ); ?></label></th>
					<td><input type="number" min="0" max="3650" class="small-text" id="aislebell_retention_days" name="<?php echo esc_attr( $aislebell_name ); ?>[retention_days]" value="<?php echo esc_attr( (string) $s['retention_days'] ); ?>" /> <?php echo esc_html__( 'days (notified, unsubscribed or failed; 0 keeps them)', 'aisle-bell' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_waiting_expiry_days"><?php echo esc_html__( 'Expire waiting requests after', 'aisle-bell' ); ?></label></th>
					<td><input type="number" min="0" max="3650" class="small-text" id="aislebell_waiting_expiry_days" name="<?php echo esc_attr( $aislebell_name ); ?>[waiting_expiry_days]" value="<?php echo esc_attr( (string) $s['waiting_expiry_days'] ); ?>" /> <?php echo esc_html__( 'days (0 keeps them until the item is back)', 'aisle-bell' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_unsubscribe_scope"><?php echo esc_html__( 'Leave-waitlist link removes', 'aisle-bell' ); ?></label></th>
					<td>
						<select id="aislebell_unsubscribe_scope" name="<?php echo esc_attr( $aislebell_name ); ?>[unsubscribe_scope]">
							<option value="product" <?php selected( $s['unsubscribe_scope'], 'product' ); ?>><?php echo esc_html__( 'Just that product', 'aisle-bell' ); ?></option>
							<option value="all" <?php selected( $s['unsubscribe_scope'], 'all' ); ?>><?php echo esc_html__( 'Every waitlist for that email', 'aisle-bell' ); ?></option>
						</select>
					</td>
				</tr>
			</table>
			<p class="description"><?php echo esc_html__( 'Waitlist data is included in Tools > Export Personal Data and Tools > Erase Personal Data, and suggested wording is added to Settings > Privacy.', 'aisle-bell' ); ?></p>

			<h2><?php echo esc_html__( 'Restock delivery', 'aisle-bell' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="aislebell_min_stock"><?php echo esc_html__( 'Only notify at', 'aisle-bell' ); ?></label></th>
					<td><input type="number" min="1" class="small-text" id="aislebell_min_stock" name="<?php echo esc_attr( $aislebell_name ); ?>[min_stock]" value="<?php echo esc_attr( (string) $s['min_stock'] ); ?>" /> <?php echo esc_html__( 'units in stock or more', 'aisle-bell' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Fair waves', 'aisle-bell' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[fair_waves]" value="yes" <?php checked( $s['fair_waves'], 'yes' ); ?> /> <?php echo esc_html__( 'Size each wave of emails to the stock that came back', 'aisle-bell' ); ?></label>
						<p>
							<?php
							$aislebell_input_args = array(
								'input' => array(
									'type'       => true,
									'min'        => true,
									'max'        => true,
									'class'      => true,
									'name'       => true,
									'value'      => true,
									'aria-label' => true,
								),
							);
							echo wp_kses(
								sprintf(
									/* translators: 1: number input for shoppers per unit, 2: number input for hours between waves. */
									esc_html__( 'Email %1$s shoppers per unit in stock, longest-waiting first. If stock is left, email the next wave after %2$s hours.', 'aisle-bell' ),
									'<input type="number" min="1" max="10" class="small-text" name="' . esc_attr( $aislebell_name ) . '[wave_per_unit]" value="' . esc_attr( (string) $s['wave_per_unit'] ) . '" aria-label="' . esc_attr__( 'Shoppers per unit', 'aisle-bell' ) . '" />',
									'<input type="number" min="1" max="72" class="small-text" name="' . esc_attr( $aislebell_name ) . '[wave_gap_hours]" value="' . esc_attr( (string) $s['wave_gap_hours'] ) . '" aria-label="' . esc_attr__( 'Hours between waves', 'aisle-bell' ) . '" />'
								),
								$aislebell_input_args
							);
							?>
						</p>
						<p class="description"><?php echo esc_html__( 'Example: 3 units back, 200 waiting, 2 per unit: the 6 longest-waiting shoppers hear first. Nobody is dropped; anyone not reached stays on the list. Products that do not track stock quantity email everyone at once.', 'aisle-bell' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aislebell_batch_size"><?php echo esc_html__( 'Emails per background batch', 'aisle-bell' ); ?></label></th>
					<td><input type="number" min="1" max="500" class="small-text" id="aislebell_batch_size" name="<?php echo esc_attr( $aislebell_name ); ?>[batch_size]" value="<?php echo esc_attr( (string) $s['batch_size'] ); ?>" /></td>
				</tr>
			</table>

			<h2><?php echo esc_html__( 'Removing the plugin', 'aisle-bell' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php echo esc_html__( 'Clean uninstall', 'aisle-bell' ); ?></th>
					<td><label><input type="checkbox" name="<?php echo esc_attr( $aislebell_name ); ?>[delete_data_on_uninstall]" value="yes" <?php checked( $s['delete_data_on_uninstall'], 'yes' ); ?> /> <?php echo esc_html__( 'Delete all AisleBell tables, settings and scheduled jobs when the plugin is deleted', 'aisle-bell' ); ?></label></td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<p class="description"><?php echo esc_html__( 'Email subject lines and headings are under WooCommerce > Settings > Emails (AisleBell: back in stock, AisleBell: confirm waitlist).', 'aisle-bell' ); ?></p>
	<?php else : ?>
		<?php
		/**
		 * Render an add-on tab.
		 *
		 * @param string $current Tab ID.
		 */
		do_action( 'aislebell_admin_tab_' . $current, $current );
		do_action( 'aislebell_admin_tab', $current );
		?>
	<?php endif; ?>

	<p class="aislebell-footer"><a href="<?php echo esc_url( AISLEBELL_PRO_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'About AisleBell Pro', 'aisle-bell' ); ?></a></p>
</div>
