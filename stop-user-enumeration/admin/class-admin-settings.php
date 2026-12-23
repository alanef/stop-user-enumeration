<?php
/**
 * Created
 * User: alan
 * Date: 04/04/18
 * Time: 13:45
 */

namespace Stop_User_Enumeration\Admin;

use Stop_User_Enumeration\Includes\User_Names;
use Stop_User_Enumeration\Includes\Username_Exposure;



/**
 * Class Admin_Settings
 * @package Stop_User_Enumeration\Admin
 */
class Admin_Settings extends Admin_Pages {

	protected $settings_page;
	protected $settings_page_id = 'settings_page_stop-user-enumeration';
	protected $option_group = 'stop-user-enumeration';
	protected $settings_title;


	/**
	 * Settings constructor.
	 *
	 * @param string $plugin_name
	 * @param string $version plugin version.
	 */

	public function __construct( $plugin_name, $version ) {
		$this->plugin_name    = $plugin_name;
		$this->version        = $version;
		parent::__construct();
	}


	public function register_settings() {
		/* Register our setting. */
		register_setting(
			$this->option_group,                         /* Option Group */
			'stop-user-enumeration',                   /* Option Name */
			array( $this, 'sanitize_settings' )          /* Sanitize Callback */
		);

		/* Add settings menu page */
		$this->settings_page = add_submenu_page(
			'stop-user-enumeration',
			'Settings', /* Page Title */
			'Settings',                       /* Menu Title */
			'manage_options',                 /* Capability */
			'stop-user-enumeration',                         /* Page Slug */
			array( $this, 'settings_page' )          /* Settings Page Function Callback */
		);

		register_setting(
			$this->option_group,                         /* Option Group */
			"{$this->option_group}-reset",                   /* Option Name */
			array( $this, 'reset_sanitize' )          /* Sanitize Callback */
		);

	}


	public function delete_options() {
		update_option( 'stop-user-enumeration', self::option_defaults( 'stop-user-enumeration' ) );

	}

	public static function option_defaults( $option ) {
		switch ( $option ) {
			case 'stop-user-enumeration':
				return array(
					// set defaults
					'stop_rest_user' => 'on',
					'stop_sitemap'   => 'on',
					'stop_oembed'    => 'on',
					'log_auth'       => 'on',
					'comment_jquery' => 'on',
				) + User_Names::DEFAULTS;
			default:
				return false;
		}
	}

	public function add_meta_boxes() {
		add_meta_box(
			'settings-1',                  /* Meta Box ID */
			esc_html__( 'Information', 'stop-user-enumeration' ),               /* Title */
			array( $this, 'meta_box_information' ),  /* Function Callback */
			$this->settings_page_id,               /* Screen: Our Settings Page */
			'normal',                 /* Context */
			'default'                 /* Priority */
		);
		add_meta_box(
			'settings-2',                  /* Meta Box ID */
			__( 'Options', 'stop-user-enumeration' ),               /* Title */
			array( $this, 'meta_box_options' ),  /* Function Callback */
			$this->settings_page_id,               /* Screen: Our Settings Page */
			'normal',                 /* Context */
			'default'                 /* Priority */
		);
		if ( current_user_can( 'list_users' ) ) {
			add_meta_box(
				'settings-3',
				__( 'Usernames', 'stop-user-enumeration' ),
				array( $this, 'meta_box_usernames' ),
				$this->settings_page_id,
				'normal',
				'default'
			);
		}
	}


	public function meta_box_information() {
		?>
        <table class="form-table">
            <tbody>
            <tr class="alternate">
                <th scope="row"><?php esc_html_e( 'About this Plugin', 'stop-user-enumeration' ); ?></th>
                <td><p>
						<?php esc_html_e( 'Stop User Enumeration detects attempts by malicious scanners to identify your users', 'stop-user-enumeration' ); ?>
                    </p>
                    <p>
						<?php
						esc_html_e(
							'If a bot or user is caught scanning for user names they are denied access and their IP is
                        logged',
							'stop-user-enumeration'
						);
						?>
                    </p>
                    <p>
						<?php
						esc_html_e(
							'When you are viewing an admin page, the plugin does nothing, this is designed this way as it is
                        assumed admin user have authority, bear this in mind when testing.',
							'stop-user-enumeration'
						);
						?>
                    </p><br>
                    <p>
						<?php
						esc_html_e(
							'This plugin is best used in conjunction with a blocking tool to exclude the IP for longer. If you
                        are on a VPS or dedicated server where you have root access you can install and configure',
							'stop-user-enumeration'
						);
						?>
                        <a href="https://www.fail2ban.org" target="_blank">fail2ban</a>.
						<?php esc_html_e( 'If your site is behind Cloudflare or another proxy, an iptables ban on your server will not stop visitors, so see the readme FAQ on fail2ban behind Cloudflare or another proxy.', 'stop-user-enumeration' ); ?></p><br>
                    <p>
						<?php esc_html_e( 'Also note: many users have a display name or nickname that is the same as their username, which shows the username in many places. The Usernames section below lists those users, with one-click fixes.', 'stop-user-enumeration' ); ?>
                    </p>
                </td>
            </tr>
            </tbody>
        </table>
		<?php
	}

