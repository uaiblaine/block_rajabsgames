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
 * One entry per course in an application cache, which a build that started before the last drop cannot fill.
 *
 * Reading the database and storing the result are two steps, and a change can drop the entry between them. Each
 * course therefore has a revision in the same (shared) cache: {@see drop()} replaces it, and an entry is served
 * only while it carries the revision that is current, so what a slower request stores afterwards is ignored.
 * A revision the cache lost is replaced by a new one, which no stored entry carries.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_cache {
    /** @var \cache The application cache. */
    private \cache $cache;

    /** @var int The course. */
    private int $courseid;

    /**
     * Constructor.
     *
     * @param string $definition Name of one of this plugin's cache definitions.
     * @param int $courseid The course.
     */
    public function __construct(string $definition, int $courseid) {
        $this->cache = \cache::make('block_rajabsgames', $definition);
        $this->courseid = $courseid;
    }

    /**
     * The course's current revision. Read it before the data an entry is built from.
     *
     * @return string
     */
    public function revision(): string {
        $revision = $this->cache->get('rev_' . $this->courseid);
        return is_string($revision) ? $revision : $this->renew();
    }

    /**
     * The course's entry, when it was built from the current revision.
     *
     * @param string $revision What revision() returned.
     * @return array|null The entry, null when there is none or a change was announced since it was built.
     */
    public function get(string $revision): ?array {
        $entry = $this->cache->get($this->courseid);
        if (!is_array($entry) || ($entry['revision'] ?? null) !== $revision) {
            return null;
        }
        return $entry['data'];
    }

    /**
     * Stores the course's entry.
     *
     * @param string $revision What revision() returned before the data was read.
     * @param array $data The entry, of arrays and scalars only.
     * @return void
     */
    public function set(string $revision, array $data): void {
        $this->cache->set($this->courseid, ['revision' => $revision, 'data' => $data]);
    }

    /**
     * Drops the course's entry, and any entry still being built. Call it after the change is written.
     *
     * @return void
     */
    public function drop(): void {
        $this->renew();
        $this->cache->delete($this->courseid);
    }

    /**
     * Gives the course a new revision.
     *
     * @return string The revision.
     */
    private function renew(): string {
        $revision = random_string(20);
        $this->cache->set('rev_' . $this->courseid, $revision);
        return $revision;
    }
}
