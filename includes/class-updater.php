<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tự kiểm tra bản mới từ GitHub Releases (repo public, không cần token) và
 * cho WordPress hiện nút "Cập nhật ngay" như một plugin bình thường.
 * Không dùng thư viện ngoài — chỉ gọi REST API công khai của GitHub.
 */
class GSO_Updater {

	const GITHUB_REPO = 'achulquan/gatiki-speed-optimizer';

	private $plugin_basename;

	public function __construct() {
		$this->plugin_basename = plugin_basename( GSO_PLUGIN_FILE );

		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugins_api' ), 10, 3 );
	}

	/**
	 * Tìm asset .zip đính kèm trong release (đã đóng gói sẵn đúng tên thư mục
	 * "gatiki-speed-optimizer/"), thay vì dùng zip nguồn tự động của GitHub
	 * (zipball) — zip đó giải nén ra thư mục tên khác, dễ gây lỗi "Tập tin của
	 * plugin không tồn tại" khi WordPress không tìm thấy đúng cấu trúc.
	 */
	private function get_zip_asset_url( $release ) {
		if ( empty( $release->assets ) || ! is_array( $release->assets ) ) {
			return null;
		}
		foreach ( $release->assets as $asset ) {
			if ( ! empty( $asset->browser_download_url ) && preg_match( '/\.zip$/i', $asset->name ) ) {
				return $asset->browser_download_url;
			}
		}
		return null;
	}

	private function get_latest_release() {
		// Khi bạn bấm "Kiểm tra lại" (force-check) trong trang Plugin, bỏ qua cache để lấy dữ liệu mới nhất ngay.
		$force = isset( $_GET['force-check'] );
		if ( ! $force ) {
			$cached = get_transient( 'gso_latest_release' );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::GITHUB_REPO . '/releases/latest',
			array(
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			set_transient( 'gso_latest_release', null, 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ) );
		// Giữ cache 6 tiếng để tránh gọi API GitHub quá thường xuyên (giới hạn 60 lần/giờ cho repo public).
		set_transient( 'gso_latest_release', $data, 6 * HOUR_IN_SECONDS );

		return $data;
	}

	public function check_for_update( $transient ) {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->get_latest_release();
		if ( empty( $release->tag_name ) ) {
			return $transient;
		}

		$package_url = $this->get_zip_asset_url( $release );
		if ( ! $package_url ) {
			return $transient; // Chưa có file .zip đính kèm trong release, không đề nghị cập nhật.
		}

		$remote_version  = ltrim( $release->tag_name, 'v' );
		$current_version = $transient->checked[ $this->plugin_basename ] ?? GSO_VERSION;

		if ( version_compare( $remote_version, $current_version, '>' ) ) {
			$item = new stdClass();
			$item->slug        = 'gatiki-speed-optimizer';
			$item->plugin      = $this->plugin_basename;
			$item->new_version = $remote_version;
			$item->url         = 'https://github.com/' . self::GITHUB_REPO;
			$item->package     = $package_url;
			$item->tested      = get_bloginfo( 'version' );

			$transient->response[ $this->plugin_basename ] = $item;
		}

		return $transient;
	}

	public function plugins_api( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'gatiki-speed-optimizer' !== $args->slug ) {
			return $result;
		}

		$release = $this->get_latest_release();
		if ( ! $release ) {
			return $result;
		}

		$info                 = new stdClass();
		$info->name           = 'Gatiki Speed Optimizer';
		$info->slug           = 'gatiki-speed-optimizer';
		$info->version        = ltrim( $release->tag_name, 'v' );
		$info->author         = '<a href="https://github.com/' . self::GITHUB_REPO . '">Gatiki</a>';
		$info->homepage       = 'https://github.com/' . self::GITHUB_REPO;
		$info->sections       = array(
			'description' => ! empty( $release->body ) ? wpautop( esc_html( $release->body ) ) : 'Xem chi tiết trên GitHub.',
		);
		$package_url = $this->get_zip_asset_url( $release );
		if ( $package_url ) {
			$info->download_link = $package_url;
		}

		return $info;
	}
}
