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

namespace block_rajabsgames;

use block_rajabsgames\local\contenttype_setting;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for how installing and uninstalling the plugin change Interactive Video's enabled content types.
 *
 * @package    block_rajabsgames
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(contenttype_setting::class)]
#[CoversFunction('xmldb_block_rajabsgames_install')]
#[CoversFunction('xmldb_block_rajabsgames_uninstall')]
final class contenttype_setting_test extends \advanced_testcase {
    /** @var string The host module whose list the plugin joins. */
    private const MODULE = 'mod_interactivevideo';

    /**
     * Load the install and uninstall scripts.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/blocks/rajabsgames/db/install.php');
        require_once($CFG->dirroot . '/blocks/rajabsgames/db/uninstall.php');
        $this->assertNotEmpty(get_config(self::MODULE, 'version'));
    }

    /**
     * An unset list, and an empty one: neither has been written by anyone.
     *
     * @return array
     */
    public static function unwritten_list_provider(): array {
        return [
            'unset' => [null],
            'empty' => [''],
        ];
    }

    /**
     * Give the host's list a value, or unset it.
     *
     * @param string|null $value The list, or null to unset it.
     */
    private function set_list(?string $value): void {
        if ($value === null) {
            unset_config('enablecontenttypes', self::MODULE);
        } else {
            set_config('enablecontenttypes', $value, self::MODULE);
        }
    }

    /**
     * Installing the plugin before the defaults pass leaves the list for that pass to write.
     *
     * @param string|null $value The list before the install.
     */
    #[DataProvider('unwritten_list_provider')]
    public function test_install_leaves_an_unwritten_list_alone(?string $value): void {
        $this->set_list($value);

        $this->assertTrue(xmldb_block_rajabsgames_install());

        $this->assertSame($value ?? false, get_config(self::MODULE, 'enablecontenttypes'));
    }

    /**
     * Installing the plugin on a site whose list is written adds it once.
     */
    public function test_install_appends_to_a_written_list(): void {
        $this->set_list('ivplugin_richtext, local_other');

        $this->assertTrue(xmldb_block_rajabsgames_install());
        $this->assertTrue(xmldb_block_rajabsgames_install());

        $this->assertSame(
            'ivplugin_richtext,local_other,block_rajabsgames',
            get_config(self::MODULE, 'enablecontenttypes')
        );
    }

    /**
     * Uninstalling the plugin leaves an unwritten list as it is.
     *
     * @param string|null $value The list before the uninstall.
     */
    #[DataProvider('unwritten_list_provider')]
    public function test_uninstall_leaves_an_unwritten_list_alone(?string $value): void {
        $this->set_list($value);

        $this->assertTrue(xmldb_block_rajabsgames_uninstall());

        $this->assertSame($value ?? false, get_config(self::MODULE, 'enablecontenttypes'));
    }

    /**
     * Uninstalling the plugin takes it out of a written list and keeps the rest in order.
     */
    public function test_uninstall_removes_from_a_written_list(): void {
        $this->set_list('ivplugin_richtext,block_rajabsgames,local_other');

        $this->assertTrue(xmldb_block_rajabsgames_uninstall());

        $this->assertSame('ivplugin_richtext,local_other', get_config(self::MODULE, 'enablecontenttypes'));
    }

    /**
     * A module that is not installed keeps whatever its list holds.
     */
    public function test_a_module_that_is_not_installed_is_left_alone(): void {
        set_config('enablecontenttypes', 'local_other', 'mod_notinstalled');
        $this->assertFalse(get_config('mod_notinstalled', 'version'));

        contenttype_setting::add('block_rajabsgames', 'mod_notinstalled');
        $this->assertSame('local_other', get_config('mod_notinstalled', 'enablecontenttypes'));

        // The control: the same call on an installed module changes the list.
        set_config('version', 2026112000, 'mod_notinstalled');
        contenttype_setting::add('block_rajabsgames', 'mod_notinstalled');
        $this->assertSame('local_other,block_rajabsgames', get_config('mod_notinstalled', 'enablecontenttypes'));
    }
}
