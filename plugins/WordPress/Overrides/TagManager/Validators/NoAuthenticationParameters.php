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

/** Refuses appended tracking parameters that can carry authentication material. */
class NoAuthenticationParameters extends BaseValidator
{
    public function validate($value)
    {
        if ($this->isValueBare($value)) {
            return;
        }

        if (!is_scalar($value)) {
            throw new Exception(Piwik::translate('WordPress_TagManagerAuthenticationParameterNotAllowed'));
        }

        if ('' === trim((string) $value)) {
            return;
        }

        $sensitiveNames = [
            'auth', 'authentication', 'authtoken', 'authorization', 'token', 'tokenauth',
            'accesstoken', 'refreshtoken', 'oauthtoken', 'nonce', 'wpnonce', 'ajaxnonce',
            'password', 'passwd', 'secret', 'credential', 'credentials', 'apikey',
            'session', 'sessionid',
        ];

        // Read the parameter names as PHP does when it receives the tracking request
        parse_str(str_replace(';', '&', (string) $value), $parameters);

        foreach (array_keys($parameters) as $name) {
            $normalised = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $name));

            if (in_array($normalised, $sensitiveNames, true)) {
                throw new Exception(Piwik::translate('WordPress_TagManagerAuthenticationParameterNotAllowed'));
            }
        }
    }
}
