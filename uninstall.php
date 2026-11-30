<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
  exit;
}

delete_option( 'gso_options' );

$cache_dir = WP_CONTENT_DIR . '/cache/gatiki-speed/';
if ( file_exists( $cache_dir ) ) {
  foreach ( glob( $cache_dir . '*.html' ) as $file ) {
    @unlink( $file );
  }
  @unlink( $cache_dir . 'index.php' );
  @rmdir( $cache_dir );
}

if ( function_exists( 'get_home_path' ) ) {
  require_once ABSPATH . 'wp-admin/includes/misc.php';
}
if ( function_exists( 'insert_with_markers' ) ) {
  $htaccess_file = get_home_path() . '.htaccess';
  if ( file_exists( $htaccess_file ) && is_writable( $htaccess_file ) ) {
    insert_with_markers( $htaccess_file, 'Gatiki Speed Optimizer', array() );
  }
}
