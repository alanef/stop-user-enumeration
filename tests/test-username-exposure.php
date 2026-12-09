<?php
/**
 * Tests for the username exposure checker.
 *
 * @package Stop_User_Enumeration
 */

use Stop_User_Enumeration\Includes\Username_Exposure;

class Test_Username_Exposure extends WP_UnitTestCase {

	public function test_normalise() {
		$this->assertSame( 'john-smith', Username_Exposure::normalise( ' John.Smith ' ) );
		$this->assertSame( 'john-smith', Username_Exposure::normalise( 'john__smith' ) );
		$this->assertSame( 'johnsmith', Username_Exposure::normalise( 'JohnSmith' ) );
	}

	/**
	 * @dataProvider exposure_cases
	 */
	public function test_exposes_login( $value, $login, $expected ) {
		$this->assertSame( $expected, Username_Exposure::exposes_login( $value, $login ), "$value / $login" );
	}

	public function exposure_cases() {
		return array(
			'equal'                   => array( 'jsmith', 'jsmith', true ),
			'case'                    => array( 'JSmith', 'jsmith', true ),
			'separators'              => array( 'john.smith', 'john-smith', true ),
			'space vs dot'            => array( 'John Smith', 'john.smith', true ),
			'token inside'            => array( 'Alan Fuller', 'alan', true ),
			'not a token'             => array( 'Alana Fuller', 'alan', false ),
			'different'               => array( 'Carol Jones', 'bob', false ),
			'short login equal only'  => array( 'Jo Bloggs', 'jo', false ),
			'short login equal'       => array( 'JO', 'jo', true ),
			'empty value'             => array( '', 'alan', false ),
		);
	}

	public function test_obvious_logins() {
		update_option( 'blogname', 'Acme Widgets' );
		$this->assertTrue( Username_Exposure::is_obvious_login( 'admin' ) );
		$this->assertTrue( Username_Exposure::is_obvious_login( 'Administrator' ) );
		$this->assertTrue( Username_Exposure::is_obvious_login( 'acme-widgets' ) );
		$this->assertTrue( Username_Exposure::is_obvious_login( 'acme.widgets' ) );
		// Host label of home_url (example.org in the test suite).
		$host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$label = explode( '.', preg_replace( '/^www\./', '', $host ) )[0];
		$this->assertTrue( Username_Exposure::is_obvious_login( $label ), $label );
		$this->assertTrue( Username_Exposure::is_obvious_login( 'mary.p', 'mary.p+shop@example.net' ) );
		$this->assertFalse( Username_Exposure::is_obvious_login( 'k7-walrus', 'mary@example.net' ) );
	}

	/**
	 * @dataProvider slug_cases
	 */
	public function test_safe_slug( $display, $login, $email, $expected ) {
		$this->assertSame( $expected, Username_Exposure::safe_slug( $display, $login, $email ) );
	}

	public function slug_cases() {
		return array(
			'login inside name'      => array( 'Alan Fuller', 'alan', 'a@example.net', '' ),
			'shares 3 chars'         => array( 'John Smith', 'jsmith', 'x@example.net', '' ),
			'shares with email part' => array( 'Carol Jones', 'k7walrus', 'cjones@example.net', '' ),
			'safe'                   => array( 'Carol Jones', 'bob', 'b@example.net', 'carol-jones' ),
			'neutral never a slug'   => array( 'Author', 'bob', 'b@example.net', '' ),
			'empty'                  => array( '', 'bob', 'b@example.net', '' ),
		);
	}

	public function test_new_slug_random_when_unsafe_and_unique() {
		$slug = Username_Exposure::new_slug( 'Alan Fuller', 'alan', 'alan@example.net' );
		$this->assertMatchesRegularExpression( '/^author-[a-z0-9]{8}$/', $slug );
		$this->assertFalse( Username_Exposure::reveals( $slug, 'alan', 'alan@example.net' ) );

		self::factory()->user->create( array( 'user_login' => 'zed', 'user_nicename' => 'carol-jones' ) );
		$second = Username_Exposure::new_slug( 'Carol Jones', 'bob', 'b@example.net' );
		$this->assertNotSame( 'carol-jones', $second );
		$this->assertFalse( get_user_by( 'slug', $second ) );
	}

	public function test_reveals() {
		$this->assertTrue( Username_Exposure::reveals( 'alan-fuller', 'alan', '' ) );
		$this->assertTrue( Username_Exposure::reveals( 'john-smith', 'jsmith', '' ) );
		$this->assertTrue( Username_Exposure::reveals( 'xx-jon-yy', 'k7walrus', 'jones@example.net' ) );
		$this->assertFalse( Username_Exposure::reveals( 'carol-jones', 'bob', 'b@example.net' ) );
	}

	public function test_display_name_for() {
		$this->assertSame( 'Carol Jones', Username_Exposure::display_name_for( 'Carol', 'Jones', 'bob' ) );
		$this->assertSame( 'Author', Username_Exposure::display_name_for( 'Alan', 'Fuller', 'alan' ) );
		$this->assertSame( 'Author', Username_Exposure::display_name_for( '', '', 'bob' ) );
		$this->assertSame( 'Author', Username_Exposure::display_name_for( 'Carol', '', 'bob' ) );
	}

	public function test_user_exposure_fields() {
		update_option( 'stop-user-enumeration', array( 'new_user_hide_login' => 'off' ) );
		$id   = self::factory()->user->create( array( 'user_login' => 'jsmith', 'display_name' => 'Carol Jones' ) );
		$user = get_userdata( $id );
		update_user_meta( $id, 'nickname', 'jsmith' );
		$this->assertSame( array( 'nickname', 'user_nicename' ), Username_Exposure::user_exposure( $user ) );
	}
}
