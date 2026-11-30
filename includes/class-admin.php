<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GSO_Admin {

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_gso_purge_cache', array( $this, 'handle_purge_cache' ) );
		add_action( 'admin_post_gso_db_cleanup', array( $this, 'handle_db_cleanup' ) );
		add_action( 'admin_post_gso_cleanup_duplicates', array( $this, 'handle_cleanup_duplicates' ) );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_button' ), 100 );
	}

	public function add_menu() {
		add_options_page(
			'Gatiki Speed Optimizer',
			'Gatiki Speed',
			'manage_options',
			'gatiki-speed-optimizer',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting( 'gso_options_group', 'gso_options', array( $this, 'sanitize_options' ) );
	}

	public function sanitize_options( $input ) {
		$output = gso_default_options();
		$output['page_cache_enabled']     = ! empty( $input['page_cache_enabled'] ) ? 1 : 0;
		$output['page_cache_ttl']         = isset( $input['page_cache_ttl'] ) ? max( 60, (int) $input['page_cache_ttl'] ) : 3600;
		$output['browser_cache_htaccess'] = ! empty( $input['browser_cache_htaccess'] ) ? 1 : 0;
		$output['enable_gzip']            = ! empty( $input['enable_gzip'] ) ? 1 : 0;
		$output['disable_emojis']         = ! empty( $input['disable_emojis'] ) ? 1 : 0;
		$output['limit_heartbeat']        = ! empty( $input['limit_heartbeat'] ) ? 1 : 0;
		$output['limit_post_revisions']   = ! empty( $input['limit_post_revisions'] ) ? 1 : 0;
		$output['max_post_revisions']     = isset( $input['max_post_revisions'] ) ? max( 1, (int) $input['max_post_revisions'] ) : 5;
		$output['clean_head']             = ! empty( $input['clean_head'] ) ? 1 : 0;
		$output['disable_xmlrpc']         = ! empty( $input['disable_xmlrpc'] ) ? 1 : 0;
		$output['preconnect_domains']     = isset( $input['preconnect_domains'] ) ? sanitize_textarea_field( $input['preconnect_domains'] ) : '';
		$output['cache_warmup_enabled']   = ! empty( $input['cache_warmup_enabled'] ) ? 1 : 0;
		$output['enable_webp']            = ! empty( $input['enable_webp'] ) ? 1 : 0;

		self::sync_htaccess( $output['browser_cache_htaccess'], $output['enable_gzip'], $output['enable_webp'] );

		GSO_Page_Cache::clear_all();

		return $output;
	}

	/**
	 * Chèn/Gỡ khối cache-header cho file tĩnh trong .htaccess, có đánh dấu rõ
	 * ràng (BEGIN/END) để không đụng tới phần cấu hình khác của WordPress.
	 * Public static để activation hook trong file chính gọi được luôn, áp dụng
	 * đúng giá trị mặc định ngay khi kích hoạt plugin, không cần đợi bạn bấm Lưu.
	 */
	public static function sync_htaccess( $expires_enabled = null, $gzip_enabled = null, $webp_enabled = null ) {
		if ( null === $expires_enabled || null === $gzip_enabled || null === $webp_enabled ) {
			$options         = gso_get_options();
			$expires_enabled = $options['browser_cache_htaccess'];
			$gzip_enabled    = $options['enable_gzip'];
			$webp_enabled    = $options['enable_webp'];
		}
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		$htaccess_file = get_home_path() . '.htaccess';
		if ( ! file_exists( $htaccess_file ) || ! is_writable( $htaccess_file ) ) {
			return;
		}

		$marker = 'Gatiki Speed Optimizer';
		$rules  = array();

		if ( $expires_enabled ) {
			$rules = array_merge( $rules, array(
				'<IfModule mod_expires.c>',
				'ExpiresActive On',
				'ExpiresByType image/jpg "access plus 1 year"',
				'ExpiresByType image/jpeg "access plus 1 year"',
				'ExpiresByType image/png "access plus 1 year"',
				'ExpiresByType image/webp "access plus 1 year"',
				'ExpiresByType image/svg+xml "access plus 1 year"',
				'ExpiresByType text/css "access plus 1 month"',
				'ExpiresByType application/javascript "access plus 1 month"',
				'ExpiresByType font/woff2 "access plus 1 year"',
				'</IfModule>',
			) );
		}

		if ( $gzip_enabled ) {
			$rules = array_merge( $rules, array(
				'<IfModule mod_deflate.c>',
				'AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript',
				'AddOutputFilterByType DEFLATE application/javascript application/x-javascript application/json',
				'AddOutputFilterByType DEFLATE font/woff font/woff2 image/svg+xml',
				'</IfModule>',
			) );
		}

		if ( $webp_enabled ) {
			$rules = array_merge( $rules, array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteCond %{HTTP_ACCEPT} image/webp',
				'RewriteCond %{REQUEST_FILENAME} (.+)\.(jpe?g|png)$',
				'RewriteCond %1.webp -f',
				'RewriteRule ^(.+)\.(jpe?g|png)$ $1.webp [T=image/webp,E=accept:1,L]',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'Header append Vary Accept env=REDIRECT_accept',
				'</IfModule>',
			) );
		}

		// insert_with_markers với mảng rỗng sẽ tự gỡ khối đánh dấu cũ (nếu có).
		insert_with_markers( $htaccess_file, $marker, $rules );
	}

	public function add_admin_bar_button( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$wp_admin_bar->add_node( array(
			'id'    => 'gso-purge-cache',
			'title' => 'Xoá Gatiki Cache',
			'href'  => wp_nonce_url( admin_url( 'admin-post.php?action=gso_purge_cache' ), 'gso_purge_cache' ),
		) );
	}

	public function handle_purge_cache() {
		check_admin_referer( 'gso_purge_cache' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không đủ quyền.' );
		}
		GSO_Page_Cache::clear_all();
		wp_remote_get( home_url( '/' ), array( 'blocking' => false, 'timeout' => 1, 'sslverify' => false ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Dò các thư mục plugin khác cũng là "Gatiki Speed Optimizer" nhưng bản cũ
	 * hơn đang chạy (ví dụ còn sót lại bản 1.0.0 cài tay trước khi có cơ chế
	 * tự cập nhật) để bạn dọn đi cho gọn, không bị liệt kê trùng tên trong
	 * danh sách Plugin.
	 */
	private function find_duplicate_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all     = get_plugins();
		$own_dir = dirname( plugin_basename( GSO_PLUGIN_FILE ) );
		$dups    = array();
		foreach ( $all as $path => $data ) {
			if ( dirname( $path ) === $own_dir ) {
				continue;
			}
			if ( ! empty( $data['Name'] ) && 'Gatiki Speed Optimizer' === $data['Name']
				&& ! empty( $data['Version'] ) && version_compare( $data['Version'], GSO_VERSION, '<' ) ) {
				$dups[ $path ] = $data['Version'];
			}
		}
		return $dups;
	}

	public function handle_cleanup_duplicates() {
		check_admin_referer( 'gso_cleanup_duplicates' );
		if ( ! current_user_can( 'delete_plugins' ) ) {
			wp_die( 'Không đủ quyền.' );
		}
		if ( ! function_exists( 'delete_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! class_exists( 'WP_Filesystem_Base' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$paths  = array_keys( $this->find_duplicate_plugins() );
		$result = 'none';
		if ( ! empty( $paths ) ) {
			foreach ( $paths as $p ) {
				if ( is_plugin_active( $p ) ) {
					deactivate_plugins( $p );
				}
			}
			$deleted = delete_plugins( $paths );
			$result  = is_wp_error( $deleted ) ? 'error' : 'ok';
			if ( is_wp_error( $deleted ) ) {
				set_transient( 'gso_cleanup_error', $deleted->get_error_message(), MINUTE_IN_SECONDS );
			}
		}
		wp_safe_redirect( add_query_arg( 'gso_cleanup', $result, admin_url( 'options-general.php?page=gatiki-speed-optimizer' ) ) );
		exit;
	}

	public function handle_db_cleanup() {
		check_admin_referer( 'gso_db_cleanup' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Không đủ quyền.' );
		}

		global $wpdb;
		// Xoá revision bài viết.
		$revision_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		foreach ( $revision_ids as $id ) {
			wp_delete_post_revision( $id );
		}
		// Xoá bình luận spam/trash.
		$wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam' OR comment_approved = 'trash'" );
		// Xoá transient hết hạn.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_%' AND option_value < UNIX_TIMESTAMP()" );
		$wpdb->query( "DELETE a FROM {$wpdb->options} a WHERE a.option_name LIKE '\\_transient\\_%' AND a.option_name NOT LIKE '\\_transient\\_timeout\\_%' AND NOT EXISTS (SELECT 1 FROM {$wpdb->options} b WHERE b.option_name = CONCAT('_transient_timeout_', SUBSTRING(a.option_name, 12)))" );

		set_transient( 'gso_db_cleanup_done', count( $revision_ids ), 60 );
		wp_safe_redirect( add_query_arg( 'gso_cleaned', '1', wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$o = gso_get_options();
		$cached_count = GSO_Page_Cache::count_cached_files();
		$dups = $this->find_duplicate_plugins();
		?>
		<div class="wrap">
			<h1>Gatiki Speed Optimizer</h1>
			<p>Plugin tối ưu tốc độ gọn nhẹ. Để tránh lặp lại sự cố từng gặp với LiteSpeed Cache (gộp JS làm hỏng Tutor LMS), plugin này <strong>không</strong> đụng vào việc gộp/nén/trì hoãn JS-CSS của theme hay plugin khác.</p>

			<?php if ( isset( $_GET['settings-updated'] ) ) : ?>
				<div class="notice notice-success"><p>Đã lưu cài đặt và xoá cache cũ.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['gso_cleaned'] ) ) : ?>
				<div class="notice notice-success"><p>Đã dọn database xong.</p></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['gso_cleanup'] ) ) : ?>
				<?php if ( 'ok' === $_GET['gso_cleanup'] ) : ?>
					<div class="notice notice-success"><p>Đã xoá bản plugin trùng cũ.</p></div>
				<?php elseif ( 'error' === $_GET['gso_cleanup'] ) : ?>
					<div class="notice notice-error"><p>Không xoá được: <?php echo esc_html( get_transient( 'gso_cleanup_error' ) ); ?>. Có thể host yêu cầu xoá qua FTP/cPanel.</p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( ! empty( $dups ) ) : ?>
				<div class="notice notice-warning">
					<p>Phát hiện <?php echo count( $dups ); ?> bản cài "Gatiki Speed Optimizer" cũ hơn còn sót lại (<?php echo esc_html( implode( ', ', $dups ) ); ?>).
					<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gso_cleanup_duplicates' ), 'gso_cleanup_duplicates' ) ); ?>">Dọn bản trùng</a></p>
				</div>
			<?php endif; ?>

			<h2>Chẩn đoán cập nhật tự động</h2>
			<?php
			$diag = class_exists( 'GSO_Updater' ) ? GSO_Updater::diagnose() : null;
			if ( $diag ) :
				if ( ! $diag['connected'] ) :
					?>
					<p style="color:#b32d2e;">Không kết nối được tới GitHub để kiểm tra bản mới. Lỗi: <code><?php echo esc_html( $diag['error'] ); ?></code></p>
					<p class="description">Nếu lỗi liên quan "cURL error" hoặc "timeout", nhiều khả năng host đang chặn kết nối ra ngoài tới api.github.com — cần liên hệ nhà cung cấp hosting để mở.</p>
					<?php
				else :
					?>
					<p>
						Phiên bản đang chạy: <strong><?php echo esc_html( $diag['current_version'] ); ?></strong> (thư mục: <code><?php echo esc_html( $diag['plugin_basename'] ); ?></code>)<br>
						Bản mới nhất trên GitHub: <strong><?php echo esc_html( $diag['remote_version'] ); ?></strong><br>
						Có file .zip đính kèm: <?php echo $diag['has_zip_asset'] ? 'Có' : 'KHÔNG (cần đính kèm zip vào release)'; ?><br>
						Kết luận:
						<?php if ( $diag['update_available'] ) : ?>
							<strong style="color:#2271b1;">Có bản cập nhật mới — nếu trang Plugin chưa hiện nút, vào Dashboard → Cập nhật bấm "Kiểm tra lại".</strong>
						<?php else : ?>
							<strong>Đang chạy bản mới nhất, không có gì để cập nhật.</strong>
						<?php endif; ?>
					</p>
					<?php
				endif;
			endif;
			?>

			<h2>Trạng thái cache</h2>
			<p>Đang lưu <strong><?php echo esc_html( $cached_count ); ?></strong> trang trong cache.
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gso_purge_cache' ), 'gso_purge_cache' ) ); ?>">Xoá cache ngay</a>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'gso_options_group' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row">Cache toàn trang</th>
						<td>
							<label><input type="checkbox" name="gso_options[page_cache_enabled]" value="1" <?php checked( $o['page_cache_enabled'], 1 ); ?> /> Bật cache HTML cho khách chưa đăng nhập</label>
							<p class="description">Tự động bỏ qua trang giỏ hàng, thanh toán, tài khoản và mọi khách đã đăng nhập.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Thời gian cache (giây)</th>
						<td>
							<input type="number" min="60" step="60" name="gso_options[page_cache_ttl]" value="<?php echo esc_attr( $o['page_cache_ttl'] ); ?>" class="small-text" />
							<p class="description">Sau thời gian này trang sẽ tự tạo lại bản cache mới. Mặc định 3600 (1 giờ).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Cache header cho file tĩnh</th>
						<td>
							<label><input type="checkbox" name="gso_options[browser_cache_htaccess]" value="1" <?php checked( $o['browser_cache_htaccess'], 1 ); ?> /> Thêm quy tắc "Expires" vào .htaccess cho ảnh/CSS/JS/font</label>
							<p class="description">Yêu cầu Apache/LiteSpeed server hỗ trợ mod_expires (hầu hết hosting đều có). File .htaccess sẽ được tự sao lưu phần thêm vào trong khối đánh dấu riêng, dễ gỡ bỏ.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Nén GZIP</th>
						<td>
							<label><input type="checkbox" name="gso_options[enable_gzip]" value="1" <?php checked( $o['enable_gzip'], 1 ); ?> /> Nén HTML/CSS/JS/JSON trước khi gửi cho trình duyệt (qua .htaccess)</label>
							<p class="description">Giảm dung lượng truyền tải, trang tải nhanh hơn đáng kể trên mạng chậm. Yêu cầu mod_deflate (hầu hết hosting đều có).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Dọn bớt &lt;head&gt;</th>
						<td><label><input type="checkbox" name="gso_options[clean_head]" value="1" <?php checked( $o['clean_head'], 1 ); ?> /> Gỡ các link RSD/wlwmanifest/shortlink/REST API và số phiên bản WordPress khỏi mã nguồn trang</label></td>
					</tr>
					<tr>
						<th scope="row">Preconnect domain ngoài</th>
						<td>
							<textarea name="gso_options[preconnect_domains]" rows="3" class="large-text code"><?php echo esc_textarea( $o['preconnect_domains'] ); ?></textarea>
							<p class="description">Mỗi dòng 1 domain (ví dụ font, CDN) mà site có gọi tới — giúp trình duyệt kết nối trước, giảm độ trễ khi tải các tài nguyên đó.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Tắt XML-RPC</th>
						<td>
							<label><input type="checkbox" name="gso_options[disable_xmlrpc]" value="1" <?php checked( $o['disable_xmlrpc'], 1 ); ?> /> Chặn xmlrpc.php</label>
							<p class="description">Giảm traffic rác từ bot dò quét/pingback spam. Chỉ bật nếu bạn chắc chắn không dùng app di động WordPress hay dịch vụ ngoài nào cần xmlrpc.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Tắt emoji script</th>
						<td><label><input type="checkbox" name="gso_options[disable_emojis]" value="1" <?php checked( $o['disable_emojis'], 1 ); ?> /> Gỡ script/style emoji WordPress tự tải trên mọi trang</label></td>
					</tr>
					<tr>
						<th scope="row">Giảm tải Heartbeat API</th>
						<td><label><input type="checkbox" name="gso_options[limit_heartbeat]" value="1" <?php checked( $o['limit_heartbeat'], 1 ); ?> /> Tắt ở trang khách xem, giãn tần suất trong wp-admin</label></td>
					</tr>
					<tr>
						<th scope="row">Giới hạn số bản revision</th>
						<td>
							<label><input type="checkbox" name="gso_options[limit_post_revisions]" value="1" <?php checked( $o['limit_post_revisions'], 1 ); ?> /> Giữ tối đa
								<input type="number" min="1" name="gso_options[max_post_revisions]" value="<?php echo esc_attr( $o['max_post_revisions'] ); ?>" class="small-text" /> bản mỗi bài</label>
						</td>
					</tr>
					<tr>
						<th scope="row">Tự hâm nóng cache</th>
						<td>
							<label><input type="checkbox" name="gso_options[cache_warmup_enabled]" value="1" <?php checked( $o['cache_warmup_enabled'], 1 ); ?> /> Cứ 15 phút tự ghé lại trang chủ để tạo sẵn cache mới</label>
							<p class="description">Nhờ vậy cache gần như không bao giờ "nguội" — khách luôn thấy bản đã cache sẵn thay vì phải chờ tạo mới.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Tự chuyển ảnh sang WebP</th>
						<td>
							<label><input type="checkbox" name="gso_options[enable_webp]" value="1" <?php checked( $o['enable_webp'], 1 ); ?> /> Tạo thêm bản .webp (nhẹ hơn 25-35%) cho mỗi ảnh tải lên mới</label>
							<p class="description">Chỉ áp dụng cho ảnh tải lên sau khi bật — ảnh cũ trong thư viện không bị ảnh hưởng. Cần máy chủ hỗ trợ GD/Imagick có WebP (hầu hết hosting hiện nay đều có).</p>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Lưu cài đặt' ); ?>
			</form>

			<h2>Dọn database</h2>
			<p>Xoá revision cũ, bình luận spam/thùng rác và transient hết hạn.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'gso_db_cleanup' ); ?>
				<input type="hidden" name="action" value="gso_db_cleanup" />
				<?php submit_button( 'Dọn database ngay', 'secondary' ); ?>
			</form>
		</div>
		<?php
	}
}
