<?php
/**
 * Tests for WP_UserOnline_Recorder.
 *
 * @package WP-UserOnline
 */

/**
 * URL validation, IP handling and what actually lands in the table.
 */
class WP_UserOnline_Recorder_Test extends WP_UserOnline_TestCase {

	/**
	 * Read the most recently recorded row.
	 *
	 * @return array|null
	 */
	private function last_row() {
		global $wpdb;

		return $wpdb->get_row( "SELECT * FROM {$wpdb->useronline} ORDER BY timestamp DESC LIMIT 1", ARRAY_A );
	}

	public function test_a_url_on_this_site_is_reduced_to_its_path_and_query() {
		$this->assertSame( '/some/page/?x=1', WP_UserOnline_Recorder::local_url( home_url( '/some/page/?x=1' ) ), 'the path or query was lost' );
	}

	public function test_a_bare_host_becomes_the_site_root() {
		$this->assertSame( '/', WP_UserOnline_Recorder::local_url( home_url() ), 'a bare host should reduce to /' );
	}

	public function test_anything_on_another_host_is_rejected() {
		$this->assertNull( WP_UserOnline_Recorder::local_url( 'http://evil.example.net/x/' ), 'a foreign host was accepted' );
	}

	/**
	 * The old check was a str_replace, so a foreign URL merely containing the
	 * site URL passed it.
	 */
	public function test_a_foreign_url_that_merely_contains_the_site_url_is_rejected() {
		$this->assertNull( WP_UserOnline_Recorder::local_url( 'http://evil.example.net/?q=' . home_url() ), 'an embedded site URL satisfied the host check' );
	}

	public function test_an_empty_submission_records_nothing() {
		$this->assertNull( WP_UserOnline_Recorder::local_url( '' ), 'an empty URL should be rejected' );
	}

	/**
	 * The host check passes and the path is still absolute: parse_url() reads
	 * `https://example.com//evil.com/` as this site's host with a path of
	 * `//evil.com/`, and esc_url() short-circuits its protocol check on a
	 * leading slash -- so `<a href="//evil.com/">` reached the public listing
	 * intact. A protocol-relative URL is an absolute one; only the scheme is
	 * borrowed.
	 */
	public function test_a_protocol_relative_path_cannot_survive_the_host_check() {
		$stored = WP_UserOnline_Recorder::local_url( home_url( '/' ) . '/evil.example.net/x' );

		$this->assertNotNull( $stored, 'The URL is on this site, so it is recorded.' );
		$this->assertStringStartsNotWith( '//', $stored, 'But not as a path that would leave it.' );
		$this->assertSame( '/evil.example.net/x', $stored, 'The run of leading slashes collapses to one.' );
	}

	/**
	 * A guest's identity is user agent *and* address, so the delete-then-insert
	 * collapses repeat visits only while the agent stays the same. Varying it
	 * leaves the unique key on ( timestamp, user_type, user_ip ) as the only
	 * bound -- one row per second, six hundred over a five-minute timeout, each
	 * counted as somebody online and each able to push the all-time figure up.
	 * That figure has no reset anywhere.
	 */
	/**
	 * Seeded row by row rather than driven through record() in a loop, and that
	 * is not a shortcut: the table's unique key is
	 * ( timestamp, user_type, user_ip ) and REPLACE collapses everything written
	 * inside one second, so a loop produces a single row whether the ceiling
	 * exists or not -- a test that passes for a reason unrelated to the code.
	 * The flood this guards against accumulates across seconds, so the fixture
	 * has to as well.
	 *
	 * @param string $ip    Address to seed.
	 * @param int    $count How many rows.
	 *
	 * @return void
	 */
	private function seed_flood( $ip, $count ) {
		$now = strtotime( current_time( 'mysql' ) );

		for ( $i = 0; $i < $count; $i++ ) {
			$this->record_row(
				array(
					'timestamp'  => gmdate( 'Y-m-d H:i:s', $now - $i ),
					'user_ip'    => $ip,
					'user_agent' => 'Mozilla/5.0 (build ' . $i . ')',
				)
			);
		}
	}

