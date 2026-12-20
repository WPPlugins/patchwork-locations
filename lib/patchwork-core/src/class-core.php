<?php
namespace Patchwork\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Registry of active Patchwork modules, and wiring for the shared features.
 */
final class Core {

    /** @var Core|null */
    private static $instance = null;

    /** @var Module[] keyed by module id */
    private $modules = [];

    public static function instance(): Core {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }

    private function __construct() {
        Activity::maybe_install();
        new Admin( $this );
        new Orders( $this );
        new Settings_Page( $this );
        do_action( 'patchwork_core_loaded', $this );
    }

    public function register( Module $module ): void {
        $this->modules[ $module->id() ] = $module;

        add_filter( 'plugin_action_links_' . plugin_basename( $module->plugin_file() ), function( $links ) use ( $module ) {
            if ( current_user_can( $module->settings_capability() ) ) {
                array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( $module->admin_url() ), esc_html__( 'Settings', 'patchwork-locations' ) ) );
            }
            return $links;
        } );
    }

    /** @return Module[] */
    public function modules(): array {
        $modules = $this->modules;
        uasort( $modules, function( $a, $b ) { return strcasecmp( $a->name(), $b->name() ); } );
        return $modules;
    }

    public function module( string $id ): ?Module {
        return $this->modules[ $id ] ?? null;
    }

    /** Modules that support a shared feature, e.g. 'orders_column'. */
    public function modules_supporting( string $feature ): array {
        return array_filter( $this->modules(), function( Module $m ) use ( $feature ) {
            return in_array( $feature, $m->supports(), true );
        } );
    }

    /**
     * Other Patchwork products, suggested on the overview when not installed.
     * Kept short and factual (WordPress.org guideline 11: no nagging).
     */
    public function catalog(): array {
        return (array) apply_filters( 'patchwork_core_catalog', [
            'split'     => [ 'name' => 'Patchwork Split',     'description' => __( 'Split WooCommerce orders and handle items you can\'t fulfil.', 'patchwork-locations' ), 'status' => 'available' ],
            'locations' => [ 'name' => 'Patchwork Locations', 'description' => __( 'Multiple stores: pickup location at checkout, store-scoped orders and staff.', 'patchwork-locations' ), 'status' => 'soon' ],
        ] );
    }
}
