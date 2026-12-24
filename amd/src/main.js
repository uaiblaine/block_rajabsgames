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
 * The Rajab's Games content type of mod_interactivevideo: places the course block's badges on the video
 * timeline, lets learners claim them for XP, and edits their positions in the interaction form.
 *
 * Handlers on shared elements are namespaced (rajabsgames, rajabsgamesplay) or bound to the plugin's own
 * form container, so they neither remove nor catch other content types' handlers on the same ids.
 *
 * @module     block_rajabsgames/main
 * @copyright  2025 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
import $ from 'jquery';
import Base from 'mod_interactivevideo/type/base';
import {play as playSound} from 'mod_interactivevideo/sound';
import DynamicForm from 'core_form/dynamicform';
import Template from 'core/templates';
import {renderAnnotationItems} from 'mod_interactivevideo/viewannotation';
import Ajax from 'core/ajax';
import {get_string as getString, get_strings as getStrings} from 'core/str';

/** @var {Number} POPUP_SECONDS How long a badge stays in sight on the video, from its timestamp. */
const POPUP_SECONDS = 5;

/**
 * Text escaped for HTML. core/toast prints a message as HTML and getString() puts {$a} in as given.
 *
 * @param {*} text The plain text
 * @returns {String} The escaped text
 */
const escapeHtml = (text) => String(text ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

export default class RajabsGames extends Base {
    /**
     * Sets up the badges of the video's games annotation for the learner.
     *
     * Outside the editor, and only when the video has a games annotation: fetches the course's badges
     * and the viewer's claims, shows the badge status bar when the annotation asks for it, and offers
     * each unclaimed badge on the video from its timestamp (bindPopups).
     *
     * @method init
     */
    async init() {
        let self = this;

        if (!this.isEditMode()) {
            const games = this.annotations.find(x => x.type == 'rajabsgames');
            if (!games) {
                return;
            }

            // One call returns the course's badges and the viewer's own claims; the server derives both
            // the course and the user, so nothing here names them.
            let state = {badges: '[]', blockid: 0, gameprogress: '[]'};
            try {
                state = await Ajax.call([{
                    methodname: 'block_rajabsgames_get_video_state',
                    args: {interactivevideoid: self.interaction, itemid: games.id},
                }])[0];
            } catch (err) {
                window.console.error(err);
            }

            let badges = games.content;
            badges = typeof badges === 'string' ? JSON.parse(badges || '[]') : (badges || []);

            const progress = JSON.parse(state.gameprogress || '[]');

            if (badges.length == 0) {
                return;
            }

            let badgeconfig = JSON.parse(state.badges || '[]');

            badges = badges.map(badge => {
                badge.isblock = true;
                badge.unused = false;
                let badgedata = badgeconfig.find(x => x.id == badge.badgeid);
                if (badgedata) {
                    badge.name = badgedata.name;
                    badge.picture = badgedata.picture;
                    badge.id = badgedata.id;
                } else {
                    badge.id = 0;
                }
                if (progress.find(x => x.name == badge.uniqueid)) {
                    badge.completed = true;
                }
                return badge;
            });

            // Remove the badges that are no longer available in the course.
            badges = badges.filter(x => x.id != 0);

            // Badges for status: unique badges based on id.
            if (games.intg2 == 1) {
                let badgesforstatus = [];
                badges.forEach(badge => {
                    badge = JSON.parse(JSON.stringify(badge));
                    if (!badgesforstatus.find(x => x.id == badge.id)) {
                        badgesforstatus.push(badge);
                    }
                });

                badgesforstatus = badgesforstatus.map(badge => {
                    badge.mine = progress.filter(x => x.id == badge.id).length;
                    badge.badgecount = badges.filter(x => x.id == badge.id).length;
                    badge.completed = badge.mine == badge.badgecount;
                    badge.classes = badge.mine < badge.badgecount || badge.badgecount == 0 ? 'filter' : '';
                    return badge;
                });

                let status = await Template.render('block_rajabsgames/status', {
                    badges: badgesforstatus,
                });

                $('.navbar .navigation').prepend(status);
                $('[data-region="chapterwrapper"] > div').append(status);
            }

            let incompletedBadges = badges.filter(x => !x.completed);

            if (incompletedBadges.length == 0) {
                return;
            }

            await self.bindPopups(games, incompletedBadges);
        }
    }

    /**
     * Renders the button of each unclaimed badge.
     *
     * @param {Array} badges The unclaimed badges: uniqueid, id, name, picture, position, timestamp, xp
     * @returns {Promise<Array>} One popup per badge: the badge's values, its $button and its state
     */
    async buildPopups(badges) {
        const labels = await getStrings(badges.map(({name, xp}) => ({
            key: xp > 0 ? 'claimbadgexp' : 'claimbadge',
            component: 'block_rajabsgames',
            param: {name, xp},
        })));
        return Promise.all(badges.map(async(badge, i) => {
            const html = await Template.render('block_rajabsgames/popup', {
                name: badge.name,
                picture: badge.picture,
                label: labels[i],
                hasxp: badge.xp > 0,
                xp: badge.xp,
            });
            return {
                uniqueid: badge.uniqueid,
                badgeid: badge.id,
                name: badge.name,
                xp: Number(badge.xp),
                timestamp: Number(badge.timestamp),
                position: badge.position,
                label: labels[i],
                $button: $($.parseHTML(html.trim())).filter('button'),
                visible: false,
                claiming: false,
            };
        }));
    }

    /**
     * Creates the layer the badges are shown in, over the video and above Interactive video's click catcher.
     *
     * Not inside that catcher (.video-block): it is hidden from assistive technology, its click plays and pauses
     * the video, and several players remove it. The layer lets every click but a badge's through.
     *
     * @returns {jQuery} The layer, with its live region
     */
    createPopupLayer() {
        $('.block-rajabsgames-popups').remove();
        const $layer = $('<div class="block-rajabsgames block-rajabsgames-popups"></div>')
            .append('<div class="rg_popup_live visually-hidden" role="status"></div>');
        return $layer.appendTo($('#video-wrapper').first());
    }

    /**
     * Shows each unclaimed badge for five seconds from its timestamp, pausing the video when the annotation
     * asks for it, and claims the one the learner presses.
     *
     * Badges close to each other are shown together. A badge whose seconds have passed leaves the screen but
     * stays a button the keyboard and assistive technology reach, and comes back into sight while it has focus:
     * five seconds are too short a time to get to it without a mouse.
     *
     * @param {Object} games The game item (annotation)
     * @param {Array} badges The unclaimed badges
     * @returns {Promise<void>}
     */
    async bindPopups(games, badges) {
        const self = this;
        let popups = await self.buildPopups(badges);
        const $layer = self.createPopupLayer();
        let time = -1;

        const update = () => {
            const appeared = [];
            popups.filter(x => !x.claiming).forEach(popup => {
                const visible = popup.timestamp <= time && popup.timestamp + POPUP_SECONDS >= time;
                if (visible === popup.visible) {
                    return;
                }
                popup.visible = visible;
                popup.$button.toggleClass('rg_badge_passed', !visible);
                if (!visible) {
                    return;
                }
                appeared.push(popup);
                if (!popup.$button.parent().length) {
                    self.getPopupSlot($layer, popup.position).append(popup.$button);
                }
            });
            if (appeared.length == 0) {
                return;
            }
            $layer.find('.rg_popup_live').text(appeared.map(x => x.label).join('. '));
            if (games.intg3 == 1) {
                // Pause the video.
                self.player.pause();
            }
        };

        $(document).off('timeupdate.rajabsgamesplay').on('timeupdate.rajabsgamesplay', function(e) {
            time = Number(e.originalEvent.detail.time);
            update();
        });

        // Claim the badge.
        $layer.on('click', '.rg_badge_claim', async function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const popup = popups.find(x => x.$button[0] === this);
            if (!popup || popup.claiming) {
                return;
            }
            // A click made with the keyboard counts no mouse button presses.
            const keyboard = e.detail === 0;
            popup.claiming = true;
            popup.$button.attr('aria-disabled', 'true');

            // The server grades the claim: it names the position, never the XP or the claim list.
            let result;
            try {
                result = await self.claimBadge(games, popup.uniqueid);
            } catch (err) {
                window.console.error(err);
                // Nothing was stored: the badge is offered again, as the moment of the video has it.
                popup.claiming = false;
                popup.$button.removeAttr('aria-disabled');
                update();
                self.addNotification(await getString('claimfailed', 'block_rajabsgames', escapeHtml(popup.name)));
                return;
            }

            // An answer that adds no claim is a success too: it was stored before, or nothing is for a guest.
            popups = popups.filter(x => x !== popup);
            self.celebrateClaim(games, popup);
            if (keyboard) {
                // The button goes away: on to the next badge within reach, or back to the player's controls.
                const next = popups.find(x => x.$button.parent().length);
                (next ? next.$button : $('#playpause')).trigger('focus');
            }
            if (result && result.claimed) {
                self.applyClaim(games, result);
                self.addNotification(popup.xp > 0
                    ? await getString('xpearned', 'mod_interactivevideo', popup.xp)
                    : await getString('badgeclaimed', 'block_rajabsgames', escapeHtml(popup.name)), 'success');
            }
        });
    }

    /**
     * The part of the layer that holds the badges of one position.
     *
     * @param {jQuery} $layer The layer
     * @param {String} position The position, one of the form's position names
     * @returns {jQuery} The slot, created the first time
     */
    getPopupSlot($layer, position) {
        const classes = this.getPosition(position);
        const $slot = $layer.children('.rg_popup_slot').filter(function() {
            return this.getAttribute('data-classes') === classes;
        });
        return $slot.length ? $slot
            : $('<div class="rg_popup_slot p-2"></div>').addClass(classes).attr('data-classes', classes).appendTo($layer);
    }

    /**
     * Celebrates a claimed badge: counts it in the status bar, fires the confetti and removes its button.
     *
     * @param {Object} games The game item (annotation)
     * @param {Object} popup The badge's popup
     * @returns {void}
     */
    celebrateClaim(games, popup) {
        // Update the status bar.
        if (games.intg2 == 1) {
            let bdg = $('.block-rajabsgames-status .rg_badgestatus_item').filter(function() {
                return this.getAttribute('data-id') === String(popup.badgeid);
            });
            if (bdg.length > 0) {
                let count = bdg.find('.badge-count');
                count.attr('data-count', Number(count.attr('data-count')) + 1);
                if (count.attr('data-count') == count.attr('data-total')) {
                    bdg.find('img').removeClass('filter');
                }
                bdg.find('img').addClass('jellyIn');
                setTimeout(() => {
                    bdg.find('img').removeClass('jellyIn');
                }, 300);
                count.text(count.attr('data-count'));
            }
        }

        // Fire the confetti.
        if (typeof window.fireConfetti === 'function') {
            window.fireConfetti();
        }

        popup.$button.removeClass('jellyIn').addClass('jellyIn').fadeOut(300, () => {
            popup.$button.remove();
        });
    }

    /**
     * Claims one badge through the server, which grades it.
     *
     * The type is server-graded, so Interactive video's own save refuses it from the browser.
     *
     * @param {Object} games The game item (annotation)
     * @param {String} uniqueid The unique id of the claimed badge position
     * @returns {Promise<Object|null>} The service's answer, or null when nothing was sent. It rejects when the
     *      claim was refused or did not reach the server.
     */
    async claimBadge(games, uniqueid) {
        const self = this;
        if (self.isEditMode()) {
            return null;
        }
        if (self.isPreviewMode()) {
            self.addNotification(await getString('completionnotrecordedinpreviewmode', 'mod_interactivevideo'));
            return null;
        }

        return Ajax.call([{
            methodname: 'block_rajabsgames_claim_badge',
            args: {interactivevideoid: self.interaction, itemid: games.id, uniqueid: String(uniqueid)},
        }])[0];
    }

    /**
     * Updates the player after a claim, as a completion would.
     *
     * @param {Object} games The game item (annotation)
     * @param {Object} result The claim service's answer
     * @returns {void}
     */
    applyClaim(games, result) {
        const self = this;
        if (!result.recorded) {
            return;
        }

        const progress = JSON.parse(result.progress);
        const gradableitems = self.annotations.filter(x => x.hascompletion == '1');
        const totalXp = gradableitems.map(({xp}) => Number(xp)).reduce((a, b) => a + b, 0);
        const completeditems = JSON.parse(progress.completeditems || '[]');
        const annotations = self.annotations.map(x => {
            if (x.id == games.id) {
                x.completed = result.completed ? true : 'pending';
                x.earned = result.xp;
            }
            return x;
        });
        renderAnnotationItems(annotations, self.start, self.end - self.start);
        games.earned = result.xp;

        playSound('point');
        self.dispatchEvent('completionupdated', {
            annotations,
            completionpercentage: Number(progress.completionpercentage),
            grade: totalXp > 0 ? parseFloat((Number(progress.xp) / totalXp) * self.grademax).toFixed(2) : 0,
            completed: Number(progress.completed || 0),
            xp: Number(progress.xp),
            completeditems,
            target: games,
            action: 'mark-done',
            type: 'automatic',
            response: result.progress,
        });
    }

    /**
     * Builds the "N XP" label a badge shows under its picture, as nodes: the XP is teacher-set data.
     *
     * @param {Number|String} xp The XP the badge awards
     * @param {String} xpString The XP unit label
     * @returns {jQuery} The label
     */
    buildXpLabel(xp, xpString) {
        return $('<small class="text-muted"></small>')
            .text(xp + ' ')
            .append($('<sup></sup>').text(xpString));
    }

    /**
     * Creates the interaction form's container in the editor's annotation panel.
     *
     * It carries the plugin's scoping class, and the form's buttons are bound on it rather than on the
     * document: its handlers go away with it, and they run before (and stop) any handler another content
     * type left on the document for the same button ids.
     *
     * @returns {jQuery} The container
     */
    createFormRoot() {
        $('#annotationwrapper table').hide();
        return $('<div id="form" class="block-rajabsgames block-rajabsgames-interaction w-100 p-3"></div>')
            .appendTo('#annotationwrapper');
    }

    /**
     * Removes the editor's badge preview and stops removing it on every timeupdate.
     *
     * @returns {void}
     */
    clearPreview() {
        $('#annotation-canvas .block-rajabsgames-preview').remove();
        $(document).off('timeupdate.rajabsgames');
    }

    /**
     * Closes the interaction form and gives the annotation list back.
     *
     * @returns {void}
     */
    closeForm() {
        this.clearPreview();
        $('#annotationwrapper #form').remove();
        $('#annotationwrapper table').show();
        $('#addcontent, #importcontent').removeClass('no-pointer-events');
    }

    /**
     * Binds the interaction form's cancel and submit buttons and its validation error.
     *
     * @param {jQuery} $formroot The form's container
     * @param {DynamicForm} gamesform The form
     */
    bindFormButtons($formroot, gamesform) {
        let self = this;

        $formroot.off('click.rajabsgames', '#cancel-submit').on('click.rajabsgames', '#cancel-submit', function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            self.closeForm();
        });

        $formroot.off('click.rajabsgames', '#submitform-submit').on('click.rajabsgames', '#submitform-submit', function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            // A validation error reloads the form, and onEditFormLoaded() binds the preview again.
            self.clearPreview();
            const event = gamesform.trigger(gamesform.events.SUBMIT_BUTTON_PRESSED);
            if (!event.defaultPrevented) {
                gamesform.submitFormAjax();
            }
        });

        gamesform.addEventListener(gamesform.events.SERVER_VALIDATION_ERROR, (e) => {
            e.stopImmediatePropagation();
            self.onEditFormLoaded(gamesform);
            self.validateTimestampFieldValue('timestampassist', 'timestamp');
        });
    }

    /**
     * Add an annotation
     * @param {Array} annotations The annotations array
     * @param {number} timestamp The timestamp
     * @param {number} coursemodule The course module id
     * @returns {void}
     */
    addAnnotation(annotations, timestamp, coursemodule) {
        $('#addcontent, #importcontent').addClass('no-pointer-events');
        let self = this;
        this.annotations = annotations;

        const startHMS = self.convertSecondsToHMS(self.start);
        const endHMS = self.convertSecondsToHMS(self.end);
        const timestampHMS = timestamp > 0 ? self.convertSecondsToHMS(timestamp) : startHMS;

        const data = {
            id: 0,
            timestamp: -1,
            timestampassist: timestampHMS,
            title: self.prop.title,
            start: startHMS,
            end: endHMS,
            contextid: M.cfg.contextid,
            type: self.prop.name,
            courseid: self.course,
            cmid: coursemodule,
            annotationid: self.interaction,
            hascompletion: self.prop.hascompletion ? 1 : 0,
        };

        const $formroot = self.createFormRoot();
        $("#contentmodal").modal('hide');
        $('#addcontentdropdown a').removeClass('active');

        const gamesform = new DynamicForm($formroot[0], self.prop.form);
        gamesform.load(data);

        self.onEditFormLoaded(gamesform);
        self.validateTimestampFieldValue('timestampassist', 'timestamp');

        self.bindFormButtons($formroot, gamesform);

        gamesform.addEventListener(gamesform.events.FORM_SUBMITTED, async(e) => {
            e.preventDefault();
            e.stopImmediatePropagation();
            $.ajax({
                url: M.cfg.wwwroot + '/mod/interactivevideo/ajax.php',
                method: "POST",
                dataType: "text",
                data: {
                    action: 'get_item',
                    id: e.detail.id,
                    sesskey: M.cfg.sesskey,
                    contextid: M.cfg.courseContextId,
                    token: self.token,
                    cmid: self.cm,
                },
                success: function(data) {
                    const newAnnotation = JSON.parse(data);
                    self.dispatchEvent('annotationupdated', {
                        annotation: newAnnotation,
                        action: 'add'
                    });
                }
            });
            self.closeForm();
        });
    }

    /**
     * Edit an annotation
     * @param {Array} annotations The annotations array
     * @param {number} id The annotation id
     * @returns {void}
     */
    editAnnotation(annotations, id) {
        // Disable pointer events on some DOMs.
        $('#addcontent, #importcontent').addClass('no-pointer-events');
        this.annotations = annotations;
        let self = this;
        const annotation = annotations.find(x => x.id == id);
        const timestamp = annotation.timestamp;
        const timestampassist = this.convertSecondsToHMS(timestamp);

        annotation.timestampassist = timestampassist;
        annotation.start = this.convertSecondsToHMS(this.start);
        annotation.end = this.convertSecondsToHMS(this.end);
        annotation.contextid = M.cfg.contextid;

        const $formroot = self.createFormRoot();
        const gamesform = new DynamicForm($formroot[0], self.prop.form);
        gamesform.load(annotation);

        self.onEditFormLoaded(gamesform);
        self.validateTimestampFieldValue('timestampassist', 'timestamp');

        self.bindFormButtons($formroot, gamesform);

        gamesform.addEventListener(gamesform.events.FORM_SUBMITTED, async(e) => {
            e.preventDefault();
            e.stopImmediatePropagation();
            self.annotations = self.annotations.filter(x => x.id != id);
            $.ajax({
                url: M.cfg.wwwroot + '/mod/interactivevideo/ajax.php',
                method: "POST",
                dataType: "text",
                data: {
                    action: 'get_item',
                    id: e.detail.id,
                    sesskey: M.cfg.sesskey,
                    contextid: M.cfg.courseContextId,
                    token: self.token,
                    cmid: self.cm,
                },
            }).done(function(data) {
                const updated = JSON.parse(data);
                self.dispatchEvent('annotationupdated', {
                    annotation: updated,
                    action: 'edit'
                });
            });
            self.closeForm();
        });
    }

    /**
     * Get the flex alignment classes that place a badge at a position of the video.
     * @param {String} position The position, one of the form's position names ('top-left' ... 'bottom-right')
     * @returns {String} The classes
     */
    getPosition(position = 'center-center') {
        let classes = '';
        switch (position) {
            case 'top-left':
                classes = 'align-items-start justify-content-start';
                break;
            case 'top-center':
                classes = 'align-items-start justify-content-center';
                break;
            case 'top-right':
                classes = 'align-items-start justify-content-end';
                break;
            case 'center-left':
                classes = 'align-items-center justify-content-start';
                break;
            case 'center-center':
                classes = 'align-items-center justify-content-center';
                break;
            case 'center-right':
                classes = 'align-items-center justify-content-end';
                break;
            case 'bottom-left':
                classes = 'align-items-end justify-content-start';
                break;
            case 'bottom-center':
                classes = 'align-items-end justify-content-center';
                break;
            case 'bottom-right':
                classes = 'align-items-end justify-content-end';
                break;
            default:
                break;
        }
        return classes;
    }

    /**
     * Builds one row of the badge positions list: unique name, badge, position, XP, timestamp and buttons.
     *
     * Built as nodes: the unique name, the badge names and the XP are teacher-set data. The selected
     * options carry the selected attribute, which clone() copies when a row is duplicated.
     *
     * @param {Array} badgeoptions The course's badges: id, name
     * @param {Array} positions The positions: name, label
     * @param {Object} dest The row's values: uniqueid, badgeid, position, xp, timestamp
     * @param {Boolean} deletable Whether the row's delete button is enabled
     * @returns {jQuery} The row
     */
    buildDestinationRow(badgeoptions, positions, dest, deletable) {
        const str = (id) => M.util.get_string(id, 'block_rajabsgames');
        const $row = $('<div class="input-group mb-1"></div>');

        $('<input type="text" class="uniqueid form-control">')
            .val(dest.uniqueid || '')
            .attr({placeholder: str('uniquename'), 'aria-label': str('uniquename')})
            .appendTo($row);

        const $badges = $('<select class="form-select badgeoption"></select>')
            .attr('aria-label', str('badge'))
            .appendTo($row);
        $('<option value=""></option>').text(str('selectabadge')).appendTo($badges);
        badgeoptions.forEach((badge) => {
            const $option = $('<option></option>').val(badge.id).text(badge.name).appendTo($badges);
            if (badge.id == dest.badgeid) {
                $option.attr('selected', 'selected');
            }
        });

        const $positions = $('<select class="form-select positionoption"></select>')
            .attr('aria-label', str('positiononvideo'))
            .appendTo($row);
        positions.forEach((position) => {
            const $option = $('<option></option>').val(position.name).text(position.label).appendTo($positions);
            if (position.name == (dest.position || 'center-center')) {
                $option.attr('selected', 'selected');
            }
        });

        $('<input type="text" class="form-control xp">')
            .val(dest.xp || 0)
            .attr({placeholder: str('xp'), 'aria-label': str('xp')})
            .appendTo($row);

        $('<input type="text" placeholder="00:00:00" class="form-control timestamp-input">')
            .val(this.convertSecondsToHMS(dest.timestamp))
            .attr({title: str('rightclicktousecurrenttime'), 'aria-label': str('positiontime')})
            .appendTo($row);

        [
            ['btn goto-dest btn-secondary px-2', 'bi bi-play-fill fs-25px', 'previewposition'],
            ['btn add-dest btn-secondary', 'bi bi-plus-lg fs-unset', 'addposition'],
            ['btn btn-danger delete-dest', 'bi bi-trash3-fill fs-unset', 'deleteposition'],
        ].forEach(([classes, icon, label]) => {
            $('<button type="button"></button>')
                .addClass(classes)
                .attr({title: str(label), 'aria-label': str(label)})
                .append($('<i aria-hidden="true"></i>').addClass(icon))
                .appendTo($row);
        });
        if (!deletable) {
            $row.find('.delete-dest').addClass('disabled').attr('disabled', 'disabled');
        }
        return $row;
    }

    /**
     * Handles the loading of the edit form and initializes the destination list.
     *
     * Called again after a server validation error reloads the form, so every handler it binds is
     * unbound first.
     *
     * @param {HTMLElement} form - The form element that is being edited.
     * @param {Event} event - The event that triggered the form load.
     * @returns {Object} An object containing the form and event.
     */
    onEditFormLoaded(form, event) {
        let self = this;
        let body = $('#annotationwrapper #form');
        let positions = [
            {
                'name': 'top-left',
                'label': M.util.get_string('topleft', 'block_rajabsgames'),
            },
            {
                'name': 'top-center',
                'label': M.util.get_string('topcenter', 'block_rajabsgames'),
            },
            {
                'name': 'top-right',
                'label': M.util.get_string('topright', 'block_rajabsgames'),
            },
            {
                'name': 'center-left',
                'label': M.util.get_string('centerleft', 'block_rajabsgames'),
            },
            {
                'name': 'center-center',
                'label': M.util.get_string('centercenter', 'block_rajabsgames'),
            },
            {
                'name': 'center-right',
                'label': M.util.get_string('centerright', 'block_rajabsgames'),
            },
            {
                'name': 'bottom-left',
                'label': M.util.get_string('bottomleft', 'block_rajabsgames'),
            },
            {
                'name': 'bottom-center',
                'label': M.util.get_string('bottomcenter', 'block_rajabsgames'),
            },
            {
                'name': 'bottom-right',
                'label': M.util.get_string('bottomright', 'block_rajabsgames'),
            }
        ];
        const checkContentField = () => {
            if (body.find('[name=content]').length > 0) {
                let dest = body.find('[name=content]').val();
                let badgeoptions = body.find('[name=badges]').val();
                if (badgeoptions) {
                    badgeoptions = JSON.parse(badgeoptions);
                } else {
                    badgeoptions = [];
                }
                const $list = body.find('#destination-list');
                if (dest == '' || JSON.parse(dest).length == 0) {
                    // A hidden template row: the add button clones it.
                    const $template = self.buildDestinationRow(badgeoptions, positions, {timestamp: self.start}, false);
                    $template.addClass('d-none');
                    $list.append($template);
                } else {
                    dest = JSON.parse(dest);
                    dest.forEach((d, i) => {
                        $list.append(self.buildDestinationRow(badgeoptions, positions, d, i != 0));
                    });
                    body.find('.input-group [type="text"]').trigger('input');
                }
            } else {
                requestAnimationFrame(checkContentField);
            }
        };

        requestAnimationFrame(checkContentField);

        // Bound on the form's container under the plugin's namespace, unbound first: this runs again after a
        // validation error.
        const bind = (event, selector, handler) => {
            body.off(event + '.rajabsgames', selector).on(event + '.rajabsgames', selector, handler);
        };

        bind('click', '#add-destination', function() {
            const $last = body.find('#destination-list .input-group').last();
            $last.find('.add-dest').trigger('click');
        });

        bind('click', '.input-group .add-dest', async function(e) {
            e.stopImmediatePropagation();
            let $thisrow = $(this);
            let $parent = $thisrow.closest('.input-group');
            let $row = $parent.clone();
            $row.removeClass('d-none');
            let currentTime = await self.player.getCurrentTime();
            $row.find('input.timestamp-input').val(self.convertSecondsToHMS(currentTime));
            $row.find('.uniqueid').val('');
            $row.find('.xp').val(0);
            $row.find('.delete-dest').removeClass('disabled').removeAttr('disabled');
            $parent.after($row);
            $parent.find('[type="text"]').trigger('input');
        });

        bind('click', '.input-group .delete-dest', function(e) {
            e.stopImmediatePropagation();
            $(this).closest('.input-group').remove();
            body.find('.input-group [type="text"]').trigger('input');
        });

        bind('click', '.input-group .goto-dest', async function(e) {
            e.stopImmediatePropagation();
            $('#annotation-canvas .block-rajabsgames-preview').remove();
            const $row = $(this).closest('.input-group');
            const timestamp = $row.find('input.timestamp-input').val();
            const seconds = self.convertHMSToSeconds(timestamp);
            const position = $row.find('.positionoption').val();
            const badgeid = $row.find('.badgeoption').val();
            const $badge = body.find('.rg_badge_item').filter(function() {
                return this.getAttribute('data-id') === badgeid;
            }).first().clone().removeAttr('role');
            const xp = $row.find('.xp').val();
            if (xp > 0) {
                $badge.append(self.buildXpLabel(xp, M.util.get_string('xp', 'block_rajabsgames')));
            }
            let classes = self.getPosition(position);
            const currentTime = await self.player.getCurrentTime();
            if (currentTime != seconds) {
                await self.player.seek(seconds);
            }
            $('<div id="badge-preview" class="block-rajabsgames block-rajabsgames-preview"></div>')
                .addClass('d-flex h-100 w-100 p-2 z-index-1 ' + classes)
                .append($badge)
                .appendTo('#annotation-canvas');
        });

        bind('contextmenu', '.input-group .timestamp-input', async function(e) {
            e.preventDefault();
            e.stopImmediatePropagation();
            // Get the current time of the video.
            let currentTime = await self.player.getCurrentTime();
            $(this).val(self.convertSecondsToHMS(currentTime));
            $(this).trigger('input');
        });

        bind('input', '.input-group :input', function() {
            let dest = [];
            body.find('#destination-list .input-group').each(function() {
                const badgeid = $(this).find('.badgeoption').val();
                const xp = $(this).find('.xp').val() || 0;
                const position = $(this).find('.positionoption').val();
                const $timestamp = $(this).find('.timestamp-input');
                const uniqueid = $(this).find('.uniqueid').val();
                if (uniqueid != "" && badgeid != '' && $timestamp.val() && !$timestamp.hasClass('is-invalid')) {
                    const seconds = self.convertHMSToSeconds($timestamp.val());
                    dest.push({
                        badgeid,
                        xp,
                        position,
                        timestamp: seconds,
                        uniqueid
                    });
                }
            });
            dest.sort((a, b) => a.timestamp - b.timestamp);
            // Keep one position per timestamp and one per unique name: the first in timestamp order wins.
            const timestamps = new Set();
            const uniqueids = new Set();
            dest = dest.filter((d) => {
                if (timestamps.has(d.timestamp) || uniqueids.has(d.uniqueid)) {
                    return false;
                }
                timestamps.add(d.timestamp);
                uniqueids.add(d.uniqueid);
                return true;
            });
            // Total XP.
            let totalxp = 0;
            dest.forEach((d) => {
                totalxp += Number(d.xp);
            });
            if (dest.length == 0) {
                body.find('form [name=content]').val('');
                body.find('form [name=xp]').val(0);
            } else {
                body.find('form [name=content]').val(JSON.stringify(dest));
                body.find('form [name=xp]').val(totalxp);
            }
        });

        // The preview stands for the badge at one time only: any playback removes it.
        $(document).off('timeupdate.rajabsgames').on('timeupdate.rajabsgames', function() {
            $('#annotation-canvas .block-rajabsgames-preview').remove();
        });

        return {form, event};
    }

    /**
     * Runs the annotation when IV launches it, which for this type shows nothing.
     *
     * The games annotation has no timestamp ('hastimestamp' => false): init() shows each badge from
     * timeupdate, so the player never launches it. The editor still does when its row's title is clicked
     * (mod_interactivevideo editannotation.js, the 'tr.annotation .title' handler), and the base class
     * would then render an empty viewer; the badges are previewed from the form's play buttons instead.
     *
     * @returns {Promise<void>}
     */
    async runInteraction() {
        // Nothing to render: see the docblock.
    }

    /**
     * Called by IV after the annotation is added or edited; the base class runs the interaction, which
     * this type does not have (see runInteraction()).
     *
     * @returns {void}
     */
    postEditCallback() {
        // Nothing to run.
    }

    /**
     * Renders the annotation's row in the editor's list, without inline XP editing: the XP is the sum of
     * the badges' XP, which only the form computes.
     *
     * @param {Array} annotations The annotations array
     * @param {jQuery} listItem The row
     * @param {Object} item The annotation
     * @returns {jQuery} The row
     */
    renderEditItem(annotations, listItem, item) {
        listItem = super.renderEditItem(annotations, listItem, item);
        listItem.find('[data-editable="xp"]').removeAttr('data-editable');
        return listItem;
    }
}