	public function test_one_address_cannot_fill_the_table_by_varying_its_user_agent() {
		$ip                     = '198.51.100.44';
		$_SERVER['REMOTE_ADDR'] = $ip;

		add_filter( 'wp_useronline_max_per_address', static fn() => 5 );

		$this->seed_flood( $ip, 40 );

		$this->assertSame( 40, $this->rows(), 'The premise: forty rows really are there before the next request.' );

		WP_UserOnline_Recorder::record( '/a-page/', 'A page' );

		$this->assertLessThanOrEqual( 5, $this->rows(), 'The next request from that address trims it back to the ceiling.' );
	}

	public function test_the_ceiling_can_be_lifted_for_a_site_that_needs_it() {
		$ip                     = '198.51.100.45';
		$_SERVER['REMOTE_ADDR'] = $ip;

		add_filter( 'wp_useronline_max_per_address', '__return_zero' );

		$this->seed_flood( $ip, 8 );

		WP_UserOnline_Recorder::record( '/a-page/', 'A page' );

		$this->assertGreaterThan( 5, $this->rows(), 'Zero switches the ceiling off, for an office genuinely behind one address.' );
	}

	public function test_a_backslash_prefixed_path_is_normalised_too() {
		// Some clients and some servers treat a backslash as a separator, so
		// "/\evil" is the same trick in another spelling.
		$this->assertSame( '/evil.example.net/x', WP_UserOnline_Recorder::local_path( '/\\evil.example.net/x' ), 'A backslash is not a way back out.' );
	}

	public function test_an_ordinary_path_is_left_alone_by_the_normaliser() {
		$this->assertSame( '/some/page/?x=1', WP_UserOnline_Recorder::local_path( '/some/page/?x=1' ), 'An ordinary path is untouched.' );
		$this->assertSame( '/', WP_UserOnline_Recorder::local_path( '' ), 'And an empty one reduces to the site root.' );
	}

	public function test_the_path_is_capped_to_the_column_width() {
		$long = home_url( '/' . str_repeat( 'a', 600 ) );

		$this->assertSame( 255, strlen( WP_UserOnline_Recorder::local_url( $long ) ), 'page_url is a varchar(255)' );
	}

	public function test_a_forged_forwarded_for_header_is_ignored_unless_the_site_opts_in() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';

		WP_UserOnline_Recorder::record( '/ip-default', 'probe' );

