<?php


/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, hooks & filters
 *
 */

namespace Stop_User_Enumeration\FrontEnd;

use Stop_User_Enumeration\Includes\Core;
use Stop_User_Enumeration\Includes\Client_IP;

use WP_Error;
use WP_REST_Server;
use WP_REST_Request;

class FrontEnd {

	/**
	 * The ID of this plugin.
	 *
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 */
	private $version;


	/**
	 * Initialize the class and set its properties.
	 *
	 * @param string $plugin_name The name of the plugin.
	 * @param string $version The version of the plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version     = $version;

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * Runs on comment_form_before, so the script only loads on pages that output a
	 * comment form. The head has already been sent by then, so it prints in the footer.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( ! is_admin() ) {
			wp_enqueue_script(
				$this->plugin_name,
				plugin_dir_url( __FILE__ ) . 'js/frontend.js',
				array(),
				$this->version,
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	/**
	 * Validate incoming request and restrict access based on certain conditions.
	 *
	 * This method checks if the request is from a logged-out user and contains an 'author' parameter.
	 * If the 'author' parameter contains numeric digits, it logs the attempt and terminates the request.
	 *
	 * @return void
	 */
	public function check_request() {
		/*
		* Validate incoming request
		 *
		 */
		/* phpcs:ignore WordPress.Security.NonceVerification  -- not saved just checking the request */
		if ( ! is_user_logged_in() && isset( $_REQUEST['author'] ) ) {
			/* phpcs:ignore WordPress.Security.NonceVerification  -- not saved just checking the request */
			$author = sanitize_text_field( wp_unslash( $_REQUEST['author'] ) );
			/* phpcs:ignore WordPress.Security.NonceVerification -- not saved just checking the request */
			if ( $this->ContainsNumbers( $author ) ) {
				$this->sue_log();
				/* phpcs:ignore WordPress.Security.NonceVerification  -- not saved just logging the request, not form input so no unslash*/
				wp_die( esc_html__( 'forbidden - number in author name not allowed = ', 'stop-user-enumeration' ) . esc_html( $author ), 403 );
			}
		}
	}

	/**
	 * Checks if a given string contains any numeric digits.
	 *
	 * This method uses a regular expression to determine if the input string
	 * contains any numeric digits (0-9).
	 *
	 * @param string $String The input string to check.
	 *
	 * @return bool Returns true if the string contains any numeric digits, false otherwise.
	 */
	private function ContainsNumbers( $String ) {
		return preg_match( '/\\d/', $String ) > 0;
	}

	/**
	 * Handles an attempted user enumeration: fires the attempt action and, when logging is on, logs it.
	 *
	 * The line goes to the system log when a syslog socket exists, otherwise to the PHP error log
	 * (containers often have no /dev/log, where syslog() silently drops the message).
	 * The line text is fixed so existing fail2ban filters keep matching.
	 *
	 * @return void
	 */
	private function sue_log() {
		$ip = $this->get_ip();

		if ( false === $ip ) {
			return;
		}

		if ( 'on' === Core::sue_get_option( 'log_auth', 'off' ) ) {
			$message     = 'Attempted user enumeration from ' . esc_html( $ip );
			$destination = $this->log_destination();

			if ( 'syslog' === $destination || 'both' === $destination ) {
				\openlog( 'wordpress(' . ( isset( $_SERVER['HTTP_HOST'] ) ? esc_html( sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) : '' ) . ')', LOG_NDELAY | LOG_PID, LOG_AUTH );
				\syslog( LOG_INFO, $message );
				\closelog();
			}
			if ( 'error_log' === $destination || 'both' === $destination ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the log fail2ban or the container reads
				error_log( $message );
			}
		}

		// Action hook for add-ons to process enumeration attempts (limit login, blocklists, etc.), whatever the log setting.
		do_action( 'stop_user_enumeration_attempt', $ip );
	}

