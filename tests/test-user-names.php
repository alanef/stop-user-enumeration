<?php
/**
 * Tests for the username hooks: creation defaults, classes, fixes, old slugs, Site Health.
 *
 * @package Stop_User_Enumeration
 */

use Stop_User_Enumeration\Includes\User_Names;
use Stop_User_Enumeration\Includes\Username_Exposure;

class Test_User_Names extends WP_UnitTestCase {

	/** @var User_Names */
	private $names;

	public function setUp(): void {
		parent::setUp();
		$this->names = new User_Names();
		$this->set_options( array() );
	}

	private function set_options( $overrides ) {
		update_option(
			'stop-user-enumeration',
			array_merge(
				array(
					'stop_rest_user'       => 'on',
					'stop_sitemap'         => 'on',
					'stop_oembed'          => 'on',
					'log_auth'             => 'on',
					'comment_jquery'       => 'on',
					'new_user_hide_login'  => 'on',
					'strip_author_classes' => 'on',
					'allow_slug_change'    => 'off',
				),
				$overrides
			)
		);
	}

	private function insert( $login, $extra = array() ) {
		$id = wp_insert_user(
			array_merge(
				array(
					'user_login' => $login,
					'user_pass'  => wp_generate_password(),
					'user_email' => $login . '@example.net',
				),
				$extra
			)
		);
		$this->assertIsInt( $id );

		return get_userdata( $id );
	}

	/* Creation ---------------------------------------------------------------- */

	public function test_creation_on_hides_login() {
		$user = $this->insert( 'alan', array( 'first_name' => 'Alan', 'last_name' => 'Fuller' ) );
		$this->assertSame( array(), Username_Exposure::user_exposure( $user ) );
		$this->assertSame( 'Author', $user->display_name );
		$this->assertSame( 'Author', get_user_meta( $user->ID, 'nickname', true ) );
		$this->assertMatchesRegularExpression( '/^author-[a-z0-9]{8}$/', $user->user_nicename );
	}

	public function test_creation_uses_safe_real_name() {
		$user = $this->insert( 'k7walrus', array( 'first_name' => 'Carol', 'last_name' => 'Jones' ) );
		$this->assertSame( 'Carol Jones', $user->display_name );
		$this->assertSame( 'carol-jones', $user->user_nicename );
	}

	public function test_creation_keeps_explicit_safe_display_name() {
		$user = $this->insert( 'k7walrus', array( 'display_name' => 'The Walrus Desk' ) );
		$this->assertSame( 'The Walrus Desk', $user->display_name );
	}

	public function test_colliding_names_get_unique_slugs() {
		$one = $this->insert( 'k7walrus', array( 'first_name' => 'Carol', 'last_name' => 'Jones' ) );
		$two = $this->insert( 'q9otter', array( 'first_name' => 'Carol', 'last_name' => 'Jones' ) );
		$this->assertNotSame( $one->user_nicename, $two->user_nicename );
		$this->assertSame( 'Carol Jones', $two->display_name );
	}

