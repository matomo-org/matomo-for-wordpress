<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 * @package matomo
 */

namespace WpMatomo;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // if accessed directly
}

class ScriptRedirectGuard extends Feature {

	const SCRIPT_DESTINATIONS = [ 'script', 'worker', 'sharedworker', 'serviceworker', 'audioworklet', 'paintworklet' ];

	public function is_active() {
		return matomo_has_tag_manager();
	}

	public function register_hooks() {
		add_filter( 'wp_redirect', [ $this, 'refuse_script_redirect_to_upload' ], 999, 1 );
	}

	public function remove_hooks() {
		remove_filter( 'wp_redirect', [ $this, 'refuse_script_redirect_to_upload' ], 999 );
	}

	/**
	 * @param string|false $location
	 * @return string|false
	 */
	public function refuse_script_redirect_to_upload( $location ) {
		$destination = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] )
			? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) )
			: '';
		if ( ! in_array( $destination, self::SCRIPT_DESTINATIONS, true ) ) {
			return $location;
		}

		if ( empty( $location ) || ! is_string( $location ) ) {
			return $location;
		}

		if ( ! $this->is_upload_url( $location ) ) {
			return $location;
		}

		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ) {
			$GLOBALS['wp_query']->set_404();
		}
		status_header( 404 );
		nocache_headers();

		return false;
	}

	/**
	 * @param string $location
	 * @return bool
	 */
	private function is_upload_url( $location ) {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['baseurl'] ) ) {
			return false;
		}

		$base   = wp_parse_url( $uploads['baseurl'] );
		$target = wp_parse_url( $location );
		if ( ! is_array( $base ) || ! is_array( $target ) ) {
			return false;
		}

		if ( ! empty( $target['host'] ) ) {
			$base_host = isset( $base['host'] ) ? strtolower( $base['host'] ) : '';
			if ( strtolower( $target['host'] ) !== $base_host ) {
				return false;
			}
		}

		$base_path   = trailingslashit( isset( $base['path'] ) ? $base['path'] : '' );
		$target_path = isset( $target['path'] ) ? $target['path'] : '';

		return strpos( $target_path, $base_path ) === 0;
	}
}
