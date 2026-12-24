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

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * What the player and the editor build in the browser, read from their sources: how it behaves is for a browser.
 *
 * @package    block_rajabsgames
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class player_markup_test extends \advanced_testcase {
    /**
     * The body of a method of the player module.
     *
     * @param string $name The method.
     * @return string
     */
    private function method(string $name): string {
        $source = file_get_contents(__DIR__ . '/../amd/src/main.js');
        $found = preg_match('~^    (?:async )?' . $name . '\([^)]*\) \{\n(.*?)^    \}$~ms', $source, $match);
        $this->assertSame(1, $found, "The method $name was not found.");
        return $match[1];
    }

    /**
     * The badge on the video is a button with a name, in a layer assistive technology is not kept out of.
     */
    public function test_the_badge_on_the_video_is_a_button(): void {
        global $OUTPUT;
        $html = $OUTPUT->render_from_template('block_rajabsgames/popup', [
            'name' => 'A & B',
            'label' => 'Claim badge: A & B, 10 XP',
            'hasxp' => true,
            'xp' => 10,
        ]);
        $button = '~^<button type="button"[^>]*aria-label="Claim badge: A &amp; B, 10 XP">~';
        $this->assertMatchesRegularExpression($button, trim($html));

        $layer = $this->method('createPopupLayer');
        $this->assertStringContainsString("$('#video-wrapper')", $layer);
        $this->assertStringNotContainsString('aria-hidden', $layer);
        $this->assertStringContainsString("'block_rajabsgames/popup'", $this->method('buildPopups'));
    }

    /**
     * Every control of a position's row in the editor has a name.
     */
    public function test_every_control_of_a_position_row_is_named(): void {
        $row = $this->method('buildDestinationRow');
        $controls = preg_match_all('~\$\(\'<(?:input|select|button)\b~', $row);
        $this->assertSame(6, $controls);
        $this->assertSame($controls, substr_count($row, "'aria-label'"));
    }
}
