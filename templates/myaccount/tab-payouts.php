<?php
/**
 * @var array    $payout   decrypted payout details
 * @var object[] $history
 * @var array    $totals
 * @var float    $min
 */
use WCPP\Frontend\Forms;
use WCPP\Support\Banks;
use WCPP\Support\Mask;
use WCPP\Support\Time;

defined( 'ABSPATH' ) || exit;
?>
<h3><?php esc_html_e( 'Payouts', 'wc-partner-program' ); ?></h3>
<p>
	<?php
	printf(
		/* translators: 1: approved balance, 2: minimum payout */
		esc_html__( 'Approved balance: %1$s. Payouts are made monthly by bank transfer once your balance reaches %2$s.', 'wc-partner-program' ),
		'<strong>' . wp_kses_post( wc_price( $totals['approved'] ) ) . '</strong>',
		wp_kses_post( wc_price( $min ) )
	);
	?>
</p>

<h4><?php esc_html_e( 'Bank details', 'wc-partner-program' ); ?></h4>
<form method="post" class="wcpp-form wcpp-payout-form" autocomplete="off">
	<p class="form-row form-row-wide">
		<label for="wcpp_bank"><?php esc_html_e( 'Bank', 'wc-partner-program' ); ?>&nbsp;<span class="required">*</span></label>
		<select name="wcpp_bank" id="wcpp_bank" required>
			<option value=""><?php esc_html_e( 'Choose your bank…', 'wc-partner-program' ); ?></option>
			<?php foreach ( Banks::all() as $code => $label ) : ?>
				<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $payout['bank'] ?? '', $code ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p class="form-row form-row-first">
		<label for="wcpp_acct_no"><?php esc_html_e( 'Account number', 'wc-partner-program' ); ?>&nbsp;<span class="required">*</span></label>
		<input type="text" inputmode="numeric" class="input-text" name="wcpp_acct_no" id="wcpp_acct_no" required value="<?php echo esc_attr( ! empty( $payout['acct_no'] ) ? Mask::tail( $payout['acct_no'] ) : '' ); ?>" />
	</p>
	<p class="form-row form-row-last">
		<label for="wcpp_acct_name"><?php esc_html_e( 'Account holder name', 'wc-partner-program' ); ?>&nbsp;<span class="required">*</span></label>
		<input type="text" class="input-text" name="wcpp_acct_name" id="wcpp_acct_name" required value="<?php echo esc_attr( $payout['acct_name'] ?? '' ); ?>" />
	</p>
	<p class="form-row form-row-first">
		<label for="wcpp_ic"><?php esc_html_e( 'IC / passport number', 'wc-partner-program' ); ?></label>
		<input type="text" class="input-text" name="wcpp_ic" id="wcpp_ic" value="<?php echo esc_attr( ! empty( $payout['ic'] ) ? Mask::tail( $payout['ic'] ) : '' ); ?>" />
	</p>
	<p class="form-row form-row-last">
		<label for="wcpp_tin"><?php esc_html_e( 'Income tax number (TIN)', 'wc-partner-program' ); ?></label>
		<input type="text" class="input-text" name="wcpp_tin" id="wcpp_tin" value="<?php echo esc_attr( ! empty( $payout['tin'] ) ? Mask::tail( $payout['tin'] ) : '' ); ?>" />
	</p>
	<div class="clear"></div>
	<p class="wcpp-meta"><?php esc_html_e( 'Your IC and tax number are needed for the yearly commission statement (CP58). All details are stored encrypted.', 'wc-partner-program' ); ?></p>
	<?php Forms::nonce_field( 'payout_details' ); ?>
	<p><button type="submit" class="button"><?php esc_html_e( 'Save bank details', 'wc-partner-program' ); ?></button></p>
</form>

<h4><?php esc_html_e( 'Payout history', 'wc-partner-program' ); ?></h4>
<?php if ( ! $history ) : ?>
	<p class="wcpp-empty"><?php esc_html_e( 'No payouts yet.', 'wc-partner-program' ); ?></p>
<?php else : ?>
	<table class="shop_table shop_table_responsive wcpp-table">
		<thead><tr>
			<th><?php esc_html_e( 'Date', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Amount', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Method', 'wc-partner-program' ); ?></th>
			<th><?php esc_html_e( 'Reference', 'wc-partner-program' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $history as $p ) : ?>
			<tr>
				<td data-title="<?php esc_attr_e( 'Date', 'wc-partner-program' ); ?>"><?php echo esc_html( Time::local( $p->paid_at ?: $p->created_at ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Amount', 'wc-partner-program' ); ?>"><?php echo wp_kses_post( wc_price( (float) $p->amount, array( 'currency' => $p->currency ) ) ); ?></td>
				<td data-title="<?php esc_attr_e( 'Method', 'wc-partner-program' ); ?>"><?php echo esc_html( 'bank' === $p->method ? __( 'Bank transfer', 'wc-partner-program' ) : $p->method ); ?></td>
				<td data-title="<?php esc_attr_e( 'Reference', 'wc-partner-program' ); ?>"><?php echo esc_html( $p->reference ?: '—' ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>
