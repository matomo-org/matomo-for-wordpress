<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\WordPress\Overrides\TagManager\Validators;

/**
 * Compares a URL's scheme, host and port with those of the given URLs. Cookies are not scoped to a
 * port, so a host check alone lets a URL reach another service on the same host.
 */
trait SiteOrigin
{
    /**
     * @param string $value
     * @param string[] $allowedUrls the URLs whose origin (scheme, host and port) the value may use
     * @return bool whether the value is root-relative or uses the origin of one of the allowed URLs
     */
    private function hasAllowedOrigin(string $value, array $allowedUrls): bool
    {
        $parts = wp_parse_url($value);

        if (empty($parts['host'])) {
            // A root-relative path uses the page's origin. Page-relative and protocol-relative
            // values need an explicit host check below.
            return isset($parts['path']) && 0 === strpos($parts['path'], '/') && 0 !== strpos($parts['path'], '//');
        }

        $host = rtrim(strtolower($parts['host']), '.');
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';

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
}