	/**
	 * Works out where the enumeration log line goes.
	 *
	 * @return string 'syslog', 'error_log' or 'both'.
	 */
	private function log_destination() {
		$detected = 'error_log';
		if ( function_exists( 'syslog' ) ) {
			/**
			 * Filters the syslog socket paths checked before using syslog().
			 *
			 * @param string[] $sockets Socket paths.
			 */
			$sockets = (array) apply_filters( 'stop_user_enumeration_syslog_sockets', array( '/dev/log', '/var/run/syslog' ) );
			foreach ( $sockets as $socket ) {
				if ( is_string( $socket ) && '' !== $socket && file_exists( $socket ) ) {
					$detected = 'syslog';
					break;
				}
			}
		}

		/**
		 * Filters where the enumeration log line goes: 'syslog', 'error_log' or 'both'.
		 *
		 * @param string $detected The destination found automatically.
		 */
		$destination = apply_filters( 'stop_user_enumeration_log_destination', $detected );

		return in_array( $destination, array( 'syslog', 'error_log', 'both' ), true ) ? $destination : $detected;
	}

	/**
	 * Retrieves the IP address of the client making the request.
	 *
	 * See Client_IP for how proxies are handled. The stop_user_enumeration_ip
	 * filter can override the result.
	 *
	 * @return string|false The client's IP address if found, or false if not found.
	 */
	private function get_ip() {
		$ipaddress = Client_IP::resolve( $_SERVER );

		return apply_filters( 'stop_user_enumeration_ip', $ipaddress );
	}

	/**
	 * Restricts access to the User endpoint in the REST API to logged-in users only.
	 *
	 * This method checks if the 'stop_rest_user' option is enabled. If it is, it validates the REST request route
	 * to see if it matches the pattern for user endpoints. If the request is not from a logged-in user
	 * and does not match the exception pattern, it logs the attempt and returns an error.
	 *
	 * @param mixed $result The response to send to the client. Usually a WP_REST_Response or WP_Error.
	 * @param WP_REST_Server $server Server instance.
	 * @param WP_REST_Request $request Request used to generate the response.
	 *
	 * @return mixed The modified result or a WP_Error if access is denied.
	 */
	public function only_allow_logged_in_rest_access_to_users( $result, $server, $request ) {
		if ( 'on' === Core::sue_get_option( 'stop_rest_user', 'off' ) ) {
			// Get the actual REST route from the request object
			$route = $request->get_route();
			// Check if this is a users endpoint
			$pattern = apply_filters( 'stop_user_enumeration_rest_stop_match', '#^/wp/v[0-9]+/users#i' );
			if ( ! empty( $route ) && preg_match( $pattern, $route ) !== 0 ) {
				if ( ! is_user_logged_in() ) {
					// Check for simple-jwt-login exception - only in the actual route, not in parameters
					$exception = apply_filters( 'stop_user_enumeration_rest_allowed_match', '#^/simple-jwt-login/#i' );
					if ( preg_match( $exception, $route ) !== 0 ) {
						return $result; // Allow access for exception routes
					}

					// Get IP address for logging and filtering
					$ip = $this->get_ip();

					// Filter to allow extensions to determine if blocking should occur
					$should_block = apply_filters( 'stop_user_enumeration_should_block', true, $ip );

					if ( $should_block ) {
						$this->sue_log();

						return new WP_Error( 'rest_cannot_access', esc_html__( 'Only authenticated users can access the User endpoint REST API.', 'stop-user-enumeration' ), array( 'status' => rest_authorization_required_code() ) );
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Removes the author sitemap provider if the name is 'users'.
	 *
	 * This method is used to prevent the author sitemap from being generated.
	 *
	 * @param mixed $provider The current sitemap provider.
	 * @param string $name The name of the sitemap.
	 *
	 * @return mixed The modified sitemap provider or false if the name is 'users'.
	 */
	public function remove_author_sitemap( $provider, $name ) {
		if ( 'users' === $name ) {
			return false;
		}

		return $provider;
	}

	/**
	 * Removes the author URL from oEmbed data.
	 *
	 * This method unsets the 'author_url' field from the oEmbed response data.
	 *
	 * @param array $data The oEmbed response data.
	 *
	 * @return array The modified oEmbed response data.
	 */
	public function remove_author_url_from_oembed( $data ) {
		unset( $data['author_url'] );

		return $data;
	}
}
