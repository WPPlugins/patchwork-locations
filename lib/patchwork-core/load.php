<?php
/**
 * Loaded once, by bootstrap.php, from the newest Patchwork Core copy present.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'PATCHWORK_CORE_URL', plugins_url( '', PATCHWORK_CORE_DIR . 'load.php' ) . '/' );

require_once PATCHWORK_CORE_DIR . 'src/class-module.php';
require_once PATCHWORK_CORE_DIR . 'src/class-core.php';
require_once PATCHWORK_CORE_DIR . 'src/class-activity.php';
require_once PATCHWORK_CORE_DIR . 'src/class-settings-page.php';
require_once PATCHWORK_CORE_DIR . 'src/class-support.php';
require_once PATCHWORK_CORE_DIR . 'src/class-admin.php';
require_once PATCHWORK_CORE_DIR . 'src/class-orders.php';

\Patchwork\Core\Core::instance();
