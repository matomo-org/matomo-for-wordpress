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

/** Limits custom image requests to same-site image files without query-triggered actions. */
class CustomImageUrl extends BaseValidator
{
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
        $path = isset($parts['path']) ? rawurldecode($parts['path']) : '';
        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $allowedExtensions = ['avif', 'bmp', 'gif', 'ico', 'jpeg', 'jpg', 'png', 'svg', 'webp'];

        // A ".php" directory segment means a script with extra path info, not an image file
        if (!in_array($extension, $allowedExtensions, true) || preg_match('/\.php[^\/]*\//i', $path)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerImageUrlNotAllowed'));
        }

        // Read the parameter names as PHP does, so that each spelling PHP accepts is refused
        $query = isset($parts['query']) ? str_replace(';', '&', $parts['query']) : '';
        parse_str($query, $parameters);
        $names = array_map('strtolower', array_map('strval', array_keys($parameters)));

        if (array_intersect($names, ['action', 'wc-ajax', 'rest_route', '_wpnonce', '_ajax_nonce', 'nonce'])) {
            throw new Exception(Piwik::translate('WordPress_TagManagerImageUrlNotAllowed'));
        }
    }
}
