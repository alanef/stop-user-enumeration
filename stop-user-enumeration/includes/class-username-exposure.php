<?php
/**
 * Decides whether a user's public names show their username.
 *
 * Pure logic with no hooks, shared by the audit, Site Health, the profile notice,
 * the new-user warning and creation-time defaults, so one definition applies everywhere.
 *
 * @package Stop_User_Enumeration
 */

namespace Stop_User_Enumeration\Includes;

class Username_Exposure {

	/** Usernames that are guessed first. */
	const OBVIOUS = array( 'admin', 'administrator', 'root', 'webmaster', 'wordpress' );

	/** Most users the audit and Site Health look at in one run. */
	const SCAN_CAP = 2000;

	/**
	 * Lowercase, every run of non-alphanumerics becomes one '-', trimmed.
	 *
	 * @param string $value Any name.
	 *
	 * @return string
	 */
	public static function normalise( $value ) {
		$value = strtolower( remove_accents( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', '-', $value );

		return trim( $value, '-' );
	}

	/**
	 * Does a public value show the login: equal to it, or containing it as a whole token?
	 * Logins of 3 characters or fewer are checked for equality only.
	 *
	 * @param string $value Display name, nickname or slug.
	 * @param string $login User login.
	 *
	 * @return bool
	 */
	public static function exposes_login( $value, $login ) {
		$value = self::normalise( $value );
		$login = self::normalise( $login );
		if ( '' === $value || '' === $login ) {
			return false;
		}
		if ( $value === $login || str_replace( '-', '', $value ) === str_replace( '-', '', $login ) ) {
			return true;
		}
		if ( strlen( $login ) <= 3 ) {
			return false;
		}

		return false !== strpos( '-' . $value . '-', '-' . $login . '-' );
	}

	/**
	 * Is the login one that is guessed first?
	 *
	 * @param string $login User login.
	 * @param string $email User email, for its local part.
	 *
	 * @return bool
	 */
	public static function is_obvious_login( $login, $email = '' ) {
		$login = self::normalise( $login );
		if ( '' === $login ) {
			return false;
		}
		$list = self::obvious_list();
		if ( '' !== $email ) {
			$list[] = self::normalise( self::email_local_part( $email ) );
		}

		return in_array( $login, $list, true );
	}

	/**
	 * The fixed words, the site title and the site's host labels, normalised.
	 * Contains no usernames, so it is safe to hand to a script.
	 *
	 * @return string[]
	 */
	public static function obvious_list() {
		$list   = self::OBVIOUS;
		$list[] = self::normalise( get_bloginfo( 'name' ) );
		$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$host   = preg_replace( '/^www\./', '', strtolower( $host ) );
		if ( '' !== $host ) {
			$list[]  = self::normalise( $host );
			$labels  = explode( '.', $host );
			if ( count( $labels ) > 1 ) {
				array_pop( $labels ); // The TLD.
			}
			foreach ( $labels as $label ) {
				$list[] = self::normalise( $label );
			}
		}

		$list = apply_filters( 'stop_user_enumeration_obvious_logins', $list );

		return array_values( array_unique( array_filter( array_map( array( __CLASS__, 'normalise' ), (array) $list ) ) ) );
	}

	/**
	 * Which public fields of a user show the login.
	 *
	 * @param \WP_User|object $user Needs ID, user_login, display_name, user_nicename.
	 *
	 * @return string[] Any of display_name, nickname, user_nicename.
	 */
	public static function user_exposure( $user ) {
		$fields = array(
			'display_name'  => $user->display_name,
			'nickname'      => get_user_meta( $user->ID, 'nickname', true ),
			'user_nicename' => $user->user_nicename,
		);
		$found  = array();
		foreach ( $fields as $field => $value ) {
			if ( self::exposes_login( $value, $user->user_login ) ) {
				$found[] = $field;
			}
		}

		return apply_filters( 'stop_user_enumeration_user_exposure', $found, $user );
	}

	/**
	 * Display name for a user whose current one shows the login: first and last name when
	 * both are set and they don't show it, otherwise the neutral "Author". Never the role.
	 *
	 * @param string $first First name.
	 * @param string $last  Last name.
	 * @param string $login User login.
	 *
	 * @return string
	 */
	public static function display_name_for( $first, $last, $login ) {
		$first = trim( (string) $first );
		$last  = trim( (string) $last );
		if ( '' !== $first && '' !== $last ) {
			/* translators: 1: first name, 2: last name */
			$name = sprintf( _x( '%1$s %2$s', 'Display name based on first name and last name', 'stop-user-enumeration' ), $first, $last );
			if ( ! self::exposes_login( $name, $login ) ) {
				return $name;
			}
		}

		return self::neutral_name();
	}

	/**
	 * The neutral display name.
	 *
	 * @return string
	 */
	public static function neutral_name() {
		return __( 'Author', 'stop-user-enumeration' );
	}

	/**
	 * Does a slug candidate give the login or the email local part away? With separators
	 * removed it must not contain either, nor share any 3-character run with either.
	 *
	 * @param string $candidate Slug candidate.
	 * @param string $login     User login.
	 * @param string $email     User email.
	 *
	 * @return bool
	 */
	public static function reveals( $candidate, $login, $email ) {
		$flat = str_replace( '-', '', self::normalise( $candidate ) );
		foreach ( array( $login, self::email_local_part( $email ) ) as $secret ) {
			$secret = str_replace( '-', '', self::normalise( $secret ) );
			if ( '' === $secret || '' === $flat ) {
				continue;
			}
			if ( false !== strpos( $flat, $secret ) ) {
				return true;
			}
			$len = strlen( $secret );
			for ( $i = 0; $i + 3 <= $len; $i++ ) {
				if ( false !== strpos( $flat, substr( $secret, $i, 3 ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The readable slug from the display name, or '' when it is not strictly safe.
	 *
	 * @param string $display_name Display name.
	 * @param string $login        User login.
	 * @param string $email        User email.
	 *
	 * @return string
	 */
	public static function safe_slug( $display_name, $login, $email ) {
		$display_name = trim( (string) $display_name );
		if ( '' === $display_name || self::neutral_name() === $display_name ) {
			return '';
		}
		$candidate = sanitize_title( $display_name );
		// The slug column holds 50 characters; non-Latin names are percent-encoded and run long.
		if ( '' === $candidate || strlen( $candidate ) > 50 || self::reveals( $candidate, $login, $email ) ) {
			return '';
		}

		return $candidate;
	}

	/**
	 * A unique slug that does not give the login away.
	 *
	 * @param string $display_name Display name.
	 * @param string $login        User login.
	 * @param string $email        User email.
	 * @param int    $user_id      The user it is for, so their own row doesn't count as taken.
	 *
	 * @return string
	 */
	public static function new_slug( $display_name, $login, $email, $user_id = 0 ) {
		$slug = self::safe_slug( $display_name, $login, $email );
		if ( '' !== $slug && ! self::slug_taken( $slug, $user_id ) ) {
			return $slug;
		}
		do {
			$slug = 'author-' . self::random_chars( 8 );
		} while ( self::reveals( substr( $slug, 7 ), $login, $email ) || self::slug_taken( $slug, $user_id ) );

		return $slug;
	}

	/**
	 * Whether BuddyPress or bbPress is active. Both build member and profile URLs from the slug.
	 *
	 * @return bool
	 */
	public static function community_plugins_active() {
		return function_exists( 'buddypress' ) || class_exists( 'bbPress' );
	}

	/**
	 * Users whose public names show the login, or whose login is easy to guess.
	 * Privileged roles first; stops at SCAN_CAP users.
	 *
	 * @return array{rows: array, checked: int, total: int}
	 */
	public static function scan() {
		$total   = wp_is_large_user_count() ? (int) get_user_count() : (int) ( count_users()['total_users'] ?? 0 );
		$rows    = array();
		$checked = 0;
		$seen    = array();
		$groups  = array(
			array( 'role__in' => array( 'administrator', 'editor', 'author' ) ),
			array(),
		);
		$fields  = array( 'ID', 'user_login', 'display_name', 'user_nicename', 'user_email' );
		foreach ( $groups as $group ) {
			$page = 1;
			do {
				$users = get_users(
					array_merge(
						$group,
						array(
							'fields'  => $fields,
							'number'  => 200,
							'paged'   => $page,
							'orderby' => 'ID',
						)
					)
				);
				update_meta_cache( 'user', wp_list_pluck( $users, 'ID' ) );
				foreach ( $users as $user ) {
					if ( isset( $seen[ $user->ID ] ) ) {
						continue;
					}
					if ( $checked >= self::SCAN_CAP ) {
						break 3;
					}
					$seen[ $user->ID ] = true;
					++$checked;
					$exposed = self::user_exposure( $user );
					$obvious = self::is_obvious_login( $user->user_login, $user->user_email );
					if ( $exposed || $obvious ) {
						$rows[] = array(
							'user'    => $user,
							'exposed' => $exposed,
							'obvious' => $obvious,
						);
					}
				}
				++$page;
			} while ( count( $users ) === 200 );
		}

		return array(
			'rows'    => $rows,
			'checked' => $checked,
			'total'   => max( $total, $checked ),
		);
	}

	/**
	 * @param string $slug    Slug.
	 * @param int    $user_id User it is for.
	 *
	 * @return bool
	 */
	private static function slug_taken( $slug, $user_id ) {
		$other = get_user_by( 'slug', $slug );

		return $other && (int) $other->ID !== (int) $user_id;
	}

	/**
	 * @param int $length Characters.
	 *
	 * @return string
	 */
	private static function random_chars( $length ) {
		$chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
		$out   = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= $chars[ wp_rand( 0, 35 ) ];
		}

		return $out;
	}

	/**
	 * @param string $email Email address.
	 *
	 * @return string Part before '+' and '@'.
	 */
	private static function email_local_part( $email ) {
		$local = strstr( (string) $email, '@', true );
		if ( false === $local ) {
			return '';
		}
		$plus = strpos( $local, '+' );

		return false === $plus ? $local : substr( $local, 0, $plus );
	}
}
