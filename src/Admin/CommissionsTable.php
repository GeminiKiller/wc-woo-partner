<?php
namespace WCPP\Admin;

use WCPP\Domain\Commission;
use WCPP\Domain\CommissionRepository;
use WCPP\Domain\PartnerRepository;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class CommissionsTable extends \WP_List_Table {

	private array $args = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'commission',
				'plural'   => 'commissions',
				'ajax'     => false,
			)
		);
	}

	/** Current filter values from the query string. */
	public static function filter_args(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$date = static function ( string $key ): string {
			$v = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
		};
		return array(
			'partner_id' => isset( $_GET['partner_id'] ) ? absint( $_GET['partner_id'] ) : 0,
			'status'     => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			'type'       => isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '',
			'order_id'   => isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0,
			'flagged'    => ! empty( $_GET['flagged'] ),
			'from'       => $date( 'from' ),
			'to'         => $date( 'to' ),
		);
		// phpcs:enable
	}

	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox" />',
			'id'      => __( 'ID', 'wc-partner-program' ),
			'date'    => __( 'Date', 'wc-partner-program' ),
			'partner' => __( 'Partner', 'wc-partner-program' ),
			'order'   => __( 'Order', 'wc-partner-program' ),
			'type'    => __( 'Type', 'wc-partner-program' ),
			'base'    => __( 'Base', 'wc-partner-program' ),
			'rate'    => __( 'Rate', 'wc-partner-program' ),
			'amount'  => __( 'Amount', 'wc-partner-program' ),
			'status'  => __( 'Status', 'wc-partner-program' ),
		);
	}

	protected function get_bulk_actions() {
		return array(
			'approve' => __( 'Approve', 'wc-partner-program' ),
			'reviewed' => __( 'Mark reviewed (allow approval)', 'wc-partner-program' ),
			'pending' => __( 'Set pending', 'wc-partner-program' ),
			'reject'  => __( 'Reject', 'wc-partner-program' ),
		);
	}

	public function prepare_items() {
		$this->args = self::filter_args();
		$per_page   = 30;
		$result     = ( new CommissionRepository() )->search( $this->args + array( 'per_page' => $per_page, 'page' => $this->get_pagenum() ) );
		$this->items = $result['items'];
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	public function filters(): void {
		$a = $this->args;
		echo '<div class="wcpp-filter-row">';
		echo '<select name="partner_id" class="wc-enhanced-select" style="min-width:240px"><option value="0">' . esc_html__( 'All partners', 'wc-partner-program' ) . '</option>';
		foreach ( ( new PartnerRepository() )->all_active_for_select() as $id => $label ) {
			echo '<option value="' . esc_attr( (string) $id ) . '" ' . selected( $a['partner_id'], $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		echo '<select name="status"><option value="">' . esc_html__( 'All statuses', 'wc-partner-program' ) . '</option>';
		foreach ( Commission::statuses() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $a['status'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> ';
		echo '<select name="type"><option value="">' . esc_html__( 'All types', 'wc-partner-program' ) . '</option>';
		foreach ( Commission::types() as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $a['type'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select> ';
		echo '<input type="date" name="from" value="' . esc_attr( $a['from'] ) . '" /> – <input type="date" name="to" value="' . esc_attr( $a['to'] ) . '" /> ';
		echo '<input type="number" name="order_id" placeholder="' . esc_attr__( 'Order #', 'wc-partner-program' ) . '" value="' . esc_attr( $a['order_id'] ? (string) $a['order_id'] : '' ) . '" style="width:90px" /> ';
		echo '<label class="wcpp-flag-filter"><input type="checkbox" name="flagged" value="1" ' . checked( $a['flagged'], true, false ) . ' /> ' . esc_html__( 'Needs review only', 'wc-partner-program' ) . '</label> ';
		submit_button( __( 'Filter', 'wc-partner-program' ), 'secondary', '', false );
		$export = wp_nonce_url( add_query_arg( array_filter( $a ) + array( 'action' => 'wcpp_commissions_csv' ), admin_url( 'admin-post.php' ) ), 'wcpp_commissions_csv' );
		echo ' <a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'wc-partner-program' ) . '</a>';
		echo '</div>';
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item->id ) . '" />';
	}

	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'id':
				return (int) $item->id;
			case 'date':
				return esc_html( Time::local( $item->created_at ) );
			case 'partner':
				$p = ( new PartnerRepository() )->find( (int) $item->partner_id );
				return $p ? '<a href="' . esc_url( Menu::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $p->id ) ) ) . '">' . esc_html( $p->display_name() ) . '</a>' : '#' . (int) $item->partner_id;
			case 'order':
				if ( ! $item->order_id ) {
					return '—';
				}
				$order = wc_get_order( (int) $item->order_id );
				return $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '#' . (int) $item->order_id;
			case 'type':
				return esc_html( Commission::type_label( $item->type ) ) . ( $item->note ? '<br><small>' . esc_html( $item->note ) . '</small>' : '' );
			case 'base':
				return wp_kses_post( wc_price( (float) $item->base_amount, array( 'currency' => $item->currency ) ) );
			case 'rate':
				return Commission::TYPE_ADJUSTMENT === $item->type ? '—' : esc_html( (float) $item->rate . '%' );
			case 'amount':
				$out = wc_price( (float) $item->amount, array( 'currency' => $item->currency ) );
				if ( abs( (float) $item->amount - (float) $item->original_amount ) > 0.0001 ) {
					$out .= '<br><small><del>' . wc_price( (float) $item->original_amount, array( 'currency' => $item->currency ) ) . '</del></small>';
				}
				return wp_kses_post( $out );
			case 'status':
				$out = '<span class="wcpp-badge wcpp-badge--' . esc_attr( $item->status ) . '">' . esc_html( Commission::status_label( $item->status ) ) . '</span>';
				if ( ! empty( $item->flags ) ) {
					$out .= ' ' . self::flag_badge( $item->flags, Commission::PENDING === $item->status );
				} elseif ( Commission::PENDING === $item->status && $item->approve_after ) {
					$out .= '<br><small>' . esc_html( Time::local( $item->approve_after ) ) . '</small>';
				}
				return $out;
		}
		return '';
	}

	/** "Review" badge listing why a commission was flagged. */
	public static function flag_badge( string $flags, bool $needs_review = true ): string {
		$reasons = \WCPP\Commission\FraudCheck::describe( $flags );
		$label   = $needs_review ? __( 'Review', 'wc-partner-program' ) : __( 'Flagged', 'wc-partner-program' );
		$out     = '<span class="wcpp-badge wcpp-badge--flag' . ( $needs_review ? '' : ' wcpp-badge--flag-old' ) . '" title="' . esc_attr( implode( "\n", $reasons ) ) . '">' . esc_html( $label ) . '</span>';
		$out    .= '<ul class="wcpp-flags">';
		foreach ( $reasons as $r ) {
			$out .= '<li>' . esc_html( $r ) . '</li>';
		}
		return $out . '</ul>';
	}

	public function no_items() {
		esc_html_e( 'No commissions found.', 'wc-partner-program' );
	}

	/** Compact read-only table used on the partner and order screens. */
	public static function simple( array $rows ): void {
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No commissions.', 'wc-partner-program' ) . '</p>';
			return;
		}
		$repo = new PartnerRepository();
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'wc-partner-program' ) . '</th><th>' . esc_html__( 'Partner', 'wc-partner-program' ) . '</th><th>' . esc_html__( 'Order', 'wc-partner-program' ) . '</th><th>' . esc_html__( 'Type', 'wc-partner-program' ) . '</th><th>' . esc_html__( 'Amount', 'wc-partner-program' ) . '</th><th>' . esc_html__( 'Status', 'wc-partner-program' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$p = $repo->find( (int) $r->partner_id );
			printf(
				'<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><span class="wcpp-badge wcpp-badge--%s">%s</span></td></tr>',
				esc_html( Time::local( $r->created_at ) ),
				esc_html( $p ? $p->display_name() . ' (' . $p->code . ')' : '#' . $r->partner_id ),
				$r->order_id ? '#' . (int) $r->order_id : '—',
				esc_html( Commission::type_label( $r->type ) . ( Commission::TYPE_ADJUSTMENT !== $r->type ? ' · ' . (float) $r->rate . '%' : '' ) ),
				wp_kses_post( wc_price( (float) $r->amount, array( 'currency' => $r->currency ) ) ),
				esc_attr( $r->status ),
				esc_html( Commission::status_label( $r->status ) )
			);
		}
		echo '</tbody></table>';
	}
}
