<?php
/**
 * Visitor IP resolution tests.
 *
 * @package Stop_User_Enumeration
 */

use Stop_User_Enumeration\Includes\Client_IP;

/**
 * Client_IP test case.
 */
class Test_Client_IP extends WP_UnitTestCase {

	/** A Cloudflare address (inside 173.245.48.0/20). */
	const CF_REMOTE = '173.245.48.10';

	/** An address outside every proxy range. */
	const DIRECT_REMOTE = '203.0.113.5';

	/** A site-owned load balancer address. */
	const PROXY_REMOTE = '10.0.0.2';

	public function tearDown(): void {
		remove_all_filters( 'stop_user_enumeration_trusted_proxies' );
		remove_all_filters( 'stop_user_enumeration_cloudflare_ranges' );
		remove_all_filters( 'stop_user_enumeration_ip' );
		parent::tearDown();
	}

	private function trust_proxies( array $ranges ) {
		add_filter(
			'stop_user_enumeration_trusted_proxies',
			function () use ( $ranges ) {
				return $ranges;
			}
		);
	}

	/**
	 * Forwarding headers are ignored when the connection is not from a known proxy.
	 */
	public function test_headers_from_unknown_remote_are_ignored() {
		$server = array(
			'REMOTE_ADDR'           => self::DIRECT_REMOTE,
			'HTTP_CF_CONNECTING_IP' => '198.51.100.1',
			'HTTP_CLIENT_IP'        => '198.51.100.2',
			'HTTP_X_FORWARDED_FOR'  => '198.51.100.3',
			'HTTP_X_FORWARDED'      => '198.51.100.4',
			'HTTP_FORWARDED_FOR'    => '198.51.100.5',
			'HTTP_FORWARDED'        => '198.51.100.6',
		);
		$this->assertSame( self::DIRECT_REMOTE, Client_IP::resolve( $server ) );
	}

