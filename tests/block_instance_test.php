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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
require_once($CFG->dirroot . '/blocks/edit_form.php');
require_once($CFG->dirroot . '/blocks/rajabsgames/block_rajabsgames.php');
require_once($CFG->dirroot . '/blocks/rajabsgames/edit_form.php');
require_once($CFG->dirroot . '/blocks/rajabsgames/lib.php');

/**
 * Saving, editing and deleting an instance of the block.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\block_rajabsgames::class)]
#[CoversClass(\block_rajabsgames_edit_form::class)]
#[CoversClass(local\course_cache::class)]
final class block_instance_test extends \advanced_testcase {
    /**
     * A course with the block, one configured badge and a game item.
     *
     * @param string $badge The badge's name.
     * @return array [course, block instance row]
     */
    private function create_course_with_block(string $badge): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $block = $generator->create_block('rajabsgames', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'configdata' => base64_encode(serialize((object)[
                'badges' => json_encode([['id' => 1, 'name' => $badge, 'picture' => '']]),
                'levels' => '[]',
            ])),
        ]);
        $this->create_item((int)$course->id, (int)$iv->id);
        return [$course, $block];
    }

    /**
     * Stores a game item.
     *
     * @param int $courseid The course.
     * @param int $instanceid The interactive video instance.
     */
    private function create_item(int $courseid, int $instanceid): void {
        global $DB;
        $DB->insert_record('interactivevideo_items', (object)[
            'courseid' => $courseid,
            'annotationid' => $instanceid,
            'type' => 'rajabsgames',
            'content' => '[]',
        ]);
    }

    /**
     * The number of game items of a course.
     *
     * @param int $courseid The course.
     * @return int
     */
    private function count_items(int $courseid): int {
        global $DB;
        return $DB->count_records('interactivevideo_items', ['courseid' => $courseid, 'type' => 'rajabsgames']);
    }

    /**
     * The name of the first badge a video of the course is given.
     *
     * @param int $courseid The course.
     * @return string|null Null when the course has no block.
     */
    private function configured_badge(int $courseid): ?string {
        $config = block_rajabsgames_get_configdata($courseid);
        return $config === null ? null : json_decode($config->badges, true)[0]['name'];
    }

    /**
     * The page running while core deletes the blocks of a course.
     *
     * @return array
     */
    public static function page_provider(): array {
        return [
            'another course, from which a restore was started' => [false],
            'the site, as in cron' => [true],
        ];
    }

    /**
     * Deleting a course's blocks deletes that course's game items and cached configuration, not those of the
     * course the running page belongs to.
     *
     * @param bool $site Whether the page is the site's.
     */
    #[DataProvider('page_provider')]
    public function test_deleting_the_block_acts_on_its_own_course(bool $site): void {
        // This is the page core hands to a block it deletes.
        // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        global $PAGE;
        $this->resetAfterTest();
        [$course] = $this->create_course_with_block('Deleted');
        [$other] = $this->create_course_with_block('Kept');
        $this->create_item(SITEID, 0);
        $this->assertSame('Deleted', $this->configured_badge((int)$course->id));
        $this->assertSame('Kept', $this->configured_badge((int)$other->id));

        // phpcs:ignore moodle.PHP.ForbiddenGlobalUse.BadGlobal
        $PAGE->set_course($site ? get_site() : $other);
        blocks_delete_all_for_context(\context_course::instance($course->id)->id);

        $this->assertSame(0, $this->count_items((int)$course->id));
        $this->assertNull($this->configured_badge((int)$course->id));
        $this->assertSame(1, $this->count_items((int)$other->id));
        $this->assertSame('Kept', $this->configured_badge((int)$other->id));
        $this->assertSame(1, $this->count_items(SITEID));
    }

    /**
     * Uploads an image as the badge form does: into a draft area of its own.
     *
     * @param string $filename The file name.
     * @param string $content The content.
     * @return string The draft file's address.
     */
    private function upload(string $filename, string $content): string {
        global $USER;
        $file = get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => file_get_unused_draft_itemid(),
            'filepath' => '/',
            'filename' => $filename,
        ], $content);
        return \moodle_url::make_draftfile_url($file->get_itemid(), '/', $file->get_filename())->out();
    }

    /**
     * The block instance on its course's page, as the configuration form gets it.
     *
     * @param \stdClass $course The course.
     * @param int $blockid The block instance id.
     * @return \block_rajabsgames
     */
    private function load_block(\stdClass $course, int $blockid): \block_rajabsgames {
        global $DB;
        $page = new \moodle_page();
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->set_course($course);
        $row = $DB->get_record('block_instances', ['id' => $blockid]);
        // What the page's block manager adds from the block's position.
        $row->region = $row->defaultregion;
        $row->weight = $row->defaultweight;
        $row->visible = 1;
        return block_instance('rajabsgames', $row, $page);
    }

    /**
     * Opens the configuration form as a teacher does.
     *
     * @param \block_rajabsgames $block The block.
     * @return array [the form's draft area, the badges it posts]
     */
    private function open_form(\block_rajabsgames $block): array {
        $form = new \block_rajabsgames_edit_form(null, ['page' => $block->page, 'block' => $block]);
        $form->set_data($block->instance);
        $html = $form->render();
        $this->assertSame(1, preg_match('~<input[^>]*name="config_draftid"[^>]*value="(\d+)"~', $html, $draftid));
        $this->assertSame(1, preg_match('~<input[^>]*name="config_badges"[^>]*value="([^"]*)"~', $html, $badges));
        return [(int)$draftid[1], json_decode(html_entity_decode($badges[1], ENT_QUOTES), true) ?? []];
    }

    /**
     * The content of the image each stored badge shows, in order.
     *
     * @param int $courseid The course.
     * @param int $blockid The block instance id.
     * @return string[]
     */
    private function shown_images(int $courseid, int $blockid): array {
        $contextid = \context_block::instance($blockid)->id;
        return array_map(function (array $badge) use ($contextid): string {
            $filename = urldecode(basename($badge['picture']));
            $file = get_file_storage()->get_file($contextid, 'block_rajabsgames', 'content', 0, '/', $filename);
            return $file ? $file->get_content() : '';
        }, json_decode(block_rajabsgames_get_configdata($courseid)->badges, true));
    }

    /**
     * Badges keep their own image when the files share a name, an image replaced by a corrected file of the
     * same name changes, and no image reaches another course's block.
     */
    public function test_images_with_the_same_file_name_are_told_apart(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance] = $this->create_course_with_block('First');
        [$other, $otherinstance] = $this->create_course_with_block('First');
        $save = function (\stdClass $course, int $blockid, array $change): void {
            $block = $this->load_block($course, $blockid);
            [$draftid, $badges] = $this->open_form($block);
            $badges = array_column($change + array_column($badges, null, 'id'), null);
            usort($badges, fn($a, $b) => $a['id'] <=> $b['id']);
            $block->instance_config_save((object)[
                'badges' => json_encode($badges, JSON_UNESCAPED_SLASHES),
                'levels' => '[]',
                'draftid' => $draftid,
            ]);
        };

        $save($course, (int)$instance->id, [
            1 => ['id' => 1, 'name' => 'Gold', 'picture' => $this->upload('badge.png', 'gold')],
            2 => ['id' => 2, 'name' => 'Silver', 'picture' => $this->upload('badge.png', 'silver')],
        ]);
        $this->assertSame(['gold', 'silver'], $this->shown_images((int)$course->id, (int)$instance->id));

        $save($course, (int)$instance->id, [
            1 => ['id' => 1, 'name' => 'Gold', 'picture' => $this->upload('badge.png', 'better gold')],
        ]);
        $this->assertSame(['better gold', 'silver'], $this->shown_images((int)$course->id, (int)$instance->id));

        $save($other, (int)$otherinstance->id, [
            1 => ['id' => 1, 'name' => 'Bronze', 'picture' => $this->upload('badge.png', 'bronze')],
        ]);
        $this->assertSame(['bronze'], $this->shown_images((int)$other->id, (int)$otherinstance->id));
        $contextid = \context_block::instance($otherinstance->id)->id;
        $this->assertCount(1, get_file_storage()->get_area_files($contextid, 'block_rajabsgames', 'content', 0, 'id', false));
    }

    /**
     * Each opening of the form has a draft area of its own, the one its images are in, and it is not stored.
     */
    public function test_each_form_has_its_own_draft_area(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance] = $this->create_course_with_block('First');
        $block = $this->load_block($course, (int)$instance->id);
        [$draftid] = $this->open_form($block);
        $block->instance_config_save((object)[
            'badges' => json_encode([['id' => 1, 'name' => 'Gold', 'picture' => $this->upload('badge.png', 'gold')]]),
            'levels' => '[]',
            'draftid' => $draftid,
        ]);
        $config = unserialize_object(base64_decode($DB->get_field('block_instances', 'configdata', ['id' => $instance->id])));
        $this->assertObjectNotHasProperty('draftid', $config);

        [$second, $badges] = $this->open_form($this->load_block($course, (int)$instance->id));
        $this->assertNotContains($draftid, [0, $second]);
        $this->assertGreaterThan(0, $second);
        $this->assertStringContainsString('/user/draft/' . $second . '/', $badges[0]['picture']);
    }

    /**
     * A video that read the block before the teacher saved it cannot bring the previous configuration back.
     */
    public function test_a_configuration_read_before_a_save_is_not_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance] = $this->create_course_with_block('Old');
        $cache = new local\course_cache('rajabsgames_configs', (int)$course->id);
        $revision = $cache->revision();
        $old = (array)block_rajabsgames_get_configdata((int)$course->id);

        // Control: what is stored under the current revision is what the video gets.
        $cache->set($revision, ['badges' => json_encode([['name' => 'Cached']])] + $old);
        $this->assertSame('Cached', $this->configured_badge((int)$course->id));

        $this->load_block($course, (int)$instance->id)->instance_config_save((object)[
            'badges' => json_encode([['id' => 1, 'name' => 'New', 'picture' => '']]),
            'levels' => '[]',
        ]);
        $cache->set($revision, $old);
        $this->assertSame('New', $this->configured_badge((int)$course->id));
    }

    /**
     * Saving writes the cache of the block's own course, whatever page the save runs on.
     */
    public function test_saving_the_block_drops_its_own_courses_configuration(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $instance] = $this->create_course_with_block('Old');
        [$other] = $this->create_course_with_block('Kept');
        $this->assertSame('Old', $this->configured_badge((int)$course->id));

        $page = new \moodle_page();
        $page->set_course($other);
        $row = $DB->get_record('block_instances', ['id' => $instance->id]);
        block_instance('rajabsgames', $row, $page)->instance_config_save((object)[
            'badges' => json_encode([['id' => 1, 'name' => 'New', 'picture' => '']]),
            'levels' => '[]',
        ]);

        $this->assertSame('New', $this->configured_badge((int)$course->id));
        $this->assertSame('Kept', $this->configured_badge((int)$other->id));
    }
}
