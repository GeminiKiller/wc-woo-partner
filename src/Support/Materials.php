<?php
namespace WCPP\Support;

use WCPP\Commission\RateResolver;
use WCPP\Domain\Partner;

defined( 'ABSPATH' ) || exit;

/**
 * Marketing materials partners can share: ready-made messages and banner images.
 * Stored in the `wcpp_materials` option: ['messages' => [['title','text']], 'banners' => [attachment ids]].
 */
final class Materials {

	public const OPTION = 'wcpp_materials';

	public static function defaults(): array {
		return array(
			'messages' => array(
				array(
					'title' => 'WhatsApp (English)',
					'text'  => "Hi! I've been using products from {store} and I really like them. You can order here: {link}",
				),
				array(
					'title' => 'WhatsApp (Bahasa Melayu)',
					'text'  => "Hai! Saya suka produk dari {store}. Boleh order di sini: {link}",
				),
				array(
					'title' => 'With my coupon',
					'text'  => "Shop at {store} with my code {coupon} at checkout: {link}",
				),
			),
			'banners'  => array(),
		);
	}

	public static function get(): array {
		$saved = get_option( self::OPTION, null );
		if ( ! is_array( $saved ) ) {
			return self::defaults();
		}
		return array(
			'messages' => array_values( array_filter( (array) ( $saved['messages'] ?? array() ), static fn( $m ) => is_array( $m ) && '' !== trim( (string) ( $m['text'] ?? '' ) ) ) ),
			'banners'  => array_values( array_filter( array_map( 'absint', (array) ( $saved['banners'] ?? array() ) ) ) ),
		);
	}

	public static function save( array $messages, array $banners ): void {
		$clean = array();
		foreach ( $messages as $m ) {
			$text = sanitize_textarea_field( (string) ( $m['text'] ?? '' ) );
			if ( '' === trim( $text ) ) {
				continue;
			}
			$clean[] = array(
				'title' => sanitize_text_field( (string) ( $m['title'] ?? '' ) ),
				'text'  => $text,
			);
		}
		$banners = array_values( array_filter( array_map( 'absint', $banners ), static fn( $id ) => $id && wp_attachment_is_image( $id ) ) );
		update_option(
			self::OPTION,
			array(
				'messages' => array_slice( $clean, 0, 30 ),
				'banners'  => array_slice( $banners, 0, 50 ),
			),
			false
		);
	}

	/** Coupon codes credited to this partner. */
	public static function coupons( Partner $partner ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'fields'         => 'ids',
				'meta_key'       => '_wcpp_partner_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => (string) $partner->id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return array_values( array_filter( array_map( static fn( $id ) => strtoupper( (string) get_the_title( $id ) ), $ids ) ) );
	}

	/**
	 * Messages with placeholders filled in for this partner. Messages that use {coupon}
	 * are left out when the partner has no coupon.
	 *
	 * @return array<int, array{title: string, text: string}>
	 */
	public static function messages_for( Partner $partner ): array {
		$coupons = self::coupons( $partner );
		$vars    = array(
			'{link}'   => $partner->referral_url(),
			'{code}'   => $partner->code,
			'{coupon}' => $coupons[0] ?? '',
			'{name}'   => $partner->display_name(),
			'{store}'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);
		$out     = array();
		foreach ( self::get()['messages'] as $m ) {
			if ( ! $coupons && false !== strpos( $m['text'], '{coupon}' ) ) {
				continue;
			}
			$out[] = array(
				'title' => (string) $m['title'],
				'text'  => strtr( (string) $m['text'], $vars ),
			);
		}
		return $out;
	}

	/** @return array<int, array{id: int, url: string, width: int, height: int, name: string}> */
	public static function banners(): array {
		$out = array();
		foreach ( self::get()['banners'] as $id ) {
			$src = wp_get_attachment_image_src( $id, 'full' );
			if ( ! $src ) {
				continue;
			}
			$out[] = array(
				'id'     => $id,
				'url'    => (string) $src[0],
				'width'  => (int) $src[1],
				'height' => (int) $src[2],
				'name'   => (string) get_the_title( $id ),
			);
		}
		return $out;
	}

	/**
	 * Published products for the link picker, with the rate this partner earns on each.
	 *
	 * @return array<int, array{name: string, url: string, rate: float}>
	 */
	public static function products_for( Partner $partner, int $limit = 300 ): array {
		$products = wc_get_products(
			array(
				'status'     => 'publish',
				'visibility' => 'catalog',
				'limit'      => $limit,
				'orderby'    => 'title',
				'order'      => 'ASC',
			)
		);
		$rates    = new RateResolver();
		$fallback = $rates->direct( $partner );
		$out      = array();
		foreach ( $products as $product ) {
			$out[] = array(
				'name' => wp_strip_all_tags( $product->get_name() ),
				'url'  => $partner->referral_url( (string) $product->get_permalink() ),
				'rate' => $rates->product_rate( $product->get_id(), 0, RateResolver::DIRECT ) ?? $fallback,
			);
		}
		return $out;
	}

	public static function whatsapp_url( string $text ): string {
		return 'https://wa.me/?text=' . rawurlencode( $text );
	}

	public static function telegram_url( string $url, string $text = '' ): string {
		return 'https://t.me/share/url?url=' . rawurlencode( $url ) . ( $text ? '&text=' . rawurlencode( $text ) : '' );
	}

	public static function facebook_url( string $url ): string {
		return 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url );
	}
}
