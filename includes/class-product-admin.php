<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Stock per location on the product screen (simple products, variable products
 * that manage stock for all variations, and each variation that manages its own),
 * and per-location figures in the products list's Stock column.
 *
 * Saving a product applies only what was changed on the page: each location moves by
 * (posted - the figure it showed when the page was opened), and WooCommerce's stock is
 * set to the locations' total. So a page left open while orders come in, or while an
 * order moves between locations, can't put that stock back. Saving one that isn't split
 * by location yet, with every location field empty, puts its stock in the default location.
 */
class Product_Admin {

    public static function init(): void {
        add_action( 'woocommerce_product_options_stock_fields', [ __CLASS__, 'product_fields' ] );
        add_action( 'woocommerce_admin_process_product_object', [ __CLASS__, 'save_product' ], 20 );

        add_action( 'woocommerce_variation_options_inventory', [ __CLASS__, 'variation_fields' ], 20, 3 );
        add_action( 'woocommerce_admin_process_variation_object', [ __CLASS__, 'save_variation' ], 20, 2 );

        add_filter( 'woocommerce_admin_stock_html', [ __CLASS__, 'list_stock' ], 10, 2 );

        add_action( 'admin_enqueue_scripts', function( $hook ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) || ! $screen || $screen->post_type !== 'product' ) return;
            wp_enqueue_script( 'patchwork-locations-admin', PATCHWORK_LOCATIONS_URL . 'assets/admin.js', [ 'jquery' ], PATCHWORK_LOCATIONS_VERSION . '.' . filemtime( PATCHWORK_LOCATIONS_DIR . 'assets/admin.js' ), true );
        } );
    }

    // ─── Fields ───────────────────────────────────────────────────────────────

    private static function fields_html( int $product_id, string $name, string $original_name, string $id_prefix ): void {
        $locations = Locations::all();
        if ( ! $locations ) {
            echo '<p class="form-field"><span class="description">';
            printf(
                /* translators: %s: link to add a location */
                esc_html__( 'Add a location to keep stock per location: %s', 'patchwork-locations' ),
                '<a href="' . esc_url( admin_url( 'post-new.php?post_type=' . Locations::POST_TYPE ) ) . '">' . esc_html__( 'Add location', 'patchwork-locations' ) . '</a>'
            );
            echo '</span></p>';
            return;
        }
        $managed = $product_id && Stock::is_managed( $product_id );
        printf( '<div class="patchwork-location-stock" data-managed="%d">', $managed ? 1 : 0 );
        echo '<p class="form-field"><strong>' . esc_html__( 'Stock per location', 'patchwork-locations' ) . '</strong><br><span class="description">';
        echo $managed
            ? esc_html__( 'The stock quantity above is the total of these. Orders take stock from their own location.', 'patchwork-locations' )
            : esc_html__( 'Not in a location yet. Enter how many are at each location, or leave these empty and all of it goes to the default location when you save.', 'patchwork-locations' );
        echo '</span></p>';
        foreach ( $locations as $id => $label ) {
            printf(
                '<p class="form-field"><label for="%1$s">%2$s</label><input type="number" step="1" class="short" id="%1$s" name="%3$s[%4$d]" value="%5$s" placeholder="0"></p>',
                esc_attr( $id_prefix . $id ),
                wp_kses_post( Locations::dot( $id ) ) . esc_html( $label ),
                esc_attr( $name ),
                (int) $id,
                $managed ? esc_attr( (string) Stock::get( $product_id, $id ) ) : ''
            );
            // What this location had when the page was opened: saving applies only the difference.
            if ( $managed ) printf( '<input type="hidden" name="%1$s[%2$d]" value="%3$d">', esc_attr( $original_name ), (int) $id, (int) Stock::get( $product_id, $id ) );
        }
        echo '</div>';
    }

    public static function product_fields(): void {
        global $product_object;
        $id = $product_object instanceof \WC_Product ? $product_object->get_id() : 0;
        wp_nonce_field( 'patchwork_locations_stock', 'patchwork_locations_stock_nonce' );
        self::fields_html( $id, 'patchwork_location_stock', 'patchwork_location_stock_original', 'patchwork-location-stock-' );
    }

    public static function variation_fields( $loop, $variation_data, $variation ): void {
        echo '<div style="clear:both">';
        self::fields_html( (int) $variation->ID, 'patchwork_variation_location_stock[' . (int) $loop . ']', 'patchwork_variation_location_stock_original[' . (int) $loop . ']', 'patchwork-variation-location-stock-' . (int) $loop . '-' );
        echo '</div>';
    }

    // ─── Saving ───────────────────────────────────────────────────────────────

    /** Posted per-location quantities, or null when every field was left empty. */
    private static function posted( $raw ): ?array {
        if ( ! is_array( $raw ) ) return null;
        $out = [];
        $any = false;
        foreach ( array_keys( Locations::all() ) as $id ) {
            $v = isset( $raw[ $id ] ) ? trim( (string) wp_unslash( $raw[ $id ] ) ) : '';
            if ( $v !== '' ) $any = true;
            $out[ $id ] = (int) wc_stock_amount( $v === '' ? 0 : $v );
        }
        return $any ? $out : null;
    }

    /**
     * Apply the posted quantities to $product (not yet saved): locations, then the total.
     * $original_raw: each location's figure when the page was opened (products already split by location).
     * $original_total: WooCommerce's stock when the page was opened (its own _original_stock field).
     */
    private static function apply( \WC_Product $product, $raw, $original_raw = null, $original_total = null ): void {
        if ( ! $product->get_id() || ! $product->get_manage_stock() || ! Locations::all() ) return;
        $qty = self::posted( $raw );
        if ( $qty === null ) {
            if ( ! Stock::is_managed( $product->get_id() ) ) {
                Stock::start_managing( $product->get_id(), (int) wc_stock_amount( $product->get_stock_quantity() ) );
            }
            return; // managed and empty can't happen (the fields are filled in); leave as is
        }
        $original = Stock::is_managed( $product->get_id() ) ? self::posted( $original_raw ) : null;
        if ( $original === null ) {
            // Not split by location yet (or a page from before 1.0.4, without the original figures): take the figures as
            // posted, plus whatever orders changed since the page was opened, at the default location.
            $since = self::changed_since( $product->get_id(), $original_total );
            $default = Locations::default_id();
            if ( $since && isset( $qty[ $default ] ) ) $qty[ $default ] += $since;
            Stock::set_all( $product->get_id(), $qty );
            $product->set_stock_quantity( array_sum( $qty ) );
            return;
        }
        // Only what was changed on the page, so orders and location moves since it was opened are kept.
        foreach ( $qty as $location => $n ) {
            Stock::adjust( $product->get_id(), $location, $n - ( $original[ $location ] ?? 0 ) );
        }
        $product->set_stock_quantity( Stock::sum( $product->get_id() ) );
    }

    /** How much WooCommerce's stock changed since the page was opened (0 if the page didn't say). */
    private static function changed_since( int $product_id, $original_total ): int {
        if ( $original_total === null || ! is_numeric( wp_unslash( $original_total ) ) ) return 0;
        global $wpdb;
        $now = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock'", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return $now === null ? 0 : (int) wc_stock_amount( $now ) - (int) wc_stock_amount( wp_unslash( $original_total ) );
    }

    public static function save_product( \WC_Product $product ): void {
        if ( ! isset( $_POST['patchwork_locations_stock_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['patchwork_locations_stock_nonce'] ) ), 'patchwork_locations_stock' ) ) return;
        if ( $product->is_type( 'variable' ) && ! $product->get_manage_stock() ) return;
        self::apply( $product, $_POST['patchwork_location_stock'] ?? null, $_POST['patchwork_location_stock_original'] ?? null, $_POST['_original_stock'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised in posted()
    }

    public static function save_variation( $variation, $i ): void {
        // Variations are saved over AJAX; WooCommerce checks its own nonce (save-variations) before this runs.
        if ( ! $variation instanceof \WC_Product_Variation || ! current_user_can( 'edit_products' ) ) return;
        if ( $variation->get_manage_stock() !== true ) return; // 'parent' or false: stock lives on the parent
        $raw = $_POST['patchwork_variation_location_stock'][ $i ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $original = $_POST['patchwork_variation_location_stock_original'][ $i ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $original_total = $_POST['variable_original_stock'][ $i ] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        self::apply( $variation, $raw, $original, $original_total );
    }

    // ─── Products list ────────────────────────────────────────────────────────

    public static function list_stock( $html, $product ) {
        if ( ! $product instanceof \WC_Product || ! $product->managing_stock() || count( Locations::all() ) < 2 ) return $html;
        $id = Stock::stock_holder( $product );
        if ( ! Stock::is_managed( $id ) ) return $html;
        $parts = [];
        foreach ( Stock::all( $id ) as $loc => $qty ) {
            $parts[] = Locations::dot( $loc ) . esc_html( Locations::name( $loc ) ) . ": " . (int) $qty;
        }
        return $html . '<br><small class="patchwork-location-list">' . implode( ' · ', $parts ) . '</small>';
    }
}
