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
 * Form for editing block_rajabsgames instances
 *
 * @package    block_rajabsgames
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_rajabsgames_edit_form extends block_edit_form {
    /** @var int|null The draft area of the badge images, see prepare_badges(). */
    protected $draftid = null;

    /**
     * The badges with their images in this form's draft area.
     *
     * One area serves the form from its first display to the save: allocated (and filled with the block's
     * images) the first time, posted as config_draftid and read from there by every later request. Draft areas
     * are the user's own, whatever id is posted. Area 0 would be shared by every form the user opens.
     *
     * @param string $badges The badges as the block stores them, JSON.
     * @return string The badges with draft file addresses.
     */
    protected function prepare_badges(string $badges): string {
        $this->draftid ??= (int)$this->optional_param('config_draftid', 0, PARAM_INT);
        return file_prepare_draft_area(
            $this->draftid,
            $this->block->context->id,
            'block_rajabsgames',
            'content',
            0,
            ['subdirs' => true],
            $badges
        );
    }

    /**
     * Form fields specific to this type of block
     *
     * @param MoodleQuickForm $mform
     */
    protected function specific_definition($mform) {
        global $OUTPUT, $USER, $DB;

        $mform->addElement('hidden', 'config_badges', '');
        $mform->setType('config_badges', PARAM_RAW);

        $mform->addElement('hidden', 'config_levels', '');
        $mform->setType('config_levels', PARAM_RAW);

        $block = $this->block;

        $badges = $this->block->config->badges ?? '[]';
        $badges = $this->prepare_badges($badges);

        $mform->addElement('hidden', 'config_draftid', $this->draftid);
        $mform->setType('config_draftid', PARAM_INT);

        $badges = json_decode($badges, true);

        // A badge is used when a game item of one of the course's videos places it.
        if (!empty($badges)) {
            $courseid = $this->block->page->course->id;
            $modinfo = get_fast_modinfo($courseid);
            $validcm = array_filter($modinfo->cms, function ($cm) {
                if ($cm->modname != 'interactivevideo' || $cm->deletioninprogress == 1) {
                    return false;
                }
                if (!$cm->uservisible) {
                    if ($cm->visible && !empty($cm->availability)) {
                        return true;
                    } else {
                        return false;
                    }
                } else {
                    return true;
                }
                return false;
            });
            // One read of the course's game items instead of a LIKE per badge: a substring match on the id also
            // matched any longer id that contained it.
            $usedids = [];
            $instanceids = array_values(array_map(function ($cm) {
                return (int)$cm->instance;
            }, $validcm));
            if ($instanceids) {
                [$ivsql, $ivparams] = $DB->get_in_or_equal($instanceids, SQL_PARAMS_NAMED, 'iv');
                $contents = $DB->get_fieldset_sql(
                    "SELECT content FROM {interactivevideo_items}
                      WHERE courseid = :courseid AND type = :ctype AND annotationid $ivsql",
                    ['courseid' => $courseid, 'ctype' => 'rajabsgames'] + $ivparams
                );
                foreach ($contents as $content) {
                    foreach (json_decode((string)$content, true) ?: [] as $position) {
                        if (isset($position['badgeid'])) {
                            $usedids[(string)$position['badgeid']] = true;
                        }
                    }
                }
            }
            $badges = array_map(function ($badge) use ($usedids) {
                $badge = (object)$badge;
                $badge->used = isset($usedids[(string)($badge->id ?? '')]);
                return $badge;
            }, $badges);
        } else {
            $badges = [];
        }

        $usedbadges = array_filter($badges, function ($badge) {
            return $badge->used;
        });
        $isused = count($usedbadges) > 0;

        $levels = $this->block->config->levels ?? '[]';
        $levels = json_decode($levels, true);

        $mform->addElement('html', $OUTPUT->render_from_template(
            'block_rajabsgames/form',
            [
                'badges' => $badges,
                'usedbadges' => $isused,
                'levels' => $levels,
                'block' => json_encode($block),
                'courseid' => $block->page->course->id,
                'contextid' => $block->context->id,
                'userid' => $USER->id,
                // The instance itself, not a URL parameter: the standalone edit page (bui_editid) passes none.
                'blockid' => (int)$this->block->instance->id,
            ]
        ));

        // Block settings.
        $mform->addElement('header', 'rajabsgamessettings', get_string('rajabsgamessettings', 'block_rajabsgames'));

        $elements = [];
        $elements[] = $mform->createElement(
            'advcheckbox',
            'config_showleaderboard',
            '',
            get_string('showleaderboard', 'block_rajabsgames'),
            ['group' => 1],
            [0, 1]
        );
        $elements[] = $mform->createElement(
            'advcheckbox',
            'config_showlevels',
            '',
            get_string('showlevels', 'block_rajabsgames'),
            ['group' => 1],
            [0, 1]
        );
        $elements[] = $mform->createElement(
            'advcheckbox',
            'config_showbadges',
            '',
            get_string('showbadges', 'block_rajabsgames'),
            ['group' => 1],
            [0, 1]
        );

        $mform->addGroup($elements, '', '', null, false);
        $mform->setDefault('config_showleaderboard', 1);
        $mform->setDefault('config_showlevels', 1);
        $mform->setDefault('config_showbadges', 1);

        // Group mode.
        $mform->addElement('select', 'config_groupmode', get_string('mode', 'block_rajabsgames'), [
            0 => get_string('nogroupmode', 'block_rajabsgames'),
            1 => get_string('separategroup', 'block_rajabsgames'),
            2 => get_string('visiblegroup', 'block_rajabsgames'),
        ]);
        $mform->setDefault('config_mode', 0);

        // Select grouping.
        $groupings = groups_get_all_groupings($this->page->course->id);
        $select = [
            0 => get_string('nogrouping', 'block_rajabsgames'),
        ];
        foreach ($groupings as $grouping) {
            $select[$grouping->id] = $grouping->name;
        }
        $mform->addElement('select', 'config_grouping', get_string('grouping', 'block_rajabsgames'), $select);
        $mform->setDefault('config_grouping', 0);

        $mform->addElement('advcheckbox', 'config_showgroupleaderboard', get_string('showgroupleaderboard', 'block_rajabsgames'));
        $mform->setDefault('config_showgroupleaderboard', 1);

        $mform->addElement('hidden', 'config_timeupdated', time());
        $mform->setType('config_timeupdated', PARAM_INT);
    }

    /**
     * Validates the form data.
     *
     * @param array $data The form data.
     * @param array $files The files submitted with the form.
     * @return array An array of validation errors, or an empty array if none.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        // If group mode is set, then grouping must be set.
        if ($data['config_groupmode'] != 0 && $data['config_grouping'] == 0) {
            $errors['config_grouping'] = get_string('groupingrequired', 'block_rajabsgames');
        }
        return $errors;
    }

    /**
     * Sets the data for the form, including handling the editor and title fields.
     *
     * @param stdClass $defaults Default values for the form fields.
     */
    public function set_data($defaults) {

        if (!empty($this->block->config) && !empty($this->block->config->badges)) {
            $defaults->config_badges = $this->prepare_badges($this->block->config->badges);
            $badges = $defaults->config_badges;
        } else {
            $badges = '';
        }

        unset($this->block->config->badges);
        unset($this->block->config->draftid);
        unset($this->block->config->timeupdated);
        parent::set_data($defaults);
        if (!isset($this->block->config)) {
            $this->block->config = new stdClass();
        }
        $this->block->config->badges = $badges;
        $this->block->config->levels = isset($defaults->config_levels) ? $defaults->config_levels : '';
        $this->block->config->timeupdated = time();
    }

    /**
     * Display the configuration form when block is being added to the page
     *
     * @return bool
     */
    public static function display_form_when_adding(): bool {
        return false;
    }
}
