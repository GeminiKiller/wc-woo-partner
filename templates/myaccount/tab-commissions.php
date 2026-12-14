<?php
/**
 * @var object[] $items
 * @var int      $total
 * @var int      $page
 * @var int      $pages
 */
use WCPP\Domain\Commission;
use WCPP\Frontend\MyAccount;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;
?>
<h3><?php esc_html_e( 'Commissions', 'wc-partner-program' ); ?></h3>
<?php if ( ! $items ) : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No commissions yet.', 'wc-partner-program' ); ?></p>
<?php else : ?>
	<table class="shop_table shop_table_responsive wcpp-table">
		<thead><tr>
			<th><?php esc_html_e( 'Date', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Order', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Type', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Rate', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Amount', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wc-partner-program' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $items as $c ) : ?>
			<tr>
				<td data-title="<?php esc_attr_e( 'Date', 'wc-partner-program' ); ?>"><?php echo esc_html( Time::local( $c->created_at ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Order', 'wc-partner-program' ); ?>">#<?php echo esc_html( (string) $c->order_id ); ?></td>
				<td data-title="<?php esc_attr_e( 'Type', 'wc-partner-program' ); ?>"><?php echo esc_html( Commission::type_label( $c->type ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Rate', 'wc-partner-program' ); ?>"><?php echo Commission::TYPE_ADJUSTMENT === $c->type ? '—' : esc_html( rtrim( rtrim( number_format( (float) $c->rate, 2 ), '0' ), '.' ) . '%' ); ?></td>
				<td data-title="<?php esc_attr_e( 'Amount', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( (float) $c->amount, array( 'currency' => $c->currency ) ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Status', 'wc-partner-program' ); ?>">
					<span class="wcpp-status wcpp-status--<?php echo esc_attr( $c->status ); ?>"><?php echo esc_html( Commission::status_label( $c->status ) ); ?></span>
					<?php if ( Commission::PENDING === $c->status && $c->approve_after ) : ?>
						<br><small>
						<?php
						/* translators: %s: date */
						printf( esc_html__( 'Approves %s', 'wc-partner-program' ), esc_html( Time::local( $c->approve_after ) ) );
						?>
						</small>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $pages > 1 ) : ?>
		<div class="woocommerce-pagination">
			<?php if ( $page > 1 ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'pg', $page - 1, MyAccount::tab_url( 'commissions' ) ) ); ?>"><?php esc_html_e( 'Previous', 'wc-partner-program' ); ?></a>
			<?php endif; ?>
			<?php if ( $page < $pages ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( 'pg', $page + 1, MyAccount::tab_url( 'commissions' ) ) ); ?>"><?php esc_html_e( 'Next', 'wc-partner-program' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
<?php endif; ?>
