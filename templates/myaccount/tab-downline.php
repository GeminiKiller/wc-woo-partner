<?php
/**
 * @var WCPP\Domain\Partner $partner
 * @var object[]            $rows  partner rows + sales, purchases, earned
 */
use WCPP\Domain\Partner;
use WCPP\Support\Mask;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;
?>
<h3><?php esc_html_e( 'My team', 'wc-partner-program' ); ?></h3>
<p><?php esc_html_e( 'Partners who joined through your invite. You earn commission on their referred sales and their own purchases.', 'wc-partner-program' ); ?></p>
<?php if ( ! $rows ) : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No team members yet. Share your invite link from the "Links & invite" tab.', 'wc-partner-program' ); ?></p>
<?php else : ?>
	<table class="shop_table shop_table_responsive wcpp-table">
		<thead><tr>
			<th><?php esc_html_e( 'Partner', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Joined', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Their referred sales', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Their purchases', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'You earned', 'wc-partner-program' ); ?></th>
		</tr></thead>
		<tbody>
		<?php
		foreach ( $rows as $row ) :
			$child = Partner::from_row( $row );
			?>
			<tr>
				<td data-title="<?php esc_attr_e( 'Partner', 'wc-partner-program' ); ?>"><?php
				$u = $child->user();
				echo esc_html( $u && trim( $u->first_name . $u->last_name ) ? $child->display_name() : Mask::name( $child->display_name() ) );
				?><br><small><?php echo esc_html( Mask::email( $child->email() ) ); ?></small></td>
				<td data-title="<?php esc_attr_e( 'Joined', 'wc-partner-program' ); ?>"><?php echo esc_html( Time::local( $child->created_at ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Status', 'wc-partner-program' ); ?>"><?php echo esc_html( Partner::statuses()[ $child->status ] ?? $child->status ); ?></td>
				<td data-title="<?php esc_attr_e( 'Their referred sales', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( (float) $row->sales ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Their purchases', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( (float) $row->purchases ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'You earned', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( (float) $row->earned ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
