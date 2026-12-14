<?php
namespace WCPP;

use WCPP\Commission\Lifecycle;
use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Partners\PartnerService;

defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI: wp wcpp <command>
 */
final class Cli {

	/**
	 * Approve pending commissions whose hold period has passed.
	 *
	 * ## EXAMPLES
	 *     wp wcpp approve-due
	 *
	 * @subcommand approve-due
	 */
	public function approve_due(): void {
		$n = ( new Lifecycle() )->approve_due();
		\WP_CLI::success( "$n commission(s) approved." );
	}

	/**
	 * Create an active partner for an existing user.
	 *
	 * ## OPTIONS
	 * <user>
	 * : User ID, login or email.
	 *
	 * [--parent=<code>]
	 * : Upline partner code.
	 *
	 * @subcommand create
	 */
	public function create( array $args, array $assoc ): void {
		$u = is_numeric( $args[0] ) ? get_user_by( 'id', (int) $args[0] ) : ( is_email( $args[0] ) ? get_user_by( 'email', $args[0] ) : get_user_by( 'login', $args[0] ) );
		if ( ! $u ) {
			\WP_CLI::error( 'User not found.' );
		}
		$parent = ! empty( $assoc['parent'] ) ? ( new PartnerRepository() )->find_by_code( $assoc['parent'] ) : null;
		$p      = ( new PartnerService() )->create(
			$u->ID,
			array(
				'parent_id'   => $parent?->id,
				'join_method' => 'admin',
				'status'      => Partner::ACTIVE,
			)
		);
		if ( is_wp_error( $p ) ) {
			\WP_CLI::error( $p->get_error_message() );
		}
		\WP_CLI::success( "Partner #{$p->id} created with code {$p->code}." );
	}

	/**
	 * List partners.
	 *
	 * [--format=<format>]
	 * : table, csv, json. Default table.
	 *
	 * @subcommand list
	 */
	public function list_( array $args, array $assoc ): void {
		$res  = ( new PartnerRepository() )->search( array( 'per_page' => 1000 ) );
		$rows = array_map(
			static fn( Partner $p ) => array(
				'id'     => $p->id,
				'code'   => $p->code,
				'name'   => $p->display_name(),
				'email'  => $p->email(),
				'status' => $p->status,
				'parent' => $p->parent_id,
			),
			$res['items']
		);
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', $rows, array( 'id', 'code', 'name', 'email', 'status', 'parent' ) );
	}
}
