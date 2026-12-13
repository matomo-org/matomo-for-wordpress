<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 * @package matomo
 */

use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\NotCustomEndpoint;
use Piwik\Validators\Exception as ValidatorException;

/**
 * @package matomo
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- PHPUnit test classes are not prefixed
 */
class NotCustomEndpointTest extends MatomoAnalytics_SharedFixture_TestCase {

	/**
	 * @var NotCustomEndpoint
	 */
	private $validator;

	public function setUp(): void {
		parent::setUp();

		$this->validator = new NotCustomEndpoint();
	}

	public function listed_endpoints_provider() {
		return [
			'the default js endpoint'       => [ 'matomo.js' ],
			'the default tracking endpoint' => [ 'matomo.php' ],
			'a directory'                   => [ 'js/' ],
			'an empty value'                => [ '' ],
		];
	}

	/**
	 * @dataProvider listed_endpoints_provider
	 */
	public function test_validate_should_accept_a_listed_endpoint( $value ) {
		$this->validator->validate( $value );

		$this->assertTrue( true, 'no exception was thrown' );
	}

	public function test_validate_should_refuse_the_custom_choice() {
		$this->expectException( ValidatorException::class );

		$this->validator->validate( 'custom' );
	}
}
