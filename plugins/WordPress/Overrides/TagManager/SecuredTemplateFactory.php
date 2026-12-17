<?php
/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\WordPress\Overrides\TagManager;

use Piwik\Plugins\TagManager\Template\Tag\CustomHtmlTag;
use Piwik\Plugins\TagManager\Template\Tag\CustomImageTag;
use Piwik\Plugins\TagManager\Template\Variable\CustomJsFunctionVariable;
use Piwik\Plugins\TagManager\Template\Variable\CustomRequestProcessingVariable;
use Piwik\Plugins\TagManager\Template\Variable\JavaScriptVariable;
use Piwik\Plugins\TagManager\Template\Variable\MatomoConfigurationVariable;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\CustomImageUrl;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\MatomoAppUrl;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\NoAuthenticationParameters;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\NoPathTraversal;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\NoVariableInterpolation;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\NotCustomEndpoint;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\SiteOwnUrl;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\TrackerEndpointPath;
use Piwik\Plugins\WordPress\Overrides\TagManager\Validators\UnfilteredHtmlRequired;
use Piwik\Validators\Exception as ValidatorException;

/**
 * Creates Tag Manager template overrides with extra field validations for use
 * by users without the `unfiltered_html` WordPress capability.
 */
class SecuredTemplateFactory
{
    /**
     * Whether the authenticated-request and Matomo URL hardening is enabled.
     *
     * Set MATOMO_TAG_MANAGER_RESTRICT_URLS to false in wp-config.php, or use the
     * matomo_tag_manager_restrict_urls filter to support custom tracker deployments.
     * Hardening is enabled by default. Other template restrictions remain active.
     *
     * @return bool
     */
    private static function isUrlHardeningEnabled(): bool
    {
        $enabled = !defined('MATOMO_TAG_MANAGER_RESTRICT_URLS') || MATOMO_TAG_MANAGER_RESTRICT_URLS;

        // only false disables the hardening, so a filter that returns nothing keeps it
        return false !== apply_filters('matomo_tag_manager_restrict_urls', $enabled);
    }

    /**
     * @return array<class-string, callable>
     */
    public function getTagReplacements()
    {
        return [
            CustomHtmlTag::class => [$this, 'customHtmlTag'],
            CustomImageTag::class => [$this, 'customImageTag'],
        ];
    }

    /**
     * @return array<class-string, callable>
     */
    public function getVariableReplacements()
    {
        $replacements = [
            MatomoConfigurationVariable::class => [$this, 'matomoConfigurationVariable'],
            CustomJsFunctionVariable::class => [$this, 'customJsFunctionVariable'],
            CustomRequestProcessingVariable::class => [$this, 'customRequestProcessingVariable'],
        ];

        if (self::isUrlHardeningEnabled()) {
            $replacements[JavaScriptVariable::class] = [$this, 'javaScriptVariable'];
        }

        return $replacements;
    }

    /**
     * @return array<class-string, string[]> the tag parameters that the replacements restrict
     */
    public static function getRestrictedTagParameters()
    {
        return array_map('array_keys', self::tagFieldValidators());
    }

    /**
     * @return array<class-string, string[]> the variable parameters that the replacements restrict
     */
    public static function getRestrictedVariableParameters()
    {
        return array_map('array_keys', self::variableFieldValidators());
    }

    /**
     * @return array<class-string, array<string, \Piwik\Validators\BaseValidator[]>>
     */
    private static function tagFieldValidators()
    {
        return [
            CustomHtmlTag::class => ['customHtml' => [new UnfilteredHtmlRequired()]],
            CustomImageTag::class => ['customImageSrc' => [new CustomImageUrl()]],
        ];
    }

    /**
     * @return array<class-string, array<string, \Piwik\Validators\BaseValidator[]>>
     */
    private static function variableFieldValidators()
    {
        $restrictUrls = self::isUrlHardeningEnabled();
        // The opt-out keeps the same-site URL and tracker endpoint extension checks
        $endpointValidators = [new NoVariableInterpolation(), new NoPathTraversal(), new TrackerEndpointPath()];

        $validators = [
            MatomoConfigurationVariable::class => [
                'matomoUrl' => $restrictUrls ? [new MatomoAppUrl()] : [new SiteOwnUrl()],
                'jsEndpointCustom' => $endpointValidators,
                'trackingEndpointCustom' => $endpointValidators,
            ],
            CustomJsFunctionVariable::class => ['jsFunction' => [new UnfilteredHtmlRequired()]],
            CustomRequestProcessingVariable::class => ['jsFunction' => [new UnfilteredHtmlRequired()]],
        ];

        if ($restrictUrls) {
            // Only the endpoints Matomo lists can be chosen, so the custom endpoint fields are not used
            $validators[MatomoConfigurationVariable::class]['jsEndpoint'] = [new NotCustomEndpoint()];
            $validators[MatomoConfigurationVariable::class]['trackingEndpoint'] = [new NotCustomEndpoint()];
            $validators[MatomoConfigurationVariable::class]['appendToTrackingUrl'] = [new NoVariableInterpolation(), new NoAuthenticationParameters()];
            $validators[JavaScriptVariable::class] = ['variableName' => [new UnfilteredHtmlRequired()]];
        }

        return $validators;
    }

    /**
     * Prevent use of the custom HTML tag entirely. Note: if the user has `unfiltered_html`,
     * this override will not be registered (see WordPress.php).
     *
     * @param CustomHtmlTag $wrapped the instance this one stands in for
     * @return CustomHtmlTag
     */
    public function customHtmlTag(CustomHtmlTag $wrapped)
    {
        return new class(
            $wrapped,
            self::tagFieldValidators()[CustomHtmlTag::class]
        ) extends CustomHtmlTag {
            use SecuredTemplate;
        };
    }

