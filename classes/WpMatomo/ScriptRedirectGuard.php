<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 * @package matomo
 */

namespace WpMatomo;

use WpMatomo\Admin\TrackingSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // if accessed directly
}

class ScriptRedirectGuard extends Feature {

	const SCRIPT_DESTINATIONS = [ 'script', 'worker', 'sharedworker', 'serviceworker', 'audioworklet', 'paintworklet' ];

	/**
	 * @var Settings
	 */
	private $settings;

	/**
	 * @param Settings $settings
	 */
	public function __construct( $settings ) {
		$this->settings = $settings;
	}

	public function is_active() {
		return $this->settings->get_global_option( 'track_mode' ) === TrackingSettings::TRACK_MODE_TAGMANAGER;
	}

	public function register_hooks() {
		add_filter( 'redirect_canonical', [ $this, 'refuse_script_redirect_to_upload' ], 10, 1 );
	}

	public function remove_hooks() {
		remove_filter( 'redirect_canonical', [ $this, 'refuse_script_redirect_to_upload' ], 10 );
	}

	/**
	 * @param string|false $redirect_url
	 * @return string|false
	 */
	public function refuse_script_redirect_to_upload( $redirect_url ) {
		$destination = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) )
			: '';
		if ( ! in_array( $destination, self::SCRIPT_DESTINATIONS, true ) ) {
			return $redirect_url;
		}

		if ( empty( $redirect_url ) ) {
			return $redirect_url;
		}

		$uploads = wp_upload_dir();
		$base    = set_url_scheme( trailingslashit( $uploads['baseurl'] ), 'https' );
		if ( strpos( set_url_scheme( $redirect_url, 'https' ), $base ) !== 0 ) {
			return $redirect_url;
		}

		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();

		return false;
	}
}
