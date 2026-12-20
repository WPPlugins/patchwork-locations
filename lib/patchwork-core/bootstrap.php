<?php
/**
 * Patchwork Core — loader.
 *
 * Every Patchwork plugin ships its own copy of Patchwork Core and includes this
 * file from its main plugin file:
 *
 *     require_once __DIR__ . '/lib/patchwork-core/bootstrap.php';
 *
 * Each copy registers its version. On `plugins_loaded` (priority -10) only the
 * newest registered copy is loaded, so several Patchwork plugins can be active
 * together without loading duplicate code.
 *
 * ⚠ The two functions below are defined by whichever copy is included first and
 *   are shared by all copies, old and new. Never change their behaviour — only
 *   the version string at the bottom of this file changes between releases.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! function_exists( 'patchwork_core_register' ) ) {

    /**
     * Register a copy of Patchwork Core.
     *
     * @param string $version Semantic version of this copy.
     * @param string $path    Directory containing this copy's load.php.
     */
    function patchwork_core_register( $version, $path ) {
        if ( ! isset( $GLOBALS['patchwork_core_versions'] ) || ! is_array( $GLOBALS['patchwork_core_versions'] ) ) {
            $GLOBALS['patchwork_core_versions'] = [];
        }
        $GLOBALS['patchwork_core_versions'][ (string) $version ] = (string) $path;
    }

    /**
     * Load the newest registered copy (once).
     */
    function patchwork_core_load() {
        if ( defined( 'PATCHWORK_CORE_VERSION' ) || empty( $GLOBALS['patchwork_core_versions'] ) ) return;

        $versions = $GLOBALS['patchwork_core_versions'];
        uksort( $versions, 'version_compare' );
        $newest = array_key_last( $versions );

        define( 'PATCHWORK_CORE_VERSION', $newest );
        define( 'PATCHWORK_CORE_DIR', trailingslashit( $versions[ $newest ] ) );
        require_once PATCHWORK_CORE_DIR . 'load.php';
    }

    add_action( 'plugins_loaded', 'patchwork_core_load', -10 );
}

patchwork_core_register( '0.7.2', __DIR__ );
