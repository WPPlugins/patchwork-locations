<?php
namespace Patchwork\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Shared WooCommerce order UI, so every Patchwork plugin shows up in the same places:
 * - the orders list: ONE "Patchwork" column (each module adds badges);
 * - the order screen: ONE Patchwork bar at the top of the items box (buttons and a summary),
 *   ONE "Patchwork" box at the side (details, one section per module), and a line of
 *   Patchwork info under each product;
 * - the orders list preview (eye icon): ONE Patchwork section with the same badges,
 *   details and buttons.
 * Works with HPOS and legacy order storage, and only touches the orders on screen.
 */
final class Orders {

    const COLUMN = 'patchwork';

    /** @var Core */
    private $core;

    public function __construct( Core $core ) {
        $this->core = $core;

        // Orders list — HPOS, then legacy
        add_filter( 'manage_woocommerce_page_wc-orders_columns', [ $this, 'add_column' ] );
        add_action( 'manage_woocommerce_page_wc-orders_custom_column', [ $this, 'render_column' ], 10, 2 );
        add_filter( 'manage_edit-shop_order_columns', [ $this, 'add_column' ] );
        add_action( 'manage_shop_order_posts_custom_column', [ $this, 'render_column' ], 10, 2 );

        // Order screen: side box, bar, item lines
        add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ], 30 );
        add_action( 'admin_footer', [ $this, 'render_bar' ] );
        add_action( 'woocommerce_after_order_itemmeta', [ $this, 'render_item_info' ], 20, 3 );

        // Orders list preview
        add_filter( 'woocommerce_admin_order_preview_get_order_details', [ $this, 'preview_details' ], 20, 2 );
        add_action( 'woocommerce_admin_order_preview_end', [ $this, 'preview_template' ] );
    }

    /** Modules that define a method (an older module, built for an older core, may not). */
    private function modules_with( string $method ): array {
        return array_filter( $this->core->modules(), static fn( $m ) => method_exists( $m, $method ) );
    }

    // ─── Column ───────────────────────────────────────────────────────────────

    public function add_column( $columns ) {
        if ( ! $this->core->modules_supporting( 'orders_column' ) ) return $columns;

        // Right after the order number
        $out = [];
        foreach ( (array) $columns as $key => $label ) {
            $out[ $key ] = $label;
            if ( $key === 'order_number' ) $out[ self::COLUMN ] = 'Patchwork';
        }
        if ( ! isset( $out[ self::COLUMN ] ) ) $out[ self::COLUMN ] = 'Patchwork';
        return $out;
    }

    /**
     * @param string        $column
     * @param \WC_Order|int $order  Order (HPOS) or post ID (legacy).
     */
    public function render_column( $column, $order ): void {
        if ( $column !== self::COLUMN ) return;
        $order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
        if ( ! $order ) return;
        echo $this->badges_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge()
    }

    /** Every module's badges for an order. */
    private function badges_html( \WC_Order $order ): string {
        $out = '';
        foreach ( $this->core->modules_supporting( 'orders_column' ) as $module ) {
            foreach ( $module->order_badges( $order ) as $badge ) {
                $out .= self::badge( $badge );
            }
        }
        return $out;
    }

    /**
     * Badge HTML. Modules can also use this in their own UI.
     */
    public static function badge( array $badge ): string {
        $tone  = in_array( $badge['tone'] ?? '', [ 'info', 'success', 'warning', 'danger', 'neutral' ], true ) ? $badge['tone'] : 'neutral';
        $label = esc_html( $badge['label'] ?? '' );
        $title = esc_attr( $badge['title'] ?? '' );
        $style = self::badge_style( (string) ( $badge['color'] ?? '' ) );
        return ! empty( $badge['url'] )
            ? sprintf( '<a href="%s" class="pwc-badge pwc-badge-%s" title="%s"%s>%s</a>', esc_url( $badge['url'] ), $tone, $title, $style, $label )
            : sprintf( '<span class="pwc-badge pwc-badge-%s" title="%s"%s>%s</span>', $tone, $title, $style, $label );
    }

    /**
     * Optional custom colour for a badge ('color' => '#2563eb'): that background,
     * with dark or white text, whichever reads better on it. '' when no valid colour.
     */
    public static function badge_style( string $color ): string {
        $hex = sanitize_hex_color( $color );
        if ( ! $hex ) return '';
        $full = strlen( $hex ) === 4 ? '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3] : $hex;
        [ $r, $g, $b ] = array_map( 'hexdec', str_split( substr( $full, 1 ), 2 ) );
        $text = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) > 150 ? '#1f2937' : '#ffffff';
        return sprintf( ' style="background:%1$s;border-color:%1$s;color:%2$s"', esc_attr( $full ), esc_attr( $text ) );
    }

    /**
     * What module HTML on the order screen may contain: post HTML plus form fields, so a
     * section can hold a control (e.g. Locations' location picker), saved with the order.
     */
    public static function allowed_html(): array {
        $attrs = [ 'name' => true, 'value' => true, 'type' => true, 'id' => true, 'class' => true, 'style' => true, 'title' => true,
            'disabled' => true, 'readonly' => true, 'checked' => true, 'selected' => true, 'min' => true, 'max' => true, 'step' => true,
            'placeholder' => true, 'for' => true, 'aria-label' => true, 'aria-hidden' => true, 'data-*' => true, 'tabindex' => true ];
        return array_merge( wp_kses_allowed_html( 'post' ), [
            'input' => $attrs, 'select' => $attrs, 'option' => $attrs, 'label' => $attrs, 'button' => $attrs, 'textarea' => $attrs + [ 'rows' => true ],
            'span'  => $attrs, 'div' => $attrs, 'a' => $attrs + [ 'href' => true, 'target' => true, 'rel' => true ],
        ] );
    }

    // ─── Order screen ─────────────────────────────────────────────────────────

    public function add_meta_box(): void {
        if ( ! $this->core->modules_supporting( 'order_panel' ) || ! function_exists( 'wc_get_page_screen_id' ) ) return;

        add_meta_box(
            'patchwork-order',
            'Patchwork',
            [ $this, 'render_meta_box' ],
            wc_get_page_screen_id( 'shop-order' ),
            'side',
            'high'
        );
    }

    /**
     * @param \WP_Post|\WC_Order $post_or_order
     */
    public function render_meta_box( $post_or_order ): void {
        $order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
        if ( ! $order ) return;

        $sections = 0;
        foreach ( $this->core->modules_supporting( 'order_panel' ) as $module ) {
            $html = $module->order_panel( $order );
            if ( $html === '' ) continue;
            $sections++;
            echo '<div class="pwc-panel-section pwc-panel-' . esc_attr( $module->id() ) . '">';
            echo '<h4>' . esc_html( preg_replace( '/^Patchwork\s+/i', '', $module->name() ) ) . '</h4>';
            echo wp_kses( $html, self::allowed_html() );
            echo '</div>';
        }

        if ( ! $sections ) {
            echo '<p class="pwc-muted">' . esc_html__( 'Nothing to show for this order yet.', 'patchwork-locations' ) . '</p>';
        }
    }

    /** The order being edited on this admin screen, or null. */
    private static function current_order(): ?\WC_Order {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen || ! function_exists( 'wc_get_page_screen_id' ) || $screen->id !== wc_get_page_screen_id( 'shop-order' ) ) return null;
        global $theorder, $post;
        if ( $theorder instanceof \WC_Order ) return $theorder;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which order is open
        $id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : ( $post instanceof \WP_Post ? (int) $post->ID : 0 );
        $order = $id ? wc_get_order( $id ) : null;
        return $order instanceof \WC_Order ? $order : null;
    }

    /** Every module's bar buttons for an order. */
    private function bar_buttons( \WC_Order $order, bool $preview = false ): array {
        $out = [];
        foreach ( $this->modules_with( 'order_bar' ) as $module ) {
            foreach ( (array) $module->order_bar( $order ) as $b ) {
                if ( ! is_array( $b ) || empty( $b['label'] ) ) continue;
                if ( $preview && empty( $b['preview'] ) ) continue;
                $out[] = $b;
            }
        }
        return $out;
    }

    private static function button_html( array $b, int $order_id = 0 ): string {
        $data = '';
        foreach ( (array) ( $b['data'] ?? [] ) as $k => $v ) {
            $data .= sprintf( ' data-%s="%s"', esc_attr( sanitize_key( (string) $k ) ), esc_attr( (string) $v ) );
        }
        if ( $order_id ) $data .= sprintf( ' data-order-id="%d"', $order_id );
        $class = 'button pwc-bar-button' . ( ! empty( $b['primary'] ) ? ' button-primary' : '' );
        $id    = ! empty( $b['id'] ) ? sprintf( ' id="%s"', esc_attr( $b['id'] ) ) : '';
        $title = ! empty( $b['title'] ) ? sprintf( ' title="%s"', esc_attr( $b['title'] ) ) : '';
        return ! empty( $b['url'] )
            ? sprintf( '<a class="%s" href="%s"%s%s%s>%s</a>', esc_attr( $class ), esc_url( $b['url'] ), $id, $title, $data, esc_html( $b['label'] ) )
            : sprintf( '<button type="button" class="%s"%s%s%s>%s</button>', esc_attr( $class ), $id, $title, $data, esc_html( $b['label'] ) );
    }

    /**
     * The Patchwork bar: printed as a template in the footer and placed at the top of the
     * items box by assets/order-bar.js (enqueued in Admin::enqueue). WooCommerce rebuilds the
     * items box when items change, so the script puts the bar back whenever it goes missing.
     */
    public function render_bar(): void {
        $order = self::current_order();
        if ( ! $order ) return;
        $buttons = $this->bar_buttons( $order );
        $badges  = $this->badges_html( $order );
        if ( ! $buttons && $badges === '' ) return;
        ?>
        <template id="pwc-order-bar-tpl">
            <div id="pwc-order-bar" class="pwc-order-bar">
                <div class="pwc-order-bar-info">
                    <span class="pwc-order-bar-logo" aria-hidden="true" style="background-image:url('<?php echo esc_attr( Admin::icon_svg( '#fff' ) ); ?>')"></span>
                    <div>
                        <div class="pwc-order-bar-title">Patchwork</div>
                        <?php if ( $badges !== '' ) : ?><div class="pwc-order-bar-badges"><?php echo $badges; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in badge() ?></div><?php endif; ?>
                    </div>
                </div>
                <?php if ( $buttons ) : ?>
                    <div class="pwc-order-bar-buttons"><?php foreach ( $buttons as $b ) echo self::button_html( $b ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button_html() ?></div>
                <?php endif; ?>
            </div>
        </template>
        <?php
    }

    /**
     * A line of Patchwork info under each product on the order screen (also after
     * WooCommerce reloads the items, as it renders them with the same hook).
     */
    public function render_item_info( $item_id, $item, $product ): void {
        if ( ! is_admin() || ! $item instanceof \WC_Order_Item_Product ) return;
        $order = $item->get_order();
        if ( ! $order instanceof \WC_Order ) return;
        $parts = [];
        foreach ( $this->modules_with( 'order_item_info' ) as $module ) {
            $html = (string) $module->order_item_info( $item, $order );
            if ( $html !== '' ) $parts[] = '<div class="pwc-item-info-part pwc-item-info-' . esc_attr( $module->id() ) . '">' . wp_kses( $html, self::allowed_html() ) . '</div>';
        }
        if ( $parts ) echo '<div class="pwc-item-info">' . implode( '', $parts ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part passed through wp_kses
    }

    // ─── Orders list preview ──────────────────────────────────────────────────

    /** The Patchwork part of the preview: badges, each module's lines, and its preview buttons. */
    public function preview_html( \WC_Order $order ): string {
        $badges   = $this->badges_html( $order );
        $sections = '';
        foreach ( $this->modules_with( 'order_preview' ) as $module ) {
            $html = (string) $module->order_preview( $order );
            if ( $html === '' ) continue;
            $sections .= '<div class="pwc-preview-section"><strong>' . esc_html( preg_replace( '/^Patchwork\s+/i', '', $module->name() ) ) . '</strong> ' . wp_kses( $html, self::allowed_html() ) . '</div>';
        }
        $buttons = '';
        foreach ( $this->bar_buttons( $order, true ) as $b ) {
            $b['id'] = '';
            $buttons .= self::button_html( $b, $order->get_id() );
        }
        if ( $badges === '' && $sections === '' && $buttons === '' ) return '';
        return '<div id="pwc-preview" class="pwc-preview"><h2>Patchwork</h2>'
            . ( $badges !== '' ? '<div class="pwc-preview-badges">' . $badges . '</div>' : '' )
            . $sections
            . ( $buttons !== '' ? '<div class="pwc-preview-buttons">' . $buttons . '</div>' : '' )
            . '</div>';
    }

    public function preview_details( $details, $order ) {
        if ( is_array( $details ) && $order instanceof \WC_Order ) {
            $details['patchwork_html'] = $this->preview_html( $order );
        }
        return $details;
    }

    public function preview_template(): void {
        echo '<# if ( data.patchwork_html ) { #>{{{ data.patchwork_html }}}<# } #>';
    }
}