	/**
	 * Positive control: the same CF header is used when, and only when, the remote is Cloudflare.
	 */
	public function test_cf_header_depends_only_on_remote() {
		$header = array( 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' );
		$this->assertSame( '198.51.100.1', Client_IP::resolve( $header + array( 'REMOTE_ADDR' => self::CF_REMOTE ) ) );
		$this->assertSame( self::DIRECT_REMOTE, Client_IP::resolve( $header + array( 'REMOTE_ADDR' => self::DIRECT_REMOTE ) ) );
	}

	public function test_cloudflare_ipv6_remote_uses_cf_header() {
		$server = array(
			'REMOTE_ADDR'           => '2606:4700:10::1',
			'HTTP_CF_CONNECTING_IP' => '2001:db8::7',
		);
		$this->assertSame( '2001:db8::7', Client_IP::resolve( $server ) );
	}

	public function test_cloudflare_remote_with_invalid_header_falls_back() {
		$server = array(
			'REMOTE_ADDR'           => self::CF_REMOTE,
			'HTTP_CF_CONNECTING_IP' => 'not-an-ip',
		);
		$this->assertSame( self::CF_REMOTE, Client_IP::resolve( $server ) );
	}

	public function test_cloudflare_ranges_filter_is_applied() {
		add_filter(
			'stop_user_enumeration_cloudflare_ranges',
			function () {
				return array( '192.0.2.0/24' );
			}
		);
		$header = array( 'HTTP_CF_CONNECTING_IP' => '198.51.100.1' );
		$this->assertSame( '198.51.100.1', Client_IP::resolve( $header + array( 'REMOTE_ADDR' => '192.0.2.9' ) ) );
		$this->assertSame( self::CF_REMOTE, Client_IP::resolve( $header + array( 'REMOTE_ADDR' => self::CF_REMOTE ) ) );
	}

	/**
	 * X-Forwarded-For is only read from a trusted proxy.
	 */
	public function test_xff_ignored_until_proxy_is_trusted() {
		$server = array(
			'REMOTE_ADDR'          => self::PROXY_REMOTE,
			'HTTP_X_FORWARDED_FOR' => '198.51.100.3',
		);
		$this->assertSame( self::PROXY_REMOTE, Client_IP::resolve( $server ) );
		$this->trust_proxies( array( '10.0.0.0/8' ) );
		$this->assertSame( '198.51.100.3', Client_IP::resolve( $server ) );
		// With proxies configured, a request from outside them still gets its own address.
		$server['REMOTE_ADDR'] = self::DIRECT_REMOTE;
		$this->assertSame( self::DIRECT_REMOTE, Client_IP::resolve( $server ) );
	}

	/**
	 * From a trusted proxy, the right-most entry that is not a known proxy is used.
	 */
	public function test_trusted_proxy_uses_rightmost_untrusted_entry() {
		$this->trust_proxies( array( '10.0.0.0/8', '192.0.2.1' ) );
		$server = array(
			'REMOTE_ADDR'          => self::PROXY_REMOTE,
			'HTTP_X_FORWARDED_FOR' => '198.51.100.99, 198.51.100.3, 192.0.2.1, 10.1.1.1',
		);
		$this->assertSame( '198.51.100.3', Client_IP::resolve( $server ) );
	}

	public function test_trusted_proxy_with_only_proxy_entries_uses_remote() {
		$this->trust_proxies( array( '10.0.0.0/8' ) );
		$server = array(
			'REMOTE_ADDR'          => self::PROXY_REMOTE,
			'HTTP_X_FORWARDED_FOR' => '10.1.1.1, 10.2.2.2',
		);
		$this->assertSame( self::PROXY_REMOTE, Client_IP::resolve( $server ) );
	}

	public function test_trusted_proxy_stops_at_invalid_entry() {
		$this->trust_proxies( array( '10.0.0.0/8' ) );
		$server = array(
			'REMOTE_ADDR'          => self::PROXY_REMOTE,
			'HTTP_X_FORWARDED_FOR' => '198.51.100.3, garbage, 10.1.1.1',
		);
		$this->assertSame( self::PROXY_REMOTE, Client_IP::resolve( $server ) );
	}

	public function test_trusted_ipv6_proxy() {
		$this->trust_proxies( array( 'fd00::/8' ) );
		$server = array(
			'REMOTE_ADDR'          => 'fd12::1',
			'HTTP_X_FORWARDED_FOR' => '2001:db8::5',
		);
		$this->assertSame( '2001:db8::5', Client_IP::resolve( $server ) );
	}

	public function test_invalid_remote_gives_false() {
		$this->assertFalse( Client_IP::resolve( array( 'REMOTE_ADDR' => 'nope', 'HTTP_X_FORWARDED_FOR' => '198.51.100.3' ) ) );
		$this->assertFalse( Client_IP::resolve( array() ) );
	}

	public function test_ip_in_ranges() {
		$this->assertTrue( Client_IP::ip_in_ranges( '104.16.0.1', array( '104.16.0.0/13' ) ) );
		$this->assertTrue( Client_IP::ip_in_ranges( '104.23.255.255', array( '104.16.0.0/13' ) ) );
		$this->assertFalse( Client_IP::ip_in_ranges( '104.24.0.0', array( '104.16.0.0/13' ) ) );
		$this->assertTrue( Client_IP::ip_in_ranges( '192.0.2.1', array( '192.0.2.1' ) ) );
		$this->assertFalse( Client_IP::ip_in_ranges( '192.0.2.2', array( '192.0.2.1' ) ) );
		$this->assertTrue( Client_IP::ip_in_ranges( '2a06:98c7::1', array( '2a06:98c0::/29' ) ) );
		$this->assertFalse( Client_IP::ip_in_ranges( '2a06:98c8::1', array( '2a06:98c0::/29' ) ) );
		$this->assertFalse( Client_IP::ip_in_ranges( '10.0.0.1', array( '2001:db8::/32', 'bad', '10.0.0.0/99', array( 'x' ) ) ) );
		$this->assertTrue( Client_IP::ip_in_ranges( '10.0.0.1', array( '0.0.0.0/0' ) ) );
	}

	/**
	 * The frontend's lookup goes through the resolver, and stop_user_enumeration_ip still has the last word.
	 */
	public function test_frontend_uses_resolver_and_override_filter() {
		$frontend = new \Stop_User_Enumeration\FrontEnd\FrontEnd( 'stop-user-enumeration', 'test' );
		$method   = new ReflectionMethod( $frontend, 'get_ip' );
		$method->setAccessible( true );

		$saved                          = $_SERVER;
		$_SERVER['REMOTE_ADDR']          = self::DIRECT_REMOTE;
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.3';
		try {
			$this->assertSame( self::DIRECT_REMOTE, $method->invoke( $frontend ) );
			add_filter(
				'stop_user_enumeration_ip',
				function () {
					return '192.0.2.200';
				}
			);
			$this->assertSame( '192.0.2.200', $method->invoke( $frontend ) );
		} finally {
			$_SERVER = $saved;
		}
	}
}
