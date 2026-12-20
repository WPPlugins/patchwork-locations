<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Locations: a private post type (name, address, "customers can choose it at
 * checkout"), edited under the Patchwork menu, plus the lookups everything else uses.
 */
class Locations {

    const POST_TYPE   = 'patchwork_location';
    const META_ADDR   = '_patchwork_location_address';
    const META_PICKUP = '_patchwork_location_pickup';
    const META_COLOR  = '_patchwork_location_color';
    const OPT_DEFAULT = 'patchwork_locations_default';

    private static $cache = null;

    public static function init(): void {
        add_action( 'init', [ __CLASS__, 'register_post_type' ], 5 );
        add_action( 'add_meta_boxes_' . self::POST_TYPE, [ __CLASS__, 'add_meta_box' ] );
        add_action( 'save_post_' . self::POST_TYPE, [ __CLASS__, 'save' ], 10, 2 );
        add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', [ __CLASS__, 'columns' ] );
        add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', [ __CLASS__, 'column' ], 10, 2 );
        add_filter( 'enter_title_here', function( $text, $post ) {
            return $post->post_type === self::POST_TYPE ? __( 'Location name, e.g. City store', 'patchwork-locations' ) : $text;
        }, 10, 2 );
        // Location screens sit under Patchwork → Locations in the menu.
        add_filter( 'parent_file', function( $file ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            return $screen && $screen->post_type === self::POST_TYPE ? 'patchwork' : $file;
        } );
        add_filter( 'submenu_file', function( $file ) {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            return $screen && $screen->post_type === self::POST_TYPE ? 'patchwork-locations' : $file;
        } );
        add_action( 'admin_enqueue_scripts', function() {
            $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
            if ( $screen && ( $screen->post_type === self::POST_TYPE || strpos( (string) $screen->id, 'patchwork-locations' ) !== false ) ) {
                self::enqueue_color_picker();
            }
        } );
        add_action( 'wp_trash_post', [ __CLASS__, 'before_remove' ] );
        add_action( 'before_delete_post', [ __CLASS__, 'before_remove' ] );
        foreach ( [ 'save_post_' . self::POST_TYPE, 'deleted_post', 'trashed_post', 'untrashed_post' ] as $hook ) {
            add_action( $hook, function() { self::$cache = null; } );
        }
    }

    public static function register_post_type(): void {
        if ( post_type_exists( self::POST_TYPE ) ) return;
        register_post_type( self::POST_TYPE, [
            'labels' => [
                'name'               => __( 'Locations', 'patchwork-locations' ),
                'singular_name'      => __( 'Location', 'patchwork-locations' ),
                'add_new'            => __( 'Add location', 'patchwork-locations' ),
                'add_new_item'       => __( 'Add location', 'patchwork-locations' ),
                'edit_item'          => __( 'Edit location', 'patchwork-locations' ),
                'new_item'           => __( 'New location', 'patchwork-locations' ),
                'search_items'       => __( 'Search locations', 'patchwork-locations' ),
                'not_found'          => __( 'No locations yet.', 'patchwork-locations' ),
                'not_found_in_trash' => __( 'No locations in the trash.', 'patchwork-locations' ),
                'all_items'          => __( 'Locations', 'patchwork-locations' ),
            ],
            'public'          => false,
            'show_ui'         => true,
            'show_in_menu'    => false, // listed on Patchwork → Locations (the module page) instead
            'show_in_rest'    => false,
            'supports'        => [ 'title', 'page-attributes' ],
            'capability_type' => 'product', // whoever can manage products can manage locations
            'map_meta_cap'    => true,
            'hierarchical'    => false,
        ] );
    }

    // ─── Lookups ──────────────────────────────────────────────────────────────

    /** Published locations: [ id => name ], in menu order. */
    public static function all(): array {
        if ( self::$cache !== null ) return self::$cache;
        $posts = get_posts( [
            'post_type'        => self::POST_TYPE,
            'post_status'      => 'publish',
            'numberposts'      => 200,
            'orderby'          => [ 'menu_order' => 'ASC', 'title' => 'ASC' ],
        ] );
        self::$cache = [];
        foreach ( $posts as $p ) {
            /* translators: %d: location ID */
            self::$cache[ (int) $p->ID ] = $p->post_title !== '' ? $p->post_title : sprintf( __( 'Location #%d', 'patchwork-locations' ), $p->ID );
        }
        return self::$cache;
    }

    /** Locations customers can choose at checkout: [ id => name ]. */
    public static function choosable(): array {
        return array_filter( self::all(), function( $id ) {
            return get_post_meta( $id, self::META_PICKUP, true ) !== 'no';
        }, ARRAY_FILTER_USE_KEY );
    }

    public static function exists( int $id ): bool {
        return $id > 0 && isset( self::all()[ $id ] );
    }

    public static function name( int $id ): string {
        return self::all()[ $id ] ?? '';
    }

    public static function address( int $id ): string {
        return (string) get_post_meta( $id, self::META_ADDR, true );
    }

    // ─── Colours ──────────────────────────────────────────────────────────────

    /** Suggested colours for new locations, in order: distinct and readable as badges. */
    const PALETTE = [ '#2563eb', '#16a34a', '#d97706', '#db2777', '#7c3aed', '#0891b2', '#dc2626', '#4b5563' ];

    /** The location's colour (#rrggbb), or '' when none is set. */
    public static function color( int $id ): string {
        return (string) sanitize_hex_color( (string) get_post_meta( $id, self::META_COLOR, true ) );
    }

    /** Save a colour ('' removes it). */
    public static function set_color( int $id, string $color ): void {
        $hex = sanitize_hex_color( trim( $color ) );
        $hex ? update_post_meta( $id, self::META_COLOR, $hex ) : delete_post_meta( $id, self::META_COLOR );
    }

    /** The first palette colour no location uses yet (for a new location). */
    public static function next_color(): string {
        $used = array_map( [ __CLASS__, 'color' ], array_keys( self::all() ) );
        foreach ( self::PALETTE as $c ) if ( ! in_array( $c, $used, true ) ) return $c;
        return self::PALETTE[ count( $used ) % count( self::PALETTE ) ];
    }

    /** A small coloured dot for the location, or '' when it has no colour. */
    public static function dot( int $id ): string {
        $c = self::color( $id );
        return $c ? '<span class="patchwork-location-dot" aria-hidden="true" style="display:inline-block;width:.7em;height:.7em;border-radius:50%;margin-right:.35em;vertical-align:baseline;background:' . esc_attr( $c ) . '"></span>' : '';
    }

    /** A colour field (the WordPress colour picker once the script runs). */
    public static function color_input( string $name, string $value, string $id = '' ): string {
        return sprintf(
            '<input type="text" class="patchwork-location-color" name="%s"%s value="%s" data-default-color="" maxlength="7" placeholder="#2563eb" style="width:6.5em">',
            esc_attr( $name ), $id ? ' id="' . esc_attr( $id ) . '"' : '', esc_attr( $value )
        );
    }

    public static function enqueue_color_picker(): void {
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_script( 'wp-color-picker' );
        wp_add_inline_script( 'wp-color-picker', 'jQuery(function($){ $(".patchwork-location-color").wpColorPicker(); });' );
    }

    /** The default location: the setting if it's still a location, else the first one, else 0. */
    public static function default_id(): int {
        $id = (int) get_option( self::OPT_DEFAULT, 0 );
        if ( self::exists( $id ) ) return $id;
        $all = self::all();
        return $all ? (int) array_key_first( $all ) : 0;
    }

    /**
     * A location is being trashed or deleted: move the stock it holds into the
     * default location (or the next one, if it is the default), so the locations
     * still add up to WooCommerce's stock.
     */
    public static function before_remove( $post_id ): void {
        $post_id = (int) $post_id;
        if ( get_post_type( $post_id ) !== self::POST_TYPE || get_post_status( $post_id ) !== 'publish' ) return;

        $others = array_diff( array_keys( self::all() ), [ $post_id ] );
        if ( ! $others ) return; // the last location: nothing to move into
        $to = self::default_id() !== $post_id ? self::default_id() : (int) reset( $others );

        global $wpdb;
        $rows = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND CAST(meta_value AS SIGNED) <> 0",
            Stock::META_PREFIX . $post_id
        ) );
        $moved = 0;
        foreach ( $rows as $row ) {
            $qty = (int) $row->meta_value;
            Stock::adjust( (int) $row->post_id, $to, $qty );
            Stock::adjust( (int) $row->post_id, $post_id, -$qty );
            $moved += $qty;
        }
        if ( (int) get_option( self::OPT_DEFAULT ) === $post_id ) update_option( self::OPT_DEFAULT, $to );
        self::$cache = null;

        if ( $rows ) {
            do_action( 'patchwork_locations_location_removed', $post_id, $to, count( $rows ), $moved );
        }
    }

    // ─── Edit screen ──────────────────────────────────────────────────────────

    public static function add_meta_box(): void {
        add_meta_box( 'patchwork-location-details', __( 'Details', 'patchwork-locations' ), [ __CLASS__, 'render_meta_box' ], self::POST_TYPE, 'normal', 'high' );
    }

    public static function render_meta_box( \WP_Post $post ): void {
        wp_nonce_field( 'patchwork_location_save', 'patchwork_location_nonce' );
        $pickup = get_post_meta( $post->ID, self::META_PICKUP, true ) !== 'no';
        ?>
        <p>
            <label for="patchwork-location-address"><strong><?php esc_html_e( 'Address', 'patchwork-locations' ); ?></strong></label><br>
            <textarea id="patchwork-location-address" name="patchwork_location_address" rows="3" class="large-text"><?php echo esc_textarea( self::address( $post->ID ) ); ?></textarea>
            <span class="description"><?php esc_html_e( 'Shown to customers next to the location at checkout.', 'patchwork-locations' ); ?></span>
        </p>
        <p>
            <label><input type="checkbox" name="patchwork_location_pickup" value="yes" <?php checked( $pickup ); ?>> <?php esc_html_e( 'Customers can choose this location at checkout', 'patchwork-locations' ); ?></label><br>
            <span class="description"><?php esc_html_e( 'Untick for a warehouse or back room that holds stock but doesn\'t serve customers directly.', 'patchwork-locations' ); ?></span>
        </p>
        <p>
            <label for="patchwork-location-color"><strong><?php esc_html_e( 'Colour', 'patchwork-locations' ); ?></strong></label><br>
            <?php
            // A new location starts with the next unused palette colour.
            $color = $post->post_status === 'auto-draft' ? self::next_color() : self::color( $post->ID );
            echo self::color_input( 'patchwork_location_color', $color, 'patchwork-location-color' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in color_input()
            ?>
            <br><span class="description"><?php esc_html_e( 'Marks this location\'s orders and stock in the admin, so you can tell locations apart at a glance. Customers don\'t see it.', 'patchwork-locations' ); ?></span>
        </p>
        <?php
    }

    public static function save( int $post_id, \WP_Post $post ): void {
        if ( ! isset( $_POST['patchwork_location_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['patchwork_location_nonce'] ) ), 'patchwork_location_save' ) ) return;
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
        if ( ! current_user_can( 'edit_post', $post_id ) ) return;

        update_post_meta( $post_id, self::META_ADDR, sanitize_textarea_field( wp_unslash( $_POST['patchwork_location_address'] ?? '' ) ) );
        update_post_meta( $post_id, self::META_PICKUP, isset( $_POST['patchwork_location_pickup'] ) ? 'yes' : 'no' );
        if ( isset( $_POST['patchwork_location_color'] ) ) {
            self::set_color( $post_id, sanitize_text_field( wp_unslash( $_POST['patchwork_location_color'] ) ) );
        }
        self::$cache = null;
    }

    public static function columns( array $columns ): array {
        $out = [];
        foreach ( $columns as $key => $label ) {
            if ( $key === 'title' ) $out['patchwork_color'] = '<span class="screen-reader-text">' . esc_html__( 'Colour', 'patchwork-locations' ) . '</span>';
            $out[ $key ] = $label;
            if ( $key === 'title' ) {
                $out['patchwork_address'] = __( 'Address', 'patchwork-locations' );
                $out['patchwork_pickup']  = __( 'At checkout', 'patchwork-locations' );
            }
        }
        unset( $out['date'] );
        return $out;
    }

    public static function column( string $column, int $post_id ): void {
        if ( $column === 'patchwork_color' ) {
            echo self::dot( $post_id ) ?: '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in dot()
        } elseif ( $column === 'patchwork_address' ) {
            echo esc_html( self::address( $post_id ) );
            if ( $post_id === self::default_id() ) {
                echo ' <span class="pwc-badge pwc-badge-info">' . esc_html__( 'Default', 'patchwork-locations' ) . '</span>';
            }
        } elseif ( $column === 'patchwork_pickup' ) {
            echo get_post_meta( $post_id, self::META_PICKUP, true ) === 'no' ? '—' : '✓';
        }
    }
}
