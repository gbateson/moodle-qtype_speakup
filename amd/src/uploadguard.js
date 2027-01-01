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
 * Stops students leaving the page while a recording or file is being
 * saved, which would lose it, e.g. by clicking "Next page" just after
 * recording.
 *
 * While anything is being saved, a click on a link or a submit button, or
 * submitting a form, is held back: the page is covered by a "Saving..."
 * layer, and once everything is saved, the click is made again, so the
 * student goes where they meant to. If saving fails, the layer goes, and
 * the student stays on the page, to see the message and try again. Leaving
 * in other ways (e.g. closing the tab) asks the browser to confirm.
 *
 * Each upload calls begin() when it starts (for a recording, as soon as
 * recording stops, since it is converted before it is uploaded), and end()
 * when it has finished.
 *
 * While a recording is being made, such a click, or submitting a form,
 * asks the student whether to keep recording, or to stop recording and go
 * on. If they go on, the recording is stopped, and saved as above, before
 * they leave. Each recorder calls beginRecording() when recording starts,
 * and endRecording() when it stops.
 *
 * When the quiz's time is up, the quiz submits its form by calling
 * form.submit(), which does not send a "submit" event. So that the answers
 * being recorded are not lost, any recording is stopped and saved first,
 * without asking, and then the form is submitted, whatever happens (after
 * at most FORCED_WAIT milliseconds, since the time is up).
 *
 * A page that is left in another way, e.g. by a plugin's own JavaScript in
 * the Moodle app (see qtype_speakup/appframe), calls prepareToLeave() first.
 *
 * Whenever the files of a response may have changed, the document gets the
 * event FILES_CHANGED.
 *
 * @module     qtype_speakup/uploadguard
 * @copyright  2026 Gordon Bateson and contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';

/** @var {Set<string>} the uploads in progress. */
const active = new Set();

/** @var {Map<string, Function>} the recordings in progress, each with a function to stop it. */
const recordings = new Map();

/** @var {boolean} whether the dialog asking to stop recording is shown. */
let asking = false;

/** @var {HTMLFormElement|null} a form whose submission (e.g. when time is up) waits until saving has finished. */
let forced = null;

/** @var {boolean} whether the page is being left anyway, so the browser need not ask. */
let leaving = false;

/** @var {string} the name of the event sent to the document when a file has been saved or deleted. */
const FILES_CHANGED = 'qtype_speakup/fileschanged';

/** @var {number} the longest wait, in milliseconds, before a form is submitted anyway. */
const FORCED_WAIT = 20000;

/** @var {string} what can be clicked during recording: the recorders, and dialogs. */
const ALLOWED = '.qtype_speakup-audio-widget, .qtype_speakup-video-widget, .qtype_speakup-upload-overlay, .modal';

/** @var {boolean} whether any of the current uploads failed. */
let failed = false;

/** @var {boolean} whether any of the uploads that finished last failed. */
let lastFailed = false;

/** @var {HTMLElement|null} the link or button that was clicked (or the form that was submitted) while saving. */
let held = null;

/** @var {HTMLElement|null} the layer over the page. */
let overlay = null;

/** @var {Function[]} functions waiting for everything to be saved (see prepareToLeave()). */
let leavers = [];

/** @var {boolean} whether the listeners have been added. */
let installed = false;

/** @var {number} for making ids. */
let counter = 0;

/**
 * Make an id for an upload.
 *
 * @param {string} prefix
 * @return {string}
 */
export const makeId = (prefix) => prefix + '-' + (++counter);

/**
 * Is anything being saved?
 *
 * @return {boolean}
 */
export const isBusy = () => active.size > 0;

/**
 * Did any of the uploads that finished last fail?
 *
 * @return {boolean}
 */
export const lastSaveFailed = () => lastFailed;

/**
 * Is anything being recorded?
 *
 * @return {boolean}
 */
export const isRecording = () => recordings.size > 0;

/**
 * A recording has started.
 *
 * @param {string} id
 * @param {Function} stop stops the recording (which then begins its upload).
 */
export const beginRecording = (id, stop) => {
    install();
    recordings.set(id, stop);
};

