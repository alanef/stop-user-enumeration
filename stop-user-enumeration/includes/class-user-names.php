<?php
/**
 * Keeps usernames out of public names, URLs and CSS classes.
 *
 * Creation-time defaults, class filters, the profile notice and one-click fixes, the
 * users.php bulk action, the user-new.php warning and the Site Health test.
 *
 * @package Stop_User_Enumeration
 */

namespace Stop_User_Enumeration\Includes;

class User_Names {

	/** Defaults written on a fresh install (and by Reset). */
	const DEFAULTS = array(
		'new_user_hide_login'  => 'on',
		'strip_author_classes' => 'on',
		'allow_slug_change'    => 'off',
	);

	/**
	 * Values for keys missing from an existing install's settings (upgraded from 1.8.x or earlier).
	 * Classes stay as they were, so a theme that styles them does not change without the owner choosing it.
	 */
	const UPGRADE_DEFAULTS = array(
		'new_user_hide_login'  => 'on',
		'strip_author_classes' => 'off',
		'allow_slug_change'    => 'off',
	);

	/**
	 * Is a setting on? Missing keys mean an upgraded site, so they use UPGRADE_DEFAULTS.
	 *
	 * @param string $key Setting key.
	 *
	 * @return bool
	 */
	public static function enabled( $key ) {
		return 'on' === Core::sue_get_option( $key, self::UPGRADE_DEFAULTS[ $key ] );
	}

