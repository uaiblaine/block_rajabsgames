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
require_once($CFG->dirroot . '/blocks/rajabsgames/block_rajabsgames.php');

/**
 * Tests for the block's content.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\block_rajabsgames::class)]
#[CoversClass(local\course_cache::class)]
final class block_rajabsgames_test extends \advanced_testcase {
    /** @var string Marker of the user leaderboard heading in leaderboard.mustache. */
    private const USERBOARD = 'alert-info m-0 text-info';

    /** @var string Marker of the group leaderboard heading in groupleaderboard.mustache. */
    private const GROUPBOARD = 'alert-danger m-0 text-danger';

    /** @var int Id of the one badge the tests configure. */
    private const BADGEID = 1700000001;

    /**
     * Adds the block to a course with the given configuration.
     *
     * @param \stdClass $course The course.
     * @param array $config Configuration values over the defaults (leaderboards, levels and badges shown).
     * @return int The block instance id.
     */
    private function add_block(\stdClass $course, array $config): int {
        $block = $this->getDataGenerator()->create_block('rajabsgames', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'configdata' => $this->configdata($config),
        ]);
        return (int)$block->id;
    }

    /**
     * Encodes a block configuration as block_instances.configdata.
     *
     * @param array $config Configuration values over the defaults (leaderboards, levels and badges shown).
     * @return string The encoded configuration.
     */
    private function configdata(array $config): string {
        $config += [
            'badges' => json_encode([['id' => self::BADGEID, 'name' => 'First', 'picture' => '']]),
            'levels' => '[]',
            'showleaderboard' => 1,
            'showlevels' => 1,
            'showbadges' => 1,
            'showgroupleaderboard' => 1,
            'groupmode' => NOGROUPS,
            'grouping' => 0,
            'timeupdated' => time() - 60,
        ];
        return base64_encode(serialize((object)$config));
    }

    /**
     * Renders the block for a user from a cold start, as a first course page view would.
     *
     * @param int $blockid Block instance id.
     * @param \stdClass $course The course.
     * @param \stdClass $user The viewer.
     * @return \block_rajabsgames The block, with its content built.
     */
    private function render(int $blockid, \stdClass $course, \stdClass $user): \block_rajabsgames {
        global $DB;
        \cache::make('block_rajabsgames', 'boards')->purge();
        $this->setUser($user);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context(\context_course::instance($course->id));
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-topics');
        $block = block_instance('rajabsgames', $DB->get_record('block_instances', ['id' => $blockid]), $page);
        $block->get_content();
        return $block;
    }

    /**
     * Renders the block again without clearing the boards cache, as a later page view would.
     *
     * @param int $blockid Block instance id.
     * @param \stdClass $course The course.
     * @param \stdClass $user The viewer.
     * @return string The block's content.
     */
    private function render_warm(int $blockid, \stdClass $course, \stdClass $user): string {
        global $DB;
        $this->setUser($user);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_context(\context_course::instance($course->id));
        $page->set_pagelayout('course');
        $page->set_pagetype('course-view-topics');
        $block = block_instance('rajabsgames', $DB->get_record('block_instances', ['id' => $blockid]), $page);
        return $block->get_content()->text;
    }

    /**
     * Gives a user XP in an activity, with the badge claimed in the given game item.
     *
     * @param int $instanceid Interactive video instance id.
     * @param int $userid The learner.
     * @param int $itemid Game item the claim belongs to.
     * @param int $xp XP of the row.
     */
    private function record_xp(int $instanceid, int $userid, int $itemid, int $xp = 10): void {
        global $DB;
        $claims = [['id' => self::BADGEID, 'name' => 'u1', 'xp' => 10]];
        $DB->insert_record('interactivevideo_completion', (object)[
            'cmid' => $instanceid,
            'userid' => $userid,
            'xp' => $xp,
            'timecreated' => time(),
            'completiondetails' => json_encode([json_encode(['id' => $itemid, 'gameprogress' => $claims])]),
        ]);
    }

    /**
     * Places the configured badge in a game item of an activity.
     *
     * @param \stdClass $course The course.
     * @param \stdClass $iv The interactive video instance.
     * @return int The item id.
     */
    private function place_badge(\stdClass $course, \stdClass $iv): int {
        global $DB;
        return (int)$DB->insert_record('interactivevideo_items', (object)[
            'courseid' => $course->id,
            'cmid' => $iv->cmid,
            'annotationid' => $iv->id,
            'type' => 'rajabsgames',
            'xp' => 10,
            'content' => json_encode([['badgeid' => self::BADGEID, 'uniqueid' => 'u1', 'timestamp' => 1, 'xp' => 10]]),
        ]);
    }

    /**
     * Under separate groups, a viewer in no group of the grouping gets an empty board instead of a SQL error.
     */
    public function test_separate_groups_viewer_without_a_group(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        $member = $generator->create_and_enrol($course, 'student');
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $member->id]);
        $loner = $generator->create_and_enrol($course, 'student');
        $this->record_xp((int)$iv->id, (int)$member->id, 1);
        $blockid = $this->add_block($course, ['groupmode' => SEPARATEGROUPS, 'grouping' => $grouping->id]);

        // The member proves the board is on and has someone to rank.
        $this->assertStringContainsString(self::USERBOARD, $this->render($blockid, $course, $member)->content->text);

        $text = $this->render($blockid, $course, $loner)->content->text;
        $this->assertNotEmpty($text);
        $this->assertStringNotContainsString(self::USERBOARD, $text);
    }

    /**
     * Under visible groups, a grouping with no groups gets no group board instead of a SQL error.
     */
    public function test_visible_groups_on_an_empty_grouping(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $this->record_xp((int)$iv->id, (int)$student->id, 1);

        // A grouping with a group proves the group board renders in this setup.
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
        $blockid = $this->add_block($course, ['groupmode' => VISIBLEGROUPS, 'grouping' => $grouping->id]);
        $this->assertStringContainsString(self::GROUPBOARD, $this->render($blockid, $course, $student)->content->text);

        $empty = $generator->create_grouping(['courseid' => $course->id]);
        $DB->set_field(
            'block_instances',
            'configdata',
            $this->configdata(['groupmode' => VISIBLEGROUPS, 'grouping' => $empty->id]),
            ['id' => $blockid]
        );
        $text = $this->render($blockid, $course, $student)->content->text;
        $this->assertNotEmpty($text);
        $this->assertStringNotContainsString(self::GROUPBOARD, $text);
    }

    /**
     * Under visible groups a leader's icons name only participation groups, the ones whose membership the viewer
     * may see; an OWN-visibility group the viewer shares with the leader stays hidden.
     */
    public function test_leader_groups_follow_group_visibility(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $open = $generator->create_group(['courseid' => $course->id, 'name' => 'Open group']);
        $own = $generator->create_group([
            'courseid' => $course->id,
            'name' => 'Own group',
            'visibility' => GROUPS_VISIBILITY_OWN,
        ]);
        $leader = $generator->create_and_enrol($course, 'student');
        $viewer = $generator->create_and_enrol($course, 'student');
        foreach ([$open, $own] as $group) {
            $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $leader->id]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $viewer->id]);
        }
        // Only the leader has XP, so the viewer's own row, which may show both groups, is not on the board.
        $this->record_xp((int)$iv->id, (int)$leader->id, 1);
        $blockid = $this->add_block($course, ['groupmode' => VISIBLEGROUPS, 'grouping' => $grouping->id]);

        $text = $this->render($blockid, $course, $viewer)->content->text;

        // The leaderboard row's group icon, as leaderboard.mustache prints it.
        $icon = fn(string $name): string => '~class="rg_group_image iv-ml-2" alt="' . $name . '" width="15"~';
        $this->assertMatchesRegularExpression($icon('Open group'), $text);
        $this->assertDoesNotMatchRegularExpression($icon('Own group'), $text);
    }

    /**
     * Both boards rank only active enrolments: a suspended enrolment or an unenrolled user drops out of the
     * user board and out of the group's total, although their completion rows remain.
     */
    public function test_boards_rank_only_active_enrolments(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $group = $generator->create_group(['courseid' => $course->id, 'name' => 'Red team']);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        $viewer = $generator->create_and_enrol($course, 'student', ['firstname' => 'Vera', 'lastname' => 'Viewer']);
        $suspended = $generator->create_and_enrol($course, 'student', ['firstname' => 'Sam', 'lastname' => 'Suspended']);
        $gone = $generator->create_and_enrol($course, 'student', ['firstname' => 'Gil', 'lastname' => 'Gone']);
        foreach ([[$viewer, 10], [$suspended, 100], [$gone, 1000]] as [$user, $xp]) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $this->record_xp((int)$iv->id, (int)$user->id, 1, $xp);
        }
        $blockid = $this->add_block($course, ['groupmode' => VISIBLEGROUPS, 'grouping' => $grouping->id]);
        $grouptotal = function (string $text): string {
            $board = substr($text, strpos($text, self::GROUPBOARD));
            preg_match('~Red team\s*(?:<span[^>]*>[^<]*</span>\s*)?</[^>]+>.*?(\d+\.\d{2})~s', $board, $match);
            return $match[1] ?? '';
        };

        // While all three are enrolled, both boards count them: the control.
        $text = $this->render($blockid, $course, $viewer)->content->text;
        $this->assertStringContainsString('Sam Suspended', $text);
        $this->assertStringContainsString('Gil Gone', $text);
        $this->assertSame('1110.00', $grouptotal($text));

        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
        $manual = enrol_get_plugin('manual');
        $manual->update_user_enrol($instance, $suspended->id, ENROL_USER_SUSPENDED);
        // Unenrolling removes the group membership too; the completion row stays behind.
        $manual->unenrol_user($instance, $gone->id);
        $this->assertTrue($DB->record_exists('interactivevideo_completion', ['userid' => $gone->id]));

        $text = $this->render($blockid, $course, $viewer)->content->text;
        // The name span of leaderboard.mustache, not the picture's alt text, which carries the full name anyway.
        $this->assertMatchesRegularExpression('~class="rg_leaderboard_name[^"]*">Vera Viewer ~', $text);
        $this->assertStringNotContainsString('Sam Suspended', $text);
        $this->assertStringNotContainsString('Gil Gone', $text);
        $this->assertSame('10.00', $grouptotal($text));
    }

    /**
     * The boards come from the course's cache until something they rank changes: a row written without an
     * event stays unseen, a group membership change drops the cache.
     */
    public function test_boards_are_cached_until_a_change_is_announced(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        $viewer = $generator->create_and_enrol($course, 'student', ['firstname' => 'Vera', 'lastname' => 'Viewer']);
        $late = $generator->create_and_enrol($course, 'student', ['firstname' => 'Lou', 'lastname' => 'Late']);
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $viewer->id]);
        $this->record_xp((int)$iv->id, (int)$viewer->id, 1, 10);
        $this->record_xp((int)$iv->id, (int)$late->id, 1, 50);
        $blockid = $this->add_block($course, ['groupmode' => VISIBLEGROUPS, 'grouping' => $grouping->id]);
        $board = '~class="rg_leaderboard_name[^"]*">Lou Late ~';

        // A cold render ranks the group's members: Lou is not one yet.
        $this->assertDoesNotMatchRegularExpression($board, $this->render($blockid, $course, $viewer)->content->text);

        // The second render reads the cache: fewer queries, and a membership written behind the API's back unseen.
        $DB->insert_record('groups_members', (object)['groupid' => $group->id, 'userid' => $late->id, 'timeadded' => time()]);
        $reads = $DB->perf_get_reads();
        $text = $this->render_warm($blockid, $course, $viewer);
        $warmreads = $DB->perf_get_reads() - $reads;
        $this->assertDoesNotMatchRegularExpression($board, $text);
        $DB->delete_records('groups_members', ['groupid' => $group->id, 'userid' => $late->id]);

        // The API announces the membership, which drops the course's boards.
        $generator->create_group_member(['groupid' => $group->id, 'userid' => $late->id]);
        $reads = $DB->perf_get_reads();
        $text = $this->render_warm($blockid, $course, $viewer);
        $coldreads = $DB->perf_get_reads() - $reads;
        $this->assertMatchesRegularExpression($board, $text);
        $this->assertLessThan($coldreads, $warmreads);
    }

    /**
     * Under separate groups two viewers in different groups each get their own group's board from a warm cache:
     * the cache key carries the groups a board is drawn from.
     */
    public function test_cached_boards_follow_the_viewers_groups(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $users = [];
        foreach (['Ada' => 'Alpha', 'Ben' => 'Beta'] as $first => $last) {
            $group = $generator->create_group(['courseid' => $course->id]);
            $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
            $users[$first] = $generator->create_and_enrol($course, 'student', ['firstname' => $first, 'lastname' => $last]);
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $users[$first]->id]);
            $this->record_xp((int)$iv->id, (int)$users[$first]->id, 1, 10);
        }
        $blockid = $this->add_block($course, ['groupmode' => SEPARATEGROUPS, 'grouping' => $grouping->id]);
        $name = fn(string $fullname): string => '~class="rg_leaderboard_name[^"]*">' . $fullname . ' ~';

        $text = $this->render($blockid, $course, $users['Ada'])->content->text;
        $this->assertMatchesRegularExpression($name('Ada Alpha'), $text);
        $this->assertDoesNotMatchRegularExpression($name('Ben Beta'), $text);

        $text = $this->render_warm($blockid, $course, $users['Ben']);
        $this->assertMatchesRegularExpression($name('Ben Beta'), $text);
        $this->assertDoesNotMatchRegularExpression($name('Ada Alpha'), $text);
    }

    /**
     * Every change the boards depend on is routed to the observer, mod_interactivevideo's progress events
     * included.
     */
    public function test_board_changes_are_observed(): void {
        $observed = [];
        foreach (\core\event\manager::get_all_observers() as $eventname => $observers) {
            foreach ($observers as $observer) {
                if ($observer->callable === '\\block_rajabsgames\\observer::invalidate_boards') {
                    $observed[] = ltrim($eventname, '\\');
                }
            }
        }
        $expected = [
            'mod_interactivevideo\\event\\progress_updated',
            'mod_interactivevideo\\event\\progress_deleted',
            'mod_interactivevideo\\event\\xp_overridden',
            'core\\event\\user_enrolment_updated',
            'core\\event\\user_enrolment_deleted',
            'core\\event\\group_member_added',
            'core\\event\\group_member_removed',
        ];
        foreach ($expected as $eventname) {
            $this->assertContains($eventname, $observed);
        }
    }

    /**
     * A course without interactive videos shows the notice rather than an empty, hidden block.
     */
    public function test_course_without_videos_shows_the_notice(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $blockid = $this->add_block($course, []);

        $block = $this->render($blockid, $course, $student);

        $this->assertStringContainsString(get_string('novalidinteractivevideoyet', 'block_rajabsgames'), $block->content->text);
        $this->assertFalse($block->is_empty());
    }

    /**
     * A badge claimed in two activities counts twice.
     */
    public function test_claims_in_two_activities_count_twice(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $second = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $this->record_xp((int)$first->id, (int)$student->id, $this->place_badge($course, $first));
        $this->record_xp((int)$second->id, (int)$student->id, $this->place_badge($course, $second));
        $blockid = $this->add_block($course, []);

        $text = $this->render($blockid, $course, $student)->content->text;

        // Scoped to the counter element of badge.mustache, so a date elsewhere on the block cannot match.
        $this->assertMatchesRegularExpression('~<small class="text-muted">\s*2 / 2\s*</small>~', $text);
    }

    /**
     * Only a game item's own detail counts as a claim: a learner can add keys to the detail of any other
     * interaction. Whatever shape the claims have, the learner's block still renders.
     */
    public function test_claims_are_read_from_the_game_item_only(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $itemid = $this->place_badge($course, $iv);
        $claims = [['id' => self::BADGEID, 'name' => 'u1', 'xp' => 10]];
        $forged = json_encode(['id' => $itemid + 1, 'gameprogress' => $claims]);
        $rowid = $DB->insert_record('interactivevideo_completion', (object)[
            'cmid' => $iv->id,
            'userid' => $student->id,
            'xp' => 0,
            'timecreated' => time(),
            'completiondetails' => json_encode([$forged]),
        ]);
        $blockid = $this->add_block($course, []);
        $counter = fn(int $mine): string => '~<small class="text-muted">\s*' . $mine . ' / 1\s*</small>~';

        $this->assertMatchesRegularExpression($counter(0), $this->render($blockid, $course, $student)->content->text);

        // Claims that are no list of claims, in the game item's own detail, are skipped.
        $details = [json_encode(['id' => $itemid, 'gameprogress' => ['first', 7]])];
        $DB->set_field('interactivevideo_completion', 'completiondetails', json_encode($details), ['id' => $rowid]);
        $this->assertMatchesRegularExpression($counter(0), $this->render($blockid, $course, $student)->content->text);

        // The game item's own claim counts, behind the forged entry.
        $details = [$forged, json_encode(['id' => $itemid, 'gameprogress' => $claims])];
        $DB->set_field('interactivevideo_completion', 'completiondetails', json_encode($details), ['id' => $rowid]);
        $this->assertMatchesRegularExpression($counter(1), $this->render($blockid, $course, $student)->content->text);
    }

    /**
     * A claim counts from the record of the activity its game is in: the same entry in another activity's record
     * is no claim of that game.
     */
    public function test_claims_are_read_from_the_games_own_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $second = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $itemid = $this->place_badge($course, $first);
        $this->place_badge($course, $second);
        $this->record_xp((int)$second->id, (int)$student->id, $itemid);
        $blockid = $this->add_block($course, []);
        $counter = fn(int $mine): string => '~<small class="text-muted">\s*' . $mine . ' / 2\s*</small>~';

        $this->assertMatchesRegularExpression($counter(0), $this->render($blockid, $course, $student)->content->text);

        // The same record of the game's own activity counts.
        $DB->set_field('interactivevideo_completion', 'cmid', $first->id, ['userid' => $student->id]);
        $this->assertMatchesRegularExpression($counter(1), $this->render($blockid, $course, $student)->content->text);
    }

    /**
     * Groups less than one XP apart are ranked by their XP, whichever was created first.
     */
    public function test_groups_a_fraction_apart_are_ranked_in_order(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        foreach (['Aqua' => 10.25, 'Blue' => 10.75] as $name => $xp) {
            $group = $generator->create_group(['courseid' => $course->id, 'name' => $name]);
            $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
            $student = $generator->create_and_enrol($course, 'student');
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $this->record_xp((int)$iv->id, (int)$student->id, 1);
            $DB->set_field('interactivevideo_completion', 'xp', $xp, ['userid' => $student->id]);
        }
        $blockid = $this->add_block($course, ['groupmode' => VISIBLEGROUPS, 'grouping' => $grouping->id]);

        $text = $this->render($blockid, $course, $student)->content->text;

        $board = substr($text, strpos($text, self::GROUPBOARD));
        preg_match_all('~rg_leaderboard_rank[^>]*>(\d+)</h5>\s*<img[^>]*alt="(Aqua|Blue)"~', $board, $rows);
        $this->assertSame(['Blue', 'Aqua'], $rows[2]);
        $this->assertSame(['1', '2'], $rows[1]);
    }

    /**
     * A learner below the first level's threshold is listed without a level; one who reached it is named.
     */
    public function test_the_board_names_only_levels_that_were_reached(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $this->record_xp((int)$iv->id, (int)$student->id, 1, 5);
        $levels = fn(int $first): array => ['levels' => json_encode([
            ['id' => 1, 'name' => 'Beginner', 'order' => 1, 'xp' => $first],
            ['id' => 2, 'name' => 'Expert', 'order' => 2, 'xp' => 50],
        ])];
        $board = '~<span class="rg_leaderboard_level iv-mr-2">([^<]*)</span>~';

        $text = $this->render($this->add_block($course, $levels(10)), $course, $student)->content->text;
        $this->assertStringContainsString(self::USERBOARD, $text);
        $this->assertDoesNotMatchRegularExpression($board, $text);

        $text = $this->render($this->add_block($course, $levels(5)), $course, $student)->content->text;
        $this->assertSame(1, preg_match($board, $text, $match));
        $this->assertSame('Beginner', $match[1]);
    }

    /**
     * XP earned, XP available, and what the progress bar announces.
     *
     * @return array
     */
    public static function progress_provider(): array {
        return [
            'nothing to earn' => [0, 0, '0', false],
            'a third' => [10, 30, '33', false],
            'all but a little is not all' => [999, 1000, '99', false],
            'everything' => [30, 30, '100', true],
            'more than the total, lowered since' => [40, 30, '100', true],
        ];
    }

    /**
     * The progress bar's value is a whole number from 0 to 100, and 100 means complete.
     *
     * @param int $xp XP the learner earned.
     * @param int $total XP of the course's items.
     * @param string $expected The value announced.
     * @param bool $complete Whether the bar shows as complete.
     */
    #[DataProvider('progress_provider')]
    public function test_the_progress_bar_value(int $xp, int $total, string $expected, bool $complete): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $itemid = $this->place_badge($course, $iv);
        $DB->set_field('interactivevideo_items', 'xp', $total, ['id' => $itemid]);
        $this->record_xp((int)$iv->id, (int)$student->id, $itemid, $xp);

        $text = $this->render($this->add_block($course, []), $course, $student)->content->text;

        $this->assertSame(1, preg_match('~aria-label="XP"\s*aria-valuenow="([^"]*)"~', $text, $match));
        $this->assertSame($expected, $match[1]);
        $this->assertSame($complete, (bool)preg_match('~class="progress-bar bg-success"~', $text));
    }

    /**
     * What colour alone marked is said too: a completed level, the next one, and the viewer's own row and group.
     */
    public function test_states_shown_by_colour_have_a_text(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $grouping = $generator->create_grouping(['courseid' => $course->id]);
        $group = $generator->create_group(['courseid' => $course->id]);
        $generator->create_grouping_group(['groupingid' => $grouping->id, 'groupid' => $group->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $other = $generator->create_and_enrol($course, 'student');
        foreach ([$student, $other] as $user) {
            $generator->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $this->record_xp((int)$iv->id, (int)$user->id, 1, 10);
        }
        $blockid = $this->add_block($course, [
            'groupmode' => VISIBLEGROUPS,
            'grouping' => $grouping->id,
            'levels' => json_encode([
                ['id' => 1, 'name' => 'Beginner', 'order' => 1, 'xp' => 10],
                ['id' => 2, 'name' => 'Expert', 'order' => 2, 'xp' => 50],
                ['id' => 3, 'name' => 'Master', 'order' => 3, 'xp' => 90],
            ]),
        ]);

        $text = $this->render($blockid, $course, $student)->content->text;

        foreach (['Level 1, completed', 'Next level', '(you)', '(your group)'] as $hidden) {
            $this->assertSame(1, substr_count($text, '<span class="visually-hidden">' . $hidden . '</span>'), $hidden);
        }
    }

    /**
     * A board read before a learner was unenrolled is not served after it, however late it is stored.
     */
    public function test_a_board_built_during_a_change_is_not_kept(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course, 'student');
        $leaver = $generator->create_and_enrol($course, 'student');
        $this->record_xp((int)$iv->id, (int)$student->id, 1);
        $block = $this->render($this->add_block($course, []), $course, $student);
        $cachedboard = new \ReflectionMethod($block, 'cached_board');
        $built = 0;

        // Control: a build nothing interferes with is kept.
        $build = function () use (&$built): array {
            $built++;
            return [['id' => 1]];
        };
        $cachedboard->invoke($block, 'users', ['kept'], $build);
        $cachedboard->invoke($block, 'users', ['kept'], $build);
        $this->assertSame(1, $built);

        $cachedboard->invoke($block, 'users', ['raced'], function () use ($DB, $course, $leaver): array {
            $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
            enrol_get_plugin('manual')->unenrol_user($instance, $leaver->id);
            return [['id' => (int)$leaver->id]];
        });
        $this->assertSame([['id' => 1]], $cachedboard->invoke($block, 'users', ['raced'], $build));
        $this->assertSame(2, $built);
    }
}
