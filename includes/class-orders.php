<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * An order's location: the "Location" box on the order screen (changing it moves
 * the order's stock), and the location filter on the orders list.
 */
class Orders {

    const META = '_patchwork_location';
    /** Where an order with no location had its stock taken from (it still counts as not assigned). */
    const META_TAKEN = '_patchwork_location_taken';
    /** The orders list filter value for orders with no location. */
    const NONE = 'none';

    public static function init(): void {
        add_action( 'add_meta_boxes', [ __CLASS__, 'add_meta_box' ], 20 );
        add_action( 'woocommerce_process_shop_order_meta', [ __CLASS__, 'save_meta_box' ], 50 );

        // Orders list filter: HPOS…
        add_action( 'woocommerce_order_list_table_restrict_manage_orders', [ __CLASS__, 'filter_dropdown' ], 20 );
        add_filter( 'woocommerce_order_list_table_prepare_items_query_args', [ __CLASS__, 'filter_hpos' ] );
        // …and classic (posts) order storage.
        add_action( 'restrict_manage_posts', function( $post_type ) {
            if ( $post_type === 'shop_order' ) self::filter_dropdown();
        }, 20 );
        add_action( 'pre_get_posts', [ __CLASS__, 'filter_posts' ] );

        // All of an unassigned order's stock is back: forget where it came from, so if it's
        // taken again it comes from the default location of that day.
        add_action( 'woocommerce_restore_order_stock', [ __CLASS__, 'forget_taken' ], 5 );
    }

    // ─── Reading and changing ─────────────────────────────────────────────────

    /** The order's own location (0 if none was set). */
    public static function get( $order ): int {
        $order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
        if ( ! $order ) return 0;
        $id = (int) $order->get_meta( self::META );
        return Locations::exists( $id ) ? $id : 0;
    }

    /** Where the stock of an order with no location was taken from (0 if none was taken yet). */
    public static function taken( $order ): int {
        $order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
        if ( ! $order ) return 0;
        $id = (int) $order->get_meta( self::META_TAKEN );
        return Locations::exists( $id ) ? $id : 0;
    }

    /**
     * The location stock comes from for this order: its own; with none, where its stock was
     * taken from; otherwise the default.
     */
    public static function location_of( $order ): int {
        return self::get( $order ) ?: ( self::taken( $order ) ?: Locations::default_id() );
    }

    /** Stock was taken for an order at $location: remember it, if the order has no location of its own. */
    public static function remember_taken( int $order_id, int $location ): void {
        $order = wc_get_order( $order_id );
        if ( ! $order || self::get( $order ) || self::taken( $order ) ) return;
        $order->update_meta_data( self::META_TAKEN, $location );
        $order->save_meta_data();
    }

    public static function forget_taken( $order ): void {
        $order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
        if ( ! $order || self::get( $order ) || ! $order->get_meta( self::META_TAKEN ) ) return;
        $order->delete_meta_data( self::META_TAKEN );
        $order->save_meta_data();
    }

