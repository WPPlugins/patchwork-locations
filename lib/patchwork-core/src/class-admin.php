<?php
namespace Patchwork\Core;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The top-level "Patchwork" menu: an overview of every installed module, and a
 * page per module with Settings and Activity tabs.
 */
final class Admin {

    const SLUG = 'patchwork';

    /** @var Core */
    private $core;

    /** @var Support */
    private $support;

    public function __construct( Core $core ) {
        $this->core    = $core;
        $this->support = new Support( $core );
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ] );
    }

    /**
     * Capability for the Patchwork menu: the first module capability the current
     * user has, or null when they can't manage any module.
     */
    public static function menu_cap( Core $core ): ?string {
        foreach ( $core->modules() as $module ) {
            if ( current_user_can( $module->settings_capability() ) ) return $module->settings_capability();
        }
        return null;
    }

    public static function current_user_can_menu( Core $core ): bool {
        return self::menu_cap( $core ) !== null;
    }

    /** Menu icon: the Patchwork mark (3×3 patches in braces), single colour so WP can tint it. */
    public static function icon_svg( string $fill = 'black' ): string {
        $brace  = 'M5 2.5H4C2.9 2.5 2.4 3.2 2.4 4.3v3.3c0 .8-.4 1.3-1.4 1.4v2c1 .1 1.4.6 1.4 1.4v3.3c0 1.1.5 1.8 1.6 1.8h1v-1.6h-.6c-.4 0-.5-.3-.5-.8v-3.2c0-1-.4-1.6-1.2-1.9.8-.3 1.2-.9 1.2-1.9V4.9c0-.5.1-.8.5-.8H5z';
        $rects  = '';
        foreach ( [ 6.1, 8.9, 11.7 ] as $y ) {
            foreach ( [ 6.1, 8.9, 11.7 ] as $x ) {
                $rects .= sprintf( '<rect x="%s" y="%s" width="2.2" height="2.2" rx=".4"/>', $x, $y );
            }
        }
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="' . esc_attr( $fill ) . '"><path d="' . $brace . '"/><path transform="matrix(-1 0 0 1 20 0)" d="' . $brace . '"/>' . $rects . '</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }

    // ─── Menu ─────────────────────────────────────────────────────────────────

    public function register_menu(): void {
        $modules = $this->core->modules();
        if ( ! $modules ) return;

        // The menu shows if the user can manage at least one module.
        $menu_cap = self::menu_cap( $this->core );
        if ( ! $menu_cap ) return;

        add_menu_page( 'Patchwork', 'Patchwork', $menu_cap, self::SLUG, [ $this, 'render_overview' ], self::icon_svg(), 56 );
        add_submenu_page( self::SLUG, __( 'Patchwork overview', 'patchwork-locations' ), __( 'Overview', 'patchwork-locations' ), $menu_cap, self::SLUG, [ $this, 'render_overview' ] );

        foreach ( $modules as $module ) {
            add_submenu_page(
                self::SLUG,
                $module->name(),
                self::short_name( $module ),
                $module->settings_capability(),
                'patchwork-' . $module->id(),
                function() use ( $module ) { $this->render_module( $module ); }
            );
        }

        add_submenu_page( self::SLUG, __( 'Get support', 'patchwork-locations' ), __( 'Support', 'patchwork-locations' ), $menu_cap, Support::PAGE, [ $this->support, 'render' ] );
    }

    /** "Patchwork Split" → "Split" inside the Patchwork menu. */
    private static function short_name( Module $module ): string {
        return preg_replace( '/^Patchwork\s+/i', '', $module->name() );
    }

    public function enqueue(): void {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( ! $screen ) return;

        $is_patchwork = strpos( $screen->id, self::SLUG ) !== false;
        $is_orders    = in_array( $screen->id, [ 'woocommerce_page_wc-orders', 'edit-shop_order', 'shop_order' ], true );
        if ( ! $is_patchwork && ! $is_orders ) return;

        wp_enqueue_style( 'patchwork-core', PATCHWORK_CORE_URL . 'assets/core.css', [], PATCHWORK_CORE_VERSION . '.' . filemtime( PATCHWORK_CORE_DIR . 'assets/core.css' ) );

        // Places the Patchwork bar on an order screen; does nothing where there is no bar
        if ( $is_orders ) {
            wp_enqueue_script( 'patchwork-core-order-bar', PATCHWORK_CORE_URL . 'assets/order-bar.js', [], PATCHWORK_CORE_VERSION . '.' . filemtime( PATCHWORK_CORE_DIR . 'assets/order-bar.js' ), true );
        }
    }

    // ─── Overview ─────────────────────────────────────────────────────────────

    public function render_overview(): void {
        $modules = $this->core->modules();
        ?>
        <div class="wrap pwc-wrap">
            <?php self::page_header( 'Patchwork', __( 'Your Patchwork plugins, in one place.', 'patchwork-locations' ) ); ?>

            <div class="pwc-grid">
                <?php foreach ( $modules as $module ) :
                    $card = $module->dashboard_card();
                    $can  = current_user_can( $module->settings_capability() );
                    ?>
                    <div class="pwc-card pwc-module-card">
                        <div class="pwc-module-head">
                            <?php self::module_icon( $module ); ?>
                            <div>
                                <h2 class="pwc-card-title"><?php echo esc_html( $module->name() ); ?>
                                    <?php if ( $module->is_pro() ) : ?><span class="pwc-pill pwc-pill-pro"><?php esc_html_e( 'Pro', 'patchwork-locations' ); ?></span><?php endif; ?>
                                </h2>
                                <div class="pwc-muted"><?php echo esc_html( sprintf( /* translators: %s: version */ __( 'Version %s', 'patchwork-locations' ), $module->version() ) ); ?></div>
                            </div>
                        </div>
                        <?php if ( $module->description() ) : ?>
                            <p><?php echo esc_html( $module->description() ); ?></p>
                        <?php endif; ?>

                        <?php if ( ! empty( $card['stats'] ) ) : ?>
                            <div class="pwc-stats">
                                <?php foreach ( $card['stats'] as $stat ) : ?>
                                    <div class="pwc-stat">
                                        <div class="pwc-stat-value"><?php echo esc_html( (string) $stat['value'] ); ?></div>
                                        <div class="pwc-stat-label"><?php echo esc_html( $stat['label'] ); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ( ! empty( $card['notice'] ) ) : ?>
                            <div class="pwc-notice pwc-tone-<?php echo esc_attr( $card['tone'] ?? 'ok' ); ?>">
                                <span><?php echo esc_html( $card['notice'] ); ?></span>
                                <?php if ( $can && ! empty( $card['action']['url'] ) && ! empty( $card['action']['label'] ) ) : ?>
                                    <a class="pwc-notice-action" href="<?php echo esc_url( $card['action']['url'] ); ?>"><?php echo esc_html( $card['action']['label'] ); ?> →</a>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ( $can ) :
                            $actions = self::actions( $module );
                            ?>
                            <p class="pwc-actions">
                                <?php self::action_buttons( $actions ); ?>
                                <a class="button <?php echo $actions ? '' : 'button-primary'; ?>" href="<?php echo esc_url( $module->admin_url( 'settings' ) ); ?>"><?php esc_html_e( 'Settings', 'patchwork-locations' ); ?></a>
                                <a class="button" href="<?php echo esc_url( $module->admin_url( 'activity' ) ); ?>"><?php esc_html_e( 'Activity', 'patchwork-locations' ); ?></a>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php $this->render_catalog(); ?>

            <p class="pwc-footer-links">
                <a href="<?php echo esc_url( Support::url() ); ?>"><?php esc_html_e( 'Need help? Get support →', 'patchwork-locations' ); ?></a>
            </p>
        </div>
        <?php
    }

    private function render_catalog(): void {
        $missing = array_diff_key( $this->core->catalog(), $this->core->modules() );
        if ( ! $missing ) return;
        ?>
        <h2 class="pwc-section-title"><?php esc_html_e( 'Also from Patchwork', 'patchwork-locations' ); ?></h2>
        <div class="pwc-grid">
            <?php foreach ( $missing as $item ) : ?>
                <div class="pwc-card pwc-catalog-card">
                    <h3 class="pwc-card-title"><?php echo esc_html( $item['name'] ); ?>
                        <?php if ( ( $item['status'] ?? '' ) === 'soon' ) : ?>
                            <span class="pwc-pill"><?php esc_html_e( 'Coming soon', 'patchwork-locations' ); ?></span>
                        <?php endif; ?>
                    </h3>
                    <p class="pwc-muted"><?php echo esc_html( $item['description'] ); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }

    // ─── Module page ──────────────────────────────────────────────────────────

    /** "← All Patchwork plugins": back to the overview. For module pages and a module's own screens. */
    public static function back_link(): void {
        printf(
            '<p class="pwc-back"><a href="%s">← %s</a></p>',
            esc_url( add_query_arg( 'page', self::SLUG, admin_url( 'admin.php' ) ) ),
            esc_html__( 'All Patchwork plugins', 'patchwork-locations' )
        );
    }

    /** A module's shortcuts, cleaned (an older or broken module returning junk shows nothing). */
    private static function actions( Module $module ): array {
        if ( ! method_exists( $module, 'actions' ) ) return [];
        $out = [];
        foreach ( (array) $module->actions() as $a ) {
            if ( ! is_array( $a ) || empty( $a['label'] ) || empty( $a['url'] ) ) continue;
            $out[] = $a;
        }
        return $out;
    }

    /** A module's own tabs, cleaned (needs a label and something to render). */
    private static function module_tabs( Module $module ): array {
        if ( ! method_exists( $module, 'tabs' ) ) return [];
        $out = [];
        foreach ( (array) $module->tabs() as $key => $t ) {
            $key = sanitize_key( (string) $key );
            if ( $key === '' || in_array( $key, [ 'settings', 'activity', 'licence' ], true ) ) continue;
            if ( ! is_array( $t ) || empty( $t['label'] ) || empty( $t['render'] ) || ! is_callable( $t['render'] ) ) continue;
            $out[ $key ] = $t;
        }
        return $out;
    }

    private static function action_buttons( array $actions ): void {
        foreach ( $actions as $a ) {
            printf(
                '<a class="button %s" href="%s">%s%s</a>',
                ! empty( $a['primary'] ) ? 'button-primary' : '',
                esc_url( $a['url'] ),
                esc_html( $a['label'] ),
                ! empty( $a['count'] ) ? ' <span class="pwc-button-count">' . (int) $a['count'] . '</span>' : ''
            );
        }
    }

    private function render_module( Module $module ): void {
        $own  = self::module_tabs( $module );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch
        $tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ( $own ? (string) array_key_first( $own ) : 'settings' );
        $tabs = array_map( static fn( $t ) => $t['label'], $own ) + [
            'settings' => __( 'Settings', 'patchwork-locations' ),
            'activity' => __( 'Activity', 'patchwork-locations' ),
            'licence'  => __( 'Licence', 'patchwork-locations' ),
        ];
        // A free-only plugin (no Freemius, nothing in Pro) has no licence to show.
        if ( ! $module->freemius() && ! $module->pro_features() ) unset( $tabs['licence'] );
        if ( ! isset( $tabs[ $tab ] ) ) $tab = $own ? (string) array_key_first( $own ) : 'settings';
        ?>
        <div class="wrap pwc-wrap">
            <?php self::back_link(); ?>
            <?php self::page_header( $module->name(), $module->description(), $module ); ?>
            <?php if ( ! $own && ( $actions = self::actions( $module ) ) ) : ?>
                <p class="pwc-actions pwc-page-actions"><?php self::action_buttons( $actions ); ?></p>
            <?php endif; ?>

            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( isset( $_GET['updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'patchwork-locations' ); ?></p></div>
            <?php endif; ?>

            <nav class="nav-tab-wrapper pwc-tabs">
                <?php foreach ( $tabs as $key => $label ) : ?>
                    <a href="<?php echo esc_url( $module->admin_url( $key ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?> <?php echo isset( $own[ $key ] ) ? '' : 'pwc-tab-core'; ?>"><?php
                        echo esc_html( $label );
                        if ( ! empty( $own[ $key ]['count'] ) ) echo ' <span class="pwc-tab-count">' . (int) $own[ $key ]['count'] . '</span>';
                    ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="pwc-tab-body">
                <?php
                if ( isset( $own[ $tab ] ) ) {
                    call_user_func( $own[ $tab ]['render'] );
                } elseif ( $tab === 'activity' ) {
                    Activity::render( $module->id() );
                } elseif ( $tab === 'licence' ) {
                    self::render_licence( $module );
                } else {
                    Settings_Page::render( $module );
                }
                ?>
            </div>

            <p class="pwc-footer-links">
                <?php foreach ( $module->links() as $link ) : ?>
                    <a href="<?php echo esc_url( $link['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $link['label'] ); ?></a>
                <?php endforeach; ?>
                <a href="<?php echo esc_url( Support::url( [ 'plugin' => $module->id() ] ) ); ?>"><?php esc_html_e( 'Need help? Get support →', 'patchwork-locations' ); ?></a>
            </p>
        </div>
        <?php
    }

    private static function render_licence( Module $module ): void {
        $pro      = $module->is_pro();
        $features = $module->pro_features();
        ?>
        <div class="pwc-card">
            <h2 class="pwc-card-title">
                <?php echo esc_html( $module->name() ); ?>
                <span class="pwc-pill <?php echo $pro ? 'pwc-pill-pro' : ''; ?>"><?php echo $pro ? esc_html__( 'Pro', 'patchwork-locations' ) : esc_html__( 'Free', 'patchwork-locations' ); ?></span>
            </h2>
            <?php if ( $module->is_dev_pro() ) : ?>
                <p class="pwc-notice pwc-tone-warning"><?php esc_html_e( 'Pro is switched on by PATCHWORK_DEV_PRO for development. This site has no licence.', 'patchwork-locations' ); ?></p>
            <?php elseif ( $pro ) : ?>
                <p><?php esc_html_e( 'Your Pro licence is active. Thank you!', 'patchwork-locations' ); ?></p>
            <?php endif; ?>

            <?php if ( ! $pro && $features ) : ?>
                <p><?php esc_html_e( 'Pro adds:', 'patchwork-locations' ); ?></p>
                <ul class="pwc-feature-list">
                    <?php foreach ( $features as $feature ) : ?><li><?php echo esc_html( $feature ); ?></li><?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <p class="pwc-actions">
                <?php if ( ! $pro && $module->upgrade_url() ) : ?>
                    <a class="button button-primary" href="<?php echo esc_url( $module->upgrade_url() ); ?>"><?php esc_html_e( 'Upgrade to Pro', 'patchwork-locations' ); ?></a>
                <?php endif; ?>
                <?php if ( $module->account_url() ) : ?>
                    <a class="button" href="<?php echo esc_url( $module->account_url() ); ?>"><?php esc_html_e( 'Account & licence', 'patchwork-locations' ); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }

    // ─── Bits ─────────────────────────────────────────────────────────────────

    public static function page_header( string $title, string $subtitle = '', ?Module $module = null ): void {
        ?>
        <div class="pwc-header">
            <?php if ( $module ) { self::module_icon( $module ); } else { ?>
                <span class="pwc-logo" aria-hidden="true" style="background-image:url('<?php echo esc_attr( self::icon_svg( '#fff' ) ); ?>')"></span>
            <?php } ?>
            <div>
                <h1><?php echo esc_html( $title ); ?></h1>
                <?php if ( $subtitle ) : ?><p class="pwc-muted"><?php echo esc_html( $subtitle ); ?></p><?php endif; ?>
            </div>
        </div>
        <hr class="wp-header-end">
        <?php
    }

    private static function module_icon( Module $module ): void {
        $icon = $module->icon();
        if ( strpos( $icon, 'dashicons-' ) === 0 ) {
            echo '<span class="pwc-module-icon dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
        } else {
            echo '<img class="pwc-module-icon" src="' . esc_url( $icon ) . '" alt="">';
        }
    }
}
