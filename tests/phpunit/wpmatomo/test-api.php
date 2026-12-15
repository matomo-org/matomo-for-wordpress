<?php
/**
 * @package matomo
 */

use Piwik\API\Request as MatomoApiRequest;
use WpMatomo\API;

class ApiTest extends MatomoAnalytics_SharedFixture_TestCase {

	/**
	 * @var Api
	 */
	private $api;

	/**
	 * @var WP_REST_Server
	 */
	private $server;

	public function setUp(): void {
		parent::setUp();

		$this->api    = new API();
		$this->server = rest_get_server();
	}

	public function test_adds_namespace() {
		$namespaces = $this->server->get_namespaces();
		$this->assertTrue( in_array( API::VERSION, $namespaces, true ) );
	}

	public function test_to_snake_case() {
		$this->assertEquals( 'api', $this->api->to_snake_case( 'api' ) );
		$this->assertEquals( 'get_matomo_version', $this->api->to_snake_case( 'getMatomoVersion' ) );
	}

	public function test_dispatch_matomo_api() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/matomo_version' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertStringStartsWith( '5.', $response->get_data() );
		$this->assertTrue( strlen( $response->get_data() ) < 15 );
	}

	public function test_dispatch_ignores_module_and_method_request_params() {
		$this->create_set_super_admin();

		$conflicting_params = [
			'module' => 'API',
			'method' => 'LanguagesManager.getAvailableLanguages',
		];

		$request = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/matomo_version' );
		$request->set_query_params( $conflicting_params );

		$original_get  = $_GET;
		$original_post = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_GET          = $conflicting_params;
		$_POST         = $conflicting_params;

		try {
			$response = $this->server->dispatch( $request );
			$this->assertIsString( $response->get_data() );
			$this->assertStringStartsWith( '5.', $response->get_data() );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
		}
	}

	public function test_dispatch_does_not_take_root_api_method_from_request() {
		$this->create_set_super_admin();

		$original_get         = $_GET;
		$original_post        = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$original_root_method = MatomoApiRequest::getRootApiRequestMethod();
		$_GET                 = [
			'module' => 'API',
			'method' => 'API.getPiwikVersion',
		];
		$_POST                = [];
		MatomoApiRequest::setIsRootRequestApiRequest( MatomoApiRequest::getMethodIfApiRequest( null ) );

		try {
			$this->assertSame( 'API.getPiwikVersion', MatomoApiRequest::getRootApiRequestMethod() );

			$request  = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/matomo_version' );
			$response = $this->server->dispatch( $request );
			$this->assertStringStartsWith( '5.', $response->get_data() );
			$this->assertNotSame( 'API.getPiwikVersion', MatomoApiRequest::getRootApiRequestMethod() );
		} finally {
			$_GET  = $original_get;
			$_POST = $original_post;
			MatomoApiRequest::setIsRootRequestApiRequest( $original_root_method );
		}
	}

	public function test_dispatch_matomo_api_with_json_response() {
		$this->create_set_super_admin();

		$request = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/matomo_version' );
		$request->set_param( 'format', 'json' );

		$response = rest_get_server()->dispatch( $request );
		$this->assertStringStartsWith( '5.', $response->get_data() );
		// check that the string is not serialized json
		$this->assertNull( json_decode( $response->get_data() ) );
	}

	public function test_dispatch_matomo_api_with_json_response_when_array() {
		$this->create_set_super_admin();

		$request = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/widget_metadata' );
		$request->set_param( 'format', 'json' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertIsArray( $response->get_data() );
	}

	public function test_dispatch_matomo_api_response_when_datatable() {
		$this->create_set_super_admin();

		$tracker = $this->make_local_tracker( '' );
		$tracker->setUrl( 'http://whatever.com/a/page' );
		$this->assert_tracking_response( $tracker->doTrackPageView( 'a page view' ) );

		$request = new WP_REST_Request( 'GET', '/' . API::VERSION . '/live/last_visits_details' );
		$request->set_param( 'format', 'json' );
		$request->set_param( 'period', 'month' );
		$request->set_param( 'date', 'today' );
		$request->set_param( 'idSite', '1' );

		$response = rest_get_server()->dispatch( $request );
		$this->assertIsArray( $response->get_data() );
		$this->assertCount( 1, $response->get_data() );
	}

	public function test_dispatch_matomo_api_when_not_authenticated() {
		$request  = new WP_REST_Request( 'GET', '/' . API::VERSION . '/api/matomo_version' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals(
			array(
				'code'    => 'matomo_no_access_exception',
				'message' => 'You must be logged in to access this functionality.',
				'data'    => null,
			),
			$response->get_data()
		);
	}

	public function test_dispatch_matomo_api_must_use_correct_method() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'POST', '/' . API::VERSION . '/api/matomo_version' );
		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();
		// some newer wp versions have a dot at the end
		$data['message'] = trim( $data['message'], '.' );
		$this->assertEquals(
			array(
				'code'    => 'rest_no_route',
				'message' => 'No route was found matching the URL and request method',
				'data'    => array( 'status' => 404 ),
			),
			$data
		);
	}

	public function test_dispatch_matomo_api_uses_post_method_when_needed_and_keeps_some_prefixes_in_route() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'POST', '/' . API::VERSION . '/core_admin_home/run_scheduled_tasks' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals( array(), $response->get_data() );
	}

	public function test_dispatch_matomo_api_keeps_prefix_when_otherwise_empty() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'POST', '/' . API::VERSION . '/annotations/add' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals(
			array(
				'code'    => 'matomo_http_bad_request_exception',
				'message' => 'Please specify a value for \'date\'.',
				'data'    => null,
			),
			$response->get_data()
		);
	}

	public function test_dispatch_matomo_api_removes_add_prefix_and_detects_post() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'POST', '/' . API::VERSION . '/goals/goal' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals(
			array(
				'code'    => 'matomo_http_bad_request_exception',
				'message' => 'Please specify a value for \'name\'.',
				'data'    => null,
			),
			$response->get_data()
		);
	}

	public function test_dispatch_matomo_api_removes_update_prefix_and_detects_put() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'PUT', '/' . API::VERSION . '/goals/goal' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals(
			array(
				'code'    => 'matomo_http_bad_request_exception',
				'message' => 'Please specify a value for \'idGoal\'.',
				'data'    => null,
			),
			$response->get_data()
		);
	}

	public function test_dispatch_matomo_api_removes_delete_prefix_and_detects_delete() {
		$this->create_set_super_admin();

		$request  = new WP_REST_Request( 'DELETE', '/' . API::VERSION . '/goals/goal' );
		$response = rest_get_server()->dispatch( $request );
		$this->assertEquals(
			array(
				'code'    => 'matomo_http_bad_request_exception',
				'message' => 'Please specify a value for \'idGoal\'.',
				'data'    => null,
			),
			$response->get_data()
		);
	}
}
