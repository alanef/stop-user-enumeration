<?php
/**
 * Visitor IP address resolution.
 *
 * @package Stop_User_Enumeration
 */

namespace Stop_User_Enumeration\Includes;

/**
 * Works out the visitor's IP address.
 *
 * The connecting address (REMOTE_ADDR) is used unless the connection comes from
 * a known proxy:
 * - from a Cloudflare address, the CF-Connecting-IP header is used;
 * - from an address in the stop_user_enumeration_trusted_proxies filter, the
 *   right-most X-Forwarded-For entry that is not itself a known proxy is used.
 */
class Client_IP {

	/**
	 * Cloudflare's published address ranges (https://www.cloudflare.com/ips/), 8 December 2026.
	 *
	 * @var string[]
	 */
	const CLOUDFLARE_RANGES = array(
		'173.245.48.0/20',
		'103.21.244.0/22',
		'103.22.200.0/22',
		'103.31.4.0/22',
		'141.101.64.0/18',
		'108.162.192.0/18',
		'190.93.240.0/20',
		'188.114.96.0/20',
		'197.234.240.0/22',
		'198.41.128.0/17',
		'162.158.0.0/15',
		'104.16.0.0/13',
		'104.24.0.0/14',
		'172.64.0.0/13',
		'131.0.72.0/22',
		'2400:cb00::/32',
		'2606:4700::/32',
		'2803:f800::/32',
		'2405:b500::/32',
		'2405:8100::/32',
		'2a06:98c0::/29',
		'2c0f:f248::/32',
	);

	/**
	 * Resolve the visitor IP from a set of server variables.
	 *
	 * @param array $server Server variables, normally $_SERVER.
	 *
	 * @return string|false The visitor IP, or false if REMOTE_ADDR is not a valid IP.
	 */
	public static function resolve( array $server ) {
		$remote = self::valid_ip( $server['REMOTE_ADDR'] ?? '' );
		if ( false === $remote ) {
			return false;
		}

		$cloudflare = self::cloudflare_ranges();
		if ( self::ip_in_ranges( $remote, $cloudflare ) ) {
			$cf_ip = self::valid_ip( $server['HTTP_CF_CONNECTING_IP'] ?? '' );

			return false !== $cf_ip ? $cf_ip : $remote;
		}

		$proxies = self::trusted_proxies();
		if ( ! empty( $proxies ) && self::ip_in_ranges( $remote, $proxies ) && isset( $server['HTTP_X_FORWARDED_FOR'] ) && is_string( $server['HTTP_X_FORWARDED_FOR'] ) ) {
			$known   = array_merge( $proxies, $cloudflare );
			$entries = array_reverse( explode( ',', $server['HTTP_X_FORWARDED_FOR'] ) );
			foreach ( $entries as $entry ) {
				$ip = self::valid_ip( $entry );
				if ( false === $ip ) {
					// The chain cannot be followed past an entry that is not an address.
					break;
				}
				if ( ! self::ip_in_ranges( $ip, $known ) ) {
					return $ip;
				}
			}
		}

		return $remote;
	}

	/**
	 * Cloudflare address ranges, filterable so the list can be kept current.
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		return (array) apply_filters( 'stop_user_enumeration_cloudflare_ranges', self::CLOUDFLARE_RANGES );
	}

	/**
	 * Addresses or CIDR ranges of the site's own proxies or load balancers.
	 *
	 * @return string[]
	 */
	public static function trusted_proxies() {
		return (array) apply_filters( 'stop_user_enumeration_trusted_proxies', array() );
	}

	/**
	 * Whether an IP is inside any of the given addresses or CIDR ranges.
	 *
	 * @param string   $ip     A valid IPv4 or IPv6 address.
	 * @param string[] $ranges Addresses or CIDR ranges; malformed entries are skipped.
	 *
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, array $ranges ) {
		$ip_bin = inet_pton( $ip );
		if ( false === $ip_bin ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			if ( ! is_string( $range ) ) {
				continue;
			}
			$parts    = explode( '/', trim( $range ), 2 );
			$net_bin  = self::valid_ip( $parts[0] ) ? inet_pton( trim( $parts[0] ) ) : false;
			if ( false === $net_bin || strlen( $net_bin ) !== strlen( $ip_bin ) ) {
				continue;
			}
			$max_bits = strlen( $net_bin ) * 8;
			$bits     = isset( $parts[1] ) ? $parts[1] : (string) $max_bits;
			if ( ! ctype_digit( $bits ) || (int) $bits > $max_bits ) {
				continue;
			}
			if ( self::prefix_matches( $ip_bin, $net_bin, (int) $bits ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Compare the first $bits bits of two packed addresses of equal length.
	 *
	 * @param string $a    Packed address.
	 * @param string $b    Packed address.
	 * @param int    $bits Prefix length.
	 *
	 * @return bool
	 */
	private static function prefix_matches( $a, $b, $bits ) {
		$bytes = intdiv( $bits, 8 );
		if ( $bytes > 0 && substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $a[ $bytes ] ) & $mask ) === ( ord( $b[ $bytes ] ) & $mask );
	}

	/**
	 * Return the trimmed value if it is a valid IP address.
	 *
	 * @param mixed $value Candidate value.
	 *
	 * @return string|false
	 */
	private static function valid_ip( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}

		return filter_var( trim( $value ), FILTER_VALIDATE_IP );
	}
}
