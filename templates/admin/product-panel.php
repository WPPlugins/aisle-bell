<?php
/**
 * Product edit panel.
 *
 * @package AisleBell
 * @var int      $product_id Product ID.
 * @var array    $rows       Waitlist rows.
 * @var array    $counts     Status counts.
 * @var array    $log        Delivery log entries.
 * @var array    $health     Health info.
 * @var string   $export_url CSV URL.
 * @var string   $test_url   Test-send URL.
 * @var \WP_User $user       Current user.
 * @var array|null $test_note Result of a test send just made.
 */

use CleverHooks\AisleBell\Delivery\Send_Log;
use CleverHooks\AisleBell\Privacy\Consent_Receipt;

defined( 'ABSPATH' ) || exit;

$aislebell_status_labels = array(
	'confirmed'    => __( 'Waiting', 'aisle-bell' ),
	'pending'      => __( 'Awaiting confirmation', 'aisle-bell' ),
	'sending'      => __( 'Sending', 'aisle-bell' ),
	'notified'     => __( 'Notified', 'aisle-bell' ),
	'failed'       => __( 'Failed', 'aisle-bell' ),
	'unsubscribed' => __( 'Left the list', 'aisle-bell' ),
);
?>
<div class="aislebell-panel">
	<?php if ( $test_note ) : ?>
		<div class="notice inline <?php echo esc_attr( $test_note['class'] ); ?>"><p><?php echo esc_html( $test_note['text'] ); ?></p></div>
	<?php endif; ?>
	<ul class="aislebell-counts">
		<?php foreach ( array( 'confirmed', 'pending', 'notified', 'failed' ) as $aislebell_status ) : ?>
			<li class="is-<?php echo esc_attr( $aislebell_status ); ?>"><strong><?php echo esc_html( (string) ( isset( $counts[ $aislebell_status ] ) ? $counts[ $aislebell_status ] : 0 ) ); ?></strong> <?php echo esc_html( $aislebell_status_labels[ $aislebell_status ] ); ?></li>
		<?php endforeach; ?>
	</ul>

	<p class="aislebell-health-line <?php echo ( $health['stale'] || $health['overdue'] ) ? 'is-warning' : 'is-ok'; ?>">
		<?php if ( $health['overdue'] ) : ?>
			<?php
			/* translators: %d: number of overdue jobs. */
			echo esc_html( sprintf( _n( '%d AisleBell background job is overdue. WP-Cron may be switched off on this site; ask your host to run it, or check WooCommerce > Status > Scheduled Actions.', '%d AisleBell background jobs are overdue. WP-Cron may be switched off on this site; ask your host to run it, or check WooCommerce > Status > Scheduled Actions.', $health['overdue'], 'aisle-bell' ), $health['overdue'] ) );
			?>
		<?php elseif ( $health['last_sweep'] ) : ?>
			<?php
			/* translators: %s: date/time. */
			echo esc_html( sprintf( __( 'Background jobs are running. Self-healing check last ran %s.', 'aisle-bell' ), mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $health['last_sweep']['time'] ) ) );
			?>
		<?php else : ?>
			<?php echo esc_html__( 'The self-healing check has not run yet. It runs hourly once WooCommerce scheduled actions are processing.', 'aisle-bell' ); ?>
		<?php endif; ?>
	</p>

	<p class="aislebell-actions">
		<a class="button" href="<?php echo esc_url( $test_url ); ?>">
			<?php
			/* translators: %s: current admin's email address. */
			echo esc_html( sprintf( __( 'Send me a test (%s)', 'aisle-bell' ), $user->user_email ) );
			?>
		</a>
		<?php if ( $rows ) : ?>
			<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php echo esc_html__( 'Export CSV with consent receipts', 'aisle-bell' ); ?></a>
		<?php endif; ?>
	</p>

	<h4><?php echo esc_html__( 'Delivery receipts', 'aisle-bell' ); ?></h4>
	<?php if ( empty( $log ) ) : ?>
		<p class="description"><?php echo esc_html__( 'Nothing yet. When this product comes back in stock you will see what was detected, how many shoppers were emailed, and any failures with the reason.', 'aisle-bell' ); ?></p>
	<?php else : ?>
		<table class="widefat striped aislebell-log">
			<thead><tr>
				<th><?php echo esc_html__( 'When', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'What', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Via', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Count', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Detail', 'aisle-bell' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $log as $aislebell_entry ) : ?>
				<tr class="is-<?php echo esc_attr( $aislebell_entry->event ); ?>">
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $aislebell_entry->created_at ) ); ?><?php echo (int) $aislebell_entry->variation_id ? ' <em>#' . esc_html( (string) $aislebell_entry->variation_id ) . '</em>' : ''; ?></td>
					<td><?php echo esc_html( Send_Log::label( $aislebell_entry->event ) ); ?></td>
					<td><?php echo esc_html( Send_Log::source_label( $aislebell_entry->source ) ); ?></td>
					<td><?php echo esc_html( (string) $aislebell_entry->quantity ); ?></td>
					<td><?php echo esc_html( $aislebell_entry->detail ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h4><?php echo esc_html__( 'Waitlist', 'aisle-bell' ); ?></h4>
	<?php if ( empty( $rows ) ) : ?>
		<p class="description"><?php echo esc_html__( 'No one is waiting for this product.', 'aisle-bell' ); ?></p>
	<?php else : ?>
		<table class="widefat striped aislebell-list">
			<thead><tr>
				<th><?php echo esc_html__( 'Email', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Option', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Status', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Joined', 'aisle-bell' ); ?></th>
				<th><?php echo esc_html__( 'Consent receipt', 'aisle-bell' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( array_slice( $rows, 0, 20 ) as $aislebell_row ) : ?>
				<tr>
					<td><code><?php echo esc_html( $aislebell_row->email ); ?></code></td>
					<td><?php echo (int) $aislebell_row->variation_id ? esc_html( '#' . $aislebell_row->variation_id ) : '&mdash;'; ?></td>
					<td><?php echo esc_html( isset( $aislebell_status_labels[ $aislebell_row->status ] ) ? $aislebell_status_labels[ $aislebell_row->status ] : $aislebell_row->status ); ?></td>
					<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $aislebell_row->created_at ) ); ?></td>
					<td title="<?php echo esc_attr( Consent_Receipt::text_for( (string) $aislebell_row->consent_hash ) ); ?>"><?php echo esc_html( Consent_Receipt::describe( $aislebell_row ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( count( $rows ) > 20 ) : ?>
			<p class="description"><?php echo esc_html__( 'Showing the 20 most recent. The CSV has everyone.', 'aisle-bell' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</div>
