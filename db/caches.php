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
 * Cache definitions for Rajab's Games
 *
 * Documentation: {@link https://docs.moodle.org/dev/Cache_API}
 *
 * @package    block_rajabsgames
 * @category   cache
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Both definitions also hold a revision per course (block_rajabsgames\local\course_cache).
    // The course-wide leaderboards, keyed by course id. Dropped by block_rajabsgames\observer on progress,
    // enrolment and group membership changes; the TTL bounds what no event announces.
    'boards' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => HOURSECS,
    ],
    // The block's configuration as the video reads it, keyed by course id. Dropped when the block is saved or
    // deleted; the TTL bounds what neither announces, such as a restore that writes the block row itself.
    'rajabsgames_configs' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'staticacceleration' => true,
        'ttl' => HOURSECS,
    ],
];