/**
 * A recording has stopped.
 *
 * @param {string} id
 */
export const endRecording = (id) => {
    recordings.delete(id);
};

/**
 * Stop all the recordings, which then begin their uploads.
 */
export const stopRecordings = () => {
    // Each stop() calls endRecording(), so go through a copy.
    [...recordings.values()].forEach(stop => stop());
};

/**
 * An upload has started.
 *
 * @param {string} id
 */
export const begin = (id) => {
    install();
    active.add(id);
};

/**
 * An upload has finished. If it was the last one, and a click was held
 * back, it is made again (unless an upload failed).
 *
 * @param {string} id
 * @param {boolean} ok whether it was saved.
 */
export const end = (id, ok = true) => {
    if (!active.delete(id)) {
        return;
    }
    if (!ok) {
        failed = true;
    }
    if (active.size > 0 || isRecording()) {
        return;
    }
    lastFailed = failed;
    notifyFilesChanged();
    if (forced) {
        submitForced();
        return;
    }
    const target = held;
    const succeeded = !failed;
    held = null;
    failed = false;
    hideOverlay();
    leavers.forEach((resolve) => resolve(succeeded));
    leavers = [];
    if (target && succeeded) {
        resume(target);
    }
};

/**
 * Say that the files of a response may have changed.
 */
export const notifyFilesChanged = () => {
    document.dispatchEvent(new CustomEvent(FILES_CHANGED));
};

/**
 * Get ready to leave the page: if anything is being recorded, ask whether
 * to stop, and then wait until everything is saved.
 *
 * @return {Promise<boolean>} false if the student keeps recording, or if saving failed.
 */
export const prepareToLeave = async() => {
    if (isRecording()) {
        if (asking || !await confirmStop()) {
            return false;
        }
        stopRecordings();
    }
    if (!isBusy()) {
        return true;
    }
    showOverlay();
    return new Promise((resolve) => leavers.push(resolve));
};

/**
 * Add the listeners, once.
 */
const install = () => {
    if (installed) {
        return;
    }
    installed = true;
    // In the capture phase, so that clicks are held before anything else
    // (e.g. the quiz navigation) acts on them.
    document.addEventListener('click', handleClick, true);
    document.addEventListener('submit', handleSubmit, true);
    guardFormSubmit();
    window.addEventListener('beforeunload', (e) => {
        if (!leaving && (isBusy() || isRecording())) {
            e.preventDefault();
            e.returnValue = '';
        }
    });
};

/**
 * Hold back a click that would leave the page.
 *
 * @param {MouseEvent} e
 */
