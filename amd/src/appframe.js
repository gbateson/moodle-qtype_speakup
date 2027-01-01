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
 * SpeakUp questions in another plugin's frame in the Moodle app.
 *
 * Moodle's own quiz shows each response in a frame of its own (see
 * respond.php and qtype_speakup/mobilebridge). A plugin that shows its whole
 * page in a frame without a session, e.g. the games of mod_vocab, can show
 * SpeakUp questions straight in it:
 *
 * - In PHP, it checks \qtype_speakup\mobile_support::works_in_frames(), and adds
 *   \qtype_speakup\mobile_support::get_frame_html() to the page. Its frame must
 *   be allowed to use the microphone and camera.
 * - In JavaScript, it calls start() with the app's web service token. Before it
 *   sends the answers, or leaves the page, it calls prepareToLeave().
 *
 * @module     qtype_speakup/appframe
 * @copyright  2027 Gordon Bateson and contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setReload} from 'qtype_speakup/assessmentstatus';
import {setToken, useTokenForFiles} from 'qtype_speakup/draftfiles';
import {isBusy, isRecording} from 'qtype_speakup/uploadguard';

export {prepareToLeave} from 'qtype_speakup/uploadguard';

/**
 * Start using the app's token, to save and load files, and to check whether responses have been assessed.
 *
 * @param {string} token
 * @param {Function} [reload] shows the page again, when a response has been assessed.
 */
export const start = (token, reload) => {
    if (reload) {
        setReload(reload);
    }
    setToken(token);
    useTokenForFiles(document.body);
};

/**
 * Is anything being recorded or saved? If so, the answers should not be sent yet.
 *
 * @return {boolean}
 */
export const isWorking = () => isRecording() || isBusy();
