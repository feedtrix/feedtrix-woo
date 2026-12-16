<?php
/**
 * AI shopping feeds: brand, GTIN and MPN of each product for FeedTrix.
 *
 * FeedTrix reads products through the WooCommerce Store API. Brand and identifiers are not part of
 * its standard response, so the plugin adds them as extensions.feedtrix (brand, gtin, mpn).
 * FeedTrix uses them in the Google Merchant Center and ChatGPT product feeds.
 *
 * @package FeedTrix
 */

defined( 'ABSPATH' ) || exit;

/** Store API extension with the brand, GTIN and MPN of a product. */
final class FeedTrix_Commerce {

	/** Brand taxonomies: WooCommerce Brands (9.6+), Perfect Brands, YITH Brands. */
	private const BRAND_TAXONOMIES = array( 'product_brand', 'pwb-brand', 'yith_product_brand' );

	/** GTIN/EAN meta keys of popular plugins (used when the WooCommerce 9.2+ field is empty). */
	private const GTIN_META = array( '_gtin', '_ean', '_barcode', 'hwp_product_gtin', '_wpm_gtin_code', '_alg_ean', '_wpsso_product_gtin13', '_ts_gtin' );

	/** MPN meta keys of popular plugins (used when the WooCommerce 11.4+ field is empty). */
	private const MPN_META = array( '_mpn', 'hwp_product_mpn', '_wpm_mpn', '_ts_mpn' );

	public function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_store_api_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_data' ) );
		}
	}

	public function register_store_api_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' )
			|| ! class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\ProductSchema' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => \Automattic\WooCommerce\StoreApi\Schemas\V1\ProductSchema::IDENTIFIER,
				'namespace'       => 'feedtrix',
				'data_callback'   => array( self::class, 'data' ),
				'schema_callback' => array( self::class, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * @param WC_Product $product Product.
	 * @return array{brand: string, gtin: string, mpn: string}
	 */
	public static function data( $product ): array {
		return array(
			'brand' => self::brand( $product ),
			'gtin'  => self::meta_or_field( $product, 'get_global_unique_id', self::GTIN_META ),
			'mpn'   => self::mpn( $product ),
		);
	}

	/** @return array<string, array<string, mixed>> */
	public static function schema(): array {
		$field = static function ( string $description ): array {
			return array(
				'description' => $description,
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			);
		};
		return array(
			'brand' => $field( 'Product brand.' ),
			'gtin'  => $field( 'GTIN / EAN / UPC.' ),
			'mpn'   => $field( 'Manufacturer part number.' ),
		);
	}

	/** @param WC_Product $product Product. */
	private static function brand( $product ): string {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		foreach ( self::BRAND_TAXONOMIES as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = get_the_terms( $id, $taxonomy );
			if ( is_array( $terms ) && $terms ) {
				return html_entity_decode( (string) $terms[0]->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		return '';
	}

	/**
	 * WooCommerce 11.4+ has its own MPN field stored under _mpn: reading that key with get_meta() logs a doing_it_wrong notice,
	 * so the getter is used there and the key is skipped.
	 *
	 * @param WC_Product $product Product.
	 */
	private static function mpn( $product ): string {
		if ( method_exists( $product, 'get_mpn' ) ) {
			return self::meta_or_field( $product, 'get_mpn', array_diff( self::MPN_META, array( '_mpn' ) ) );
		}
		return self::meta_or_field( $product, '', self::MPN_META );
	}

	/**
	 * @param WC_Product    $product Product.
	 * @param string        $getter  WooCommerce getter checked first ('' = none).
	 * @param array<string> $keys    Meta keys of other plugins.
	 */
	private static function meta_or_field( $product, string $getter, array $keys ): string {
		if ( '' !== $getter && is_callable( array( $product, $getter ) ) ) {
			$value = trim( (string) $product->{$getter}() );
			if ( '' !== $value ) {
				return $value;
			}
		}
		foreach ( $keys as $key ) {
			$value = trim( (string) $product->get_meta( $key, true ) );
			if ( '' !== $value ) {
				return $value;
			}
		}
		return '';
	}
}
