<?php
/**
 * WP-UserOnline class-wp-useronline-template.php
 *
 * @package WP-UserOnline
 */

defined( 'ABSPATH' ) || exit;

/**
 * Formatting helpers behind the users online template tags.
 *
 * @since 3.0.0
 */
class WP_UserOnline_Template {

	/**
	 * Per-request cache of query results, keyed by type and page URL.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Whether anything on this request needs the refresh script.
	 *
	 * @var bool
	 */
	private static $needs_scripts = false;

	/**
	 * Whether the refresh script should be enqueued.
	 *
	 * @return bool
	 */
	public static function needs_scripts() {
		return self::$needs_scripts;
	}

	/**
	 * Ask for the refresh script on this request.
	 *
	 * Anything emitting a container the script targets must call this, not just
	 * the list builders below. A widget showing only the count renders
	 * #useronline-count without going through compact_list(), and before 3.0.0
	 * that meant the script was never enqueued and the number never updated.
	 *
	 * @return void
	 */
	public static function request_scripts() {
		self::$needs_scripts = true;
	}

	/**
	 * Drop the per-request query cache.
	 *
	 * Called whenever the table is written to, so that anything rendered later
	 * in the same request reflects the change. Before 3.0.0 the detailed page
	 * ran its own query and could not go stale; it now shares this cache with
	 * the compact lists, so the invalidation has to be explicit.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$cache = array();
	}

	/**
	 * Fetch the users online rows for a type.
	 *
	 * @param string $type     Either 'site' or 'page'.
	 * @param string $page_url Page URL when $type is 'page'.
	 *
	 * @return array
	 */
	private static function query( $type, $page_url ) {
		global $wpdb;

		$key = $type . '|' . $page_url;

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		if ( 'page' === $type ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->useronline} WHERE page_url = %s ORDER BY timestamp DESC",
					$page_url
				)
			);
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$wpdb->useronline} ORDER BY timestamp DESC" );
		}

		self::$cache[ $key ] = $rows;

		return $rows;
	}

	/**
	 * Build the compact browsing list for a type.
	 *
	 * @param string $type     Either 'site' or 'page'.
	 * @param string $output   One of 'html', 'list', 'buckets' or 'counts'.
	 * @param string $page_url Page URL when $type is 'page'.
	 *
	 * @return mixed
	 */
	public static function compact_list( $type, $output = 'html', $page_url = '' ) {
		self::request_scripts();

		if ( 'page' === $type && '' === $page_url ) {
			$page_url = isset( $_SERVER['REQUEST_URI'] )
				? wp_strip_all_tags( wp_unslash( $_SERVER['REQUEST_URI'] ) )
				: '';
		}

		$users = self::query( $type, $page_url );

		if ( 'list' === $output ) {
			return $users;
		}

		$buckets = array();
		foreach ( $users as $user ) {
			$buckets[ $user->user_type ][] = $user;
		}

		if ( 'buckets' === $output ) {
			return $buckets;
		}

		$counts = self::get_counts( $buckets );

		if ( 'counts' === $output ) {
			return $counts;
		}

		$naming   = WP_UserOnline_Options::get( 'naming' );
		$template = WP_UserOnline_Options::get( 'templates' )[ 'browsing' . $type ];

		$out = self::format_count( $counts['user'], 'user', $template['text'] );

		// Member names.
		$member_names = '';
		if ( ! empty( $buckets['member'] ) ) {
			$names = array();
			foreach ( $buckets['member'] as $member ) {
				$names[] = self::format_name( $member );
			}
			$member_names = implode( $template['separators']['members'], $names );
		}
		$out = str_ireplace( '%MEMBER_NAMES%', $member_names, $out );

		// Per type counts.
		foreach ( array( 'member', 'guest', 'bot' ) as $user_type ) {
			if ( $counts[ $user_type ] > 1 ) {
				$number = str_ireplace( '%COUNT%', number_format_i18n( $counts[ $user_type ] ), $naming[ $user_type . 's' ] );
			} elseif ( 1 === $counts[ $user_type ] ) {
				$number = $naming[ $user_type ];
			} else {
				$number = '';
			}

			$out = str_ireplace( "%{$user_type}S%", $number, $out );
		}

		// Separators.
		$separator = ( $counts['member'] && $counts['guest'] ) ? $template['separators']['guests'] : '';
		$out       = str_ireplace( '%GUESTS_SEPARATOR%', $separator, $out );

		$separator = ( ( $counts['guest'] || $counts['member'] ) && $counts['bot'] ) ? $template['separators']['bots'] : '';
		$out       = str_ireplace( '%BOTS_SEPARATOR%', $separator, $out );

		return $out;
	}

	/**
	 * Build the detailed per-user list.
	 *
	 * @param array $counts       Counts per user type.
	 * @param array $user_buckets Users grouped by type.
	 * @param array $nicetexts    Formatted counts per type.
	 *
	 * @return string
	 */
	public static function detailed_list( $counts, $user_buckets, $nicetexts ) {
		self::request_scripts();

		if ( 0 === $counts['user'] ) {
			return '<h2>' . esc_html__( 'No one is online now.', 'wp-useronline' ) . '</h2>';
		}

		$label_on       = _x( 'on', "Between a visitor's address and the time they were seen", 'wp-useronline' );
		$label_url      = _x( 'url', 'Link label for the page a visitor is reading', 'wp-useronline' );
		$label_referral = _x( 'referral', 'Link label for the page a visitor arrived from', 'wp-useronline' );

		$can_see_all = current_user_can( WP_UserOnline_Admin::capability( 'details' ) );

		$out = '';
		foreach ( array( 'member', 'guest', 'bot' ) as $user_type ) {
			if ( empty( $counts[ $user_type ] ) ) {
				continue;
			}

			$out .= '<h2>' . $nicetexts[ $user_type ] . ' ' . esc_html__( 'Online Now', 'wp-useronline' ) . '</h2>';

			$i = 1;
			foreach ( $user_buckets[ $user_type ] as $user ) {
				$nr      = number_format_i18n( $i++ );
				$name    = self::format_name( $user );
				$user_ip = self::format_ip( $user );
				$date    = self::format_date( $user->timestamp, true );

				// Reset per user, so that a user whose location is hidden below
				// doesn't inherit the previous user's page details.
				$page_title    = '';
				$current_link  = '';
				$referral_link = '';

				if ( $can_see_all || ! self::is_admin_location( $user->page_url ) ) {
					$page_title   = esc_html( $user->page_title );
					$current_link = self::format_link( $user->page_url, $label_url );

					/*
					 * The referral is tested separately, and it was not tested at
					 * all. The gate looked only at page_url, so a user who
					 * clicked a front-end link *from* an admin screen produced a
					 * row whose location passed and whose referral was the whole
					 * admin URL -- WordPress sends
					 * Referrer-Policy: strict-origin-when-cross-origin, and a
					 * same-origin navigation under that policy carries the full
					 * URL, query string and _wpnonce included. That was published
					 * to anonymous visitors of the listing.
					 */
					if ( $can_see_all || ! self::is_admin_location( $user->referral ) ) {
						$referral_link = self::format_link( $user->referral, $label_referral );
					}
				}

				$markup = sprintf(
					'<p><strong>#%1$s - %2$s</strong> %3$s %4$s %5$s<br/>%6$s %7$s %8$s</p>' . "\n",
					$nr,
					$name,
					$user_ip,
					esc_html( $label_on ),
					esc_html( $date ),
					$page_title,
					$current_link,
					$referral_link
				);

				/**
				 * Filter the markup for a single user on the detailed list.
				 *
				 * The default value is already escaped. $user carries the raw,
				 * visitor-controlled database row ( page_title, page_url,
				 * referral and user_agent are all attacker-supplied ), so
				 * anything rebuilt from it must be escaped again.
				 *
				 * Renamed from useronline_custom_template in 4.0.0; the old
				 * name is gone.
				 *
				 * @since 4.0.0
				 *
				 * @param string $markup Escaped markup for this user.
				 * @param string $nr     Formatted position in the list.
				 * @param stdClass $user   Raw useronline row. Unescaped.
				 */
				$out .= apply_filters( 'wp_useronline_custom_template', $markup, $nr, $user );
			}
		}

		return $out;
	}

	/**
	 * Whether a recorded location points inside the dashboard.
	 *
	 * Against the site's own admin path rather than the literal string
	 * "wp-admin", which was the previous test: a site that has moved or aliased
	 * its admin directory made that substring never match, so every admin
	 * location was published. Both the site-relative form this plugin records
	 * and the absolute form a referrer arrives in are handled.
	 *
	 * @since 4.0.0
	 *
	 * @param string $url Recorded page URL or referrer.
	 *
	 * @return bool
	 */
	public static function is_admin_location( $url ) {
		$url = (string) $url;

		if ( '' === $url ) {
			return false;
		}

		$admin = wp_parse_url( admin_url(), PHP_URL_PATH );
		$admin = is_string( $admin ) && '' !== $admin ? $admin : '/wp-admin/';
		$path  = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		if ( 0 === strpos( $path, $admin ) ) {
			return true;
		}

		// The literal is kept as a second test rather than replaced by the
		// first: a referrer from another WordPress install is still an admin URL
		// worth withholding, and its admin path is not this site's.
		return false !== strpos( $path, '/wp-admin/' ) || false !== strpos( $path, '/wp-login.php' );
	}

	/**
	 * Wrap a URL in a bracketed link.
	 *
	 * @param string $url   Target URL.
	 * @param string $title Link text.
	 *
	 * @return string
	 */
	public static function format_link( $url, $title ) {
		if ( empty( $url ) ) {
			return '';
		}

		return '[<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>]';
	}

	/**
	 * Format a user's IP as a lookup link, for viewers allowed to see it.
	 *
	 * @param stdClass $user Useronline row.
	 *
	 * @return string
	 */
	public static function format_ip( $user ) {
		$ip = $user->user_ip;

		if ( '' === $ip || 'unknown' === $ip || ! current_user_can( WP_UserOnline_Admin::capability( 'details' ) ) ) {
			return '';
		}

		/**
		 * Filters where a visitor's address is looked up.
		 *
		 * The address is still encoded for the default service, because the
		 * column holds whatever earlier releases wrote into it as well as what
		 * get_ip() validates today. A site pointing this at another service
		 * gets the address raw as the second argument and encodes to suit.
		 *
		 * Returning an empty string drops the link and leaves the address as
		 * plain text, for a site that would rather not hand a visitor's
		 * address to a third party at all.
		 *
		 * @since 4.0.1
		 *
		 * @param string $url Lookup URL for this address.
		 * @param string $ip  The address, as it is stored.
		 */
		$url = (string) apply_filters( 'wp_useronline_ip_lookup_url', 'https://ipinfo.io/' . rawurlencode( $ip ), $ip );

		if ( '' === $url ) {
			return sprintf( '<span dir="ltr" title="%1$s">%2$s</span>', esc_attr( $user->user_agent ), esc_html( $ip ) );
		}

		return sprintf(
			'<span dir="ltr"><a href="%1$s" title="%2$s">%3$s</a></span>',
			esc_url( $url ),
			esc_attr( $user->user_agent ),
			esc_html( $ip )
		);
	}

	/**
	 * Format a timestamp for display.
	 *
	 * @param string|int $date  Timestamp or MySQL datetime.
	 * @param bool       $mysql Whether $date is a MySQL datetime.
	 *
	 * @return string
	 */
	public static function format_date( $date, $mysql = false ) {
		/* translators: 1: date format, 2: time format. */
		$format = sprintf( __( '%1$s @ %2$s', 'wp-useronline' ), get_option( 'date_format' ), get_option( 'time_format' ) );

		if ( $mysql ) {
			return mysql2date( $format, $date, true );
		}

		return date_i18n( $format, $date );
	}

	/**
	 * Format a user's display name.
	 *
	 * @param stdClass $user Useronline row.
	 *
	 * @return string
	 */
	public static function format_name( $user ) {
		/**
		 * Filter a user's displayed name on the users online lists.
		 *
		 * Renamed from useronline_display_user in 4.0.0; the old name is gone.
		 *
		 * @since 4.0.0
		 *
		 * @param string $name Escaped display name.
		 * @param stdClass $user Raw useronline row. Unescaped.
		 */
		return apply_filters( 'wp_useronline_display_user', esc_html( $user->user_name ), $user );
	}

	/**
	 * Apply the naming convention for a count.
	 *
	 * @param int          $count     How many.
	 * @param string       $user_type One of user, member, guest or bot.
	 * @param string|false $template  Optional template to substitute into.
	 *
	 * @return string
	 */
	public static function format_count( $count, $user_type, $template = false ) {
		$naming = WP_UserOnline_Options::get( 'naming' );
		$key    = ( 1 === (int) $count ) ? $user_type : $user_type . 's';

		/*
		 * Filtered here, where the stored value enters the markup, rather than
		 * at the call sites. Two of the three -- the admin screen and the AJAX
		 * endpoint -- already wrapped the result in wp_kses_post(); the
		 * [page_useronline] shortcode did not, and handed the raw setting to
		 * the front end. Three callers each deciding this separately is the
		 * defect, and a third wrapper would only have been a fourth place to
		 * forget. kses rather than esc_html because these strings are meant to
		 * carry markup: the stock naming uses <strong>.
		 */
		$out = str_ireplace( '%COUNT%', number_format_i18n( $count ), wp_kses_post( $naming[ $key ] ) );

		if ( false === $template ) {
			return $out;
		}

		return str_ireplace( '%USERS%', $out, $template );
	}

	/**
	 * Build the most-ever-online sentence.
	 *
	 * @return string
	 */
	public static function format_most_users() {
		return sprintf(
			/* translators: 1: number of users, 2: date. */
			__( 'Most users ever online were <strong>%1$s</strong>, on <strong>%2$s</strong>', 'wp-useronline' ),
			number_format_i18n( get_most_users_online() ),
			get_most_users_online_date()
		);
	}

	/**
	 * Encode square brackets so no later do_shortcode() pass can run them.
	 *
	 * The block's output goes into the_content at do_blocks (priority 9), before
	 * core's do_shortcode (11), and esc_html() leaves brackets alone; without
	 * this a visitor could run any shortcode by sending it as their page title.
	 *
	 * @param string $html Markup.
	 *
	 * @return string
	 */
	public static function encode_shortcode_brackets( $html ) {
		return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), $html );
	}

	/**
	 * Count users in each bucket.
	 *
	 * @param array $buckets Users grouped by type.
	 *
	 * @return array
	 */
	public static function get_counts( $buckets ) {
		$counts = array();
		$total  = 0;

		foreach ( array( 'member', 'guest', 'bot' ) as $user_type ) {
			$count                = isset( $buckets[ $user_type ] ) ? count( $buckets[ $user_type ] ) : 0;
			$counts[ $user_type ] = $count;
			$total               += $count;
		}

		$counts['user'] = $total;

		return $counts;
	}
}
