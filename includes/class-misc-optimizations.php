<?php
if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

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
}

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

public function maybe_disable_heartbeat_frontend() {
  if ( ! is_admin() ) {
    wp_deregister_script( 'heartbeat' );
  }
}

public function limit_heartbeat( $settings ) {
  $settings['interval'] = 60;
  return $settings;
}
}
