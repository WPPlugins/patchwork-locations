<?php
namespace Patchwork\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Renders and saves a module's settings from its settings_fields() definition,
 * so every Patchwork settings screen looks and behaves the same.
 */
final class Settings_Page {

    /** @var Core */
    private $core;

    public function __construct( Core $core ) {
        $this->core = $core;
        add_action( 'admin_init', [ $this, 'maybe_save' ] );
    }

    // ─── Save ─────────────────────────────────────────────────────────────────

    public function maybe_save(): void {
        if ( empty( $_POST['patchwork_module'] ) ) return;

        $module = $this->core->module( sanitize_key( wp_unslash( $_POST['patchwork_module'] ) ) );
        if ( ! $module ) return;

        check_admin_referer( 'patchwork_save_' . $module->id(), 'patchwork_nonce' );
        if ( ! current_user_can( $module->settings_capability() ) ) {
            wp_die( esc_html__( 'You are not allowed to change these settings.', 'patchwork-locations' ), 403 );
        }

        foreach ( $module->settings_fields() as $field ) {
            $this->save_field( $field );
        }

        do_action( 'patchwork_core_settings_saved', $module );

        wp_safe_redirect( add_query_arg( 'updated', '1', $module->admin_url( 'settings' ) ) );
        exit;
    }

    private function save_field( array $field ): void {
        $id   = $field['id'] ?? '';
        $type = $field['type'] ?? 'text';
        if ( $id === '' ) return;

        if ( $type === 'custom' ) {
            if ( isset( $field['save'] ) && is_callable( $field['save'] ) ) call_user_func( $field['save'], $field );
            return;
        }

        // Each value is sanitised for its type as it's read. Nonce verified in maybe_save().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $present = isset( $_POST[ $id ] ) && is_scalar( $_POST[ $id ] );

        switch ( $type ) {
            case 'checkbox':
                $value = $present ? '1' : '0';
                break;
            case 'lines':
                $value = $present ? sanitize_textarea_field( wp_unslash( $_POST[ $id ] ) ) : '';
                break;
            case 'number':
                $raw   = $present ? sanitize_text_field( wp_unslash( $_POST[ $id ] ) ) : '';
                $value = (string) ( is_numeric( $raw ) ? 0 + $raw : ( $field['default'] ?? 0 ) );
                break;
            case 'select':
                $raw     = $present ? sanitize_text_field( wp_unslash( $_POST[ $id ] ) ) : '';
                $options = array_map( 'strval', array_keys( (array) ( $field['options'] ?? [] ) ) );
                $value   = in_array( $raw, $options, true ) ? $raw : (string) ( $field['default'] ?? '' );
                break;
            default:
                $value = $present ? sanitize_text_field( wp_unslash( $_POST[ $id ] ) ) : '';
        }
        // phpcs:enable

        update_option( $id, $value );
    }

    // ─── Render ───────────────────────────────────────────────────────────────

    public static function render( Module $module ): void {
        $fields   = $module->settings_fields();
        $sections = $module->settings_sections();
        if ( ! $fields ) {
            echo '<p class="pwc-muted">' . esc_html__( 'This module has no settings.', 'patchwork-locations' ) . '</p>';
            return;
        }

        // Group fields by section, keeping the declared section order
        $grouped = [];
        foreach ( $sections as $section_id => $title ) $grouped[ $section_id ] = [];
        foreach ( $fields as $field ) $grouped[ $field['section'] ?? '' ][] = $field;

        echo '<form method="post" action="" class="pwc-settings">';
        echo '<input type="hidden" name="patchwork_module" value="' . esc_attr( $module->id() ) . '">';
        wp_nonce_field( 'patchwork_save_' . $module->id(), 'patchwork_nonce' );

        foreach ( $grouped as $section_id => $section_fields ) {
            if ( ! $section_fields ) continue;
            echo '<div class="pwc-card">';
            if ( ! empty( $sections[ $section_id ] ) ) {
                echo '<h2 class="pwc-card-title">' . esc_html( $sections[ $section_id ] ) . '</h2>';
            }
            echo '<table class="form-table" role="presentation">';
            foreach ( $section_fields as $field ) self::render_field( $field );
            echo '</table></div>';
        }

        submit_button( __( 'Save settings', 'patchwork-locations' ) );
        echo '</form>';
    }

    private static function render_field( array $field ): void {
        $id    = $field['id'];
        $type  = $field['type'] ?? 'text';
        $value = get_option( $id, $field['default'] ?? '' );
        $label = $field['label'] ?? '';

        echo '<tr><th scope="row">';
        echo $type === 'checkbox' || $type === 'custom'
            ? esc_html( $label )
            : '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
        echo '</th><td>';

        switch ( $type ) {
            case 'checkbox':
                printf(
                    '<label><input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s> %3$s</label>',
                    esc_attr( $id ), checked( $value, '1', false ), esc_html( $field['checkbox_label'] ?? '' )
                );
                break;
            case 'lines':
                printf( '<textarea id="%1$s" name="%1$s" rows="6" class="large-text">%2$s</textarea>', esc_attr( $id ), esc_textarea( (string) $value ) );
                break;
            case 'number':
                printf( '<input type="number" id="%1$s" name="%1$s" value="%2$s" class="small-text">', esc_attr( $id ), esc_attr( (string) $value ) );
                break;
            case 'select':
                printf( '<select id="%1$s" name="%1$s">', esc_attr( $id ) );
                foreach ( (array) ( $field['options'] ?? [] ) as $opt_value => $opt_label ) {
                    printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $opt_value ), selected( (string) $value, (string) $opt_value, false ), esc_html( $opt_label ) );
                }
                echo '</select>';
                break;
            case 'custom':
                if ( isset( $field['render'] ) && is_callable( $field['render'] ) ) call_user_func( $field['render'], $field );
                break;
            default:
                printf( '<input type="text" id="%1$s" name="%1$s" value="%2$s" class="regular-text">', esc_attr( $id ), esc_attr( (string) $value ) );
        }

        if ( ! empty( $field['description'] ) ) {
            echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
        }
        echo '</td></tr>';
    }
}