    /** An order meta value straight from the database, not from a cached order object. */
    private static function stored_meta( int $order_id, string $key ): int {
        global $wpdb;
        $hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ( $hpos ) {
            return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT meta_value FROM %i WHERE order_id = %d AND meta_key = %s ORDER BY id DESC LIMIT 1', $wpdb->prefix . 'wc_orders_meta', $order_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1", $order_id, $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /** location_of(), read from the database (used under the lock in change()). */
    private static function stored_location_of( int $order_id ): int {
        foreach ( [ self::META, self::META_TAKEN ] as $key ) {
            $id = self::stored_meta( $order_id, $key );
            if ( $id && Locations::exists( $id ) ) return $id;
        }
        return Locations::default_id();
    }

    /**
     * Set an order's location. If stock was already taken for the order, those units
     * move from the old location to the new one (WooCommerce's total doesn't change).
     * Returns how many units moved.
     */
    public static function change( \WC_Order $order, int $to, bool $save = true ): int {
        if ( ! Locations::exists( $to ) ) return 0;
        global $wpdb;
        // One change of this order at a time: two saves at the same moment can't both move the stock.
        $lock = 'pwl_order_' . $order->get_id();
        $got  = $order->get_id() ? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) : 0; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        try {
            return self::change_locked( $order, $to, $save );
        } finally {
            if ( $got ) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    private static function change_locked( \WC_Order $order, int $to, bool $save ): int {
        // Read where the stock is now from the database: another request may just have moved it.
        $from = $order->get_id() ? self::stored_location_of( $order->get_id() ) : self::location_of( $order );
        $order->update_meta_data( self::META, $to );
        $order->delete_meta_data( self::META_TAKEN );
        if ( $save ) {
            $order->save();
            self::drop_stale_rows( $order );
        }
        if ( $from === $to || ! $from ) return 0;

        $moved = 0;
        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) continue;
            $taken   = (int) $item->get_meta( '_reduced_stock', true );
            $product = $item->get_product();
            if ( $taken === 0 || ! $product || ! $product->managing_stock() ) continue;
            $holder = Stock::stock_holder( $product );
            if ( ! Stock::is_managed( $holder ) ) continue;
            Stock::adjust( $holder, $from, $taken );
            Stock::adjust( $holder, $to, -$taken );
            $moved += $taken;
        }

        if ( $moved ) {
            $note = sprintf(
                /* translators: 1: number of units, 2: old location, 3: new location */
                _n( 'Location changed: %1$d unit of stock moved from %2$s to %3$s.', 'Location changed: %1$d units of stock moved from %2$s to %3$s.', $moved, 'patchwork-locations' ),
                $moved, Locations::name( $from ), Locations::name( $to )
            );
            $short = self::shortfalls( $order )[ $to ] ?? 0;
            if ( $short ) {
                $note .= ' ' . sprintf(
                    /* translators: 1: location, 2: number of units */
                    _n( '%1$s didn\'t have enough: %2$d unit short.', '%1$s didn\'t have enough: %2$d units short.', $short, 'patchwork-locations' ),
                    Locations::name( $to ), $short
                );
            }
            $order->add_order_note( $note );
        }
        do_action( 'patchwork_locations_order_location_changed', $order, $from, $to, $moved );
        return $moved;
    }

    /**
     * Another request may have saved this order's location after $order was loaded (before
     * the lock), as a row $order doesn't know about. Keep only the row $order just saved.
     */
    private static function drop_stale_rows( \WC_Order $order ): void {
        $keep = [];
        foreach ( $order->get_meta_data() as $meta ) {
            if ( in_array( $meta->key, [ self::META, self::META_TAKEN ], true ) && $meta->id ) $keep[] = (int) $meta->id;
        }
        $store = $order->get_data_store();
        $stale = false;
        foreach ( (array) $store->read_meta( $order ) as $row ) {
            if ( ! in_array( $row->meta_key, [ self::META, self::META_TAKEN ], true ) || in_array( (int) $row->meta_id, $keep, true ) ) continue;
            $store->delete_meta( $order, (object) [ 'id' => (int) $row->meta_id, 'key' => $row->meta_key ] );
            $stale = true;
        }
        if ( $stale ) {
            $order->read_meta_data( true ); // nothing unsaved is left: it was just saved
            clean_post_cache( $order->get_id() );
        }
    }

    /**
     * How many units each location is short of for this order: [ location_id => units ].
     * At the order's own location, stock already taken for it counts as there.
     */
    public static function shortfalls( \WC_Order $order ): array {
        $here    = self::location_of( $order );
        $reduced = (bool) $order->get_data_store()->get_stock_reduced( $order->get_id() );
        $out     = array_fill_keys( array_keys( Locations::all() ), 0 );
        foreach ( $order->get_items() as $item ) {
            if ( ! $item instanceof \WC_Order_Item_Product ) continue;
            $product = $item->get_product();
            if ( ! $product || ! $product->managing_stock() ) continue;
            $holder = Stock::stock_holder( $product );
            if ( ! Stock::is_managed( $holder ) ) continue;
            $taken = (int) $item->get_meta( '_reduced_stock', true );
            $need  = $reduced || $taken ? $taken : (int) $item->get_quantity();
            if ( $need <= 0 ) continue;
            foreach ( $out as $loc => $short ) {
                $have         = Stock::get( $holder, $loc ) + ( $loc === $here ? $taken : 0 );
                $out[ $loc ] += max( 0, $need - $have );
            }
        }
        return array_filter( $out );
    }

    // ─── Order screen ─────────────────────────────────────────────────────────

    private static function order_screen(): string {
        $hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        return $hpos ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
    }

    /** Patchwork Core 0.6+ has the shared Patchwork box and bar: the location goes there instead of a box of its own. */
    public static function in_shared_box(): bool {
        return method_exists( \Patchwork\Core\Module::class, 'order_bar' );
    }

    public static function add_meta_box(): void {
        if ( ! Locations::all() || self::in_shared_box() ) return;
        add_meta_box( 'patchwork-locations-order', __( 'Location', 'patchwork-locations' ), [ __CLASS__, 'render_meta_box' ], self::order_screen(), 'side', 'high' );
    }

    public static function render_meta_box( $post_or_order ): void {
        $order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
        if ( ! $order ) return;
        echo self::box_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in box_html()
    }

    /** The location and the picker that changes it (saved with the order). */
    public static function box_html( \WC_Order $order ): string {
        if ( ! Locations::all() ) return '';
        $own     = self::get( $order );
        $current = self::location_of( $order );
        $out     = wp_nonce_field( 'patchwork_locations_order', 'patchwork_locations_order_nonce', true, false );
        // What this page showed: saving changes the location only if you changed it, so a page
        // left open can't move back an order someone else has moved since.
        $out    .= '<input type="hidden" name="patchwork_location_shown" value="' . (int) $own . '">';
        if ( $own && ( $dot = Locations::dot( $current ) ) ) $out .= '<p style="margin:0 0 .5em">' . $dot . '<strong>' . esc_html( Locations::name( $current ) ) . '</strong></p>';
        $out .= '<select name="patchwork_location" style="width:100%" aria-label="' . esc_attr__( 'Location', 'patchwork-locations' ) . '">';
        if ( ! $own ) $out .= '<option value="" selected>' . esc_html__( 'Not assigned: choose a location', 'patchwork-locations' ) . '</option>';
        $short = self::shortfalls( $order );
        foreach ( Locations::all() as $id => $name ) {
            // Where this order wouldn't have enough, say so in the choice itself.
            $label = empty( $short[ $id ] ) || ( $own && $id === $current ) ? $name : sprintf(
                /* translators: 1: location, 2: number of units */
                __( '%1$s (%2$d short)', 'patchwork-locations' ), $name, $short[ $id ]
            );
            $out .= sprintf( '<option value="%d"%s>%s</option>', (int) $id, $own ? selected( $current, $id, false ) : '', esc_html( $label ) );
        }
        $out .= '</select>';
        if ( ! empty( $short[ $current ] ) ) {
            $out .= '<p class="description" style="color:#b32d2e">' . esc_html( sprintf(
                /* translators: 1: location, 2: number of units */
                _n( 'Not enough stock at %1$s: %2$d unit short.', 'Not enough stock at %1$s: %2$d units short.', $short[ $current ], 'patchwork-locations' ),
                Locations::name( $current ), $short[ $current ]
            ) ) . '</p>';
        }
        if ( ! $own ) {
            $out .= '<p class="description">' . esc_html( sprintf(
                /* translators: %s: location */
                __( 'Not assigned yet. Its stock is taken from %s until you choose a location.', 'patchwork-locations' ),
                Locations::name( $current )
            ) ) . '</p>';
        } elseif ( $order->get_data_store()->get_stock_reduced( $order->get_id() ) ) {
            $out .= '<p class="description">' . esc_html__( 'Stock has been taken for this order. Changing the location moves it to the new location.', 'patchwork-locations' ) . '</p>';
        }
        return $out;
    }

    /**
     * Under a product on the order screen: its stock at each location, with this order's
     * location first and in bold, e.g. "City Store 4 · Northside 2 · Warehouse 0".
     */
    public static function item_html( \WC_Order_Item_Product $item, \WC_Order $order ): string {
        $product = $item->get_product();
        if ( ! $product || ! $product->managing_stock() || count( Locations::all() ) < 2 ) return '';
        $holder = Stock::stock_holder( $product );
        if ( ! Stock::is_managed( $holder ) ) {
            return '<span>' . esc_html__( 'Stock per location: not in a location yet', 'patchwork-locations' ) . '</span>';
        }
        $here  = self::location_of( $order );
        $stock = Stock::all( $holder );
        $parts = [];
        foreach ( [ $here => $stock[ $here ] ?? 0 ] + $stock as $id => $qty ) {
            $label = Locations::dot( (int) $id ) . esc_html( Locations::name( (int) $id ) . ' ' . wc_stock_amount( $qty ) );
            $parts[ $id ] = (int) $id === (int) $here ? '<strong>' . $label . '</strong>' : $label;
        }
        return '<span>' . implode( ' · ', $parts ) . '</span>';
    }

    public static function save_meta_box( $order_id ): void {
        if ( ! isset( $_POST['patchwork_locations_order_nonce'], $_POST['patchwork_location'] ) ) return;
        if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['patchwork_locations_order_nonce'] ) ), 'patchwork_locations_order' ) ) return;
        $order = wc_get_order( $order_id );
        if ( ! $order || ! current_user_can( 'edit_shop_orders' ) ) return;
        $to = absint( $_POST['patchwork_location'] );
        if ( isset( $_POST['patchwork_location_shown'] ) && absint( $_POST['patchwork_location_shown'] ) === $to ) return; // not changed on this page
        if ( $to && $to !== self::get( $order ) ) self::change( $order, $to );
    }

    // ─── Orders list filter ───────────────────────────────────────────────────

    public static function filter_dropdown(): void {
        $all = Locations::all();
        if ( count( $all ) < 2 ) return;
        $current = absint( $_GET['patchwork_location'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $raw     = sanitize_key( wp_unslash( $_GET['patchwork_location'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        echo '<select name="patchwork_location"><option value="">' . esc_html__( 'All locations', 'patchwork-locations' ) . '</option>';
        printf( '<option value="%s"%s>%s</option>', esc_attr( self::NONE ), selected( $raw, self::NONE, false ), esc_html__( 'Not assigned', 'patchwork-locations' ) );
        foreach ( $all as $id => $name ) {
            printf( '<option value="%d"%s>%s</option>', (int) $id, selected( $current, $id, false ), esc_html( $name ) );
        }
        echo '</select>';
    }

    /** Orders "at" a location: set to it, or (for the default location) with no location set. */
    private static function meta_query( int $id ): array {
        $clause = [ [ 'key' => self::META, 'value' => (string) $id ] ];
        if ( $id === Locations::default_id() ) {
            $clause[] = [ 'key' => self::META, 'compare' => 'NOT EXISTS' ];
            $clause['relation'] = 'OR';
        }
        return $clause;
    }

    /** The orders list filter's clause, or null: a location, or NONE (orders with no location). */
    private static function filter_clause(): ?array {
        $raw = sanitize_key( wp_unslash( $_GET['patchwork_location'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( $raw === self::NONE ) return [ [ 'key' => self::META, 'compare' => 'NOT EXISTS' ] ];
        $id = absint( $raw );
        return $id && Locations::exists( $id ) ? self::meta_query( $id ) : null;
    }

    public static function filter_hpos( array $args ): array {
        $clause = self::filter_clause();
        if ( ! $clause ) return $args;
        $args['meta_query']   = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : []; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only when filtering the orders list by location
        $args['meta_query'][] = $clause;
        return $args;
    }

    public static function filter_posts( \WP_Query $query ): void {
        if ( ! is_admin() || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'shop_order' ) return;
        $clause = self::filter_clause();
        if ( ! $clause ) return;
        $mq   = (array) $query->get( 'meta_query' );
        $mq[] = $clause;
        $query->set( 'meta_query', $mq );
    }
}
