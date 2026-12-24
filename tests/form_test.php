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

/**
 * The game interaction's form, opened and saved as the editor does.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(form::class)]
#[CoversClass(external\claim_badge::class)]
final class form_test extends \advanced_testcase {
    /**
     * A course with an interactive video and the block, which configures two badges.
     *
     * @param string $badge The badges' name.
     * @return array [course, interactive video instance]
     */
    private function create_game_course(string $badge): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_block('rajabsgames', [
            'parentcontextid' => \context_course::instance($course->id)->id,
            'configdata' => base64_encode(serialize((object)[
                'badges' => json_encode([
                    ['id' => 1, 'name' => $badge, 'picture' => ''],
                    ['id' => 2, 'name' => $badge, 'picture' => ''],
                ]),
                'levels' => '[]',
            ])),
        ]);
        return [$course, $generator->create_module('interactivevideo', ['course' => $course->id])];
    }

    /**
     * The form's markup for a new game item, as the editor asks for it.
     *
     * @param int $instanceid Interactive video instance id.
     * @param int $courseid The course id the browser posts.
     * @return string
     */
    private function open(int $instanceid, int $courseid): string {
        $data = ['id' => 0, 'annotationid' => $instanceid, 'courseid' => $courseid, 'type' => 'rajabsgames'];
        $form = new form(null, null, 'post', '', [], true, $data, false);
        $form->set_data_for_dynamic_submission();
        return $form->render();
    }

    /**
     * The badges offered are those of the course the activity is in, never of the course the browser names.
     */
    public function test_the_form_reads_the_activitys_own_course(): void {
        $this->resetAfterTest();
        [$course, $iv] = $this->create_game_course('Ours');
        [$other] = $this->create_game_course('Theirs');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        foreach ([$course->id, $other->id] as $posted) {
            $html = $this->open((int)$iv->id, (int)$posted);
            $this->assertStringContainsString('Ours', $html);
            $this->assertStringNotContainsString('Theirs', $html);
            $this->assertStringContainsString('/course/view.php?id=' . $course->id . '&bui_editid=', $html);
        }
    }

    /**
     * A block that was added and never configured asks for badges, without a warning.
     */
    public function test_a_block_without_badges_asks_for_them(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $generator->create_block('rajabsgames', ['parentcontextid' => \context_course::instance($course->id)->id]);
        $iv = $generator->create_module('interactivevideo', ['course' => $course->id]);
        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));

        $html = $this->open((int)$iv->id, (int)$course->id);

        $this->assertStringContainsString(get_string('badgesnotfound', 'block_rajabsgames') . '</p>', $html);
    }

    /**
     * The control that adds a position is a button with a name, outside any label.
     */
    public function test_a_position_is_added_with_a_button(): void {
        $this->resetAfterTest();
        [$course, $iv] = $this->create_game_course('Ours');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="utf-8"?>' . $this->open((int)$iv->id, (int)$course->id));
        $control = (new \DOMXPath($dom))->query('//*[@id="add-destination"]')->item(0);

        $this->assertSame('button', $control->nodeName);
        $this->assertSame('Add position', $control->getAttribute('aria-label'));
        $this->assertSame(0, (new \DOMXPath($dom))->query('ancestor::label', $control)->length);
    }

    /**
     * Badges worth no XP, the form's default, are claimed and kept like any other.
     */
    public function test_badges_without_xp_are_recorded(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $iv] = $this->create_game_course('Ours');
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $position = ['xp' => 0, 'position' => 'center-center'];
        $data = form::mock_ajax_submit([
            'id' => 0,
            'annotationid' => $iv->id,
            'type' => 'rajabsgames',
            'title' => 'Game',
            'timestamp' => -1,
            'timestampassist' => '00:00:00',
            'xp' => 0,
            'content' => json_encode([
                ['badgeid' => '1', 'uniqueid' => 'a', 'timestamp' => 3] + $position,
                ['badgeid' => '2', 'uniqueid' => 'b', 'timestamp' => 6] + $position,
            ]),
        ]);
        $form = new form(null, null, 'post', '', [], true, $data, true);
        $this->assertTrue($form->is_validated());
        $itemid = (int)$form->process_dynamic_submission()->id;
        $item = $DB->get_record('interactivevideo_items', ['id' => $itemid]);
        $this->assertEquals(1, $item->hascompletion);
        $this->assertSame('complete', $item->completiontracking);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $answer = external\claim_badge::execute((int)$iv->id, $itemid, 'a');
        $this->assertTrue($answer['recorded']);
        $this->assertTrue($answer['claimed']);
        $this->assertFalse($answer['completed']);
        $state = external\get_video_state::execute((int)$iv->id, $itemid);
        $this->assertSame(['a'], array_column(json_decode($state['gameprogress'], true), 'name'));
    }
}