	public function test_creation_off_is_core_behaviour() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user = $this->insert( 'alan' );
		$this->assertSame( 'alan', $user->display_name );
		$this->assertSame( 'alan', $user->user_nicename );
		$this->assertSame( 'alan', get_user_meta( $user->ID, 'nickname', true ) );
	}

	public function test_update_is_never_changed() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user = $this->insert( 'alan' );
		$this->set_options( array() );
		wp_update_user( array( 'ID' => $user->ID, 'description' => 'x' ) );
		$user = get_userdata( $user->ID );
		$this->assertSame( 'alan', $user->display_name );
		$this->assertSame( 'alan', $user->user_nicename );
	}

	/* Classes ----------------------------------------------------------------- */

	private function author_archive_classes() {
		$this->set_permalink_structure( '/%postname%/' );
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user = $this->insert( 'jsmith', array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$this->go_to( get_author_posts_url( $user->ID ) );
		$this->assertTrue( is_author() );

		return array( $user, get_body_class() );
	}

	public function test_body_class_removed_when_on() {
		list( $user, $classes ) = $this->author_archive_classes();
		$this->assertNotContains( 'author-jsmith', $classes );
		$this->assertNotContains( 'author-' . $user->ID, $classes );
		$this->assertContains( 'author', $classes );
	}

	public function test_body_class_kept_when_off() {
		$this->set_options( array( 'strip_author_classes' => 'off' ) );
		$this->set_permalink_structure( '/%postname%/' );
		$user = $this->insert( 'jsmith' );
		self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$this->go_to( get_author_posts_url( $user->ID ) );
		$classes = get_body_class();
		$this->assertContains( 'author-' . $user->user_nicename, $classes );
		$this->assertContains( 'author-' . $user->ID, $classes );
	}

	public function test_comment_class() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user    = $this->insert( 'jsmith' );
		$post_id = self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$cid     = self::factory()->comment->create( array( 'comment_post_ID' => $post_id, 'user_id' => $user->ID ) );

		$out = get_comment_class( '', $cid, $post_id );
		$this->assertNotContains( 'comment-author-jsmith', $out );
		$this->assertContains( 'byuser', $out );
		$this->assertContains( 'bypostauthor', $out );

		$this->set_options( array( 'strip_author_classes' => 'off' ) );
		$out = get_comment_class( '', $cid, $post_id );
		$this->assertContains( 'comment-author-jsmith', $out );
	}

	/* Fix handler ------------------------------------------------------------- */

	private function nonce_for( $user_id, $what ) {
		return wp_create_nonce( 'sue_fix_user_' . $what . '_' . $user_id );
	}

	public function tearDown(): void {
		unset( $_REQUEST['_wpnonce'], $_REQUEST['_wp_http_referer'] );
		parent::tearDown();
	}

	private function exposed_target() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user = $this->insert( 'jsmith', array( 'first_name' => 'Carol', 'last_name' => 'Jones', 'display_name' => 'jsmith', 'role' => 'author' ) );
		$this->assertSame( array( 'display_name', 'nickname', 'user_nicename' ), Username_Exposure::user_exposure( $user ) );
		$this->set_options( array( 'allow_slug_change' => 'on' ) );

		return $user;
	}

	public function test_fix_rejects_bad_nonce() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $target->ID, 'name', 'not-a-nonce' );
		$this->assertWPError( $result );
		$this->assertSame( 'sue_bad_nonce', $result->get_error_code() );
		$this->assertSame( 'jsmith', get_userdata( $target->ID )->display_name );
	}

	public function test_fix_rejects_user_without_edit_user() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = $this->names->fix_user( $target->ID, 'name', $this->nonce_for( $target->ID, 'name' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'sue_forbidden', $result->get_error_code() );
		$this->assertSame( 'jsmith', get_userdata( $target->ID )->display_name );
	}

	public function test_fix_succeeds_for_admin_on_same_call() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $target->ID, 'name', $this->nonce_for( $target->ID, 'name' ) );
		$this->assertNotWPError( $result );
		$after = get_userdata( $target->ID );
		$this->assertSame( 'Carol Jones', $after->display_name );
		$this->assertSame( 'Carol Jones', get_user_meta( $target->ID, 'nickname', true ) );
		$this->assertSame( 'jsmith', $after->user_nicename, 'name fix never touches the slug' );
	}

	public function test_user_can_fix_own_name() {
		$target = $this->exposed_target();
		wp_set_current_user( $target->ID );
		$result = $this->names->fix_user( $target->ID, 'name', $this->nonce_for( $target->ID, 'name' ) );
		$this->assertNotWPError( $result );
		$this->assertSame( 'Carol Jones', get_userdata( $target->ID )->display_name );
	}

	public function test_slug_fix_refused_when_setting_off() {
		$target = $this->exposed_target();
		$this->set_options( array( 'allow_slug_change' => 'off' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $target->ID, 'slug', $this->nonce_for( $target->ID, 'slug' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'sue_slug_disabled', $result->get_error_code() );
		$this->assertSame( 'jsmith', get_userdata( $target->ID )->user_nicename );
	}

	/* Old slugs ---------------------------------------------------------------- */

	public function test_old_slug_is_plain_404_like_unknown_slug() {
		$this->set_permalink_structure( '/%postname%/' );
		$target = $this->exposed_target();
		self::factory()->post->create( array( 'post_author' => $target->ID ) );
		$old_url = get_author_posts_url( $target->ID );
		$this->assertStringContainsString( '/author/jsmith/', $old_url );

		$changed = 0;
		add_action(
			'stop_user_enumeration_author_slug_changed',
			function () use ( &$changed ) {
				++$changed;
			}
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $target->ID, 'slug', $this->nonce_for( $target->ID, 'slug' ) );
		$this->assertNotWPError( $result );
		$this->assertSame( 1, $changed );

		$after = get_userdata( $target->ID );
		$this->assertNotSame( 'jsmith', $after->user_nicename );
		$this->assertFalse( Username_Exposure::reveals( $after->user_nicename, 'jsmith', 'jsmith@example.net' ) );

		wp_set_current_user( 0 );
		$never = home_url( '/author/never-existed-x1/' );
		foreach ( array( $old_url, $never ) as $url ) {
			$this->go_to( $url );
			$this->assertTrue( is_404(), $url );
			$this->assertEmpty( redirect_canonical( $url, false ), $url );
		}

		// Positive control: the new slug resolves.
		$this->go_to( get_author_posts_url( $target->ID ) );
		$this->assertTrue( is_author() );
	}

	/* Site Health ------------------------------------------------------------- */

	public function test_site_health_counts_only() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$this->insert( 'zqxlogin' );
		$result = $this->names->site_health_test();
		$this->assertSame( 'recommended', $result['status'] );
		$this->assertStringNotContainsString( 'zqxlogin', wp_json_encode( $result ) );
	}

	public function test_site_health_good_when_clean() {
		// The test suite's own "admin" user is an easy-to-guess login: start from no users.
		foreach ( get_users() as $u ) {
			wp_delete_user( $u->ID );
		}
		$this->insert( 'k7walrus', array( 'first_name' => 'Carol', 'last_name' => 'Jones', 'user_email' => 'carol@example.net' ) );
		$result = $this->names->site_health_test();
		$this->assertSame( 'good', $result['status'] );
	}

	/* Review fixes ------------------------------------------------------------ */

	public function test_name_nonce_does_not_allow_slug_change() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $target->ID, 'slug', $this->nonce_for( $target->ID, 'name' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'sue_bad_nonce', $result->get_error_code() );
		$this->assertSame( 'jsmith', get_userdata( $target->ID )->user_nicename );
	}

	public function test_bulk_action_without_nonce_dies_and_changes_nothing() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$died = false;
		try {
			$this->names->handle_bulk_action( admin_url( 'users.php' ), 'sue_change_author_url', array( $target->ID ) );
		} catch ( WPDieException $e ) {
			$died = true;
		}
		$this->assertTrue( $died, 'bulk action must check the bulk-users nonce' );
		$this->assertSame( 'jsmith', get_userdata( $target->ID )->user_nicename );
	}

	public function test_bulk_action_with_nonce_changes_slug() {
		$target = $this->exposed_target();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( 'bulk-users' );
		$back = $this->names->handle_bulk_action( admin_url( 'users.php' ), 'sue_change_author_url', array( $target->ID ) );
		$this->assertStringContainsString( 'sue_changed=1', $back );
		$this->assertNotSame( 'jsmith', get_userdata( $target->ID )->user_nicename );
	}

	public function test_bulk_action_ignores_other_actions_without_nonce() {
		$this->assertSame( 'x', $this->names->handle_bulk_action( 'x', 'delete', array( 1 ) ) );
	}

	public function test_long_non_latin_name_still_creates_user() {
		$user = $this->insert( 'k7walrus', array( 'first_name' => 'Владимир', 'last_name' => 'Константинопольский' ) );
		$this->assertSame( 'Владимир Константинопольский', $user->display_name );
		$this->assertLessThanOrEqual( 50, strlen( $user->user_nicename ) );
		$this->assertStringStartsWith( 'author-', $user->user_nicename );
	}

	public function test_slug_fix_with_long_name_succeeds() {
		$this->set_options( array( 'new_user_hide_login' => 'off' ) );
		$user = $this->insert( 'vkonst', array( 'first_name' => 'Владимир', 'last_name' => 'Константинопольский', 'display_name' => 'vkonst' ) );
		$this->set_options( array( 'allow_slug_change' => 'on' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$result = $this->names->fix_user( $user->ID, 'slug', $this->nonce_for( $user->ID, 'slug' ) );
		$this->assertNotWPError( $result );
		$after = get_userdata( $user->ID )->user_nicename;
		$this->assertNotSame( 'vkonst', $after );
		$this->assertLessThanOrEqual( 50, strlen( $after ) );
	}

	public function test_explicit_slug_showing_email_local_part_is_replaced() {
		$user = $this->insert(
			'k7walrus',
			array(
				'user_email'    => 'jsmith@example.org',
				'user_nicename' => 'jsmith',
				'first_name'    => 'Carol',
				'last_name'     => 'Jones',
			)
		);
		$this->assertNotSame( 'jsmith', $user->user_nicename );
		$this->assertFalse( Username_Exposure::reveals( $user->user_nicename, 'k7walrus', 'jsmith@example.org' ) );
	}

	public function test_built_display_name_is_sanitised_like_core() {
		$user = $this->insert( 'k7walrus', array( 'first_name' => '<script>alert(1)</script>Carol', 'last_name' => '<b>Jones</b>', 'display_name' => 'k7walrus' ) );
		$this->assertStringNotContainsString( '<', $user->display_name );
		$this->assertStringNotContainsString( '<', get_user_meta( $user->ID, 'nickname', true ) );
		$this->assertStringContainsString( 'Carol', $user->display_name );
	}

	private function settings_notice_html( $screen_id, $get ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( $screen_id );
		$_GET = $get;
		ob_start();
		$this->names->settings_notice();
		$html = ob_get_clean();
		$_GET = array();
		set_current_screen( 'front' );

		return $html;
	}

	public function test_settings_page_shows_fix_result() {
		$this->assertStringContainsString( 'notice-success', $this->settings_notice_html( 'settings_page_stop-user-enumeration', array( 'sue_fixed' => 'name' ) ) );
		$this->assertStringContainsString( 'notice-error', $this->settings_notice_html( 'settings_page_stop-user-enumeration', array( 'sue_error' => 'sue_bad_nonce' ) ) );
	}

	public function test_settings_notice_only_on_settings_page() {
		$this->assertSame( '', $this->settings_notice_html( 'dashboard', array( 'sue_fixed' => 'name' ) ) );
		$this->assertSame( '', $this->settings_notice_html( 'settings_page_stop-user-enumeration', array() ) );
	}

	/* Upgrade and fresh install ----------------------------------------------- */

	private function options_from_1_8_0() {
		update_option(
			'stop-user-enumeration',
			array(
				'stop_rest_user' => 'on',
				'stop_sitemap'   => 'on',
				'stop_oembed'    => 'on',
				'log_auth'       => 'on',
				'comment_jquery' => 'on',
			)
		);
	}

	public function test_upgrade_from_1_8_0_keeps_author_classes_and_protects_new_users() {
		$this->options_from_1_8_0();
		$this->assertFalse( User_Names::enabled( 'strip_author_classes' ) );
		$this->assertTrue( User_Names::enabled( 'new_user_hide_login' ) );
		$this->assertFalse( User_Names::enabled( 'allow_slug_change' ) );

		$this->set_permalink_structure( '/%postname%/' );
		$user = $this->insert( 'k7walrus', array( 'role' => 'author' ) );
		$this->assertSame( array(), Username_Exposure::user_exposure( $user ), 'new users are still protected after upgrade' );
		self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$this->go_to( get_author_posts_url( $user->ID ) );
		$classes = get_body_class();
		$this->assertContains( 'author-' . sanitize_html_class( $user->user_nicename, $user->ID ), $classes );
		$this->assertContains( 'author-' . $user->ID, $classes );
	}

	public function test_fresh_install_strips_author_classes() {
		delete_option( 'stop-user-enumeration' );
		\Stop_User_Enumeration\Includes\Activator::activate();
		$opts = get_option( 'stop-user-enumeration' );
		$this->assertSame( 'on', $opts['strip_author_classes'] );
		$this->assertSame( 'on', $opts['new_user_hide_login'] );
		$this->assertSame( 'off', $opts['allow_slug_change'] );
		$this->assertTrue( User_Names::enabled( 'strip_author_classes' ) );
	}

	private function usernames_box_html() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings = new \Stop_User_Enumeration\Admin\Admin_Settings( 'stop-user-enumeration', '1.9.0' );
		ob_start();
		$settings->meta_box_usernames();

		return ob_get_clean();
	}

	public function test_usernames_box_points_to_class_setting_when_off() {
		$this->options_from_1_8_0();
		$this->assertStringContainsString( 'Remove author names from page classes', $this->usernames_box_html() );
	}

	public function test_usernames_box_quiet_about_classes_when_on() {
		$this->assertStringNotContainsString( 'Remove author names from page classes', $this->usernames_box_html() );
	}

	public function test_usernames_box_explains_how_to_replace_a_user() {
		self::factory()->user->create( array( 'user_login' => 'admin2', 'user_email' => 'admin2@example.org', 'display_name' => 'Kq Person' ) );
		add_filter(
			'stop_user_enumeration_obvious_logins',
			function ( $list ) {
				$list[] = 'admin2';
				return $list;
			}
		);
		$html = $this->usernames_box_html();
		remove_all_filters( 'stop_user_enumeration_obvious_logins' );
		$this->assertStringNotContainsString( 'Usernames cannot be changed', $html );
		$this->assertStringContainsString( 'id="sue-replace-user"', $html );
		$this->assertStringContainsString( 'Attribute all content to', $html );
		$this->assertStringContainsString( 'strong password', $html );
		$this->assertStringContainsString( 'href="https://fullworksplugins.com/docs/stop-user-enumeration/usage-stop-user-enumeration/how-to-replace-a-user-with-an-easy-to-guess-username/"', $html );
		$this->assertMatchesRegularExpression( '/<td>admin2<\/td>.*?href="#sue-replace-user"/s', $html );
	}

	public function test_replace_link_only_on_easy_to_guess_rows() {
		global $wpdb;
		$id = self::factory()->user->create( array( 'user_login' => 'zqxshown', 'user_email' => 'other-zq@example.org' ) );
		// Set after creation: the plugin hides the login from new users' names.
		$wpdb->update( $wpdb->users, array( 'display_name' => 'zqxshown' ), array( 'ID' => $id ) );
		clean_user_cache( $id );
		$html = $this->usernames_box_html();
		$this->assertMatchesRegularExpression( '/<td>zqxshown<\/td>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/<td>zqxshown<\/td>(?:(?!<\/tr>).)*href="#sue-replace-user"/s', $html );
	}
}
