<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The location choice at checkout, in the classic checkout and the block
 * checkout. With a single choosable location it's assigned without asking.
 */
class Checkout {

    const OPT_MODE  = 'patchwork_locations_checkout';       // required | optional | off
    const OPT_LABEL = 'patchwork_locations_checkout_label';
    const FIELD     = 'patchwork_location';                  // classic checkout field
    const BLOCK_ID  = 'patchwork-locations/location';        // block checkout field

    public static function init(): void {
        // Classic checkout
        add_filter( 'woocommerce_checkout_fields', [ __CLASS__, 'classic_field' ] );
        add_action( 'woocommerce_after_checkout_validation', [ __CLASS__, 'classic_validate' ], 10, 2 );
        add_action( 'woocommerce_checkout_create_order', [ __CLASS__, 'classic_save' ], 10, 2 );

        // Block checkout
        add_action( 'woocommerce_init', [ __CLASS__, 'register_block_field' ] );
        add_action( 'woocommerce_set_additional_field_value', [ __CLASS__, 'block_save' ], 10, 4 );
        add_action( 'woocommerce_store_api_checkout_update_order_meta', [ __CLASS__, 'assign_if_missing' ] );

        // Show it to the customer (classic orders; the block checkout shows its own field)
        add_action( 'woocommerce_order_details_after_order_table', [ __CLASS__, 'show_on_order' ] );
        add_filter( 'woocommerce_email_order_meta_fields', [ __CLASS__, 'email_field' ], 10, 3 );
    }

    public static function mode(): string {
        $mode = (string) get_option( self::OPT_MODE, 'required' );
        return in_array( $mode, [ 'required', 'optional', 'off' ], true ) ? $mode : 'required';
    }

    public static function label(): string {
        $label = trim( (string) get_option( self::OPT_LABEL, '' ) );
        return $label !== '' ? $label : __( 'Location', 'patchwork-locations' );
    }

    /** Ask the customer? Only when it's on and there's more than one location to choose from. */
    public static function asks(): bool {
        return self::mode() !== 'off' && count( Locations::choosable() ) > 1;
    }

    /** Option labels: the location's name, with its address when it has one. */
    private static function options(): array {
        $out = [];
        foreach ( Locations::choosable() as $id => $name ) {
            $addr       = trim( preg_replace( '/\s*\n\s*/', ', ', Locations::address( $id ) ) );
            $out[ $id ] = $addr !== '' ? $name . ' — ' . $addr : $name;
        }
        return $out;
    }

    private static function valid_choice( $value ): int {
        $id = absint( $value );
        return isset( Locations::choosable()[ $id ] ) ? $id : 0;
    }

    // ─── Classic checkout ─────────────────────────────────────────────────────

    public static function classic_field( array $fields ): array {
        if ( ! self::asks() ) return $fields;
        $fields['order'] = [ self::FIELD => [
            'type'     => 'select',
            'label'    => self::label(),
            'required' => self::mode() === 'required',
            'options'  => [ '' => __( 'Choose a location…', 'patchwork-locations' ) ] + self::options(),
            'class'    => [ 'form-row-wide' ],
            'priority' => 1,
        ] ] + ( $fields['order'] ?? [] );
        return $fields;
    }

    public static function classic_validate( array $data, \WP_Error $errors ): void {
        if ( ! self::asks() ) return;
        $raw = $data[ self::FIELD ] ?? '';
        if ( $raw !== '' && ! self::valid_choice( $raw ) ) {
            /* translators: %s: field label, e.g. Location */
            $errors->add( 'validation', sprintf( __( 'Please choose a valid %s.', 'patchwork-locations' ), strtolower( self::label() ) ) );
        }
    }

    public static function classic_save( \WC_Order $order, array $data ): void {
        $id = self::asks() ? self::valid_choice( $data[ self::FIELD ] ?? '' ) : 0;
        if ( ! $id ) $id = self::single();
        if ( $id ) $order->update_meta_data( Orders::META, $id );
    }

    // ─── Block checkout ───────────────────────────────────────────────────────

    public static function register_block_field(): void {
        if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! self::asks() ) return;
        $options = [];
        foreach ( self::options() as $id => $label ) $options[] = [ 'value' => (string) $id, 'label' => $label ];
        try {
            woocommerce_register_additional_checkout_field( [
                'id'       => self::BLOCK_ID,
                'label'    => self::label(),
                'location' => 'order',
                'type'     => 'select',
                'required' => self::mode() === 'required',
                'options'  => $options,
            ] );
        } catch ( \Throwable $e ) {
            // An older WooCommerce without select fields: the location falls back to the default.
        }
    }

    /** The block checkout saved our field: copy it to the order's location. */
    public static function block_save( $key, $value, $group, $wc_object ): void {
        if ( $key !== self::BLOCK_ID || ! $wc_object instanceof \WC_Order ) return;
        $id = self::valid_choice( $value );
        if ( $id ) $wc_object->update_meta_data( Orders::META, $id );
    }

    /** Block checkout with nothing to choose (one location): assign it. */
    public static function assign_if_missing( \WC_Order $order ): void {
        if ( ! Orders::get( $order ) && ( $id = self::single() ) ) $order->update_meta_data( Orders::META, $id );
    }

    /** The only choosable location, when there's exactly one; else 0. */
    private static function single(): int {
        $c = Locations::choosable();
        return count( $c ) === 1 ? (int) array_key_first( $c ) : 0;
    }

    // ─── Shown to the customer ────────────────────────────────────────────────

    private static function placed_with_blocks( \WC_Order $order ): bool {
        return $order->get_meta( '_wc_other/' . self::BLOCK_ID ) !== '';
    }

    public static function show_on_order( $order ): void {
        if ( ! $order instanceof \WC_Order || self::placed_with_blocks( $order ) || count( Locations::all() ) < 2 ) return;
        $id = Orders::get( $order );
        if ( ! $id ) return;
        printf( '<p class="patchwork-location"><strong>%s:</strong> %s</p>', esc_html( self::label() ), esc_html( Locations::name( $id ) ) );
    }

    public static function email_field( $fields, $sent_to_admin, $order ) {
        if ( ! $order instanceof \WC_Order || self::placed_with_blocks( $order ) || count( Locations::all() ) < 2 ) return $fields;
        $id = Orders::get( $order );
        if ( $id ) $fields['patchwork_location'] = [ 'label' => self::label(), 'value' => Locations::name( $id ) ];
        return $fields;
    }
}
