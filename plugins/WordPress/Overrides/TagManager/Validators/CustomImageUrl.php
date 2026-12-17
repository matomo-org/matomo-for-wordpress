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
 * Limits custom image requests to same-site URLs that end in an image file extension, without a
 * query string. Whether a file exists at the URL is not checked. SiteOwnUrl also refuses variable
 * references. The tag's own cache buster parameter is added when the tag fires.
 */
class CustomImageUrl extends BaseValidator
{
    use SiteOrigin;

    public function validate($value)
    {
        if ($this->isValueBare($value)) {
            return;
        }

        (new SiteOwnUrl())->validate($value);

        if (!is_string($value)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerUrlNotAllowed'));
        }

        $parts = wp_parse_url($value);

        // A URL with a host must also use this site's scheme and port. A relative URL uses the
        // page's origin
        if (!empty($parts['host']) && !$this->hasAllowedOrigin($value, [home_url(), site_url()])) {
            throw new Exception(Piwik::translate('WordPress_TagManagerImageUrlNotAllowed'));
        }

        $path = isset($parts['path']) ? rawurldecode($parts['path']) : '';
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $allowedExtensions = ['avif', 'bmp', 'gif', 'ico', 'jpeg', 'jpg', 'png', 'svg', 'webp'];

        // A PHP extension (.php, .php7, .phtml, .pht, .phar...) in a directory segment means a script
        // with extra path info, not an image file. The directories are the part before the last "/",
        // searched in one pass
        $lastSlash = strrpos($path, '/');
        $directories = false === $lastSlash ? '' : substr($path, 0, $lastSlash);

        if (!in_array($extension, $allowedExtensions, true) || preg_match('/\.(php|pht|phar)/i', $directories)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerImageUrlNotAllowed'));
        }

        // A "?" before the fragment starts a query, even an empty one. The fragment is not sent
        list($beforeFragment) = explode('#', $value, 2);
        if (false !== strpos($beforeFragment, '?')) {
            throw new Exception(Piwik::translate('WordPress_TagManagerImageUrlNotAllowed'));
        }
    }
}
