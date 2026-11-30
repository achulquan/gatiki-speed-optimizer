<?php
/**
 * Plugin Name: Gatiki Speed Optimizer
 * Description: Plugin tối ưu tốc độ gọn nhẹ: cache toàn trang, cache header cho file tĩnh, tắt Heartbeat/emoji không cần thiết, dọn database. Không gộp/nén JS-CSS để tránh xung đột với Tutor LMS và các plugin khác.
 * Version: 1.2.0
 * Author: Gatiki
 * Text Domain: gatiki-speed-optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
  	exit;
}

define( 'GSO_VERSION', '1.2.0' );
define( 'GSO_PLUGIN_FILE', __FILE__ );
define( 'GSO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GSO_CACHE_DIR', WP_CONTENT_DIR . '/cache/gatiki-speed/' );

require_once GSO_PLUGIN_DIR . 'includes/class-page-cache.php';
require_once GSO_PLUGIN_DIR . 'includes/class-misc-optimizations.php';
require_once GSO_PLUGIN_DIR . 'includes/class-admin.php';
require_once GSO_PLUGIN_DIR . 'includes/class-updater.php';

/**
 * Giá trị mặc định cho các tuỳ chọn. Mọi tối ưu có rủi ro (gộp/nén JS, defer script)
   * đều KHÔNG được đưa vào plugin này — xem readme.txt để biết lý do.
   */
function gso_default_options() {
  	return array(
      		'page_cache_enabled'     => 1,
      		'page_cache_ttl'         => 3600, // giây
      		'browser_cache_htaccess' => 1,    // Expires header cho file tĩnh, có IfModule bọc nên an toàn
      		'enable_gzip'            => 1,    // nén GZIP cho HTML/CSS/JS/JSON, có IfModule bọc
      		'disable_emojis'         => 1,
      		'limit_heartbeat'        => 1,
      		'limit_post_revisions'   => 1,
      		'max_post_revisions'     => 5,
      		'clean_head'             => 1,    // gỡ RSD/wlwmanifest/shortlink/REST link/số phiên bản WP khỏi <head>
      		'disable_xmlrpc'         => 0,    // tắt mặc định vì vài dịch vụ bên ngoài (app di động, Jetpack cũ) có thể cần
      		'preconnect_domains'     => "https://fonts.googleapis.com\nhttps://fonts.gstatic.com\nhttps://cdnjs.cloudflare.com",
      	);
}

function gso_get_options() {
  	$saved = get_option( 'gso_options', array() );
  	return wp_parse_args( $saved, gso_default_options() );
}

register_activation_hook( __FILE__, 'gso_on_activate' );
function gso_on_activate() {
  	if ( ! file_exists( GSO_CACHE_DIR ) ) {
      		wp_mkdir_p( GSO_CACHE_DIR );
    }
  	// Chặn truy cập trực tiếp danh sách thư mục cache.
	$index_file = GSO_CACHE_DIR . 'index.php';
  	if ( ! file_exists( $index_file ) ) {
      		file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
    }
  	if ( false === get_option( 'gso_options' ) ) {
      		add_option( 'gso_options', gso_default_options() );
    }
  	if ( ! class_exists( 'GSO_Admin' ) ) {
      		require_once GSO_PLUGIN_DIR . 'includes/class-admin.php';
    }
  	GSO_Admin::sync_htaccess();
}

register_deactivation_hook( __FILE__, 'gso_on_deactivate' );
function gso_on_deactivate() {
  	GSO_Page_Cache::clear_all();
}

add_action( 'plugins_loaded', 'gso_init' );
function gso_init() {
  	new GSO_Page_Cache();
  	new GSO_Misc_Optimizations();
  	new GSO_Updater();
  	if ( is_admin() ) {
      		new GSO_Admin();
    }
}
