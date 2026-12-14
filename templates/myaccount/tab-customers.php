<?php
/**
 * @var array $customers [name, email, since, orders, earned]
 */
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;
?>
<h3><?php esc_html_e( 'My customers', 'wc-partner-program' ); ?></h3>
<p><?php esc_html_e( 'Customers you referred stay linked to you. Details are partly hidden to protect their privacy.', 'wc-partner-program' ); ?></p>
<?php if ( ! $customers ) : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No linked customers yet. Share your referral link to get started.', 'wc-partner-program' ); ?></p>
<?php else : ?>
	<table class="shop_table shop_table_responsive wcpp-table">
		<thead><tr>
			<th><?php esc_html_e( 'Customer', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Email', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Linked since', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Orders', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'You earned', 'wc-partner-program' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $customers as $c ) : ?>
			<tr>
				<td data-title="<?php esc_attr_e( 'Customer', 'wc-partner-program' ); ?>"><?php echo esc_html( $c['name'] ); ?></td>
				<td data-title="<?php esc_attr_e( 'Email', 'wc-partner-program' ); ?>"><?php echo esc_html( $c['email'] ); ?></td>
				<td data-title="<?php esc_attr_e( 'Linked since', 'wc-partner-program' ); ?>"><?php echo esc_html( Time::local( $c['since'] ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Orders', 'wc-partner-program' ); ?>"><?php echo esc_html( number_format_i18n( $c['orders'] ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'You earned', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( $c['earned'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