	public function sanitize_settings( $settings ) {
		if ( ! isset( $settings['stop_rest_user'] ) ) {
			$settings['stop_rest_user'] = 'off';  // always set checkboxes if they dont exist
		}
		if ( ! isset( $settings['stop_sitemap'] ) ) {
			$settings['stop_sitemap'] = 'off';  // always set checkboxes if they dont exist
		}
		if ( ! isset( $settings['stop_oembed'] ) ) {
			$settings['stop_oembed'] = 'off';  // always set checkboxes if they dont exist
		}
		if ( ! isset( $settings['log_auth'] ) ) {
			$settings['log_auth'] = 'off';  // always set checkboxes if they dont exist
		}
		if ( ! isset( $settings['comment_jquery'] ) ) {
			$settings['comment_jquery'] = 'off';  // always set checkboxes if they dont exist
		}
		foreach ( array_keys( User_Names::DEFAULTS ) as $key ) {
			$settings[ $key ] = ( isset( $settings[ $key ] ) && 'on' === $settings[ $key ] ) ? 'on' : 'off';
		}

		return $settings;
	}


	public function meta_box_options() {
		?>
		<?php
		$options = get_option( 'stop-user-enumeration' );
		if ( ! isset( $options['stop_rest_user'] ) ) {
			$options['stop_rest_user'] = 'off';
		}
		if ( ! isset( $options['stop_sitemap'] ) ) {
			$options['stop_sitemap'] = 'off';
		}
		if ( ! isset( $options['stop_oembed'] ) ) {
			$options['stop_oembed'] = 'off';
		}
		if ( ! isset( $options['log_auth'] ) ) {
			$options['log_auth'] = 'off';
		}
		if ( ! isset( $options['comment_jquery'] ) ) {
			$options['comment_jquery'] = 'off';
		}
		foreach ( User_Names::UPGRADE_DEFAULTS as $key => $default ) {
			if ( ! isset( $options[ $key ] ) ) {
				$options[ $key ] = $default; // Sites upgraded from older versions.
			}
		}
		?>
        <table class="form-table">
            <tbody>
            <tr>
                <th scope="row"><?php esc_html_e( 'Stop REST API User calls', 'stop-user-enumeration' ); ?></th>
                <td>
                    <label for="stop-user-enumeration[stop_rest_user]"><input type="checkbox"
                                                                              name="stop-user-enumeration[stop_rest_user]"
                                                                              id="stop-user-enumeration[stop_rest_user]"
                                                                              value="on"
							<?php checked( 'on', $options['stop_rest_user'] ); ?>>
						<?php esc_html_e( 'WordPress allows anyone to find users by API call, by checking this box the calls will be restricted to logged in users only. Only untick this box if you need to allow unfettered API access to users', 'stop-user-enumeration' ); ?>
                    </label>
                </td>
            </tr>
            <tr class="alternate">
                <th scope="row"><?php esc_html_e( 'Stop oEmbed calls revealing user ids', 'stop-user-enumeration' ); ?></th>
                <td>
                    <label for="stop-user-enumeration[stop_oembed]"><input type="checkbox"
                                                                           name="stop-user-enumeration[stop_oembed]"
                                                                           id="stop-user-enumeration[stop_oembed]"
                                                                           value="on"
							<?php checked( 'on', $options['stop_oembed'] ); ?>>
						<?php esc_html_e( 'WordPress reveals the user login ID through oEmbed calls by including the Author Archive link which contains the user id. When in many cases just the Author Name is enough. Note: remember it is not good idea to have login user id equal to your display name', 'stop-user-enumeration' ); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Disable WP Core Author sitemaps', 'stop-user-enumeration' ); ?></th>
                <td>
                    <label for="stop-user-enumeration[stop_sitemap]"><input type="checkbox"
                                                                            name="stop-user-enumeration[stop_sitemap]"
                                                                            id="stop-user-enumeration[stop_sitemap]"
                                                                            value="on"
							<?php checked( 'on', $options['stop_sitemap'] ); ?>>
						<?php esc_html_e( 'WordPress provides sitemaps for built-in content types like pages and author archives out of the box. The Author sitemap exposes the user id.', 'stop-user-enumeration' ); ?>
                    </label>
                </td>
            </tr>
            <tr class="alternate">
                <th scope="row"><?php esc_html_e( 'log attempts to AUTH LOG', 'stop-user-enumeration' ); ?></th>
                <td>
                    <label for="stop-user-enumeration[log_auth]"><input type="checkbox"
                                                                        name="stop-user-enumeration[log_auth]"
                                                                        id="stop-user-enumeration[log_auth]"
                                                                        value="on"
							<?php checked( 'on', $options['log_auth'] ); ?>>
						<?php
						printf(
                                // translators: leave place holders
							esc_html__(
								'Leave this ticked if you are using %1$sFail2Ban%2$s on your VPS to block attempts at enumeration.%3$s If you are not running Fail2Ban or on a shared host this does not need to be ticked, however it normally will not cause a problem being ticked.',
								'stop-user-enumeration'
							),
							'<a href="http://www.fail2ban.org/wiki/index.php/Main_Page" target="_blank">',
							'</a>',
							'<br>'
						);
						?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Remove numbers from comment authors', 'stop-user-enumeration' ); ?></th>
                <td>
                    <label for="stop-user-enumeration[comment_jquery]"><input type="checkbox"
                                                                              name="stop-user-enumeration[comment_jquery]"
                                                                              id="stop-user-enumeration[comment_jquery]"
                                                                              value="on"
							<?php checked( 'on', $options['comment_jquery'] ); ?>>
						<?php
						esc_html_e(
							'This plugin uses JavaScript to remove any numbers from a comment author name, this is because numbers trigger enumeration checking. You can untick this if you do not use comments on your site or you use a different comment method than standard',
							'stop-user-enumeration'
						);
						?>
                    </label>
                </td>
            </tr>
            <?php
			$sue_rows = array(
				'new_user_hide_login'  => array(
					__( 'Hide usernames of new users', 'stop-user-enumeration' ),
					__( 'New users get a display name, nickname and author URL that do not show their username: first and last name when that is safe, otherwise "Author". Existing users are not changed.', 'stop-user-enumeration' ),
				),
				'strip_author_classes' => array(
					__( 'Remove author names from page classes', 'stop-user-enumeration' ),
					__( 'WordPress adds the author URL name to the page and comment HTML classes. Tick to remove those classes. Untick only if your theme styles them.', 'stop-user-enumeration' ),
				),
				'allow_slug_change'    => array(
					__( 'Allow author URL changes', 'stop-user-enumeration' ),
					__( 'Shows "Change author URL" for users whose author page address contains their username, and a bulk action on the Users screen. Warning: links to the old author page will stop working and search engines will drop the old address. There is no redirect from the old address.', 'stop-user-enumeration' ),
				),
			);
			$sue_alt  = false;
			foreach ( $sue_rows as $sue_key => $sue_text ) {
				$sue_alt = ! $sue_alt;
				?>
            <tr<?php echo $sue_alt ? ' class="alternate"' : ''; ?>>
                <th scope="row"><?php echo esc_html( $sue_text[0] ); ?></th>
                <td>
                    <label for="stop-user-enumeration[<?php echo esc_attr( $sue_key ); ?>]"><input type="checkbox"
                                name="stop-user-enumeration[<?php echo esc_attr( $sue_key ); ?>]"
                                id="stop-user-enumeration[<?php echo esc_attr( $sue_key ); ?>]"
                                value="on"
							<?php checked( 'on', $options[ $sue_key ] ); ?>>
						<?php echo esc_html( $sue_text[1] ); ?>
                    </label>
                </td>
            </tr>
				<?php
			}
			?>
            </tbody>
        </table>
		<?php
	}

