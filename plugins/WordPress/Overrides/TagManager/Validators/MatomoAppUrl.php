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
    public function validate($value)
    {
        if ($this->isValueBare($value)) {
            return;
        }

        (new SiteOwnUrl([$this->getMatomoAppUrl()]))->validate($value);

        if (!is_string($value) || !$this->hasAllowedOrigin($value)) {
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
     * @param string $value
     * @return bool
     */
    private function hasAllowedOrigin(string $value): bool
    {
        $parts = wp_parse_url($value);

        if (empty($parts['host'])) {
            // A root-relative path uses the page's origin. Page-relative and protocol-relative
            // values need an explicit host check below.
            return isset($parts['path']) && 0 === strpos($parts['path'], '/') && 0 !== strpos($parts['path'], '//');
        }

        $host = rtrim(strtolower($parts['host']), '.');
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';

        // the plugin's URL can be on another host (WP_PLUGIN_URL or WP_CONTENT_URL)
        $allowedUrls = [home_url(), site_url(), $this->getMatomoAppUrl()];

        foreach ($allowedUrls as $siteUrl) {
            $site = wp_parse_url($siteUrl);
            if (empty($site['host']) || empty($site['scheme']) || rtrim(strtolower($site['host']), '.') !== $host) {
                continue;
            }

            $siteScheme = strtolower($site['scheme']);
            $sitePort = isset($site['port']) ? (int) $site['port'] : $this->defaultPort($siteScheme);

            if ('https' === $scheme && 'http' === $siteScheme) {
                // An http site can serve its admin over https (FORCE_SSL_ADMIN), on the default https port
                $siteScheme = 'https';
                $sitePort = $this->defaultPort('https');
            }

            if ('' !== $scheme && $siteScheme !== $scheme) {
                continue;
            }

            if (isset($parts['port'])) {
                if ((int) $parts['port'] !== $sitePort) {
                    continue;
                }
            } elseif ('' !== $scheme) {
                if ($sitePort !== $this->defaultPort($scheme)) {
                    continue;
                }
            } else {
                // A protocol-relative URL without a port resolves to the scheme's default port;
                // it does not inherit a nonstandard port from the current page.
                if ($sitePort !== $this->defaultPort($siteScheme)) {
                    continue;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * @param string $scheme
     * @return int
     */
    private function defaultPort(string $scheme): int
    {
        return 'https' === $scheme ? 443 : 80;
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
