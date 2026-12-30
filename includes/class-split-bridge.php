<?php
namespace Patchwork\Locations;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Patchwork Split, when it's active. Only Split's public hooks are used.
 *
 *  - A split order keeps the original order's location.
 *  - Stock Split puts back (items marked "unable") goes to the order's location.
 *  - Merging (Split Pro) only combines orders from the same location.
 */
class Split_Bridge {

    public static function init(): void {
        add_action( 'patchwork_split_before_child_save', [ __CLASS__, 'copy_location' ], 10, 2 );

        // Split's own stock changes happen between these two hooks.
        add_filter( 'patchwork_split_validate_batch', function( $check, $order ) {
            if ( $check === null && $order instanceof \WC_Order ) Stock::set_context( $order->get_id() );
            return $check;
        }, PHP_INT_MAX, 2 );
        add_action( 'patchwork_split_completed', [ Stock::class, 'clear_context' ], 1 );

        add_filter( 'patchwork_split_can_merge', [ __CLASS__, 'can_merge' ], 10, 3 );
    }

    public static function copy_location( $child, $order ): void {
        if ( ! $child instanceof \WC_Order || ! $order instanceof \WC_Order ) return;
        $id = Orders::get( $order );
        if ( $id ) $child->update_meta_data( Orders::META, $id );
        // Not assigned: the units Split moves to the child were taken from the same place.
        elseif ( $taken = Orders::taken( $order ) ) $child->update_meta_data( Orders::META_TAKEN, $taken );
    }

    public static function can_merge( $result, $primary, $source ) {
        if ( $result !== null || ! $primary instanceof \WC_Order || ! $source instanceof \WC_Order ) return $result;
        $a = Orders::location_of( $primary );
        $b = Orders::location_of( $source );
        if ( $a && $b && $a !== $b ) {
            return new \WP_Error( 'patchwork_locations_merge', sprintf(
                /* translators: %s: location name */
                __( 'It\'s for a different location (%s).', 'patchwork-locations' ),
                Locations::name( $b )
            ) );
        }
        return $result;
    }
}