const handleClick = (e) => {
    if ((!isBusy() && !isRecording()) || !e.target.closest) {
        return;
    }
    const target = e.target.closest('a[href], button[type="submit"], input[type="submit"], form button:not([type])');
    if (!target || target.closest(ALLOWED)) {
        return;
    }
    if (target.tagName === 'A') {
        const href = target.getAttribute('href');
        if (href.startsWith('#') || /^javascript:/i.test(href) || target.target === '_blank') {
            return;
        }
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    holdOrAsk(target);
};

/**
 * Hold back a form that is submitted in another way, e.g. by pressing Enter.
 *
 * @param {SubmitEvent} e
 */
const handleSubmit = (e) => {
    if (!isBusy() && !isRecording()) {
        return;
    }
    e.preventDefault();
    e.stopImmediatePropagation();
    holdOrAsk(e.submitter || e.target);
};

/**
 * Hold back a click or a form: while recording, ask first; while saving, wait.
 *
 * @param {HTMLElement} target
 */
const holdOrAsk = (target) => {
    if (isRecording()) {
        askToStop(target);
    } else {
        hold(target);
    }
};

/**
 * Ask whether to keep recording, or to stop recording and go on.
 *
 * @param {HTMLElement} target what was clicked (or the form that was submitted).
 */
const askToStop = async(target) => {
    if (!asking && await confirmStop()) {
        goOn(target);
    }
};

/**
 * Show the dialog that asks whether to stop recording.
 *
 * @return {Promise<boolean>} whether to stop.
 */
const confirmStop = async() => {
    asking = true;
    const modal = await ModalSaveCancel.create({
        title: getString('recordingleavetitle'),
        body: getString('recordingleave'),
        buttons: {
            save: getString('recordingleavestop'),
            cancel: getString('recordingleavekeep'),
        },
        removeOnClose: true,
        show: true,
    });
    let stopping = false;
    modal.getRoot().on(ModalEvents.save, () => {
        stopping = true;
    });
    return new Promise((resolve) => {
        modal.getRoot().on(ModalEvents.hidden, () => {
            asking = false;
            resolve(stopping);
        });
    });
};

/**
 * Stop recording, and go where the student meant to, once everything is saved.
 *
 * @param {HTMLElement} target
 */
const goOn = (target) => {
    stopRecordings();
    if (isBusy()) {
        hold(target);
    } else {
        // Nothing to save, e.g. the recording had already stopped and been saved.
        resume(target);
    }
};

/**
 * Make a click again, or submit a form again.
 *
 * @param {HTMLElement} target
 */
const resume = (target) => {
    if (target.tagName === 'FORM') {
        target.requestSubmit();
    } else {
        target.click();
    }
};

/**
 * Make the quiz form wait until saving has finished, when it is submitted
 * by calling its submit() method (e.g. when the quiz's time is up).
 */
const guardFormSubmit = () => {
    const form = document.getElementById('responseform');
    if (!form) {
        return;
    }
    form.submit = () => {
        if (!isBusy() && !isRecording()) {
            HTMLFormElement.prototype.submit.call(form);
            return;
        }
        forced = form;
        showOverlay();
        stopRecordings();
        setTimeout(submitForced, FORCED_WAIT);
        if (!isBusy()) {
            // Nothing needed saving after all.
            submitForced();
        }
    };
};

/**
 * Submit the form that was waiting, whether or not saving succeeded.
 */
const submitForced = () => {
    if (!forced) {
        return;
    }
    const form = forced;
    forced = null;
    leaving = true;
    HTMLFormElement.prototype.submit.call(form);
};

/**
 * Remember what was clicked, and cover the page until saving has finished.
 *
 * @param {HTMLElement} target
 */
const hold = (target) => {
    held = target;
    showOverlay();
};

/**
 * Cover the page with a layer that says it is saving.
 */
const showOverlay = () => {
    if (overlay) {
        return;
    }
    overlay = document.createElement('div');
    overlay.className = 'qtype_speakup-upload-overlay';
    overlay.setAttribute('role', 'alert');
    overlay.setAttribute('aria-busy', 'true');
    const box = document.createElement('div');
    box.className = 'qtype_speakup-upload-overlay-box';
    const spinner = document.createElement('div');
    spinner.className = 'spinner-border text-primary';
    spinner.setAttribute('aria-hidden', 'true');
    const text = document.createElement('div');
    text.className = 'mt-2';
    text.textContent = getString('uploadwait');
    box.append(spinner, text);
    overlay.append(box);
    document.body.append(overlay);
    if (window.parent !== window) {
        showInFrame(box);
    }
};

/**
 * Put the box of the layer where the student can see it, in a frame. In the
 * Moodle app, a frame is as high as its content, and the app scrolls it, so
 * the middle of the frame may be off the screen.
 *
 * @param {HTMLElement} box
 */
const showInFrame = (box) => {
    // Only the browser knows which part of the frame is on the screen. This tells us once.
    const observer = new IntersectionObserver(([entry]) => {
        observer.disconnect();
        const {top, height} = entry.intersectionRect;
        if (height) {
            box.parentElement.style.alignItems = 'flex-start';
            box.style.marginTop = Math.max(0, top + (height - box.offsetHeight) / 2) + 'px';
        }
    });
    observer.observe(document.documentElement);
};

/**
 * Remove the layer.
 */
const hideOverlay = () => {
    if (overlay) {
        overlay.remove();
        overlay = null;
    }
};

/**
 * Get a string from this plugin's language pack.
 *
 * @param {string} name
 * @return {string}
 */
const getString = (name) => M.util.get_string(name, 'qtype_speakup');
