<?php
/**
 * Tests for the public AJAX endpoint.
 *
 * @package WP-UserOnline
 */

/**
 * WP_UserOnline::ajax_refresh() is reachable by logged-out visitors and checks no
 * nonce, so every input is hostile by assumption. These cover that contract.
 *
 * The handler is driven directly rather than through WP_Ajax_UnitTestCase, so
 * that every test in the suite shares one fixture base class. wp_die() is
 * routed through the AJAX die handler and replaced with one that throws, which
 * is what makes the unwind catchable.
 */
class WP_UserOnline_Ajax_Test extends WP_UserOnline_TestCase {

	/**
	 * Make the endpoint reachable from a test, logged out.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		wp_set_current_user( 0 );

		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter(
			'wp_die_ajax_handler',
			static function () {
				return static function ( $message ) {
					throw new WPDieException( is_scalar( $message ) ? (string) $message : '' );
				};
			}
		);

		$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	}

	/**
	 * Fire the endpoint and return whatever it echoed.
	 *
	 * @param array $post Request body.
	 *
	 * @return string
	 */
	private function do_ajax( array $post ) {
		$_POST           = $post;
		$_POST['action'] = 'wp_useronline';
		$_REQUEST        = $_POST;

		$depth  = ob_get_level();
		$output = '';

		try {
			ob_start();
			WP_UserOnline::get_instance()->ajax_refresh();
		} catch ( WPDieException $e ) {
			unset( $e );
		} finally {
			while ( ob_get_level() > $depth ) {
				$output = ob_get_clean() . $output;
			}

			$_POST    = array();
			$_REQUEST = array();
		}

		return $output;
	}

