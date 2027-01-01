<?php
/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://rtcamp.com/nginx-helper/
 * @since      2.0.0
 *
 * @package    nginx-helper
 * @subpackage nginx-helper/includes
 */

use EECacheHelper\Cloudflare_Purger;
use EECacheHelper\CloudFlare_Tag_Emitter;

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      2.0.0
 * @package    nginx-helper
 * @subpackage nginx-helper/includes
 * @author     rtCamp
 */
class Nginx_Helper {

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    2.0.0
	 * @access   protected
	 * @var      Nginx_Helper_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    2.0.0
	 * @access   protected
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    2.0.0
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * Minimum WordPress Version Required.
	 *
	 * @since    2.0.0
	 * @access   public
	 * @var      string    $minium_wp
	 */
	protected $minimum_wp;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    2.0.0
	 */
	public function __construct() {

		$this->plugin_name = 'nginx-helper';
		$this->version     = '3.0.0';
		$this->minimum_wp  = '5.6';

		if ( ! $this->required_wp_version() ) {
			return;
		}

		if ( ! defined( 'RT_WP_NGINX_HELPER_CACHE_PATH' ) ) {
			$cache_path = apply_filters( 'rt_wp_nginx_helper_cache_path', '/var/run/nginx-cache' );
			define( 'RT_WP_NGINX_HELPER_CACHE_PATH', $cache_path  );
		}

		/**
		 * Flag to automatically purge Nginx cache on any WordPress update (core, plugin, theme).
		 * Set to true to enable auto-purge; false to disable.
		 */
		if ( ! defined( 'NGINX_HELPER_AUTO_PURGE_ON_ANY_UPDATE' ) ) {
			$enabled = (bool) apply_filters( 'rt_wp_nginx_helper_enable_auto_purge_on_any_update', false );
			define( 'NGINX_HELPER_AUTO_PURGE_ON_ANY_UPDATE', $enabled );
		}

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Nginx_Helper_Loader. Orchestrates the hooks of the plugin.
	 * - Nginx_Helper_i18n. Defines internationalization functionality.
	 * - Nginx_Helper_Admin. Defines all hooks for the admin area.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function load_dependencies() {

		/**
		 * The class responsible for orchestrating the actions and filters of the
		 * core plugin.
		 */
		require_once NGINX_HELPER_BASEPATH . 'includes/class-nginx-helper-loader.php';

		/**
		 * The class responsible for defining internationalization functionality
		 * of the plugin.
		 */
		require_once NGINX_HELPER_BASEPATH . 'includes/class-nginx-helper-i18n.php';

		/**
		 * The class responsible for defining all actions that required for purging urls.
		 */
		require_once NGINX_HELPER_BASEPATH . 'admin/class-purger.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once NGINX_HELPER_BASEPATH . 'admin/class-nginx-helper-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		$this->loader = new Nginx_Helper_Loader();

	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Nginx_Helper_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function set_locale() {

		$plugin_i18n = new Nginx_Helper_i18n();
		$plugin_i18n->set_domain( $this->get_plugin_name() );

		$this->loader->add_action( 'init', $plugin_i18n, 'load_plugin_textdomain' );

	}

	/**
	 * Register all of the hooks related to the admin area functionality of the plugin.
	 *
	 * @since    2.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		global $nginx_helper_admin, $nginx_purger;

		$nginx_helper_admin = new Nginx_Helper_Admin( $this->get_plugin_name(), $this->get_version() );
		$this->loader->add_action( 'init', $nginx_helper_admin, 'initialize_setting_tab' );
		// Defines global variables.
		if ( ! empty( $nginx_helper_admin->options['cache_method'] ) && 'enable_redis' === $nginx_helper_admin->options['cache_method'] ) {

			if ( class_exists( 'Redis' ) ) { // Use PHP5-Redis extension if installed.

				require_once NGINX_HELPER_BASEPATH . 'admin/class-phpredis-purger.php';
				$nginx_purger = new PhpRedis_Purger();

			} else {

				require_once NGINX_HELPER_BASEPATH . 'admin/class-predis-purger.php';
				$nginx_purger = new Predis_Purger();

			}
		} else {

			require_once NGINX_HELPER_BASEPATH . 'admin/class-fastcgi-purger.php';
			$nginx_purger = new FastCGI_Purger();

		}

		$this->loader->add_action( 'admin_enqueue_scripts', $nginx_helper_admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $nginx_helper_admin, 'enqueue_scripts' );

		if ( is_multisite() ) {
			$this->loader->add_action( 'network_admin_menu', $nginx_helper_admin, 'nginx_helper_admin_menu' );
			$this->loader->add_action( 'admin_menu', $nginx_helper_admin, 'cf_site_admin_menu' );
			$this->loader->add_filter( 'network_admin_plugin_action_links_' . NGINX_HELPER_BASENAME, $nginx_helper_admin, 'nginx_helper_settings_link' );
		} else {
			$this->loader->add_action( 'admin_menu', $nginx_helper_admin, 'nginx_helper_admin_menu' );
			$this->loader->add_filter( 'plugin_action_links_' . NGINX_HELPER_BASENAME, $nginx_helper_admin, 'nginx_helper_settings_link' );
		}

		if ( ! empty( $nginx_helper_admin->options['enable_purge'] ) ) {
			$this->loader->add_action( 'admin_bar_menu', $nginx_helper_admin, 'nginx_helper_toolbar_purge_link', 100 );
		}

		$this->loader->add_action( 'wp_ajax_rt_get_feeds', $nginx_helper_admin, 'nginx_helper_get_feeds' );
		$this->loader->add_action( 'admin_post_nginx_helper_view_log', $nginx_helper_admin, 'view_log' );

		$this->loader->add_action( 'shutdown', $nginx_helper_admin, 'add_timestamps', 99999 );
		$this->loader->add_action( 'add_init', $nginx_helper_admin, 'update_map' );

		// Add actions to purge.
		$this->loader->add_action( 'wp_insert_comment', $nginx_purger, 'purge_post_on_comment', 200, 2 );
		$this->loader->add_action( 'transition_comment_status', $nginx_purger, 'purge_post_on_comment_change', 200, 3 );
		$this->loader->add_action( 'transition_post_status', $nginx_helper_admin, 'set_future_post_option_on_future_status', 20, 3 );
		$this->loader->add_action( 'delete_post', $nginx_helper_admin, 'unset_future_post_option_on_delete', 20, 1 );
		$this->loader->add_action( 'rt_wp_nginx_helper_check_log_file_size_daily', $nginx_purger, 'check_and_truncate_log_file', 100, 1 );
		$this->loader->add_action( 'edit_attachment', $nginx_purger, 'purge_image_on_edit', 100, 1 );
		$this->loader->add_action( 'wpmu_new_blog', $nginx_helper_admin, 'update_new_blog_options', 10, 1 );
		$this->loader->add_action( 'transition_post_status', $nginx_purger, 'purge_on_post_moved_to_trash', 20, 3 );
		$this->loader->add_action( 'before_delete_post', $nginx_purger, 'purge_on_before_delete_post', 20, 2 );
		$this->loader->add_action( 'edit_term', $nginx_purger, 'purge_on_term_taxonomy_edited', 20, 3 );
		$this->loader->add_action( 'delete_term', $nginx_purger, 'purge_on_term_taxonomy_edited', 20, 3 );
		$this->loader->add_action( 'check_ajax_referer', $nginx_purger, 'purge_on_check_ajax_referer', 20, 2 );
		$this->loader->add_action( 'admin_bar_init', $nginx_helper_admin, 'purge_all' );

		// expose action to allow other plugins to purge the cache.
		$this->loader->add_action( 'rt_nginx_helper_purge_all', $nginx_purger, 'purge_all' );
		if ( $nginx_helper_admin->cf_options['is_enabled'] ) {
			$this->loader->add_action( 'rt_nginx_helper_purge_all', 'EECacheHelper\Cloudflare_Client', 'purge_everything' );
		}

		// add action to preload the cache
		$this->loader->add_action( 'admin_init', $nginx_helper_admin, 'preload_cache' );
		$this->loader->add_action( 'plugins_loaded', $this, 'handle_nginx_helper_upgrade' );

		// add action to update purge caps.
		$this->loader->add_action( 'update_site_option_rt_wp_nginx_helper_options', $nginx_helper_admin, 'nginx_helper_update_role_caps' );

		// advance purge settings.
		$this->loader->add_action( 'upgrader_process_complete', $nginx_helper_admin, 'nginx_helper_auto_purge_on_any_update', 10, 2 );
		$this->loader->add_action( 'admin_notices', $nginx_helper_admin, 'suggest_purge_after_update' );
		$this->loader->add_action( 'admin_notices', $nginx_helper_admin, 'cf_blocked_requests_notice' );
		$this->loader->add_action( 'network_admin_notices', $nginx_helper_admin, 'cf_blocked_requests_notice' );
		$this->loader->add_action( 'admin_init', $nginx_helper_admin, 'dismiss_suggest_purge_after_update' );

		// WooCommerce integration.
		$this->loader->add_action( 'plugins_loaded', $nginx_helper_admin, 'init_woocommerce_hooks' );

		$this->define_cloudflare_hooks( $nginx_helper_admin );

	}

	/**
	 * Register the Cloudflare hooks.
	 *
	 * @param Nginx_Helper_Admin $nginx_helper_admin Admin class instance.
	 */
	private function define_cloudflare_hooks( $nginx_helper_admin ) {
		$cf_enabled = $nginx_helper_admin->is_cloudflare_enabled();

		// What belongs to this site only needs to run where this site has Cloudflare credentials.
		if ( $cf_enabled ) {
			$this->loader->add_filter( 'wp_headers', $this, 'handle_cloudflare_headers', 999 );
			$this->loader->add_action( 'admin_bar_menu', $nginx_helper_admin, 'add_cloudflare_admin_bar_purge', 100 );
			$this->loader->add_action( 'admin_bar_menu', $nginx_helper_admin, 'add_cloudflare_admin_bar_failure', 101 );
			$this->loader->add_action( 'admin_notices', $nginx_helper_admin, 'cf_purge_failure_notice' );
			$this->loader->add_action( 'network_admin_notices', $nginx_helper_admin, 'cf_purge_failure_notice' );
			$this->loader->add_action( 'wp_enqueue_scripts', $nginx_helper_admin, 'enqueue_cloudflare_admin_bar_script' );
			$this->loader->add_action( 'wp_ajax_ec_clear_url_cache', $nginx_helper_admin, 'handle_cloudflare_clear_cache_ajax' );

			// Add the cache tags.
			$this->loader->add_filter( 'wp', CloudFlare_Tag_Emitter::get_instance(), 'action_wp' );
			$this->loader->add_action( 'rest_api_init', CloudFlare_Tag_Emitter::get_instance(), 'action_rest_api_init' );
			$this->loader->add_filter( 'rest_pre_dispatch', CloudFlare_Tag_Emitter::get_instance(), 'filter_rest_pre_dispatch', 10, 3 );
			$this->loader->add_filter( 'rest_post_dispatch', CloudFlare_Tag_Emitter::get_instance(), 'filter_rest_post_dispatch', 10, 2 );
			$this->loader->add_filter( 'graphql_dataloader_get_model', CloudFlare_Tag_Emitter::get_instance(), 'filter_graphql_dataloader_get_model' );
			$this->loader->add_filter( 'graphql_response_headers_to_send', CloudFlare_Tag_Emitter::get_instance(), 'filter_graphql_response_headers_to_send' );

			/**
			 * Clears cache tags when various modification behaviors are performed.
			 */
			$this->loader->add_action( 'wp_after_insert_post', Cloudflare_Purger::get_instance(), 'action_wp_after_insert_post', 10, 4 );
			$this->loader->add_action( 'before_delete_post', Cloudflare_Purger::get_instance(), 'action_before_delete_post' );
			$this->loader->add_action( 'delete_attachment', Cloudflare_Purger::get_instance(), 'action_delete_attachment' );
			$this->loader->add_action( 'clean_post_cache', Cloudflare_Purger::get_instance(), 'action_clean_post_cache', 10, 2 );
			$this->loader->add_action( 'edit_attachment', Cloudflare_Purger::get_instance(), 'action_edit_attachment' );
			$this->loader->add_action( 'created_term', Cloudflare_Purger::get_instance(), 'action_created_term', 10, 3 );
			$this->loader->add_action( 'edit_terms', Cloudflare_Purger::get_instance(), 'action_edit_terms', 10, 2 );
			$this->loader->add_action( 'edited_term', Cloudflare_Purger::get_instance(), 'action_edited_term', 10, 3 );
			$this->loader->add_action( 'delete_term', Cloudflare_Purger::get_instance(), 'action_delete_term', 10, 4 );
			$this->loader->add_action( 'edit_term_taxonomy', Cloudflare_Purger::get_instance(), 'action_edit_term_taxonomy', 10, 2 );
			$this->loader->add_action( 'clean_term_cache', Cloudflare_Purger::get_instance(), 'action_clean_term_cache', 10, 2 );
			$this->loader->add_action( 'wp_insert_comment', Cloudflare_Purger::get_instance(), 'action_wp_insert_comment', 10, 2 );
			$this->loader->add_action( 'transition_comment_status', Cloudflare_Purger::get_instance(), 'action_transition_comment_status', 10, 3 );
			$this->loader->add_action( 'clean_comment_cache', Cloudflare_Purger::get_instance(), 'action_clean_comment_cache' );
			$this->loader->add_action( 'deleted_user', Cloudflare_Purger::get_instance(), 'action_deleted_user', 10, 2 );
			$this->loader->add_action( 'updated_option', Cloudflare_Purger::get_instance(), 'action_updated_option' );
		}

		/**
		 * Users belong to the whole network, so changing one purges the author pages of every site the user is on,
		 * each with its own credentials. On multisite these run on any site, such as the main site in the network
		 * admin, even if that one has no Cloudflare credentials. Sites without credentials are skipped when queueing.
		 */
		if ( $cf_enabled || is_multisite() ) {
			$this->loader->add_filter( 'insert_user_meta', Cloudflare_Purger::get_instance(), 'filter_insert_user_meta', 10, 3 );
			$this->loader->add_action( 'user_register', Cloudflare_Purger::get_instance(), 'action_user_register' );
			$this->loader->add_action( 'profile_update', Cloudflare_Purger::get_instance(), 'action_profile_update', 10, 2 );
			$this->loader->add_action( 'added_user_meta', Cloudflare_Purger::get_instance(), 'action_user_meta_added', 10, 4 );
			$this->loader->add_action( 'updated_user_meta', Cloudflare_Purger::get_instance(), 'action_user_meta_changed', 10, 4 );
			$this->loader->add_action( 'deleted_user_meta', Cloudflare_Purger::get_instance(), 'action_user_meta_changed', 10, 4 );
		}
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    2.0.0
	 */
	public function run() {

		if ( ! $this->required_wp_version() ) {
			return;
		}

		$this->loader->run();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     2.0.0
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     2.0.0
	 *
	 * @return Nginx_Helper_Loader Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     2.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Check wp version.
	 *
	 * @since     2.0.0
	 *
	 * @global string $wp_version
	 *
	 * @return boolean
	 */
	public function required_wp_version() {

		global $wp_version;

		$wp_ok = version_compare( $wp_version, $this->minimum_wp, '>=' );

		if ( false === $wp_ok ) {

			add_action( 'admin_notices', array( &$this, 'display_notices' ) );
			add_action( 'network_admin_notices', array( &$this, 'display_notices' ) );
			return false;

		}

		return true;

	}

	/**
	 * Dispay plugin notices.
	 */
	public function display_notices() {
		?>
	<div id="message" class="error">
		<p>
			<strong>
				<?php
				printf(
					/* translators: %s is Minimum WP version. */
					esc_html__( 'Sorry, Nginx Helper requires WordPress %s or higher', 'nginx-helper' ),
					esc_html( $this->minimum_wp )
				);
				?>
			</strong>
		</p>
	</div>
		<?php
	}

	/**
	 * Detects when plugin version changes and updates accordingly.
	 */
	public function handle_nginx_helper_upgrade() {

		global $nginx_helper_admin;

		$installed_version = get_option( 'nginx_helper_version', '0' );

		if ( version_compare( $installed_version, $this->get_version(), '<' ) ) {

			require_once NGINX_HELPER_BASEPATH . 'includes/class-nginx-helper-activator.php';

			// Remove the old, predictable log file and ensure the log directory has an index.php.
			if ( is_object( $nginx_helper_admin ) && method_exists( $nginx_helper_admin, 'prepare_log_dir' ) ) {

				$old_log = $nginx_helper_admin->functional_asset_path() . 'nginx.log';

				if ( file_exists( $old_log ) ) {
					wp_delete_file( $old_log );
				}

				$nginx_helper_admin->prepare_log_dir();

			}

			if ( Nginx_Helper_Activator::set_user_caps() ) {
				update_option( 'nginx_helper_version', $this->get_version() );
			}
		}
	}

	/**
	 * Manage the cache headers for Cloudflare.
	 *
	 * @param array $headers The headers of the site.
	 *
	 * @return array The modified headers for cache.
	 */
	public function handle_cloudflare_headers( $headers ) {

		// Respect restrictive headers from core or other plugins (password posts, moderation previews, WooCommerce).
		if ( isset( $headers['Cache-Control'] ) && preg_match( '/no-store|no-cache|private|max-age/i', $headers['Cache-Control'] ) ) {
			return $headers;
		}
		unset( $headers['Cache-Control'], $headers['Expires'] );

		// Conditions for NOT caching (logged-in, admin, search, etc.)
		// Before WP 6.1 wp_headers runs ahead of the main query, so also check the parsed query vars.
		$do_not_cache = is_user_logged_in() || is_admin() || is_search() || is_404() || is_customize_preview() || ! empty( $GLOBALS['wp']->query_vars['s'] ) || ! empty( $GLOBALS['wp']->query_vars['error'] );

		// Also check for common dynamic cookies. Commenter cookies prefill the comment form,
		// and the post password cookie means the visitor unlocked a protected post.
		if ( ! $do_not_cache && ! empty( $_COOKIE ) ) {
			foreach ( array_keys( $_COOKIE ) as $cookie_key ) {
				if (
					strpos( $cookie_key, 'wordpress_logged_in' ) !== false ||
					strpos( $cookie_key, 'woocommerce_items_in_cart' ) !== false ||
					strpos( $cookie_key, 'comment_author_' ) !== false ||
					strpos( $cookie_key, 'wp-postpass_' ) !== false
				) {
					$do_not_cache = true;
					break;
				}
			}
		}

		if ( $do_not_cache ) {
			// User is logged in or page is dynamic. Send explicit NO CACHE headers.
			$headers['Cache-Control'] = 'no-store, no-cache, must-revalidate, max-age=0';
			$headers['Pragma']        = 'no-cache'; // For legacy HTTP/1.0 compatibility
			$headers['Expires']       = 'Wed, 11 Jan 1984 05:00:00 GMT'; // Date in the past
		} else {
			// Page is for an anonymous user and is cacheable.
			// Read through the settings getter so the default TTL applies when the settings were never saved.
			global $nginx_helper_admin;
			$options = $nginx_helper_admin->get_cloudflare_settings();

			$ttl     = isset( $options['default_cache_ttl'] ) ? (int) $options['default_cache_ttl'] : 0;

			if ( $ttl > 0 ) {
				// Send CDN-friendly caching headers.
				$headers['Cache-Control'] = 'public, max-age=0, s-maxage=' . $ttl;
			}
		}

		return $headers;

	}
}