	/**
	 * Steps for replacing a user whose username is easy to guess, using WordPress's own screens.
	 *
	 * @return void
	 */
	private function replace_user_help() {
		$steps = array(
			__( 'Go to Users, Add User. Choose a username that is not a name, the site name or the start of the email address. Give it the same role as the old user and a strong password. WordPress needs a different email address, so use another address you receive, for example yourname+new@example.com if your email provider supports that.', 'stop-user-enumeration' ),
			__( 'Log out, then log in as the new user to check it works. If you are replacing your own account, do the rest as the new user.', 'stop-user-enumeration' ),
			__( 'Go to Users, find the old user and choose Delete. Under "Attribute all content to", pick the new user, then confirm. Posts and pages move to the new user.', 'stop-user-enumeration' ),
			__( 'Edit the new user and change the email address to the old one if you want it back. For your own account WordPress emails a link to confirm the change.', 'stop-user-enumeration' ),
		);
		echo '<details id="sue-replace-user"><summary>' . esc_html__( 'How to replace a user whose username is easy to guess', 'stop-user-enumeration' ) . '</summary><ol>';
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p>' . esc_html__( 'Only posts and pages move to the new user. Things other plugins store against the old user, such as shop orders, form entries, course progress or two-factor settings, do not. Check those before deleting a user who is a customer or a member. On Multisite, deleting from the network removes the user from every site.', 'stop-user-enumeration' ) . '</p>';
		echo '<p>' . esc_html__( 'An easy username matters most with a weak password. Whatever the username, give every user a strong password.', 'stop-user-enumeration' ) . '</p>';
		echo '<p><a href="' . esc_url( 'https://fullworksplugins.com/docs/stop-user-enumeration/usage-stop-user-enumeration/how-to-replace-a-user-with-an-easy-to-guess-username/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the full guide, with screenshots', 'stop-user-enumeration' ) . '</a></p></details>';
	}

