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
 * The response part of a SpeakUp question, in a frame in the Moodle app
 * (see respond.php).
 *
 * The frame has no session (phones may not keep cookies in frames), so it
 * asks the app for its web service token, which it then uses to upload and
 * list files (see qtype_speakup/draftfiles) and to play the audio prompt
 * and earlier recordings. The token is only kept in this page.
 *
 * It sends the response's values (e.g. how many times the prompt was
 * played) to the app whenever they change, and the page's height, so that
 * the app can show the whole page. The app sends the values with the quiz
 * (see mobile/mobile.js). These are not secret, so they are posted to the
 * app whatever its address (which differs between Android, iOS and the
 * desktop app); the app checks that they come from this site.
 *
 * It also tells the app whether it is recording, saving, or neither (see
 * qtype_speakup/uploadguard), since the app's own buttons, e.g. "Next",
 * are outside the frame. Before the app sends the quiz's answers, it may
 * ask the frame to stop: any recording is stopped, and once everything is
 * saved, the frame sends the response's values, and then says whether it
 * was saved.
 *
 * @module     qtype_speakup/mobilebridge
 * @copyright  2026 Gordon Bateson and contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {setToken, tokenFileUrl} from 'qtype_speakup/draftfiles';
import {isBusy, isRecording, lastSaveFailed, stopRecordings} from 'qtype_speakup/uploadguard';

/** How often to check the values, in milliseconds. */
const INTERVAL = 400;

/** How often to check whether saving has finished, after being asked to stop, in milliseconds. */
const STOP_INTERVAL = 200;

/**
 * Whether the frame is recording, saving, or neither.
 *
 * @return {string} "recording", "saving" or "idle".
 */
const getState = () => {
    if (isRecording()) {
        return 'recording';
    }
    return isBusy() ? 'saving' : 'idle';
};

/**
 * Start talking to the app.
 *
 * @param {string} questionId id of the outer question div.
 * @param {string} prefix the start of the response's field names, e.g. "q123:4_".
 */
export const init = (questionId, prefix) => {
    const questionDiv = document.getElementById(questionId);
    if (!questionDiv || window.parent === window) {
        return;
    }
    const sent = {};
    let sentHeight = 0;
    let sentState = 'idle';
    let stopping = false;

    const send = (message) => {
        window.parent.postMessage(Object.assign({type: 'qtype_speakup', prefix: prefix}, message), '*');
    };

    // Receive the app's token, and requests to stop. Only the app (this
    // frame's parent) can send them.
    window.addEventListener('message', (e) => {
        const data = e.data;
        if (e.source !== window.parent || !data || data.prefix !== prefix) {
            return;
        }
        if (data.type === 'qtype_speakup_token' && data.token) {
            setToken(String(data.token));
            useTokenForFiles(questionDiv);
        } else if (data.type === 'qtype_speakup_stop') {
            stop();
        }
    });

    // Stop recording, wait until everything is saved, then send the
    // response's values, and say whether it was saved.
    const stop = () => {
        if (stopping) {
            return;
        }
        stopping = true;
        stopRecordings();
        const wait = () => {
            if (isRecording() || isBusy()) {
                setTimeout(wait, STOP_INTERVAL);
                return;
            }
            // Let the page show what was saved (e.g. the new hidden values),
            // then send it.
            setTimeout(() => {
                stopping = false;
                check();
                send({stopped: true, saved: !lastSaveFailed()});
            }, STOP_INTERVAL);
        };
        wait();
    };

    const check = () => {
        const fields = {};
        let changed = false;
        questionDiv.querySelectorAll('input[type=hidden]').forEach((input) => {
            if (input.name.indexOf(prefix) === 0 && !input.name.endsWith(':sequencecheck') && sent[input.name] !== input.value) {
                fields[input.name] = input.value;
                sent[input.name] = input.value;
                changed = true;
            }
        });
        if (changed) {
            send({fields: fields});
        }
        const state = getState();
        if (state !== sentState) {
            sentState = state;
            send({state: state});
        }
        // The height of the content, not of the page: a page is never
        // shorter than its frame, so measuring the page would make the
        // frame grow each time the app resized it.
        const height = contentHeight(questionDiv);
        if (Math.abs(height - sentHeight) > 1) {
            sentHeight = height;
            send({height: height});
        }
    };

    // Ask the app for its token, then keep it up to date.
    send({ready: true});
    check();
    setInterval(check, INTERVAL);
};

/**
 * Get the height of the page's content: from the top of the page to the
 * bottom of the question, including its margin.
 *
 * @param {HTMLElement} questionDiv
 * @returns {number} the height in pixels.
 */
const contentHeight = (questionDiv) => {
    const bottom = questionDiv.getBoundingClientRect().bottom + window.scrollY;
    const margin = parseFloat(window.getComputedStyle(questionDiv).marginBottom) || 0;
    return Math.ceil(bottom + margin);
};

/**
 * Make the page's files (the audio prompt, and an earlier recording or
 * images) load with the app's token, since the frame has no session.
 *
 * @param {HTMLElement} questionDiv
 */
const useTokenForFiles = (questionDiv) => {
    questionDiv.querySelectorAll('audio[src], video[src], source[src], img[src]').forEach((element) => {
        const url = tokenFileUrl(element.getAttribute('src'));
        if (url !== element.getAttribute('src')) {
            element.setAttribute('src', url);
            const media = element.closest('audio, video');
            if (media) {
                media.load();
            }
        }
    });
    questionDiv.querySelectorAll('a[href]').forEach((link) => {
        link.setAttribute('href', tokenFileUrl(link.getAttribute('href')));
    });
};
