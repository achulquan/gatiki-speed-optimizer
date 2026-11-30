<?php
/**
 * Plugin Name: Gatiki Speed Optimizer
 * Description: Plugin tối ưu tốc độ gọn nhẹ: cache toàn trang, cache header cho file tĩnh, tắt Heartbeat/emoji không cần thiết, dọn database. Không gộp/nén JS-CSS để tránh xung đột với Tutor LMS và các plugin khác.
 * Version: 1.3.0
 * Author: Gatiki
 * Text Domain: gatiki-speed-optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GSO_VERSION', '1.3.0' );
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
		'cache_warmup_enabled'   => 1, // tự ghé lại trang chủ mỗi 15 phút để cache không bao giờ bị "nguội"
		'enable_webp'            => 1, // tự tạo thêm bản .webp cho ảnh tải lên mới, nhẹ hơn jpg/png
	);
}

function gso_get_options() {
	$saved = get_option( 'gso_options', array() );
	return wp_parse_args( $saved, gso_default_options() );
}

add_filter( 'cron_schedules', 'gso_add_cron_schedule' );
function gso_add_cron_schedule( $schedules ) {
	$schedules['gso_15min'] = array(
		'interval' => 15 * MINUTE_IN_SECONDS,
		'display'  => 'Mỗi 15 phút (Gatiki Speed)',
	);
	return $schedules;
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

	if ( ! wp_next_scheduled( 'gso_cache_warmup' ) ) {
		wp_schedule_event( time(), 'gso_15min', 'gso_cache_warmup' );
	}
}

register_deactivation_hook( __FILE__, 'gso_on_deactivate' );
function gso_on_deactivate() {
	GSO_Page_Cache::clear_all();
	wp_clear_scheduled_hook( 'gso_cache_warmup' );
}

/**
 * Khi plugin được cập nhật qua nút "Cập nhật ngay" (không chạy activation hook
 * như lúc cài mới), tự áp dụng lại .htaccess và lịch cron cho đúng tuỳ chọn
 * mới nhất, không cần bạn vào Cài đặt bấm Lưu lại thủ công.
 */
add_action( 'upgrader_process_complete', 'gso_on_upgrade_complete', 10, 2 );
function gso_on_upgrade_complete( $upgrader, $hook_extra ) {
	if ( empty( $hook_extra['action'] ) || 'update' !== $hook_extra['action'] || empty( $hook_extra['type'] ) || 'plugin' !== $hook_extra['type'] ) {
		return;
	}
	$our_basename    = plugin_basename( GSO_PLUGIN_FILE );
	$updated_plugins = isset( $hook_extra['plugins'] ) ? $hook_extra['plugins'] : array();
	if ( ! in_array( $our_basename, $updated_plugins, true ) ) {
		return;
	}
	if ( ! class_exists( 'GSO_Admin' ) ) {
		require_once GSO_PLUGIN_DIR . 'includes/class-admin.php';
	}
	GSO_Admin::sync_htaccess();
	if ( ! wp_next_scheduled( 'gso_cache_warmup' ) ) {
		wp_schedule_event( time(), 'gso_15min', 'gso_cache_warmup' );
	}
}

add_action( 'plugins_loaded', 'gso_init' );
function gso_init() {
	new GSO_Page_Cache();
	new GSO_Misc_Optimizations();
	new GSO_Updater();
	if ( is_admin() ) {
		new GSO_Admin();
	}
	// Tự chữa nếu lịch cron bị thiếu (ví dụ cập nhật qua nút mà hook upgrader lỡ không chạy).
	if ( ! wp_next_scheduled( 'gso_cache_warmup' ) ) {
		wp_schedule_event( time(), 'gso_15min', 'gso_cache_warmup' );
	}
}
