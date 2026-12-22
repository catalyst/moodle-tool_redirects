<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Redirect rule class.
 *
 * @package    tool_redirects
 * @author     Dmitrii Metelkin <dmitriim@catalyst-au.net>
 * @copyright  2018 Catalyst IT Australia {@link http://www.catalyst-au.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_redirects;

/**
 * Manage a single redirect rule
 */
class redirect_rule {
    /**
     * Backdoor URL parameter for admins.
     */
    const NO_REDIRECT_PARAM = 'noredirect';

    /**
     * Rule config data.
     *
     * @var rule_config
     */
    protected $config;

    /**
     * Rule validator.
     *
     * @var rule_validator_interface
     */
    protected $validator;

    /**
     * Groups captured by the regex the last time the rule matched.
     *
     * @var string[]
     */
    protected $matches = [];

    /**
     * Constructor.
     *
     * @param rule_config $config Config object for a rule.
     * @param rule_validator_interface $validator Rule validator.
     */
    public function __construct(rule_config $config, rule_validator_interface $validator) {
        $this->config = $config;
        $this->validator = $validator;
    }

    /**
     * Check if the rule is enabled.
     *
     * @return bool
     */
    public function is_enabled() {
        return $this->config->enabled;
    }

    /**
     * Return a reason for the redirect
     *
     * @return string
     */
    public function get_regex() {
        return $this->config->regex;
    }


    /**
     * Check if we should redirect from provided URL.
     *
     * @param \moodle_url $url URL to check.
     *
     * @return bool
     */
    public function should_redirect(\moodle_url $url) {
        global $CFG;

        // Check if it's local moodle URL.
        $wwwroot = new \moodle_url($CFG->wwwroot);
        if ($url->get_host() !== $wwwroot->get_host()) {
            return false;
        }

        // Check valid rule.
        if (!$this->validator->is_valid()) {
            return false;
        }

        try {
            $localurl = $url->out_as_local_url();
        } catch (\Throwable $e) {
            // A URL we cannot encode can never match a rule, so don't let it fatal the request.
            debugging('tool_redirects: could not encode URL for rule matching: ' .
                $e->getMessage(), DEBUG_DEVELOPER);
            return false;
        }

        $this->matches = [];
        return (preg_match($this->config->regex, $localurl, $this->matches) == 1);
    }

    /**
     * Check if we should warn instead of redirecting.
     *
     * @return bool
     */
    public function should_warn_instead_of_redirect() {

        if (!is_siteadmin()) {
            return false;
        }
        if ($this->noredirect_param_is_set()) {
            return true;
        }
        if ($this->should_redirect_admins()) {
            return false;
        }

        return true;
    }

    /**
     * Check if we should redirect for admins.
     *
     * @return bool
     */
    public function should_redirect_admins() {
        return $this->config->redirectadmin;
    }

    /**
     * Return URL to redirect to.
     *
     * Capture groups from the regex can be used in the redirect url as $1, ${1} or \1. Captured text is url encoded
     * (slashes are kept, dot segments are removed) so it cannot add parameters, change the host or climb out of the target path.
     *
     * @return \moodle_url
     */
    public function get_redirect_url() {
        $url = trim($this->config->redirecturl);

        if (!empty($this->matches)) {
            $matches = $this->matches;
            $result = preg_replace_callback('/\$\{(\d+)\}|\$(\d+)|\\\\(\d+)/', function ($found) use ($matches) {
                $index = (int) end($found);
                $value = $matches[$index] ?? '';
                $segments = [];
                foreach (explode('/', $value) as $segment) {
                    $segment = rawurldecode($segment);
                    // Dot segments would let the captured text climb out of the path the rule points at.
                    if ($segment !== '.' && $segment !== '..') {
                        $segments[] = rawurlencode($segment);
                    }
                }
                return implode('/', $segments);
            }, $url);
            if ($result !== null) {
                $url = $result;
            }
            // A captured leading slash must not turn a local target into a protocol relative url.
            if (strpos($url, '/') === 0) {
                $url = '/' . ltrim($url, '/');
            }
        }

        // The session key must never be sent to another site, so it is only added to local targets.
        $withkey = str_replace('[SESSKEY]', sesskey(), $url);
        if (clean_param($withkey, PARAM_LOCALURL) === '') {
            $withkey = str_replace('[SESSKEY]', '', $url);
        }
        return new \moodle_url($withkey);
    }

    /**
     * Check for the backdoor option.
     *
     * @return mixed
     * @throws \coding_exception
     */
    public function noredirect_param_is_set() {
        global $FULLME;
        // This only works for normal Moodle pages.
        $param = optional_param(self::NO_REDIRECT_PARAM, false, PARAM_BOOL);

        // This is needed to support vanity urls which don't exist via the error handler.
        $url = new \moodle_url($FULLME);
        $raw = false;

        if (!empty($param) && !empty($FULLME)) {
            $raw = clean_param($url->param(self::NO_REDIRECT_PARAM), PARAM_BOOL);
        }

        return $param || $raw;
    }
}
