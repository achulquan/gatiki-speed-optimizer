<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache toàn trang dạng file, dùng output buffering ở tầng PHP.
 * An toàn trước: bỏ qua mọi trang có thể chứa dữ liệu riêng của từng khách
 * (đã đăng nhập, giỏ hàng, thanh toán, tài khoản, có cookie WooCommerce/bình luận...).
 */
class GSO_Page_Cache {

	private $cache_file = '';
	private $is_buffering = false;

	public function __construct() {
		$options = gso_get_options();
		if ( empty( $options['page_cache_enabled'] ) ) {
			return;
		}

		add_action( 'template_redirect', array( $this, 'maybe_serve_cache' ), 0 );
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 1 );

		// Tự xoá cache khi nội dung thay đổi, tránh hiển thị trang cũ cho khách.
		add_action( 'save_post', array( __CLASS__, 'handle_save_post' ) );
		add_action( 'deleted_post', array( __CLASS__, 'clear_all' ) );
		add_action( 'comment_post', array( __CLASS__, 'clear_all' ) );
		add_action( 'transition_comment_status', array( __CLASS__, 'clear_all' ) );
		add_action( 'switch_theme', array( __CLASS__, 'clear_all' ) );
		add_action( 'customize_save_after', array( __CLASS__, 'clear_all' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'clear_all' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'clear_all' ) );
	}

	/**
	 * Chỉ cache GET request cho khách chưa đăng nhập, không có giỏ hàng/phiên riêng,
	 * không phải trang quản trị/ajax/cron/REST, và không có query string.
	 */
	private function is_cacheable_request() {
		if ( is_admin() ) {
			return false;
		}
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
			return false;
		}
		if ( ! empty( $_GET ) ) {
			return false;
		}
		if ( is_user_logged_in() ) {
			return false;
		}
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		if ( is_search() || is_404() ) {
			return false;
		}
		// Có cookie giỏ hàng / phiên bình luận / xem trước mật khẩu -> không cache.
		if ( ! empty( $_COOKIE ) ) {
			foreach ( array_keys( $_COOKIE ) as $cookie_name ) {
				if ( preg_match( '/^(woocommerce_|wp_woocommerce_session|comment_author|wordpress_logged_in|wp-postpass)/', $cookie_name ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private function get_cache_path() {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'default';
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
		$key  = md5( $host . $uri );
		return GSO_CACHE_DIR . $key . '.html';
	}

	public function maybe_serve_cache() {
		if ( ! $this->is_cacheable_request() ) {
			return;
		}
		$file = $this->get_cache_path();
		if ( ! file_exists( $file ) ) {
			return;
		}
		$options = gso_get_options();
		$ttl     = isset( $options['page_cache_ttl'] ) ? (int) $options['page_cache_ttl'] : 3600;
		if ( ( time() - filemtime( $file ) ) > $ttl ) {
			return; // Cache hết hạn, để trang tạo lại bản mới.
		}
		header( 'X-Gatiki-Cache: HIT' );
		readfile( $file );
		exit;
	}

	public function maybe_start_buffer() {
		if ( ! $this->is_cacheable_request() ) {
			return;
		}
		$this->cache_file  = $this->get_cache_path();
		$this->is_buffering = true;
		ob_start( array( $this, 'save_buffer' ) );
	}

	public function save_buffer( $buffer ) {
		if ( ! $this->is_buffering || strlen( $buffer ) < 255 ) {
			return $buffer;
		}
		if ( function_exists( 'http_response_code' ) && 200 !== http_response_code() ) {
			return $buffer;
		}
		if ( ! file_exists( GSO_CACHE_DIR ) ) {
			wp_mkdir_p( GSO_CACHE_DIR );
		}
		$tmp_file = $this->cache_file . '.tmp-' . wp_generate_password( 6, false );
		$marker   = "\n<!-- Gatiki Speed Optimizer: cached " . gmdate( 'Y-m-d H:i:s' ) . " UTC -->\n";
		if ( false !== file_put_contents( $tmp_file, $buffer . $marker, LOCK_EX ) ) {
			@rename( $tmp_file, $this->cache_file );
		}
		header( 'X-Gatiki-Cache: MISS' );
		return $buffer;
	}

	public static function clear_all() {
		if ( ! file_exists( GSO_CACHE_DIR ) ) {
			return;
		}
		foreach ( glob( GSO_CACHE_DIR . '*.html' ) as $file ) {
			@unlink( $file );
		}
	}

	/**
	 * Khi lưu bài viết: xoá cache rồi "hâm nóng" lại ngay trang chủ và trang
	 * vừa sửa bằng 1 request nền không chặn (fire-and-forget), để khách truy
	 * cập đầu tiên sau khi admin sửa bài không phải là người chờ tạo cache mới.
	 */
	public static function handle_save_post( $post_id ) {
		self::clear_all();

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$urls = array( home_url( '/' ) );
		$permalink = get_permalink( $post_id );
		if ( $permalink ) {
			$urls[] = $permalink;
		}
		foreach ( array_unique( $urls ) as $url ) {
			wp_remote_get( $url, array(
				'blocking' => false,
				'timeout'  => 1,
				'sslverify' => false,
			) );
		}
	}

	public static function count_cached_files() {
		if ( ! file_exists( GSO_CACHE_DIR ) ) {
			return 0;
		}
		return count( glob( GSO_CACHE_DIR . '*.html' ) );
	}
}
