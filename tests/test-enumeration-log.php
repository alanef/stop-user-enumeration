<?php
/**
 * Enumeration attempt logging and the attempt action.
 *
 * @package Stop_User_Enumeration
 */

use Stop_User_Enumeration\FrontEnd\FrontEnd;

/**
 * Logging destination and action tests.
 */
class Test_Enumeration_Log extends WP_UnitTestCase {

	/** Visitor address used in every test. */
	const IP = '203.0.113.5';

	/** @var string Temporary PHP error log. */
	private $log_file;

	/** @var string Saved error_log ini value. */
	private $saved_error_log;

	/** @var string|null Saved REMOTE_ADDR. */
	private $saved_remote;

	public function set_up() {
		parent::set_up();
		$this->log_file        = wp_tempnam( 'sue-log' );
		$this->saved_error_log = ini_get( 'error_log' );
		ini_set( 'error_log', $this->log_file );
		$this->saved_remote     = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : null;
		$_SERVER['REMOTE_ADDR'] = self::IP;
		// No syslog socket unless a test adds one.
		add_filter( 'stop_user_enumeration_syslog_sockets', '__return_empty_array' );
	}

	public function tear_down() {
		ini_set( 'error_log', $this->saved_error_log );
		if ( file_exists( $this->log_file ) ) {
			unlink( $this->log_file );
		}
		if ( null === $this->saved_remote ) {
			unset( $_SERVER['REMOTE_ADDR'] );
		} else {
			$_SERVER['REMOTE_ADDR'] = $this->saved_remote;
		}
		remove_all_filters( 'stop_user_enumeration_syslog_sockets' );
		remove_all_filters( 'stop_user_enumeration_log_destination' );
		remove_all_actions( 'stop_user_enumeration_attempt' );
		parent::tear_down();
	}

	private function frontend() {
		return new FrontEnd( 'stop-user-enumeration', 'test' );
	}

	private function call( $method ) {
		$ref = new ReflectionMethod( FrontEnd::class, $method );
		$ref->setAccessible( true );
		return $ref->invoke( $this->frontend() );
	}

	private function set_logging( $on ) {
		update_option( 'stop-user-enumeration', array( 'log_auth' => $on ? 'on' : 'off' ) );
	}

	private function logged() {
		clearstatcache();
		return file_exists( $this->log_file ) ? (string) file_get_contents( $this->log_file ) : '';
	}

	private function add_fake_socket() {
		$socket = wp_tempnam( 'sue-sock' );
		remove_all_filters( 'stop_user_enumeration_syslog_sockets' );
		add_filter(
			'stop_user_enumeration_syslog_sockets',
			function () use ( $socket ) {
				return array( $socket );
			}
		);
		return $socket;
	}

	public function test_without_a_syslog_socket_the_line_goes_to_the_php_error_log() {
		$this->set_logging( true );
		$this->assertSame( 'error_log', $this->call( 'log_destination' ) );
		$this->call( 'sue_log' );
		$this->assertStringContainsString( 'Attempted user enumeration from ' . self::IP, $this->logged() );
	}

	public function test_the_line_text_is_unchanged_for_existing_fail2ban_filters() {
		$this->set_logging( true );
		$this->call( 'sue_log' );
		$this->assertMatchesRegularExpression( '/\] Attempted user enumeration from 203\.0\.113\.5$/m', $this->logged() );
	}

	public function test_with_a_syslog_socket_the_destination_is_syslog() {
		$socket = $this->add_fake_socket();
		$this->assertSame( 'syslog', $this->call( 'log_destination' ) );
		unlink( $socket );
	}

	public function test_a_listed_socket_that_does_not_exist_means_error_log() {
		remove_all_filters( 'stop_user_enumeration_syslog_sockets' );
		add_filter(
			'stop_user_enumeration_syslog_sockets',
			function () {
				return array( '/nonexistent/sue-test/log' );
			}
		);
		$this->assertSame( 'error_log', $this->call( 'log_destination' ) );
	}

	public function test_with_a_syslog_socket_nothing_goes_to_the_php_error_log() {
		$socket = $this->add_fake_socket();
		$this->set_logging( true );
		$this->call( 'sue_log' );
		$this->assertStringNotContainsString( 'Attempted user enumeration', $this->logged() );
		unlink( $socket );
	}

	public function test_the_default_socket_list_names_dev_log() {
		remove_all_filters( 'stop_user_enumeration_syslog_sockets' );
		$seen = null;
		add_filter(
			'stop_user_enumeration_syslog_sockets',
			function ( $sockets ) use ( &$seen ) {
				$seen = $sockets;
				return $sockets;
			}
		);
		$this->call( 'log_destination' );
		$this->assertContains( '/dev/log', (array) $seen );
	}

	public function test_the_filter_can_force_error_log_even_with_a_socket() {
		$socket = $this->add_fake_socket();
		add_filter(
			'stop_user_enumeration_log_destination',
			function () {
				return 'error_log';
			}
		);
		$this->set_logging( true );
		$this->call( 'sue_log' );
		$this->assertStringContainsString( 'Attempted user enumeration from ' . self::IP, $this->logged() );
		unlink( $socket );
	}

	public function test_the_filter_can_ask_for_both() {
		add_filter(
			'stop_user_enumeration_log_destination',
			function () {
				return 'both';
			}
		);
		$this->assertSame( 'both', $this->call( 'log_destination' ) );
		$this->set_logging( true );
		$this->call( 'sue_log' );
		$this->assertStringContainsString( 'Attempted user enumeration from ' . self::IP, $this->logged() );
	}

	public function test_an_unknown_filter_value_falls_back_to_the_detected_destination() {
		add_filter(
			'stop_user_enumeration_log_destination',
			function () {
				return 'nonsense';
			}
		);
		$this->assertSame( 'error_log', $this->call( 'log_destination' ) );
	}

	public function test_nothing_is_logged_when_logging_is_off() {
		$this->set_logging( false );
		$this->call( 'sue_log' );
		$this->assertStringNotContainsString( 'Attempted user enumeration', $this->logged() );
	}

	public function test_the_attempt_action_fires_when_logging_is_off() {
		$this->set_logging( false );
		$got = null;
		add_action(
			'stop_user_enumeration_attempt',
			function ( $ip ) use ( &$got ) {
				$got = $ip;
			}
		);
		$this->call( 'sue_log' );
		$this->assertSame( self::IP, $got );
	}

	public function test_the_attempt_action_fires_when_logging_is_on() {
		$this->set_logging( true );
		$count = 0;
		add_action(
			'stop_user_enumeration_attempt',
			function () use ( &$count ) {
				$count++;
			}
		);
		$this->call( 'sue_log' );
		$this->assertSame( 1, $count );
	}
}
