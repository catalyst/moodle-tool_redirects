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
 * Tests for redirect_rule class.
 *
 * @package    tool_redirects
 * @author     Dmitrii Metelkin <dmitriim@catalyst-au.net>
 * @copyright  2018 Catalyst IT Australia {@link http://www.catalyst-au.net}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_redirects;

/**
 * Tests
 */
final class redirect_rule_test extends \advanced_testcase {
    /**
     * Test config data.
     *
     * @var array
     */
    protected $configdata = [
        'regex' => '#http://example.com/#',
        'redirecturl' => 'http://example.com/',
        'enabled' => true,
        'redirectadmin' => true,
    ];

    /**
     * Initial set up.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();

        $CFG->wwwroot = 'http://example.com';
        $this->resetAfterTest(true);
    }

    /**
     * Test that can check if a rule is enabled based on config.
     */
    public function test_can_check_if_enabled(): void {
        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertTrue($rule->is_enabled());

        $this->configdata['enabled'] = false;
        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->is_enabled());
    }

    /**
     * Test that can get redirect URL based on config.
     */
    public function test_can_get_redirect_url(): void {
        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);

        $url = $rule->get_redirect_url();

        $this->assertTrue($url instanceof \moodle_url);
        $this->assertEquals('example.com', $url->get_host());
    }

    /**
     * Test that capture groups are added to the redirect URL.
     *
     * @dataProvider capture_group_provider
     * @param string $regex Rule regex.
     * @param string $target Redirect URL template.
     * @param string $from URL being requested.
     * @param string $expected Expected redirect URL.
     */
    public function test_capture_groups_in_redirect_url(string $regex, string $target, string $from, string $expected): void {
        $config = new \tool_redirects\rule_config(['regex' => $regex, 'redirecturl' => $target] + $this->configdata);
        $rule = new \tool_redirects\redirect_rule($config, new \tool_redirects\regex_validator($config->regex));

        $this->assertTrue($rule->should_redirect(new \moodle_url($from)));
        $this->assertEquals($expected, $rule->get_redirect_url()->out(false));
    }

    /**
     * Data for test_capture_groups_in_redirect_url.
     *
     * @return array
     */
    public static function capture_group_provider(): array {
        return [
            'dollar' => ['#^/old/(\d+)#', '/course/view.php?id=$1', 'http://example.com/old/42',
                'http://example.com/course/view.php?id=42'],
            'braces and backslash' => ['#^/(\w+)/(\w+)#', '/x/${2}/\1', 'http://example.com/a/b', 'http://example.com/x/b/a'],
            'path kept' => ['#^/go/(.*)#', '/new/$1', 'http://example.com/go/a/b', 'http://example.com/new/a/b'],
            'encoded' => ['#^/go/(.*)#', '/new?q=$1', 'http://example.com/go/a&b=c', 'http://example.com/new?q=a%26b%3Dc'],
            'missing group' => ['#^/go/(x)?#', '/new/$2', 'http://example.com/go/', 'http://example.com/new/'],
            'dot segments' => ['#^/go/(.*)#', '/new/$1', 'http://example.com/go/a/../%2E%2E/b/./c', 'http://example.com/new/a/b/c'],
            'no protocol relative' => ['#^/go(/.*)#', '/$1', 'http://example.com/go//evil.com', 'http://example.com/evil.com'],
        ];
    }

    /**
     * Test that the session key is only added to local redirect URLs.
     */
    public function test_sesskey_is_only_added_to_local_urls(): void {
        $this->setAdminUser();
        $make = function (string $target): \tool_redirects\redirect_rule {
            $config = new \tool_redirects\rule_config(['redirecturl' => $target] + $this->configdata);
            return new \tool_redirects\redirect_rule($config, new \tool_redirects\regex_validator($config->regex));
        };

        $this->assertEquals(
            'http://example.com/admin/x.php?sesskey=' . sesskey(),
            $make('/admin/x.php?sesskey=[SESSKEY]')->get_redirect_url()->out(false)
        );
        $this->assertEquals(
            'http://example.com/admin/x.php?sesskey=' . sesskey(),
            $make('http://example.com/admin/x.php?sesskey=[SESSKEY]')->get_redirect_url()->out(false)
        );
        $this->assertEquals(
            'https://other.example.org/?k',
            $make('https://other.example.org/?k=[SESSKEY]')->get_redirect_url()->out(false)
        );
    }

    /**
     * Test that should not redirect from external URLs.
     */
    public function test_should_not_redirect_from_external_urls(): void {
        $this->setAdminUser();

        $this->configdata['regex'] = '#.*#'; // Any path.

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->should_redirect(new \moodle_url('http://external.com/')));
    }

    /**
     * Test that admin users are redirected based on redirectadmin config option.
     */
    public function test_that_admins_are_redirected_based_on_redirectadmin_option(): void {
        $this->setAdminUser();

        $this->configdata['regex'] = '#.*#'; // Any path.
        $this->configdata['redirectadmin'] = false;

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertTrue($rule->should_warn_instead_of_redirect());

        $this->configdata['redirectadmin'] = true;
        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->should_warn_instead_of_redirect());
    }

    /**
     * Test that admins can use backdoor option and avoid redirect.
     */
    public function test_that_admins_can_use_backdoor_option(): void {
        $this->setAdminUser();

        $this->configdata['regex'] = '#.*#'; // Any path.

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->should_warn_instead_of_redirect());

        $_GET['noredirect'] = 1;
        $this->assertTrue($rule->should_warn_instead_of_redirect());
    }

    /**
     * Test that not admin users can't use backdoor oprion.
     */
    public function test_that_not_admins_can_not_use_backdoor_option(): void {
        $this->configdata['regex'] = '#.*#'; // Any path.

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->should_warn_instead_of_redirect());

        $_GET['noredirect'] = 1;
        $this->assertFalse($rule->should_warn_instead_of_redirect());
    }

    /**
     * Test that never redirects if broken regex rule provided.
     */
    public function test_should_not_redirect_on_broken_regex(): void {
        $this->configdata['regex'] = '1'; // Broken regex rule.

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);
        $this->assertFalse($rule->should_redirect(new \moodle_url('http://example.com/index.php')));
    }

    /**
     * Test that URLs which cannot be encoded do not fatal rule matching.
     */
    public function test_should_not_redirect_when_url_cannot_be_encoded(): void {
        $this->configdata['regex'] = '#.*#'; // Matches anything, so a match would normally fire.

        $config = new \tool_redirects\rule_config($this->configdata);
        $validator = new \tool_redirects\regex_validator($config->regex);
        $rule = new \tool_redirects\redirect_rule($config, $validator);

        $url = new class ('http://example.com/index.php') extends \moodle_url {
            /**
             * Force the rule's defensive handling of unencodable URLs.
             *
             * @param bool $escaped
             * @param array|null $overrideparams
             * @return string
             */
            public function out_as_local_url($escaped = true, ?array $overrideparams = null) {
                throw new \TypeError('Could not encode URL');
            }
        };

        $this->assertFalse($rule->should_redirect($url));
        $this->assertDebuggingCalled();
    }
}
