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
 * Refuses the "custom" choice of a tracker endpoint select, so that only the endpoints Matomo
 * lists, which all ship with this plugin, can be used.
 */
class NotCustomEndpoint extends BaseValidator
{
    const CUSTOM = 'custom';

    public function validate($value)
    {
        if (self::CUSTOM === $value) {
            throw new Exception(Piwik::translate('WordPress_TagManagerCustomEndpointNotAllowed'));
        }
    }
}
