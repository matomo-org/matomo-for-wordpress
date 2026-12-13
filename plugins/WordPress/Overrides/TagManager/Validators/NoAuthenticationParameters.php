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

        foreach (self::getParameterNames((string) $value) as $name) {
            $normalised = strtolower(preg_replace('/[^a-z0-9]/i', '', $name));

            if (in_array($normalised, $sensitiveNames, true)) {
                throw new Exception(Piwik::translate('WordPress_TagManagerAuthenticationParameterNotAllowed'));
            }
        }
    }

    /**
     * Returns the parameter names PHP reads from a query string. Each pair is parsed on its own,
     * so the max_input_vars limit of parse_str() cannot hide a name.
     *
     * @param string $query
     * @return string[]
     */
    public static function getParameterNames($query)
    {
        $names = [];

        foreach (preg_split('/[&;]/', $query) as $pair) {
            parse_str($pair, $parameters);

            foreach (array_keys($parameters) as $name) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }
}
