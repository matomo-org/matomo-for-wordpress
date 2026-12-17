<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\WordPress\Overrides\TagManager\Validators;

use Piwik\Piwik;
use Piwik\Validators\BaseValidator;
use Piwik\Validators\Exception;

/**
 * Restricts a Tag Manager Matomo base URL to this installation's application path, on the origin
 * of this site or of the plugin's own URL.
 */
class MatomoAppUrl extends BaseValidator
{
    use SiteOrigin;

    public function validate($value)
    {
        if ($this->isValueBare($value)) {
            return;
        }

        (new SiteOwnUrl([$this->getMatomoAppUrl()]))->validate($value);

        // the plugin's URL can be on another host (WP_PLUGIN_URL or WP_CONTENT_URL)
        $allowedUrls = [home_url(), site_url(), $this->getMatomoAppUrl()];

        if (!is_string($value) || !$this->hasAllowedOrigin($value, $allowedUrls)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerMatomoUrlNotAllowed'));
        }

        $parts = wp_parse_url($value);
        $path = isset($parts['path']) ? rawurldecode($parts['path']) : '';
        $expectedPath = $this->getMatomoAppPath();
        $withoutTrailingSlash = rtrim($expectedPath, '/');

        if ('' === $expectedPath || ($path !== $expectedPath && $path !== $withoutTrailingSlash)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerMatomoUrlNotAllowed'));
        }
    }

    /**
     * @return string the URL of this plugin's Matomo application, or '' when it is not known
     */
    private function getMatomoAppUrl(): string
    {
        if (!defined('MATOMO_ANALYTICS_FILE')) {
            return '';
        }

        // the plugins_url filter can return a value of another type
        return (string) plugins_url('app', MATOMO_ANALYTICS_FILE);
    }

    /**
     * @return string
     */
    private function getMatomoAppPath(): string
    {
        $path = wp_parse_url($this->getMatomoAppUrl(), PHP_URL_PATH);

        return is_string($path) && '' !== $path ? rtrim(rawurldecode($path), '/') . '/' : '';
    }
}
