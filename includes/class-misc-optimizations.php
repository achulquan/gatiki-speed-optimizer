<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Các tối ưu nhỏ, rủi ro gần như bằng không vì không đụng tới JS/CSS của
 * theme hay plugin khác (khác với tính năng "Combine/Minify JS" từng gây lỗi
 * Tutor LMS trên site này).
 */
class GSO_Misc_Optimizations {

	public function __construct() {
		$options = gso_get_options();

		if ( ! empty( $options['disable_emojis'] ) ) {
			$this->disable_emojis();
		}
		if ( ! empty( $options['limit_heartbeat'] ) ) {
			add_filter( 'heartbeat_settings', array( $this, 'limit_heartbeat' ) );
			add_action( 'init', array( $this, 'maybe_disable_heartbeat_frontend' ), 1 );
		}
		if ( ! empty( $options['limit_post_revisions'] ) && ! defined( 'WP_POST_REVISIONS' ) ) {
			$max = isset( $options['max_post_revisions'] ) ? (int) $options['max_post_revisions'] : 5;
			add_filter( 'wp_revisions_to_keep', function() use ( $max ) {
				return $max;
			} );
		}
		if ( ! empty( $options['clean_head'] ) ) {
			$this->clean_head();
		}
		if ( ! empty( $options['disable_xmlrpc'] ) ) {
			$this->disable_xmlrpc();
		}
		if ( ! empty( $options['preconnect_domains'] ) ) {
			add_action( 'wp_head', array( $this, 'print_preconnect' ), 1 );
		}
		if ( ! empty( $options['cache_warmup_enabled'] ) ) {
			add_action( 'gso_cache_warmup', array( $this, 'warmup_cache' ) );
		}
		if ( ! empty( $options['enable_webp'] ) ) {
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'generate_webp_versions' ), 10, 2 );
		}
	}

	/**
	 * Chạy mỗi 15 phút qua WP-Cron: tự ghé lại trang chủ để tạo sẵn cache mới
	 * trước khi bản cũ hết hạn, nhờ vậy khách không bao giờ là người "chờ" cache
	 * được tạo — luôn thấy bản đã cache sẵn.
	 */
	public function warmup_cache() {
		wp_remote_get( home_url( '/' ), array(
			'blocking'  => false,
			'timeout'   => 5,
			'sslverify' => false,
		) );
	}

	/**
	 * Tự tạo thêm bản .webp (nhẹ hơn jpg/png 25-35%) cho mỗi ảnh mới tải lên,
	 * dùng engine ảnh sẵn có của WordPress (GD/Imagick). Chỉ áp dụng cho ảnh
	 * tải lên SAU KHI bật tính năng này — ảnh cũ giữ nguyên.
	 */
	public function generate_webp_versions( $metadata, $attachment_id ) {
		if ( empty( $metadata['file'] ) ) {
			return $metadata;
		}
		$upload_dir = wp_upload_dir();
		$full_path  = trailingslashit( $upload_dir['basedir'] ) . $metadata['file'];
		$base_dir   = trailingslashit( dirname( $full_path ) );

		$files = array( basename( $full_path ) );
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$files[] = $size['file'];
				}
			}
		}

		foreach ( array_unique( $files ) as $file ) {
			$path = $base_dir . $file;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, array( 'jpg', 'jpeg', 'png' ), true ) ) {
				continue;
			}
			$webp_path = preg_replace( '/\.(jpe?g|png)$/i', '.webp', $path );
			if ( file_exists( $webp_path ) ) {
				continue;
			}
			$editor = wp_get_image_editor( $path );
			if ( is_wp_error( $editor ) ) {
				continue;
			}
			$editor->save( $webp_path, 'image/webp' );
		}

		return $metadata;
	}

	/**
	 * Gỡ các thẻ <link>/<meta> mà WordPress tự in ra trên mọi trang nhưng hầu
	 * hết site không dùng tới (RSD/wlwmanifest cho Windows Live Writer, shortlink,
	 * REST API discovery link, số phiên bản WP). Giảm vài request/byte không cần
	 * thiết, không ảnh hưởng tính năng vì đây chỉ là các link tham chiếu.
	 */
	private function clean_head() {
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wlwmanifest_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		remove_action( 'wp_head', 'rest_output_link_wp_head' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}

	/**
	 * XML-RPC gần như không còn cần thiết với đa số site hiện nay và là mục
	 * tiêu quen thuộc của bot dò quét/pingback spam. Mặc định TẮT tính năng
	 * này trong plugin — chỉ bật khi bạn chắc chắn không dùng ứng dụng di
	 * động WordPress hay dịch vụ ngoài nào cần tới nó.
	 */
	private function disable_xmlrpc() {
		add_filter( 'xmlrpc_enabled', '__return_false' );
		add_filter( 'wp_headers', function( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );
	}

	public function print_preconnect() {
		$options = gso_get_options();
		$domains = preg_split( '/[\r\n]+/', trim( $options['preconnect_domains'] ) );
		foreach ( $domains as $domain ) {
			$domain = trim( $domain );
			if ( '' === $domain || ! preg_match( '#^https?://#', $domain ) ) {
				continue;
			}
			printf( '<link rel="preconnect" href="%s" crossorigin>' . "\n", esc_url( $domain ) );
		}
	}

	/**
	 * Gỡ script/style kiểm tra & vẽ emoji mà WordPress tự tải trên mọi trang,
	 * trình duyệt hiện đại đã tự hỗ trợ emoji nên không cần tới.
	 */
	private function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'tiny_mce_plugins', array( $this, 'remove_tinymce_emoji' ) );
		add_filter( 'wp_resource_hints', array( $this, 'remove_emoji_dns_prefetch' ), 10, 2 );
	}

	public function remove_tinymce_emoji( $plugins ) {
		return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
	}

	public function remove_emoji_dns_prefetch( $urls, $relation_type ) {
		if ( 'dns-prefetch' === $relation_type ) {
			$urls = array_filter( $urls, function( $url ) {
				return false === strpos( $url, 's.w.org' );
			} );
		}
		return $urls;
	}

	/**
	 * Heartbeat API hữu ích trong màn hình soạn bài/chỉnh sửa ở wp-admin,
	 * nhưng không cần chạy ở trang khách xem -> giảm tải request nền.
	 */
	public function maybe_disable_heartbeat_frontend() {
		if ( ! is_admin() ) {
			wp_deregister_script( 'heartbeat' );
		}
	}

	public function limit_heartbeat( $settings ) {
		$settings['interval'] = 60; // giây, mặc định WP là 15-60s tuỳ màn hình.
		return $settings;
	}
}
