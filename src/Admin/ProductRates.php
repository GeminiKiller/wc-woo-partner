<?php
namespace WCPP\Admin;

use WCPP\Commission\RateResolver;
use WCPP\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Commission rate fields on products, variations and product categories.
 * Empty means "not set": the next level down applies (category, then partner, then store default).
 */
final class ProductRates {

	public function register(): void {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'product_cat_add_form_fields', array( $this, 'term_add_fields' ) );
		add_action( 'product_cat_edit_form_fields', array( $this, 'term_edit_fields' ) );
		add_action( 'created_product_cat', array( $this, 'save_term' ) );
		add_action( 'edited_product_cat', array( $this, 'save_term' ) );
		add_filter( 'manage_edit-product_cat_columns', array( $this, 'term_column' ) );
		add_filter( 'manage_product_cat_custom_column', array( $this, 'term_column_value' ), 10, 3 );
	}

	private static function labels(): array {
		return array(
			RateResolver::DIRECT   => __( 'Partner rate (%)', 'wc-partner-program' ),
			RateResolver::OVERRIDE => __( 'Upline rate (%)', 'wc-partner-program' ),
		);
	}

	private static function value( $raw ): string {
		$v = RateResolver::parse( $raw );
		return null === $v ? '' : (string) $v;
	}

	private static function from_post( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers run inside nonce-checked WooCommerce/WordPress save handlers.
		$raw = isset( $_POST[ $name ] ) ? wc_clean( wp_unslash( $_POST[ $name ] ) ) : '';
		if ( is_array( $raw ) ) {
			return '';
		}
		$raw = str_replace( ',', '.', trim( (string) $raw ) );
		$v   = RateResolver::parse( $raw );
		return null === $v ? '' : (string) $v;
	}

	/* ------------------------------------------------------------ Products */

	public function product_fields(): void {
		global $product_object;
		echo '<div class="options_group wcpp-product-rates">';
		foreach ( self::labels() as $kind => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'                => RateResolver::META[ $kind ],
					'label'             => $label,
					'type'              => 'number',
					'value'             => $product_object ? self::value( $product_object->get_meta( RateResolver::META[ $kind ] ) ) : '',
					'placeholder'       => __( 'Default', 'wc-partner-program' ),
					'custom_attributes' => array(
						'step' => '0.01',
						'min'  => '0',
						'max'  => '100',
					),
					'desc_tip'          => true,
					'description'       => RateResolver::DIRECT === $kind
						/* translators: %s: store default rate */
						? sprintf( __( 'Rate a partner earns when they refer a sale of this product. Leave empty to use the category rate, or the partner\'s own rate (store default %s%%). Use 0 to pay no commission on this product.', 'wc-partner-program' ), Settings::float( 'rate_direct' ) )
						/* translators: %s: store default rate */
						: sprintf( __( 'Rate the upline earns on this product. Leave empty to use the category rate, or the partner\'s own rate (store default %s%%).', 'wc-partner-program' ), Settings::float( 'rate_override' ) ),
				)
			);
		}
		echo '</div>';
	}

	public function save_product( \WC_Product $product ): void {
		foreach ( RateResolver::META as $meta ) {
			$v = self::from_post( $meta );
			'' === $v ? $product->delete_meta_data( $meta ) : $product->update_meta_data( $meta, $v );
		}
	}

	public function variation_fields( $loop, $variation_data, $variation ): void {
		foreach ( self::labels() as $kind => $label ) {
			$meta = RateResolver::META[ $kind ];
			woocommerce_wp_text_input(
				array(
					'id'                => "{$meta}_{$loop}",
					'name'              => "{$meta}[{$loop}]",
					'label'             => $label,
					'type'              => 'number',
					'value'             => self::value( get_post_meta( $variation->ID, $meta, true ) ),
					'placeholder'       => __( 'Same as product', 'wc-partner-program' ),
					'wrapper_class'     => 'form-row ' . ( RateResolver::DIRECT === $kind ? 'form-row-first' : 'form-row-last' ),
					'custom_attributes' => array(
						'step' => '0.01',
						'min'  => '0',
						'max'  => '100',
					),
				)
			);
		}
	}

	public function save_variation( $variation_id, $loop ): void {
		$variation = wc_get_product( $variation_id );
		if ( ! $variation ) {
			return;
		}
		foreach ( RateResolver::META as $meta ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce checks the nonce before saving variations.
			$raw = isset( $_POST[ $meta ][ $loop ] ) ? wc_clean( wp_unslash( $_POST[ $meta ][ $loop ] ) ) : '';
			$v   = is_array( $raw ) ? null : RateResolver::parse( str_replace( ',', '.', trim( (string) $raw ) ) );
			null === $v ? $variation->delete_meta_data( $meta ) : $variation->update_meta_data( $meta, (string) $v );
		}
		$variation->save_meta_data();
	}

	/* ---------------------------------------------------------- Categories */

	public function term_add_fields(): void {
		wp_nonce_field( 'wcpp_term_rates', '_wcpp_term_nonce' );
		foreach ( self::labels() as $kind => $label ) {
			$meta = RateResolver::META[ $kind ];
			echo '<div class="form-field"><label for="' . esc_attr( $meta ) . '">' . esc_html( $label ) . '</label>';
			echo '<input type="number" step="0.01" min="0" max="100" name="' . esc_attr( $meta ) . '" id="' . esc_attr( $meta ) . '" placeholder="' . esc_attr__( 'Default', 'wc-partner-program' ) . '" style="width:120px" />';
			echo '<p class="description">' . esc_html( self::term_help( $kind ) ) . '</p></div>';
		}
	}

	public function term_edit_fields( $term ): void {
		wp_nonce_field( 'wcpp_term_rates', '_wcpp_term_nonce' );
		foreach ( self::labels() as $kind => $label ) {
			$meta = RateResolver::META[ $kind ];
			echo '<tr class="form-field"><th scope="row"><label for="' . esc_attr( $meta ) . '">' . esc_html( $label ) . '</label></th><td>';
			echo '<input type="number" step="0.01" min="0" max="100" name="' . esc_attr( $meta ) . '" id="' . esc_attr( $meta ) . '" value="' . esc_attr( self::value( get_term_meta( $term->term_id, $meta, true ) ) ) . '" placeholder="' . esc_attr__( 'Default', 'wc-partner-program' ) . '" style="width:120px" />';
			echo '<p class="description">' . esc_html( self::term_help( $kind ) ) . '</p></td></tr>';
		}
	}

	private static function term_help( string $kind ): string {
		return RateResolver::DIRECT === $kind
			? __( 'Applies to every product in this category that has no rate of its own. If a product is in several categories with rates, the lowest one is used. Leave empty for the partner\'s own rate or the store default; 0 means no commission.', 'wc-partner-program' )
			: __( 'What the upline earns on products in this category. Leave empty for the default.', 'wc-partner-program' );
	}

	public function save_term( $term_id ): void {
		if ( ! isset( $_POST['_wcpp_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wcpp_term_nonce'] ) ), 'wcpp_term_rates' ) || ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}
		foreach ( RateResolver::META as $meta ) {
			$v = self::from_post( $meta );
			'' === $v ? delete_term_meta( $term_id, $meta ) : update_term_meta( $term_id, $meta, $v );
		}
	}

	public function term_column( array $columns ): array {
		$columns['wcpp_rate'] = __( 'Partner %', 'wc-partner-program' );
		return $columns;
	}

	public function term_column_value( $content, $column, $term_id ) {
		if ( 'wcpp_rate' !== $column ) {
			return $content;
		}
		$d = RateResolver::parse( get_term_meta( (int) $term_id, RateResolver::META[ RateResolver::DIRECT ], true ) );
		$o = RateResolver::parse( get_term_meta( (int) $term_id, RateResolver::META[ RateResolver::OVERRIDE ], true ) );
		if ( null === $d && null === $o ) {
			return '<span aria-hidden="true">—</span>';
		}
		return esc_html( ( null === $d ? '–' : $d . '%' ) . ' / ' . ( null === $o ? '–' : $o . '%' ) );
	}
}