    /**
     * A custom image, with its source constrained to URLs on this site that end in an image file
     * extension. Used to prevent exfiltration to another domain.
     *
     * @param CustomImageTag $wrapped the instance this one stands in for
     * @return CustomImageTag
     */
    public function customImageTag(CustomImageTag $wrapped)
    {
        return new class(
            $wrapped,
            self::tagFieldValidators()[CustomImageTag::class]
        ) extends CustomImageTag {
            use SecuredTemplate;
        };
    }

    /**
     * The Matomo Configuration variable, with the tracker base and endpoints constrained to this
     * Matomo for WordPress installation.
     *
     * This one is narrowed rather than refused for the additional reason that it is the variable
     * Tag Manager users need most.
     *
     * @param MatomoConfigurationVariable $wrapped the instance this one stands in for
     * @return MatomoConfigurationVariable
     */
    public function matomoConfigurationVariable(MatomoConfigurationVariable $wrapped)
    {
        return new class(
            $wrapped,
            self::variableFieldValidators()[MatomoConfigurationVariable::class],
            [
                'matomoUrl' => self::dropUrlQueryAndFragment(),
                'jsEndpointCustom' => self::relativeTrackerEndpoint(),
                'trackingEndpointCustom' => self::relativeTrackerEndpoint(),
            ],
            ['matomoUrl' => self::siteOwnDefaultUrl()]
        ) extends MatomoConfigurationVariable {
            use SecuredTemplate;
        };
    }

    /**
     * Prevent use of the JavaScript Variable template, which reads any property of the visitor's
     * global JavaScript namespace.
     *
     * @param JavaScriptVariable $wrapped
     * @return JavaScriptVariable
     */
    public function javaScriptVariable(JavaScriptVariable $wrapped)
    {
        return new class(
            $wrapped,
            self::variableFieldValidators()[JavaScriptVariable::class]
        ) extends JavaScriptVariable {
            use SecuredTemplate;
        };
    }

    /**
     * Prevent use of custom JavaScript function bodies. Note: if the user has
     * `unfiltered_html`, this override will not be registered (see WordPress.php).
     *
     * @param CustomJsFunctionVariable $wrapped the instance this one stands in for
     * @return CustomJsFunctionVariable
     */
    public function customJsFunctionVariable(CustomJsFunctionVariable $wrapped)
    {
        return new class(
            $wrapped,
            self::variableFieldValidators()[CustomJsFunctionVariable::class]
        ) extends CustomJsFunctionVariable {
            use SecuredTemplate;
        };
    }

    /**
     * Prevent use of custom JavaScript functions run for tracking requests. Note:
     * if the user has `unfiltered_html`, this override will not be registered (see
     * WordPress.php).
     *
     * @param CustomRequestProcessingVariable $wrapped the instance this one stands in for
     * @return CustomRequestProcessingVariable
     */
    public function customRequestProcessingVariable(CustomRequestProcessingVariable $wrapped)
    {
        return new class(
            $wrapped,
            self::variableFieldValidators()[CustomRequestProcessingVariable::class]
        ) extends CustomRequestProcessingVariable {
            use SecuredTemplate;
        };
    }

    /**
     * @return \Closure
     */
    private static function dropUrlQueryAndFragment()
    {
        return function ($value) {
            if (!is_string($value)) {
                return $value;
            }

            return preg_replace('/[?#].*$/s', '', $value);
        };
    }

    /**
     * @return \Closure
     */
    private static function relativeTrackerEndpoint()
    {
        $dropUrlQueryAndFragment = self::dropUrlQueryAndFragment();

        return function ($value) use ($dropUrlQueryAndFragment) {
            $value = call_user_func($dropUrlQueryAndFragment, $value);

            if (!is_string($value)) {
                return $value;
            }

            return ltrim($value, '/');
        };
    }

    /**
     * Replaces a default URL that the matomoUrl field would refuse with this installation's Matomo app.
     *
     * @return \Closure
     */
    private static function siteOwnDefaultUrl()
    {
        return function ($default) {
            foreach (self::siteOwnUrlCandidates($default) as $candidate) {
                if (self::isAllowedMatomoUrl($candidate)) {
                    return $candidate;
                }
            }

            // can't find a correct URL, leave the default which will be refused with a message
            return $default;
        };
    }

    /**
     * @param mixed $default what Matomo proposes for the field
     * @return string[] URLs to propose instead, best first
     */
    private static function siteOwnUrlCandidates($default)
    {
        $candidates = [];

        if (is_string($default)) {
            $candidates[] = $default;
            $candidates[] = wp_make_link_relative($default);
        }

        if (defined('MATOMO_ANALYTICS_FILE')) {
            $candidates[] = wp_make_link_relative(rtrim(plugins_url('app', MATOMO_ANALYTICS_FILE), '/') . '/');
        }

        return $candidates;
    }

    /**
     * @param mixed $value
     * @return bool whether the matomoUrl field's validators accept the value
     */
    private static function isAllowedMatomoUrl($value)
    {
        if (!is_string($value) || '' === $value) {
            return false;
        }

        try {
            foreach (self::variableFieldValidators()[MatomoConfigurationVariable::class]['matomoUrl'] as $validator) {
                $validator->validate($value);
            }
        } catch (ValidatorException $e) {
            return false;
        }

        return true;
    }
}