	/**
	 * Nonce'd admin-post link for a fix.
	 *
	 * @param int    $user_id User to fix.
	 * @param string $what    'name' or 'slug'.
	 *
	 * @return string
	 */
	public static function fix_url( $user_id, $what ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'sue_fix_user',
					'user_id' => (int) $user_id,
					'what'    => $what,
				),
				admin_url( 'admin-post.php' )
			),
			self::nonce_action( $user_id, $what )
		);
	}

	/**
	 * Nonce action for one fix on one user, so a display-name link cannot change the slug.
	 *
	 * @param int    $user_id User.
	 * @param string $what    'name' or 'slug'.
	 *
	 * @return string
	 */
	public static function nonce_action( $user_id, $what ) {
		return 'sue_fix_user_' . ( 'slug' === $what ? 'slug' : 'name' ) . '_' . (int) $user_id;
	}

	/**
	 * Should creation change the slug? Filterable, so sites with community plugins can opt out.
	 *
	 * @return bool
	 */
	public static function change_slug_on_create() {
		return (bool) apply_filters( 'stop_user_enumeration_change_slug_on_create', true );
	}

	/* Creation ---------------------------------------------------------------- */

	/**
	 * wp_pre_insert_user_data: on insert only, keep the login out of display name and slug.
	 *
	 * @param array    $data     Row data.
	 * @param bool     $update   Whether this is an update.
	 * @param int|null $user_id  User ID on update.
	 * @param array    $userdata Raw data passed to wp_insert_user.
	 *
	 * @return array
	 */
	public function filter_new_user_data( $data, $update, $user_id = null, $userdata = array() ) {
		if ( $update || ! self::enabled( 'new_user_hide_login' ) ) {
			return $data;
		}
		$login = $data['user_login'];
		if ( Username_Exposure::exposes_login( $data['display_name'], $login ) ) {
			// Core has already sanitised display_name; ours is built later from raw input, so filter it the same way.
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's own filters, applied as core does.
			$data['display_name'] = apply_filters(
				'pre_user_display_name',
				Username_Exposure::display_name_for(
					apply_filters( 'pre_user_first_name', $userdata['first_name'] ?? '' ),
					apply_filters( 'pre_user_last_name', $userdata['last_name'] ?? '' ),
					$login
				)
			);
			// phpcs:enable
		}
		if ( self::change_slug_on_create() && Username_Exposure::reveals( $data['user_nicename'], $login, $data['user_email'] ) ) {
			$data['user_nicename'] = Username_Exposure::new_slug( $data['display_name'], $login, $data['user_email'] );
		}

		return $data;
	}

	/**
	 * insert_user_meta: on insert only, keep the login out of the nickname.
	 *
	 * @param array    $meta   User meta.
	 * @param \WP_User $user   The new user.
	 * @param bool     $update Whether this is an update.
	 *
	 * @return array
	 */
	public function filter_new_user_meta( $meta, $user, $update ) {
		if ( $update || ! self::enabled( 'new_user_hide_login' ) ) {
			return $meta;
		}
		if ( Username_Exposure::exposes_login( $meta['nickname'], $user->user_login ) ) {
			$meta['nickname'] = Username_Exposure::exposes_login( $user->display_name, $user->user_login )
				? Username_Exposure::neutral_name()
				: $user->display_name;
		}

		return $meta;
	}

	/* Classes ----------------------------------------------------------------- */

	/**
	 * body_class: remove author-<slug> and author-<id> on author archives.
	 *
	 * @param string[] $classes Classes.
	 *
	 * @return string[]
	 */
	public function filter_body_class( $classes ) {
		if ( ! self::enabled( 'strip_author_classes' ) || ! is_author() ) {
			return $classes;
		}
		$author = get_queried_object();
		if ( ! $author instanceof \WP_User ) {
			return $classes;
		}
		$remove = array(
			'author-' . sanitize_html_class( $author->user_nicename, $author->ID ),
			'author-' . $author->ID,
		);

		return array_values( array_diff( $classes, $remove ) );
	}

	/**
	 * comment_class: remove comment-author-<slug>. byuser and bypostauthor stay.
	 *
	 * @param string[]         $classes    Classes.
	 * @param string|string[]  $css_class  Extra classes.
	 * @param int              $comment_id Comment ID.
	 * @param \WP_Comment|null $comment    Comment.
	 *
	 * @return string[]
	 */
	public function filter_comment_class( $classes, $css_class = '', $comment_id = 0, $comment = null ) {
		if ( ! self::enabled( 'strip_author_classes' ) || ! $comment || empty( $comment->user_id ) ) {
			return $classes;
		}
		$user = get_userdata( (int) $comment->user_id );
		if ( ! $user ) {
			return $classes;
		}
		$remove = 'comment-author-' . sanitize_html_class( $user->user_nicename, $comment->user_id );

		return array_values( array_diff( $classes, array( $remove ) ) );
	}

	/* Fixes ------------------------------------------------------------------- */

	/**
	 * Fix one user, after checking the nonce and edit_user.
	 *
	 * @param int    $user_id User to fix.
	 * @param string $what    'name' (display name and nickname) or 'slug' (also the author URL).
	 * @param string $nonce   Nonce for nonce_action( $user_id, $what ).
	 *
	 * @return string[]|\WP_Error Fields changed.
	 */
	public function fix_user( $user_id, $what, $nonce ) {
		$user_id = (int) $user_id;
		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $user_id, $what ) ) ) {
			return new \WP_Error( 'sue_bad_nonce', __( 'The link has expired. Please try again.', 'stop-user-enumeration' ) );
		}
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return new \WP_Error( 'sue_forbidden', __( 'You are not allowed to edit this user.', 'stop-user-enumeration' ) );
		}

		return $this->apply_fix( $user_id, $what );
	}

	/**
	 * Change the user's names (and, for 'slug', the author URL). Callers check permission.
	 *
	 * @param int    $user_id User.
	 * @param string $what    'name' or 'slug'.
	 *
	 * @return string[]|\WP_Error Fields changed.
	 */
	private function apply_fix( $user_id, $what ) {
		if ( 'slug' === $what && ! self::enabled( 'allow_slug_change' ) ) {
			return new \WP_Error( 'sue_slug_disabled', __( 'Changing author URLs is turned off in Stop User Enumeration settings.', 'stop-user-enumeration' ) );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return new \WP_Error( 'sue_no_user', __( 'User not found.', 'stop-user-enumeration' ) );
		}
		$login   = $user->user_login;
		$name    = Username_Exposure::display_name_for( $user->first_name, $user->last_name, $login );
		$update  = array( 'ID' => $user_id );
		$display = $user->display_name;
		if ( Username_Exposure::exposes_login( $user->display_name, $login ) ) {
			$update['display_name'] = $name;
			$display                = $name;
		}
		if ( Username_Exposure::exposes_login( $user->nickname, $login ) ) {
			$update['nickname'] = $name;
		}
		if ( 'slug' === $what && Username_Exposure::exposes_login( $user->user_nicename, $login ) ) {
			$update['user_nicename'] = Username_Exposure::new_slug( $display, $login, $user->user_email, $user_id );
		}
		if ( count( $update ) > 1 ) {
			$result = wp_update_user( $update );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( isset( $update['user_nicename'] ) ) {
			/**
			 * Fires after a user's author URL was changed. The old slug is deliberately not passed.
			 *
			 * @param int $user_id User.
			 */
			do_action( 'stop_user_enumeration_author_slug_changed', $user_id );
		}
		unset( $update['ID'] );

		return array_keys( $update );
	}

	/**
	 * admin-post.php?action=sue_fix_user
	 *
	 * @return void
	 */
	public function handle_fix_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified in fix_user().
		$user_id = isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0;
		$what    = isset( $_GET['what'] ) && 'slug' === $_GET['what'] ? 'slug' : 'name';
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable
		$result = $this->fix_user( $user_id, $what, $nonce );
		$back   = wp_get_referer();
		if ( ! $back ) {
			$back = get_edit_user_link( $user_id );
		}
		if ( ! $back ) {
			$back = admin_url( 'profile.php' );
		}
		$back = remove_query_arg( array( 'sue_fixed', 'sue_error' ), $back );
		$back = is_wp_error( $result )
			? add_query_arg( 'sue_error', $result->get_error_code(), $back )
			: add_query_arg( 'sue_fixed', $what, $back );
		wp_safe_redirect( $back );
		exit;
	}

	/* Notices ----------------------------------------------------------------- */

	/**
	 * Notice on profile.php and user-edit.php when the user's names show their username.
	 *
	 * @return void
	 */
	public function profile_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'profile', 'user-edit' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$user_id = 'profile' === $screen->id ? get_current_user_id() : ( isset( $_GET['user_id'] ) ? absint( $_GET['user_id'] ) : 0 );
		if ( ! $user_id || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$this->result_notice();
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$exposed = Username_Exposure::user_exposure( $user );
		if ( ! $exposed ) {
			return;
		}
		$name_exposed = array_intersect( $exposed, array( 'display_name', 'nickname' ) );
		$slug_exposed = in_array( 'user_nicename', $exposed, true );
		echo '<div class="notice notice-warning"><p>';
		if ( $name_exposed ) {
			esc_html_e( 'The name shown publicly for this user includes their username, which makes it easier to guess.', 'stop-user-enumeration' );
			echo ' <a class="button button-small" href="' . esc_url( self::fix_url( $user_id, 'name' ) ) . '">' . esc_html__( 'Change display name', 'stop-user-enumeration' ) . '</a>';
		}
		if ( $slug_exposed ) {
			echo $name_exposed ? '</p><p>' : '';
			esc_html_e( 'This user\'s author page address includes their username.', 'stop-user-enumeration' );
			if ( self::enabled( 'allow_slug_change' ) ) {
				echo ' <a class="button button-small" href="' . esc_url( self::fix_url( $user_id, 'slug' ) ) . '" onclick="return confirm(\'' . esc_js( self::slug_warning() ) . '\');">' . esc_html__( 'Change author URL', 'stop-user-enumeration' ) . '</a>';
			} else {
				echo ' ';
				esc_html_e( 'An administrator can allow author URL changes in Stop User Enumeration settings.', 'stop-user-enumeration' );
			}
		}
		echo '</p></div>';
	}

	/**
	 * The warning shown before an author URL changes.
	 *
	 * @return string
	 */
	public static function slug_warning() {
		return __( 'This also changes the display name and nickname. Links to this author\'s old archive page will stop working. Search engines will drop the old address. Continue?', 'stop-user-enumeration' );
	}

	/**
	 * Result of a fix started from the Usernames audit on the settings page.
	 *
	 * @return void
	 */
	public function settings_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_stop-user-enumeration' !== $screen->id || ! current_user_can( 'list_users' ) ) {
			return;
		}
		$this->result_notice();
	}

	/**
	 * Success or error after a fix link.
	 *
	 * @return void
	 */
	private function result_notice() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['sue_fixed'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Updated: the username no longer shows in this user\'s public names.', 'stop-user-enumeration' ) . '</p></div>';
		} elseif ( isset( $_GET['sue_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Nothing was changed. The link may have expired, or you may not be allowed to edit this user.', 'stop-user-enumeration' ) . '</p></div>';
		}
		// phpcs:enable
	}

	/* Bulk action ------------------------------------------------------------- */

	/**
	 * bulk_actions-users
	 *
	 * @param array $actions Actions.
	 *
	 * @return array
	 */
	public function add_bulk_action( $actions ) {
		if ( self::enabled( 'allow_slug_change' ) && current_user_can( 'edit_users' ) ) {
			$actions['sue_change_author_url'] = __( 'Hide username from name and author URL', 'stop-user-enumeration' );
		}

		return $actions;
	}

	/**
	 * handle_bulk_actions-users. Core does not check the nonce for plugin actions, so we do.
	 *
	 * @param string $sendback Redirect URL.
	 * @param string $action   Action.
	 * @param int[]  $user_ids Users.
	 *
	 * @return string
	 */
	public function handle_bulk_action( $sendback, $action, $user_ids ) {
		if ( 'sue_change_author_url' !== $action ) {
			return $sendback;
		}
		check_admin_referer( 'bulk-users' );
		$changed = 0;
		$skipped = 0;
		foreach ( (array) $user_ids as $user_id ) {
			$user_id = (int) $user_id;
			if ( ! current_user_can( 'edit_user', $user_id ) ) {
				++$skipped;
				continue;
			}
			$result = $this->apply_fix( $user_id, 'slug' );
			if ( is_wp_error( $result ) || ! $result ) {
				++$skipped;
			} else {
				++$changed;
			}
		}

		return add_query_arg(
			array(
				'sue_changed' => $changed,
				'sue_skipped' => $skipped,
			),
			$sendback
		);
	}

	/**
	 * Counts after the bulk action, on users.php.
	 *
	 * @return void
	 */
	public function bulk_notice() {
		$screen = get_current_screen();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! $screen || 'users' !== $screen->id || ! isset( $_GET['sue_changed'] ) ) {
			return;
		}
		$changed = absint( $_GET['sue_changed'] );
		$skipped = isset( $_GET['sue_skipped'] ) ? absint( $_GET['sue_skipped'] ) : 0;
		// phpcs:enable
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(
			sprintf(
				/* translators: 1: users changed, 2: users unchanged */
				__( 'Users updated: %1$d. Unchanged or not allowed: %2$d.', 'stop-user-enumeration' ),
				$changed,
				$skipped
			)
		) . '</p></div>';
	}

	/* New users --------------------------------------------------------------- */

	/**
	 * Warning script on user-new.php.
	 *
	 * @param string $hook_suffix Admin page.
	 *
	 * @return void
	 */
	public function enqueue_user_new( $hook_suffix ) {
		if ( 'user-new.php' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script(
			'stop-user-enumeration-user-new',
			plugin_dir_url( __DIR__ ) . 'admin/js/user-new.js',
			array(),
			STOP_USER_ENUMERATION_PLUGIN_VERSION,
			array( 'in_footer' => true )
		);
		wp_localize_script(
			'stop-user-enumeration-user-new',
			'stopUserEnumerationUserNew',
			array(
				'obvious' => Username_Exposure::obvious_list(),
				'message' => __( 'This username is easy to guess. Usernames cannot be changed later, so choose one that is not your name, the site name or the start of the email address.', 'stop-user-enumeration' ),
			)
		);
	}

	/**
	 * user_register: remember to warn the admin who just created an easy-to-guess login.
	 *
	 * @param int $user_id New user.
	 *
	 * @return void
	 */
	public function after_user_register( $user_id ) {
		if ( ! is_admin() || ! did_action( 'load-user-new.php' ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( $user && Username_Exposure::is_obvious_login( $user->user_login, $user->user_email ) ) {
			set_transient( 'sue_obvious_login_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Show the warning once, on the page after creation.
	 *
	 * @return void
	 */
	public function new_user_notice() {
		$key = 'sue_obvious_login_' . get_current_user_id();
		if ( ! get_transient( $key ) ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'The username you just created is easy to guess. Usernames cannot be changed later; consider deleting this user and choosing another.', 'stop-user-enumeration' ) . '</p></div>';
	}

	/* Site Health ------------------------------------------------------------- */

	/**
	 * site_status_tests
	 *
	 * @param array $tests Tests.
	 *
	 * @return array
	 */
	public function add_site_health_test( $tests ) {
		$tests['direct']['stop_user_enumeration_usernames'] = array(
			'label' => __( 'Usernames are not shown publicly', 'stop-user-enumeration' ),
			'test'  => array( $this, 'site_health_test' ),
		);

		return $tests;
	}

	/**
	 * Counts only, never usernames: Site Health text gets pasted into support forums.
	 *
	 * @return array
	 */
	public function site_health_test() {
		$scan    = Username_Exposure::scan();
		$exposed = 0;
		$obvious = 0;
		foreach ( $scan['rows'] as $row ) {
			$exposed += $row['exposed'] ? 1 : 0;
			$obvious += $row['obvious'] ? 1 : 0;
		}
		$result = array(
			'label'       => __( 'Usernames are not shown publicly', 'stop-user-enumeration' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'stop-user-enumeration' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'No user has a display name, nickname or author URL that shows their username.', 'stop-user-enumeration' ) . '</p>',
			'actions'     => '',
			'test'        => 'stop_user_enumeration_usernames',
		);
		if ( $exposed || $obvious ) {
			$result['status']      = 'recommended';
			$result['label']       = __( 'Some usernames are shown publicly or easy to guess', 'stop-user-enumeration' );
			$result['description'] = '<p>' . esc_html(
				sprintf(
					/* translators: 1: number of users whose names show the username, 2: number with easy-to-guess usernames */
					__( 'Users whose display name, nickname or author URL shows their username: %1$d. Users with an easy-to-guess username: %2$d.', 'stop-user-enumeration' ),
					$exposed,
					$obvious
				)
			) . '</p>';
			$result['actions']     = '<p><a href="' . esc_url( admin_url( 'options-general.php?page=stop-user-enumeration' ) ) . '">' . esc_html__( 'Review users in Stop User Enumeration settings', 'stop-user-enumeration' ) . '</a></p>';
		}
		if ( $scan['checked'] < $scan['total'] ) {
			$result['description'] .= '<p>' . esc_html(
				sprintf(
					/* translators: 1: users checked, 2: total users */
					__( 'Checked %1$d of %2$d users, administrators, editors and authors first.', 'stop-user-enumeration' ),
					$scan['checked'],
					$scan['total']
				)
			) . '</p>';
		}

		return $result;
	}
}