		$this->assertSame( '203.0.113.1', $this->last_row()['user_ip'], 'an unverified X-Forwarded-For was trusted' );
	}

	public function test_the_forwarded_for_header_is_honoured_once_the_site_does_opt_in() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4';
		add_filter( 'wp_useronline_trust_proxy', '__return_true' );

		WP_UserOnline_Recorder::record( '/ip-trusted', 'probe' );

		remove_filter( 'wp_useronline_trust_proxy', '__return_true' );

		$this->assertSame( '1.2.3.4', $this->last_row()['user_ip'], 'the trusted proxy header was not used' );
	}

	public function test_a_garbage_forwarded_for_header_falls_back_rather_than_storing_junk() {
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '<script>alert(1)</script>';
		add_filter( 'wp_useronline_trust_proxy', '__return_true' );

		WP_UserOnline_Recorder::record( '/ip-garbage', 'probe' );

		remove_filter( 'wp_useronline_trust_proxy', '__return_true' );

		$this->assertSame( '203.0.113.1', $this->last_row()['user_ip'], 'an invalid address was stored' );
	}

	/**
	 * Set the named-header setting without going through the settings screen.
	 *
	 * @param string $header Header name, or '' to clear it.
	 * @return void
	 */
	private function name_the_header( $header ) {
		$options              = WP_UserOnline_Options::get();
		$options['ip_header'] = $header;

		update_option( WP_UserOnline_Options::OPTION, $options );
	}

	public function test_a_named_header_is_used_ahead_of_remote_addr() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '1.2.3.4';
		$this->name_the_header( 'HTTP_CF_CONNECTING_IP' );

		WP_UserOnline_Recorder::record( '/ip-named', 'probe' );

		$this->assertSame( '1.2.3.4', $this->last_row()['user_ip'], 'the named header was not consulted' );
	}

	/**
	 * The ordering, which is the whole of this feature and is easy to get
	 * backwards.
	 *
	 * A site that names the header its own proxy sets has given the precise
	 * answer; trust_proxy is the blunt one that takes X-Forwarded-For whoever
	 * set it. Adding the name to the front of the list *before* the trust_proxy
	 * branch reads as the natural place for it and quietly demotes the precise
	 * answer beneath the blunt one on every site that has both -- with no error,
	 * and only on sites where the two disagree, which is exactly the site being
	 * attacked.
	 */
	public function test_the_named_header_outranks_the_trusted_proxy_headers() {
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '1.2.3.4';
		$_SERVER['HTTP_X_FORWARDED_FOR']  = '5.6.7.8';
		$this->name_the_header( 'HTTP_CF_CONNECTING_IP' );
		add_filter( 'wp_useronline_trust_proxy', '__return_true' );

		WP_UserOnline_Recorder::record( '/ip-both', 'probe' );

		remove_filter( 'wp_useronline_trust_proxy', '__return_true' );

		$this->assertSame(
			'1.2.3.4',
			$this->last_row()['user_ip'],
			'X-Forwarded-For beat the header the site actually named'
		);
	}

	public function test_a_named_header_that_is_absent_falls_back_to_remote_addr() {
		$this->name_the_header( 'HTTP_CF_CONNECTING_IP' );

		WP_UserOnline_Recorder::record( '/ip-named-absent', 'probe' );

		$this->assertSame( '203.0.113.1', $this->last_row()['user_ip'], 'a missing named header should fall through' );
	}

	public function test_a_header_name_that_could_not_be_a_server_key_is_not_stored() {
		$stored = WP_UserOnline_Options::sanitize( array( 'ip_header' => 'HTTP_X FORWARDED; rm -rf' ) );

		$this->assertSame( '', $stored['ip_header'], 'a name outside the $_SERVER character set was kept' );
	}

	public function test_a_header_name_is_stored_uppercased() {
		$stored = WP_UserOnline_Options::sanitize( array( 'ip_header' => 'http_cf_connecting_ip' ) );

		$this->assertSame( 'HTTP_CF_CONNECTING_IP', $stored['ip_header'], '$_SERVER keys are uppercase' );
	}

	public function test_no_remote_addr_at_all_still_records_without_fatalling() {
		unset( $_SERVER['REMOTE_ADDR'] );

		WP_UserOnline_Recorder::record( '/ip-none', 'probe' );

		$row = $this->last_row();

		$this->assertSame( '/ip-none', $row['page_url'], 'nothing was recorded' );
		$this->assertSame( '', $row['user_ip'], 'an address was invented' );
	}

	/**
	 * The old code unslashed the whole row a second time and ate them.
	 */
	public function test_quotes_and_backslashes_in_a_title_survive() {
		$title = 'It\'s a "quoted" back\\slash title';

		WP_UserOnline_Recorder::record( '/slashes', $title );

		$this->assertSame( $title, $this->last_row()['page_title'], 'the title was mangled on the way in' );
	}

	/**
	 * The row count cannot be used to detect this: record() deletes the same
	 * visitor's previous row before inserting, so it stays at one either way.
	 * What goes stale is the content -- without the flush the second read still
	 * reports the first page.
	 */
	public function test_recording_invalidates_the_render_cache() {
		WP_UserOnline_Recorder::record( '/first', 'first' );
		$before = WP_UserOnline_Template::compact_list( 'site', 'list' );
		$this->assertSame( '/first', $before[0]->page_url, 'the first page was not recorded' );

		WP_UserOnline_Recorder::record( '/second', 'second' );
		$after = WP_UserOnline_Template::compact_list( 'site', 'list' );
		$this->assertSame( '/second', $after[0]->page_url, 'the cache still reports the first page' );
	}

	public function test_recording_updates_the_most_ever_online_record() {
		WP_UserOnline_Options::update_most( 0, 1 );

		WP_UserOnline_Recorder::record( '/somewhere', 'Somewhere' );

		$this->assertSame( 1, WP_UserOnline_Options::most( 'count' ), 'the record was not raised' );
	}

	public function test_a_known_bot_user_agent_is_recorded_as_a_bot() {
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; bingbot/2.0)';

		WP_UserOnline_Recorder::record( '/crawled', 'Crawled' );

		$row = $this->last_row();

		$this->assertSame( 'bot', $row['user_type'], 'a known crawler was not identified as a bot' );
		$this->assertSame( 'Bing', $row['user_name'], 'the bot was not named' );
	}

	public function test_the_bot_list_can_be_extended_through_the_renamed_filter() {
		add_filter(
			'wp_useronline_bots',
			static function ( $bots ) {
				$bots['Zephyr Probe'] = 'zephyrprobe';

				return $bots;
			}
		);

		// Deliberately not a name containing "crawler". record() walks the list
		// in order and stops at the first needle the agent contains, and the
		// shipped list has 'Crawl' => 'crawl' in it -- so a "MyCrawler" agent is
		// reported as Crawl no matter what a filter appends. That is the shipped
		// behaviour and this test is about the filter being reached, not about
		// a custom entry outranking a built-in one.
		$_SERVER['HTTP_USER_AGENT'] = 'ZephyrProbe/1.0';

		WP_UserOnline_Recorder::record( '/crawled', 'Crawled' );

		$this->assertSame( 'Zephyr Probe', $this->last_row()['user_name'], 'the filter did not reach the bot list' );
	}

	public function test_a_logged_in_visitor_is_recorded_as_a_member() {
		wp_set_current_user( self::factory()->user->create( array( 'display_name' => 'Wanda' ) ) );

		WP_UserOnline_Recorder::record( '/member', 'Member' );

		$row = $this->last_row();

		$this->assertSame( 'member', $row['user_type'], 'a logged in visitor was not a member' );
		$this->assertSame( 'Wanda', $row['user_name'], 'the display name was not recorded' );
	}

	/**
	 * The listing is public, and a preview's title is a draft's title.
	 */
	public function test_a_preview_is_recorded_without_its_title_or_address() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post_id = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		WP_UserOnline_Recorder::record( '/?p=' . $post_id . '&preview=true', 'Unannounced product' );

		$row = $this->last_row();

		$this->assertSame( 'member', $row['user_type'], 'The editor is still counted as online.' );
		$this->assertSame( '', $row['page_title'], 'But the draft title is not recorded.' );
		$this->assertSame( '', $row['page_url'], 'And neither is its address.' );
	}

	public function test_a_private_post_is_recorded_without_its_title_or_address() {
		// Pretty permalinks, so url_to_postid() has to query rather than read ?p=.
		$this->set_permalink_structure( '/%postname%/' );
		wp_set_current_user( $this->create_admin() );
		$post_id = self::factory()->post->create( array( 'post_status' => 'private' ) );

		WP_UserOnline_Recorder::record( wp_make_link_relative( get_permalink( $post_id ) ), 'Private: Board minutes' );

		$this->assertSame( '', $this->last_row()['page_title'], 'A private post title is not recorded.' );
	}

	public function test_a_referral_from_a_preview_is_dropped() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_SERVER['HTTP_REFERER'] = home_url( '/?p=12&preview=true' );

		WP_UserOnline_Recorder::record( '/public/', 'Public' );

		$row = $this->last_row();

		$this->assertSame( '', $row['referral'], 'The preview it came from is not recorded.' );
		$this->assertSame( 'Public', $row['page_title'], 'The public page it is on still is.' );
	}

	public function test_a_published_post_keeps_its_title_and_address() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post_id = self::factory()->post->create();
		$url     = wp_make_link_relative( get_permalink( $post_id ) );

		WP_UserOnline_Recorder::record( $url, 'Published' );

		$row = $this->last_row();

		$this->assertSame( 'Published', $row['page_title'], 'A public page keeps its title.' );
		$this->assertSame( $url, $row['page_url'], 'And its address.' );
	}

	public function test_counting_is_cached_for_the_request_and_reset_by_a_write() {
		WP_UserOnline_Recorder::record( '/one', 'One' );

		$this->assertSame( 1, WP_UserOnline_Recorder::count(), 'the count is wrong after one visitor' );

		$this->record_row( array( 'user_ip' => '198.51.100.55' ) );

		$this->assertSame( 2, WP_UserOnline_Recorder::count(), 'the count did not pick up the second row' );
	}
}
