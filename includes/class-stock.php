<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Stock per location.
 *
 * The rule: for a product that's split by location, the locations always add up
 * to WooCommerce's own stock figure. WooCommerce keeps changing that figure
 * itself (payment, cancellation, refunds, item edits, imports); every change it
 * makes is applied to one location. Most changes go through WooCommerce's stock query,
 * with their exact amount; Quick Edit, the REST API and the CSV importer save the new
 * figure with the product instead, and the difference is applied the same way:
 *
 *  - the location of the order being processed, when there is one. WooCommerce
 *    fires an order-specific filter just before each of its stock changes, and
 *    that order is remembered while the change happens;
 *  - otherwise the default location.
 *
 * This is tied to real changes of WooCommerce's stock, not to order lines, on
 * purpose: Patchwork Split moves "units taken from stock" between orders without
 * changing the stock, and line-based tracking would count those twice.
 */
class Stock {

    const META_MANAGED = '_patchwork_locations_managed';
    const META_PREFIX  = '_patchwork_location_stock_';

    /** The order whose stock change is in progress: [ 'order' => int, 'once' => bool ] or null. */
    private static $context = null;

    public static function init(): void {
        $last = PHP_INT_MAX; // run after other filters, so the value seen is the final one

        add_filter( 'woocommerce_can_reduce_order_stock', [ __CLASS__, 'context_from_filter' ], $last, 2 );
        add_action( 'woocommerce_reduce_order_stock', [ __CLASS__, 'clear_context' ], 1 );

        add_filter( 'woocommerce_can_restore_order_stock', [ __CLASS__, 'context_from_filter' ], $last, 2 );
        add_action( 'woocommerce_restore_order_stock', [ __CLASS__, 'clear_context' ], 1 );

        add_filter( 'woocommerce_can_restock_refunded_items', [ __CLASS__, 'context_from_filter' ], $last, 2 );
        add_action( 'woocommerce_order_refunded', [ __CLASS__, 'clear_context' ], 1 );
        add_action( 'woocommerce_refund_created', [ __CLASS__, 'clear_context' ], 1 );

        add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', function( $prevent, $item ) {
            if ( ! $prevent && $item instanceof \WC_Order_Item_Product && $item->get_order_id() ) {
                self::set_context( $item->get_order_id(), true );
            }
            return $prevent;
        }, $last, 2 );

        // Orders, refunds, item edits, bulk edit: WooCommerce's stock query, with its exact amount.
        add_filter( 'woocommerce_update_product_stock_query', [ __CLASS__, 'on_stock_query' ], $last, 4 );
        // Quick Edit, the REST API, the CSV importer: set_stock_quantity() and save(), which
        // writes the figure without the stock query.
        add_action( 'woocommerce_product_object_updated_props', [ __CLASS__, 'on_saved_props' ], $last, 2 );
    }

    // ─── Order context ────────────────────────────────────────────────────────

    public static function context_from_filter( $allowed, $order ) {
        if ( $allowed && $order instanceof \WC_Order ) self::set_context( $order->get_id() );
        return $allowed;
    }

    /** Remember which order the next stock changes belong to. $once: only the next change. */
    public static function set_context( int $order_id, bool $once = false ): void {
        self::$context = $order_id > 0 ? [ 'order' => $order_id, 'once' => $once ] : null;
    }

    public static function clear_context(): void {
        self::$context = null;
    }

    public static function context_order_id(): int {
        return self::$context['order'] ?? 0;
    }

    // ─── Reading ──────────────────────────────────────────────────────────────

    /** Is this product's stock split by location? ($product_id: the product that holds the stock.) */
    public static function is_managed( int $product_id ): bool {
        return get_post_meta( $product_id, self::META_MANAGED, true ) === 'yes';
    }

    public static function get( int $product_id, int $location_id ): int {
        return (int) get_post_meta( $product_id, self::META_PREFIX . $location_id, true );
    }

    /** [ location_id => qty ] for every location. */
    public static function all( int $product_id ): array {
        $out = [];
        foreach ( array_keys( Locations::all() ) as $id ) $out[ $id ] = self::get( $product_id, $id );
        return $out;
    }

    /** The locations' total, read straight from the database (no cache), over current locations. */
    public static function sum( int $product_id ): int {
        $ids = array_keys( Locations::all() );
        if ( ! $ids ) return 0;
        global $wpdb;
        $keys = array_map( function( $id ) { return self::META_PREFIX . $id; }, $ids );
        $in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        return (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT COALESCE( SUM( CAST(meta_value AS SIGNED) ), 0 ) FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ($in)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            array_merge( [ $product_id ], $keys )
        ) );
    }

    /** The product whose stock WooCommerce actually changes (a variation may use its parent's). */
    public static function stock_holder( \WC_Product $product ): int {
        return (int) $product->get_stock_managed_by_id();
    }

    // ─── Writing ──────────────────────────────────────────────────────────────

    /**
     * Change one location's quantity by $delta, in one SQL statement so two orders
     * at the same moment can't overwrite each other.
     */
    public static function adjust( int $product_id, int $location_id, int $delta ): void {
        if ( $delta === 0 || $product_id <= 0 || $location_id <= 0 ) return;
        global $wpdb;
        $key     = self::META_PREFIX . $location_id;
        $updated = $wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "UPDATE {$wpdb->postmeta} SET meta_value = CAST(meta_value AS SIGNED) + %d WHERE post_id = %d AND meta_key = %s",
            $delta, $product_id, $key
        ) );
        if ( ! $updated ) add_post_meta( $product_id, $key, $delta, true );
        wp_cache_delete( $product_id, 'post_meta' );

        do_action( 'patchwork_locations_stock_adjusted', $product_id, $location_id, $delta );
    }

    /** Set every location's quantity at once and mark the product as split by location. */
    public static function set_all( int $product_id, array $quantities ): void {
        foreach ( array_keys( Locations::all() ) as $id ) {
            update_post_meta( $product_id, self::META_PREFIX . $id, (int) ( $quantities[ $id ] ?? 0 ) );
        }
        update_post_meta( $product_id, self::META_MANAGED, 'yes' );
    }

    /** Put a product's current WooCommerce stock into one location (every other location 0). */
    public static function start_managing( int $product_id, int $stock, int $location_id = 0 ): void {
        $location_id = $location_id ?: Locations::default_id();
        if ( ! $location_id ) return;
        $qty = array_fill_keys( array_keys( Locations::all() ), 0 );
        $qty[ $location_id ] = $stock;
        self::set_all( $product_id, $qty );
    }

    // ─── Keeping the rule ─────────────────────────────────────────────────────

    /**
     * WooCommerce is about to change a product's stock with $sql. Apply the same
     * change to one location: the order's location, or the default location.
     *
     *  - "increase" / "decrease" (orders, refunds, item edits): the exact amount in
     *    WooCommerce's own statement ("meta_value = meta_value -1"). Each order applies
     *    exactly its own change, so orders at the same moment can't double-count.
     *  - "set" (product screen, imports, the REST API): the locations are brought to
     *    the new total. The product screen sets the locations first, so this is 0 there.
     */
    public static function on_stock_query( $sql, $product_id, $new_stock, $operation ) {
        $product_id = (int) $product_id;
        if ( $product_id <= 0 || ! self::is_managed( $product_id ) ) return $sql;

        if ( $operation !== 'set' && preg_match( '/meta_value\s*=\s*meta_value\s*([+-])\s*([0-9.]+)/', (string) $sql, $m ) ) {
            $delta = (int) round( ( $m[1] === '-' ? -1 : 1 ) * (float) $m[2] );
        } else {
            $delta = (int) wc_stock_amount( $new_stock ) - self::sum( $product_id );
        }
        if ( $delta !== 0 ) {
            $order_id = self::context_order_id();
            $location = $order_id ? Orders::location_of( $order_id ) : Locations::default_id();
            if ( $location ) {
                self::adjust( $product_id, $location, $delta );
                // An order with no location: remember where its stock came from, so changing
                // the default location later doesn't change where it's given back to.
                if ( $order_id && $delta < 0 ) Orders::remember_taken( $order_id, $location );
            }
        }
        if ( ! empty( self::$context['once'] ) ) self::clear_context();
        return $sql;
    }

    /**
     * A product was saved with a new stock figure (Quick Edit, the REST API, the CSV importer,
     * any set_stock_quantity() + save()). Bring the locations to the new total: the difference
     * goes to the default location. The product screen sets the locations first, so it's 0 there.
     */
    public static function on_saved_props( $product, $props ): void {
        if ( ! $product instanceof \WC_Product || ! in_array( 'stock_quantity', (array) $props, true ) ) return;
        $id = (int) $product->get_id();
        if ( $id <= 0 || ! $product->get_manage_stock() || ! self::is_managed( $id ) ) return;
        $delta = (int) wc_stock_amount( $product->get_stock_quantity() ) - self::sum( $id );
        $location = Locations::default_id();
        if ( $delta !== 0 && $location ) self::adjust( $id, $location, $delta );
    }

    /** Products/variations that manage stock but aren't split by location yet. */
    public static function unmanaged_ids( int $limit = 0 ): array {
        global $wpdb;
        $sql = "SELECT p.ID FROM {$wpdb->posts} p
                  JOIN {$wpdb->postmeta} ms ON ms.post_id = p.ID AND ms.meta_key = '_manage_stock' AND ms.meta_value = 'yes'
             LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
                 WHERE p.post_type IN ( 'product', 'product_variation' )
                   AND p.post_status NOT IN ( 'trash', 'auto-draft' )
                   AND ( m.meta_value IS NULL OR m.meta_value <> 'yes' )
              ORDER BY p.ID";
        $sql = $wpdb->prepare( $sql, self::META_MANAGED ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( $limit > 0 ) $sql .= ' LIMIT ' . (int) $limit;
        return array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /** Split every not-yet-split product by location, with its stock in the default location. Returns how many. */
    public static function assign_all_to_default(): int {
        $location = Locations::default_id();
        if ( ! $location ) return 0;
        $count = 0;
        foreach ( self::unmanaged_ids() as $id ) {
            $stock = (int) wc_stock_amount( get_post_meta( $id, '_stock', true ) );
            self::start_managing( $id, $stock, $location );
            $count++;
        }
        return $count;
    }

    /** How many products and variations are split by location. */
    public static function count_managed(): int {
        global $wpdb;
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = 'yes'", self::META_MANAGED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
}
