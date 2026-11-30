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

namespace block_rajabsgames\local;

/**
 * Adds a content type to, and removes it from, a host module's list of enabled content types.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class contenttype_setting {
    /** @var string The setting of mod_interactivevideo that lists its enabled content types. */
    private const NAME = 'enablecontenttypes';

    /**
     * Enable a content type in a host module, if the module keeps a list to add it to.
     *
     * Interactive Video's settings page shows an unset or empty list as every installed content
     * type, and that full list is the default it writes. On a fresh site the plugins that are not
     * activity modules install before admin_apply_default_settings() runs, and that pass writes a
     * default only to a setting that is still unset. Appending to the unset setting would store a
     * list of this one type, which the defaults pass then keeps, and every other content type, the
     * module's own included, would start disabled. Such a list is left for the defaults pass.
     *
     * @param string $component The content type's component, e.g. block_rajabsgames.
     * @param string $module The host module, mod_interactivevideo.
     * @return void
     */
    public static function add(string $component, string $module): void {
        $list = self::read($module);
        if ($list === null || in_array($component, $list, true)) {
            return;
        }
        $list[] = $component;
        set_config(self::NAME, implode(',', $list), $module);
    }

    /**
     * Disable a content type in a host module, if the module keeps a list that names it.
     *
     * An unset or empty list names no content type, so it is left as it is: writing to an unset
     * setting would keep the defaults pass from ever filling it.
     *
     * @param string $component The content type's component, e.g. block_rajabsgames.
     * @param string $module The host module, mod_interactivevideo.
     * @return void
     */
    public static function remove(string $component, string $module): void {
        $list = self::read($module);
        if ($list === null || !in_array($component, $list, true)) {
            return;
        }
        set_config(self::NAME, implode(',', array_diff($list, [$component])), $module);
    }

    /**
     * The module's written list, or null when the module is not installed or its list is unset or empty.
     *
     * @param string $module The host module, mod_interactivevideo.
     * @return array|null The components in the list, in order, without blanks or repeats.
     */
    private static function read(string $module): ?array {
        if (!get_config($module, 'version')) {
            return null;
        }
        $raw = get_config($module, self::NAME);
        if ($raw === false || trim((string) $raw) === '') {
            return null;
        }
        $list = array_filter(array_map('trim', explode(',', (string) $raw)), static fn(string $c): bool => $c !== '');
        return array_values(array_unique($list));
    }
}
