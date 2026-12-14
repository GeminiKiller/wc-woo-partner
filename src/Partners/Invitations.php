<?php
namespace WCPP\Partners;

use WCPP\Domain\Partner;
use WCPP\Domain\PartnerRepository;
use WCPP\Settings;
use WCPP\Tracking\Cookie;

defined( 'ABSPATH' ) || exit;

/**
 * Invite (recruit) links: someone who registers after clicking a partner's invite link
 * can join as that partner's downline.
 */
final class Invitations {

	public function register(): void {
		add_action( 'woocommerce_register_form', array( $this, 'register_fields' ) );
		add_filter( 'woocommerce_process_registration_errors', array( $this, 'validate' ), 10, 1 );
		add_action( 'woocommerce_created_customer', array( $this, 'on_customer_created' ), 20, 1 );
	}

	public static function inviter(): ?Partner {
		$code = Cookie::invite_code();
		if ( '' === $code ) {
			return null;
		}
		$p = ( new PartnerRepository() )->find_by_code( $code );
		return $p && $p->is_active() ? $p : null;
	}

	public function register_fields(): void {
		$inviter = self::inviter();
		if ( ! $inviter ) {
			return;
		}
		?>
		<p class="form-row wcpp-join-row">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox">
				<input type="checkbox" class="woocommerce-form__input-checkbox" name="wcpp_join" value="1" checked />
				<span>
				<?php
				/* translators: %s: inviter name */
				printf( esc_html__( 'Join the Partner Program (invited by %s)', 'wc-partner-program' ), esc_html( $inviter->display_name() ) );
				?>
				</span>
			</label>
		</p>
		<?php self::consent_field(); ?>
		<?php
	}

	public static function consent_field(): void {
		$terms = (int) Settings::get( 'terms_page_id' );
		?>
		<p class="form-row wcpp-consent-row">
			<label class="woocommerce-form__label woocommerce-form__label-for-checkbox">
				<input type="checkbox" class="woocommerce-form__input-checkbox" name="wcpp_consent" value="1" />
				<span>
				<?php
				if ( $terms ) {
					printf(
						/* translators: %s: link to partner terms */
						wp_kses_post( __( 'I agree to the %s and consent to my personal data (including IC and bank details) being processed to run the Partner Program, as required by the PDPA 2010.', 'wc-partner-program' ) ),
						'<a href="' . esc_url( get_permalink( $terms ) ) . '" target="_blank">' . esc_html__( 'Partner Terms', 'wc-partner-program' ) . '</a>'
					);
				} else {
					esc_html_e( 'I agree to the Partner Terms and consent to my personal data (including IC and bank details) being processed to run the Partner Program, as required by the PDPA 2010.', 'wc-partner-program' );
				}
				?>
				</span>
			</label>
		</p>
		<?php
	}

	public function validate( $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the registration nonce.
		if ( ! empty( $_POST['wcpp_join'] ) && empty( $_POST['wcpp_consent'] ) && self::inviter() ) {
			$errors->add( 'wcpp_consent', __( 'Please accept the Partner Terms to join the Partner Program, or untick "Join the Partner Program".', 'wc-partner-program' ) );
		}
		// phpcs:enable
		return $errors;
	}

	public function on_customer_created( $customer_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the registration nonce.
		if ( empty( $_POST['wcpp_join'] ) || empty( $_POST['wcpp_consent'] ) ) {
			return;
		}
		$inviter = self::inviter();
		if ( ! $inviter ) {
			return;
		}
		self::join_under( (int) $customer_id, $inviter );
	}

	/**
	 * @return Partner|\WP_Error
	 */
	public static function join_under( int $user_id, Partner $inviter ) {
		$result = ( new PartnerService() )->create(
			$user_id,
			array(
				'parent_id'   => $inviter->id,
				'join_method' => 'invite',
				'status'      => Settings::bool( 'invite_auto_approve' ) ? Partner::ACTIVE : Partner::PENDING,
				'application' => array(
					'consent_at' => gmdate( 'c' ),
					'invited_by' => $inviter->code,
				),
			)
		);
		if ( ! is_wp_error( $result ) ) {
			Cookie::clear( Cookie::JOIN );
		}
		return $result;
	}
}
