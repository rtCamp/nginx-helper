<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * When populating this file, consider the following flow
 * of control:
 *
 * - This method should be static
 * - Check if the $_REQUEST content actually is the plugin name
 * - Run an admin referrer check to make sure it goes through authentication
 * - Verify the output of $_GET makes sense
 * - Repeat with other user roles. Best directly by using the links/query string parameters.
 * - Repeat things for multisite. Once for a single site in the network, once sitewide.
 *
 * This file may be updated more in future version of the Boilerplate; however, this is the
 * general skeleton and outline for how the file should work.
 *
 * For more information, see the following discussion:
 * https://github.com/tommcfarlin/WordPress-Plugin-Boilerplate/pull/123#issuecomment-28541913
 *
 * @link       https://rtcamp.com/nginx-helper/
 * @since      2.0.0
 *
 * @package    nginx-helper
 */

// If uninstall not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove the Cloudflare settings (they include the API token) and the leftovers of the Cloudflare purge notices.
delete_site_option( 'easyengine_cache_manager_cf_settings' );
delete_site_transient( 'ec_cf_purge_failure' );
delete_site_transient( 'ec_cf_purge_backlog' );
delete_site_option( 'ec_cf_backlog_lock' );

// On multisite every site can also have its own Cloudflare settings.
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $ec_blog_id ) {
		delete_blog_option( $ec_blog_id, 'easyengine_cache_manager_cf_site_settings' );
	}
} else {
	delete_option( 'easyengine_cache_manager_cf_site_settings' );
	delete_transient( 'ec_page_rule_save_state_admin_notice' );
}

// Remove the log file, the directory index guard and the stored log slug. map.conf is left
// in place because nginx configs reference it by path.
$nginx_helper_log_slug = get_site_option( 'rt_nginx_helper_log_slug' );
$nginx_helper_log_dir  = WP_CONTENT_DIR . '/uploads/nginx-helper/';
$nginx_helper_files    = array( 'nginx.log', 'index.php' );

if ( ! empty( $nginx_helper_log_slug ) && preg_match( '/^[A-Za-z0-9]+$/', $nginx_helper_log_slug ) ) {
	$nginx_helper_files[] = 'nginx-' . $nginx_helper_log_slug . '.log';
}

foreach ( $nginx_helper_files as $nginx_helper_file ) {
	$nginx_helper_full_path = $nginx_helper_log_dir . $nginx_helper_file;
	if ( file_exists( $nginx_helper_full_path ) ) {
		wp_delete_file( $nginx_helper_full_path );
	}
}

delete_site_option( 'rt_nginx_helper_log_slug' );