	/**
	 * The endpoint authenticates by cookie alone, so a cross-site POST ran this
	 * as whoever was signed in: their real row was deleted and replaced with the
	 * attacker's page and title, which the listing then published under their
	 * name. A logged-in caller's nonce is session-bound and does prove
	 * something, so it is checked -- for them only, which leaves the anonymous
	 * path, where a nonce proves nothing, exactly as it was.
	 */
	public function test_a_logged_in_caller_without_a_nonce_records_nothing() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/somewhere-else/' ),
				'page_title' => 'Somewhere else',
			)
		);

		$this->assertSame( 0, $this->rows(), 'A signed-in caller with no nonce writes nothing.' );
	}

	public function test_a_logged_in_caller_with_a_nonce_is_recorded() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->do_ajax(
			array(
				'mode'        => 'count',
				'page_url'    => home_url( '/a-page/' ),
				'page_title'  => 'A page',
				'_ajax_nonce' => wp_create_nonce( WP_UserOnline::AJAX_NONCE ),
			)
		);

		$this->assertSame( 1, $this->rows(), 'With one, the refresh works as it always did.' );
	}

	public function test_a_logged_out_caller_still_needs_no_nonce() {
		wp_set_current_user( 0 );

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/a-page/' ),
				'page_title' => 'A page',
			)
		);

		$this->assertSame( 1, $this->rows(), 'An anonymous visitor is recorded without one, because a nonce cannot authenticate them.' );
	}

	/**
	 * An unrecognised mode used to fall through the switch having already
	 * written a row on the way in.
	 */
	public function test_an_unrecognised_mode_records_nothing() {
		$this->do_ajax(
			array(
				'mode'       => 'garbage',
				'page_url'   => home_url( '/hello/' ),
				'page_title' => 'Hello',
			)
		);

		$this->assertSame( 0, $this->rows(), 'an invalid mode still recorded a row' );
	}

	public function test_a_url_on_another_host_is_rejected_outright() {
		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => 'http://evil.example.net/x/',
				'page_title' => 'Hello',
			)
		);

		$this->assertSame( 0, $this->rows(), 'a foreign URL was recorded' );
	}

	/**
	 * The old check was a str_replace, so a foreign URL merely containing the
	 * site URL satisfied it.
	 */
	public function test_a_foreign_url_that_merely_contains_the_site_url_is_rejected() {
		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => 'http://evil.example.net/?q=' . home_url(),
				'page_title' => 'Hello',
			)
		);

		$this->assertSame( 0, $this->rows(), 'an embedded site URL satisfied the host check' );
	}

	public function test_missing_parameters_are_harmless() {
		$this->do_ajax( array( 'mode' => 'count' ) );

		$this->assertSame( 0, $this->rows(), 'a request with no URL recorded something' );
	}

	public function test_no_parameters_at_all_is_the_same() {
		$this->do_ajax( array() );

		$this->assertSame( 0, $this->rows(), 'an empty request recorded something' );
	}

	public function test_a_recognised_mode_records_the_visitor() {
		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/hello/' ),
				'page_title' => 'Hello',
			)
		);

		$this->assertSame( 1, $this->rows(), 'a valid request recorded nothing' );
	}

	/**
	 * Every advertised mode answers.
	 *
	 * @dataProvider data_modes
	 *
	 * @param string $mode Mode name.
	 */
	public function test_each_mode_responds( $mode ) {
		$response = $this->do_ajax(
			array(
				'mode'       => $mode,
				'page_url'   => home_url( '/hello/' ),
				'page_title' => 'Hello',
			)
		);

		$this->assertNotSame( '', $response, 'mode ' . $mode . ' produced no output' );
	}

	/**
	 * Modes the endpoint accepts.
	 *
	 * @return array
	 */
	public function data_modes() {
		return array(
			'count'         => array( 'count' ),
			'browsing-site' => array( 'browsing-site' ),
			'browsing-page' => array( 'browsing-page' ),
			'details'       => array( 'details' ),
		);
	}

	/**
	 * The details answer is the container, not something to put inside one.
	 *
	 * This is the server's half of the contract js/wp-useronline.js reads as
	 * WRAPPED_MODES. The script replaces #useronline-details with this answer;
	 * a second wrapper in here, or a stray sibling beside it, would leave the
	 * page holding a duplicate id.
	 */
	public function test_the_details_answer_carries_exactly_one_container() {
		$this->record_row( array( 'user_name' => 'Ada' ) );

		$response = $this->do_ajax( array( 'mode' => 'details' ) );

		$this->assertSame( 1, substr_count( $response, 'id="useronline-details"' ), 'the details answer did not carry exactly one container' );
		$this->assertStringStartsWith( '<div id="useronline-details">', trim( $response ), 'the details answer does not open with its container' );
		$this->assertStringEndsWith( '</div>', trim( $response ), 'the details answer does not close its container last' );
	}

	/**
	 * Asked twice, it answers the same shape twice.
	 *
	 * The refresh is a poll, so the answer that is right once has to stay right
	 * for as long as the page is open: the nesting bug this pins compounded
	 * silently, one level per timeout, and nothing about the first response
	 * showed it.
	 */
	public function test_repeating_the_details_request_answers_one_container_every_time() {
		$this->record_row( array( 'user_name' => 'Ada' ) );

		foreach ( range( 1, 3 ) as $poll ) {
			$response = $this->do_ajax( array( 'mode' => 'details' ) );

			$this->assertSame( 1, substr_count( $response, 'id="useronline-details"' ), 'poll ' . $poll . ' answered with more than one container' );
		}
	}

	/**
	 * The other three answer with bare content for a container somebody else
	 * wrote -- the theme, per the readme, or the widget. The script fills those
	 * rather than replacing them, so an id arriving in one of these answers
	 * would be the same duplication from the other end.
	 *
	 * @dataProvider data_unwrapped_modes
	 *
	 * @param string $mode Mode name.
	 */
	public function test_the_other_modes_answer_without_a_container_of_their_own( $mode ) {
		$this->record_row( array( 'user_name' => 'Ada' ) );

		$response = $this->do_ajax(
			array(
				'mode'     => $mode,
				'page_url' => home_url( '/a-page/' ),
			)
		);

		$this->assertStringNotContainsString( 'id="useronline-', $response, 'mode ' . $mode . ' answered with a container the page already has' );
	}

	/**
	 * Modes whose answer is content rather than a container.
	 *
	 * @return array
	 */
	public function data_unwrapped_modes() {
		return array(
			'count'         => array( 'count' ),
			'browsing-site' => array( 'browsing-site' ),
			'browsing-page' => array( 'browsing-page' ),
		);
	}

	/**
	 * The recorded path matches what wp_head would have stored, so the
	 * browsing-page lookup can find it.
	 */
	public function test_the_recorded_path_keeps_its_query_string() {
		global $wpdb;

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/some/page/?x=1' ),
				'page_title' => 'Hello',
			)
		);

		$this->assertSame( '/some/page/?x=1', $wpdb->get_var( "SELECT page_url FROM {$wpdb->useronline}" ), 'the query string was cut off' );
	}

	public function test_oversized_input_is_capped_to_the_column_widths() {
		global $wpdb;

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/' . str_repeat( 'a', 600 ) ),
				'page_title' => str_repeat( 'b', 600 ),
			)
		);

		$row = $wpdb->get_row( "SELECT * FROM {$wpdb->useronline}", ARRAY_A );

		$this->assertSame( 255, strlen( $row['page_url'] ), 'the URL was not capped to the column width' );
		$this->assertSame( 250, strlen( $row['page_title'] ), 'the title was not capped to the column width' );
	}

	public function test_a_title_with_quotes_and_backslashes_survives_the_round_trip() {
		global $wpdb;

		$title = 'It\'s a "quoted" back\\slash title';

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/quoted/' ),
				'page_title' => wp_slash( $title ),
			)
		);

		$this->assertSame( $title, $wpdb->get_var( "SELECT page_title FROM {$wpdb->useronline}" ), 'the title was mangled' );
	}

	public function test_the_details_mode_hides_admin_locations_from_anonymous_callers() {
		$this->record_row(
			array(
				'user_name'  => 'AdminUser',
				'page_title' => 'SECRET-ADMIN-PAGE',
				'page_url'   => '/wp-admin/options-general.php',
			)
		);

		$response = $this->do_ajax( array( 'mode' => 'details' ) );

		$this->assertStringNotContainsString( 'SECRET-ADMIN-PAGE', $response, 'an admin page title leaked to a logged-out caller' );
		$this->assertStringNotContainsString( 'options-general', $response, 'an admin page URL leaked to a logged-out caller' );
	}

	/**
	 * A shortcode posted as page_title is stored, but never run by the block.
	 *
	 * The report's reproduction: one anonymous POST, then any visitor opening a
	 * page that holds the block.
	 *
	 * @return void
	 */
	public function test_a_shortcode_posted_as_the_page_title_does_not_run_in_the_block() {
		add_shortcode(
			'wp_useronline_sentinel',
			static function () {
				return 'SENTINEL-RAN';
			}
		);

		$this->do_ajax(
			array(
				'mode'       => 'count',
				'page_url'   => home_url( '/' ),
				'page_title' => 'zu1t [wp_useronline_sentinel]',
			)
		);
		$this->reset_statics();

		$rendered = apply_filters( 'the_content', '<!-- wp:wp-useronline/page-useronline /-->' );
		remove_shortcode( 'wp_useronline_sentinel' );

		$this->assertSame( 1, $this->rows(), 'The visit was recorded.' );
		$this->assertStringNotContainsString( 'SENTINEL-RAN', $rendered, 'The shortcode did not run.' );
		$this->assertStringContainsString( 'zu1t &#91;wp_useronline_sentinel&#93;', $rendered, 'The title is shown as text.' );
	}
}
