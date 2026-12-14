<?php
namespace WCPP\Admin;

use WCPP\Domain\CommissionRepository;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( \WP_List_Table::class ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

final class PartnersTable extends \WP_List_Table {

	private PartnerRepository $repo;

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'partner',
				'plural'   => 'partners',
				'ajax'     => false,
			)
		);
		$this->repo = new PartnerRepository();
	}

	public function get_columns() {
		return array(
			'cb'        => '<input type="checkbox" />',
			'name'      => __( 'Partner', 'wc-partner-program' ),
			'code'      => __( 'Code', 'wc-partner-program' ),
			'status'    => __( 'Status', 'wc-partner-program' ),
			'upline'    => __( 'Upline', 'wc-partner-program' ),
			'team'      => __( 'Team', 'wc-partner-program' ),
			'balance'   => __( 'Pending / Approved', 'wc-partner-program' ),
			'joined'    => __( 'Joined', 'wc-partner-program' ),
		);
	}

	protected function get_sortable_columns() {
		return array(
			'code'   => array( 'code', false ),
			'status' => array( 'status', false ),
			'joined' => array( 'created_at', true ),
		);
	}

	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$counts  = $this->repo->count_by_status();
		$views   = array(
			'all' => sprintf( '<a href="%s" class="%s">%s <span class="count">(%d)</span></a>', esc_url( Menu::url( array( 'tab' => 'partners' ) ) ), '' === $current ? 'current' : '', esc_html__( 'All', 'wc-partner-program' ), array_sum( $counts ) ),
		);
		foreach ( Partner::statuses() as $key => $label ) {
			$views[ $key ] = sprintf( '<a href="%s" class="%s">%s <span class="count">(%d)</span></a>', esc_url( Menu::url( array( 'tab' => 'partners', 'status' => $key ) ) ), $current === $key ? 'current' : '', esc_html( $label ), $counts[ $key ] ?? 0 );
		}
		return $views;
	}

	protected function get_bulk_actions() {
		return array(
			'approve' => __( 'Approve', 'wc-partner-program' ),
			'reject'  => __( 'Reject', 'wc-partner-program' ),
			'suspend' => __( 'Suspend', 'wc-partner-program' ),
		);
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$per_page = 20;
		$result   = $this->repo->search(
			array(
				'status'   => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
				'search'   => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'orderby'  => isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'created_at',
				'order'    => isset( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : 'desc',
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		// phpcs:enable
		$this->items           = $result['items'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/** @param Partner $item */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item->id ) . '" />';
	}

	/** @param Partner $item */
	protected function column_name( $item ) {
		$url     = Menu::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $item->id ) );
		$actions = array( 'edit' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View / edit', 'wc-partner-program' ) . '</a>' );
		if ( Partner::PENDING === $item->status ) {
			$actions['approve'] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcpp_partner_status&status=active&id=' . $item->id ), 'wcpp_partner_status_' . $item->id ) ) . '">' . esc_html__( 'Approve', 'wc-partner-program' ) . '</a>';
			$actions['reject']  = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wcpp_partner_status&status=rejected&id=' . $item->id ), 'wcpp_partner_status_' . $item->id ) ) . '">' . esc_html__( 'Reject', 'wc-partner-program' ) . '</a>';
		}
		return '<strong><a href="' . esc_url( $url ) . '">' . esc_html( $item->display_name() ) . '</a></strong><br><small>' . esc_html( $item->email() ) . '</small>' . $this->row_actions( $actions );
	}

	/** @param Partner $item */
	protected function column_code( $item ) {
		return '<code>' . esc_html( $item->code ) . '</code>';
	}

	/** @param Partner $item */
	protected function column_status( $item ) {
		return '<span class="wcpp-badge wcpp-badge--' . esc_attr( $item->status ) . '">' . esc_html( Partner::statuses()[ $item->status ] ?? $item->status ) . '</span>';
	}

	/** @param Partner $item */
	protected function column_upline( $item ) {
		$parent = $item->parent_id ? $this->repo->find( $item->parent_id ) : null;
		return $parent ? '<a href="' . esc_url( Menu::url( array( 'tab' => 'partners', 'action' => 'edit', 'id' => $parent->id ) ) ) . '">' . esc_html( $parent->display_name() ) . '</a>' : '—';
	}

	/** @param Partner $item */
	protected function column_team( $item ) {
		return esc_html( number_format_i18n( $this->repo->count_children( $item->id ) ) );
	}

	/** @param Partner $item */
	protected function column_balance( $item ) {
		$t = ( new CommissionRepository() )->totals_for_partner( $item->id );
		return wp_kses_post( wc_price( $t['pending'] ) . ' / ' . wc_price( $t['approved'] ) );
	}

	/** @param Partner $item */
	protected function column_joined( $item ) {
		return esc_html( Time::local( $item->created_at ) ) . '<br><small>' . esc_html( $item->join_method ) . '</small>';
	}

	public function no_items() {
		esc_html_e( 'No partners found.', 'wc-partner-program' );
	}
}
