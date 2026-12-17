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
 * The "Listen" button by the voice in the SpeakUp question form: it plays
 * a sample of the chosen voice saying the start of the audio prompt's
 * transcript, made by the speech provider (see
 * \qtype_speakup\external\preview_voice). Clicking again stops it.
 *
 * @module     qtype_speakup/voicesample
 * @copyright  2026 Gordon Bateson and contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import Notification from 'core/notification';
import {getString} from 'core/str';

/**
 * Set up the button.
 *
 * @param {Number} contextId the context of the question.
 */
export const init = (contextId) => {
    const button = document.querySelector('[data-action="qtype_speakup-voicesample"]');
    if (!button) {
        return;
    }
    const form = button.closest('form');
    const status = form.querySelector('[data-region="qtype_speakup-voicesamplestatus"]');
    const audio = new Audio();

    const value = (name) => (form.elements[name] ? form.elements[name].value : '');
    const setLabel = async(key) => {
        button.textContent = await getString(key, 'qtype_speakup');
    };

    audio.addEventListener('ended', () => setLabel('voicesample'));
    audio.addEventListener('pause', () => setLabel('voicesample'));

    button.addEventListener('click', async() => {
        if (!audio.paused) {
            audio.pause();
            return;
        }
        button.disabled = true;
        status.textContent = await getString('voicesampleloading', 'qtype_speakup');
        try {
            const result = await Ajax.call([{
                methodname: 'qtype_speakup_preview_voice',
                args: {
                    contextid: contextId,
                    voice: (value('promptvoice') === '_other') ? value('promptvoiceother') : value('promptvoice'),
                    text: value('prompttranscript'),
                    language: value('sttlanguage'),
                },
            }])[0];
            status.textContent = result.error;
            if (result.audio) {
                audio.src = result.audio;
                await audio.play();
                await setLabel('voicesamplestop');
            }
        } catch (error) {
            status.textContent = '';
            Notification.exception(error);
        } finally {
            button.disabled = false;
        }
    });
};