	/**
	 * Users whose public names show their username, or whose username is easy to guess.
	 * Links only: this box sits inside the settings form.
	 *
	 * @return void
	 */
	public function meta_box_usernames() {
		if ( ! current_user_can( 'list_users' ) ) {
			return;
		}
		if ( ! User_Names::enabled( 'strip_author_classes' ) ) {
			echo '<p>' . esc_html__( 'Author pages and comments still carry the author URL name in their HTML classes. To remove it, tick "Remove author names from page classes" in Options.', 'stop-user-enumeration' ) . '</p>';
		}
		$scan       = Username_Exposure::scan();
		$slug_on    = User_Names::enabled( 'allow_slug_change' );
		$field_text = array(
			'display_name'  => __( 'display name', 'stop-user-enumeration' ),
			'nickname'      => __( 'nickname', 'stop-user-enumeration' ),
			'user_nicename' => __( 'author URL', 'stop-user-enumeration' ),
		);
		if ( ! $scan['rows'] ) {
			echo '<p>' . esc_html__( 'No user has a display name, nickname or author URL that shows their username, and no username is easy to guess.', 'stop-user-enumeration' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'These users show their username publicly, or have a username that is easy to guess. Names and author URLs can be changed here. WordPress cannot change a username, but you can replace the user with a new one.', 'stop-user-enumeration' ) . '</p>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Username', 'stop-user-enumeration' ) . '</th><th>' . esc_html__( 'Shown in', 'stop-user-enumeration' ) . '</th><th>' . esc_html__( 'Easy to guess', 'stop-user-enumeration' ) . '</th><th>' . esc_html__( 'Actions', 'stop-user-enumeration' ) . '</th></tr></thead><tbody>';
			foreach ( $scan['rows'] as $row ) {
				$user  = $row['user'];
				$shown = array();
				foreach ( $row['exposed'] as $field ) {
					$shown[] = $field_text[ $field ];
				}
				$links = array();
				if ( current_user_can( 'edit_user', $user->ID ) ) {
					$links[] = '<a href="' . esc_url( get_edit_user_link( $user->ID ) ) . '">' . esc_html__( 'Edit user', 'stop-user-enumeration' ) . '</a>';
					if ( array_intersect( $row['exposed'], array( 'display_name', 'nickname' ) ) ) {
						$links[] = '<a href="' . esc_url( User_Names::fix_url( $user->ID, 'name' ) ) . '">' . esc_html__( 'Change display name', 'stop-user-enumeration' ) . '</a>';
					}
					if ( $slug_on && in_array( 'user_nicename', $row['exposed'], true ) ) {
						$links[] = '<a href="' . esc_url( User_Names::fix_url( $user->ID, 'slug' ) ) . '" onclick="return confirm(\'' . esc_js( User_Names::slug_warning() ) . '\');">' . esc_html__( 'Change author URL', 'stop-user-enumeration' ) . '</a>';
					}
				}
				if ( $row['obvious'] ) {
					$links[] = '<a href="#sue-replace-user">' . esc_html__( 'How to replace', 'stop-user-enumeration' ) . '</a>';
				}
				echo '<tr><td>' . esc_html( $user->user_login ) . '</td><td>' . esc_html( implode( ', ', $shown ) ) . '</td><td>' . ( $row['obvious'] ? esc_html__( 'Yes', 'stop-user-enumeration' ) : '' ) . '</td><td>';
				// Each link is built from esc_url, esc_js and esc_html above; kses would strip the confirm.
				echo implode( ' | ', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			$this->replace_user_help();
		}
		if ( $scan['checked'] < $scan['total'] ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: users checked, 2: total users */
					__( 'Checked %1$d of %2$d users, administrators, editors and authors first.', 'stop-user-enumeration' ),
					$scan['checked'],
					$scan['total']
				)
			) . '</p>';
		}
		if ( ! $slug_on ) {
			echo '<p>' . esc_html__( 'To change author URLs, tick "Allow author URL changes" in Options.', 'stop-user-enumeration' ) . '</p>';
		}
		if ( Username_Exposure::community_plugins_active() && ! User_Names::change_slug_on_create() ) {
			echo '<p>' . esc_html__( 'BuddyPress or bbPress is active, so new users keep the author URL WordPress gives them. Their display names are still protected.', 'stop-user-enumeration' ) . '</p>';
		}
	}

}
