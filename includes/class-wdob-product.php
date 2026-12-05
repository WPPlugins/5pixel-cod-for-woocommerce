<?php
/**
 * Cash on delivery turned off for single products (checkbox in the product, also in bulk edit).
 *
 * A variation follows its parent product.
 *
 * @package Dobierka_Pre_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product.
 */
class WDOB_Product {

	const META = '_wdob_no_cod';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'field' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( __CLASS__, 'bulk_field' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( __CLASS__, 'bulk_save' ) );
	}

	/**
	 * Is cash on delivery off for this product (or its parent)?
	 *
	 * @param WC_Product $product Product.
	 */
	public static function is_off( WC_Product $product ) {
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return 'yes' === get_post_meta( $id, self::META, true );
	}

	/**
	 * Products in the context with cash on delivery off.
	 *
	 * @param WDOB_Context $ctx Context.
	 * @return string[] Product names.
	 */
	public static function off_in( WDOB_Context $ctx ) {
		$names = array();
		foreach ( $ctx->items as $line ) {
			if ( self::is_off( $line['product'] ) ) {
				$names[] = $line['product']->get_name();
			}
		}
		return $names;
	}

	/**
	 * Checkbox in Product data → General.
	 */
	public static function field() {
		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}
		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			array(
				'id'          => self::META,
				'label'       => __( 'Without cash on delivery', '5pixel-cod-for-woocommerce' ),
				'description' => __( 'Cash on delivery is not offered when this product is in the cart.', '5pixel-cod-for-woocommerce' ),
				'cbvalue'     => 'yes',
			)
		);
		wp_nonce_field( 'wdob_product', 'wdob_product_nonce' );
		echo '</div>';
	}

	/**
	 * Save the checkbox (WooCommerce checked the edit permission and its own nonce).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function save( $product ) {
		if ( ! $product instanceof WC_Product || ! isset( $_POST['wdob_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wdob_product_nonce'] ) ), 'wdob_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		if ( ! empty( $_POST[ self::META ] ) ) {
			$product->update_meta_data( self::META, 'yes' );
		} else {
			$product->delete_meta_data( self::META );
		}
	}

	/**
	 * Field in the bulk edit of products.
	 */
	public static function bulk_field() {
		?>
		<div class="inline-edit-group">
			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Cash on delivery', '5pixel-cod-for-woocommerce' ); ?></span>
				<span class="input-text-wrap">
					<select class="wdob_no_cod" name="wdob_no_cod">
						<option value=""><?php esc_html_e( '— No change —', '5pixel-cod-for-woocommerce' ); ?></option>
						<option value="off"><?php esc_html_e( 'Without cash on delivery', '5pixel-cod-for-woocommerce' ); ?></option>
						<option value="on"><?php esc_html_e( 'Allow cash on delivery', '5pixel-cod-for-woocommerce' ); ?></option>
					</select>
				</span>
			</label>
		</div>
		<?php
	}

	/**
	 * Save the bulk edit (WordPress checked the bulk-posts nonce).
	 *
	 * @param WC_Product $product Product.
	 */
	public static function bulk_save( $product ) {
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-posts' ) ) {
			return;
		}
		$value = isset( $_REQUEST['wdob_no_cod'] ) ? sanitize_key( wp_unslash( $_REQUEST['wdob_no_cod'] ) ) : '';
		if ( ! $product instanceof WC_Product || '' === $value || ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		if ( 'off' === $value ) {
			$product->update_meta_data( self::META, 'yes' );
		} elseif ( 'on' === $value ) {
			$product->delete_meta_data( self::META );
		}
		$product->save();
	}

	/**
	 * Number of products with cash on delivery off.
	 */
	public static function count_off() {
		$query = new WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => 'yes', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return (int) $query->found_posts;
	}
}
