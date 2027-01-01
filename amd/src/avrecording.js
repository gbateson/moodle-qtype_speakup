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
//

/**
 * JavaScript to do the recording work.
 *
 * Based on qtype_recordrtc (The Open University, GPL v3+), which in turn
 * credits atto_recordrtc as its original inspiration. Renamed and lightly
 * adapted for qtype_speakup, which currently has a single widget per
 * question rather than several, but otherwise reuses this largely as-is.
 *
 * This script uses some third-party JavaScript and loading that within Moodle/ES6
 * requires some contortions. The main classes here are:
 *
 * * Recorder - represents one recording widget. This works in a way that is
 *   not particularly specific to this question type.
 * * RecordRtcQuestion - represents one question, which may contain several recorders.
 *   It deals with the interaction between the recorders and the question.
 *
 * @module    qtype_speakup/avrecording
 * @copyright 2019 The Open University (original qtype_recordrtc implementation)
 * @copyright 2026 Gordon Bateson and contributors (qtype_speakup adaptation)
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Log from 'core/log';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getToken, getUploadRequest, isUploadError, tokenFileUrl} from 'qtype_speakup/draftfiles';
import {begin as beginUpload, end as endUpload, beginRecording, endRecording, makeId} from 'qtype_speakup/uploadguard';

/**
 * Verify that the question type can work. If not, show a warning.
 *
 * @return {string} 'ok' if it looks OK, else 'nowebrtc' or 'nothttps' if there is a problem.
 */
function checkCanWork() {
    // Browsers only offer the microphone and camera on secure pages
    // (https, or localhost), unless they are set up to allow it elsewhere,
    // e.g. for automated tests.
    if (!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder)) {
        return (window.isSecureContext === false) ? 'nothttps' : 'nowebrtc';
    }
    return 'ok';
}

/** @var {AudioContext|null} the page's audio context, for the silence detectors. */
let audioContext = null;

/**
 * Get the page's audio context, for listening for silence, and let it run.
 *
 * Browsers only let an audio context run once the page has been clicked,
 * and some (e.g. Firefox) only if it is created or resumed during a click or
 * key press. Recording may start later, e.g. when the prompt finishes, so
 * the context is resumed on the student's clicks and key presses (see
 * watchForGestures()), and kept for every recording on the page.
 *
 * @return {AudioContext|null} null if the browser has no Web Audio.
 */
const getAudioContext = () => {
    if (!audioContext) {
        const AudioContextApi = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextApi) {
            return null;
        }
        audioContext = new AudioContextApi();
    }
    if (audioContext.state === 'suspended') {
        audioContext.resume().catch(() => {
            // Not allowed yet: the next click or key press tries again.
        });
    }
    return audioContext;
};

/** @var {boolean} whether watchForGestures() has added its listeners. */
let watchingGestures = false;

/**
 * Resume the audio context on each click and key press on the page, until
 * it is running.
 */
const watchForGestures = () => {
    if (watchingGestures) {
        return;
    }
    watchingGestures = true;
    const unlock = () => {
        const context = getAudioContext();
        if (!context || context.state === 'running') {
            document.removeEventListener('pointerdown', unlock, true);
            document.removeEventListener('keydown', unlock, true);
        }
    };
    document.addEventListener('pointerdown', unlock, true);
    document.addEventListener('keydown', unlock, true);
};

/**
 * Object for actually doing the recording.
 *
 * The recorder can be in one of several states, which is stored in a data-state
 * attribute on the outer span (widget). The states are:
 *
 *  - new:       there is no recording yet. Button shows 'Start recording' (audio) or 'Start camera' (video).
 *  - starting:  (video only) camera has started, but we are not recording yet. Button show 'Start recording'.
 *  - recording: Media is being recorded. Pause button visible if allowed. Main button shows 'Stop'. Countdown displayed.
 *  - paused:    If pause was pressed. Media recording paused, but resumable. Pause button changed to say 'resume'.
 *  - saving:    Media being uploaded. Progress indication shown. Pause button hidden if was visible.
 *  - recorded:  Recording and upload complete. The button then shows 'Record again'.
 *
 * @param {HTMLElement} widget the DOM node that is the top level of the whole recorder.
 * @param {(AudioSettings|VideoSettings)} mediaSettings information about the media type.
 * @param {Object} owner the object we are doing the recording for. Must provide three callback functions
 *                       showAlert notifyRecordingComplete notifyButtonStatesChanged.
 * @param {Object} uploadInfo object with fields uploadRepositoryId, draftItemId, contextId and maxUploadSize.
 * @constructor
 */
function Recorder(widget, mediaSettings, owner, uploadInfo) {
    /**
     * @type {Recorder} reference to this recorder, for use in event handlers.
     */
    const recorder = this;

    /**
     * @type {string} this recorder's id in qtype_speakup/uploadguard.
     */
    const uploadGuardId = makeId('recording');

    /**
     * @type {MediaStream} during recording, the stream of incoming media.
     */
    let mediaStream = null;

    /**
     * @type {MediaRecorder} the recorder that is capturing stream.
     */
    let mediaRecorder = null;

    /**
     * @type {Blob[]} the chunks of data that have been captured so far during the current recording.
     */
    let chunks = [];

    /**
     * @type {number} number of bytes recorded so far, so we can auto-stop
     * before hitting Moodle's file-size limit.
     */
    let bytesRecordedSoFar = 0;

    /**
     * @type {number} when paused, the time left in milliseconds, so we can auto-stop at the time limit.
     */
    let timeRemaining = 0;

    /**
     * @type {number} while recording, the time we reach the time-limit, so we can auto-stop then.
     * This is milliseconds since Unix epoch, so comparable with Date.now().
     */
    let stopTime = 0;

    /**
     * @type {number} intervalID returned by setInterval() while the timer is running.
     */
    let countdownTicker = 0;

    /**
     * @type {object} The progress bar animation object.
     */
    let progressBarAnimation;

    /**
     * @type {Object|null} while recording, the silence detector (see
     * startSilenceDetection()), if the question stops recording after a
     * silence.
     */
    let silenceDetector = null;

    const button = widget.querySelector('button.qtype_speakup-main-button');
    const pauseButton = widget.querySelector('.qtype_speakup-pause-button button');
    const controlRow = widget.querySelector('.qtype_speakup-control-row');
    const mediaElement = widget.querySelector('.qtype_speakup-media-player ' +
        (mediaSettings.name === 'screen' ? 'video' : mediaSettings.name));
    const noMediaPlaceholder = widget.querySelector('.qtype_speakup-no-recording-placeholder');
    const timeDisplay = widget.querySelector('.qtype_speakup-time-left');
    const progressBar = widget.querySelector('.qtype_speakup-time-left .qtype_speakup-timer-front');
    const backTimeEnd = widget.querySelector('.qtype_speakup-time-left .qtype_speakup-timer-back span.timer-end');
    const backtimeStart = widget.querySelector('.qtype_speakup-time-left .qtype_speakup-timer-back span.timer-start');
    const frontTimeEnd = widget.querySelector('.qtype_speakup-time-left .qtype_speakup-timer-front span.timer-end');
    const fronttimeStart = widget.querySelector('.qtype_speakup-time-left .qtype_speakup-timer-front span.timer-start');

    widget.addEventListener('click', handleButtonClick);
    this.uploadMediaToServer = uploadMediaToServer; // Make this method available.

    // The silence detector needs an audio context that browsers let run,
    // which they only do once the page has been clicked (see getAudioContext()).
    if (parseFloat(uploadInfo.silenceStop || 0) > 0) {
        watchForGestures();
    }

    /**
     * Handles clicks on the start/stop and pause buttons.
     *
     * @param {Event} e
     */
    function handleButtonClick(e) {
        const clickedButton = e.target.closest('button');
        if (!clickedButton || clickedButton.classList.contains('close')) {
            return; // It's not actually a button click or clicking a button to close the alert message.
        }
        e.preventDefault();
        switch (widget.dataset.state) {
            case 'new':
            case 'recorded':
                startRecording();
                break;
            case 'starting':
                startSaving();
                break;
            case 'recording':
                if (clickedButton === pauseButton) {
                    pause();
                } else {
                    stopRecording();
                }
                break;
            case 'paused':
                if (clickedButton === pauseButton) {
                    resume();
                } else {
                    stopRecording();
                }
                break;
        }
    }

    /**
     * Start recording (because the button was clicked).
     */
    function startRecording() {

        // Hide error message.
        const errorMessage = widget.querySelector('.alert.alert-block');
        if (errorMessage) {
            errorMessage.remove();
        }

        const videoElement = widget.querySelector('video');
        if (videoElement && videoElement.classList.contains('d-none')) {
            videoElement.classList.remove('d-none');
        }

        // Reset timer label.
        setLabelForTimer(0, parseInt(widget.dataset.maxRecordingDuration));

        if (mediaSettings.name === 'audio') {
            mediaElement.parentElement.classList.add('hide');
            noMediaPlaceholder.classList.add('hide');
            timeDisplay.classList.remove('hide');

        } else {
            mediaElement.parentElement.classList.remove('hide');
            noMediaPlaceholder.classList.add('hide');
        }
        pauseButton?.parentElement.classList.remove('hide');

        // Change look of recording button.
        button.classList.remove('btn-outline-danger');
        button.classList.add('btn-danger');

        // Disable other question buttons when current widget stared recording.
        disableAllButtons();

        // Empty the array containing the previously recorded chunks.
        chunks = [];
        bytesRecordedSoFar = 0;

        // Normal case.
        if (mediaSettings.name !== 'screen') {
            navigator.mediaDevices.getUserMedia(mediaSettings.mediaConstraints)
                .then(handleCaptureStarting)
                .catch(handleCaptureFailed);
            return;
        }

        // Screen recording requires both audio and the screen, and we need to get them both together.
        const audioPromise = navigator.mediaDevices.getUserMedia({audio: true});
        const screenPromise = navigator.mediaDevices.getDisplayMedia(mediaSettings.mediaConstraints);

        // If the audioPromise is "rejected" (indicating that the user does not want to share their voice),
        // we will proceed to record their screen without audio.
        // Therefore, we will use Promise.allSettled instead of Promise.all.
        Promise.allSettled([audioPromise, screenPromise])
            .then(combineAudioAndScreenRecording)
            .catch(() => {
                return false;
            }
        );
    }

    /**
     * For starting screen recording, once we have both audio and video, combine them.
     *
     * @param {Object[]} results from the above Promise.allSettled call.
     */
    function combineAudioAndScreenRecording(results) {
        const [audioData, screenData] = results;

        if (screenData.status !== 'fulfilled') {
            // If the user does not grant screen permission show warning popup.
            handleCaptureFailed(screenData.reason);
            return;
        }
        const screenStream = screenData.value;

        // Prepare to handle if the user clicks the browser's "Stop Sharing Screen" button.
        screenStream.getVideoTracks()[0].addEventListener('ended', handleStopSharing);

        // Handle microphone.
        if (audioData.status !== 'fulfilled') {
            // We could not get audio. In this case, we just continue without audio,
            // but put the message in the console in case we need to debug.
            Log.debug("Could not capture audio. Continuing without. Reason: " + audioData.reason);
            handleCaptureStarting(screenStream);
            return;
        }
        const audioStream = audioData.value;

        // Merge the video track from the media stream with the audio track from the microphone stream
        // and stop any unnecessary tracks to ensure that the recorded video has microphone sound.
        const composedStream = new MediaStream();
        screenStream.getTracks().forEach(function(track) {
            if (track.kind === 'video') {
                composedStream.addTrack(track);
            } else {
                track.stop();
            }
        });
        audioStream.getAudioTracks().forEach(function(micTrack) {
            composedStream.addTrack(micTrack);
        });

        handleCaptureStarting(composedStream);
    }

    /**
     * Callback once getUserMedia has permission from the user to access the recording devices.
     *
     * @param {MediaStream} stream the stream to record.
     */
    function handleCaptureStarting(stream) {
        mediaStream = stream;

        // Setup the UI for during recording.
        mediaElement.srcObject = stream;
        mediaElement.muted = true;
        switch (mediaSettings.name) {
            case 'audio':
                startSaving();
                button.disabled = false;
                button.focus();
                break;

            case 'video':
                mediaElement.play();
                mediaElement.controls = false;

                widget.dataset.state = 'starting';
                setButtonLabel('startrecording');
                button.disabled = false;
                button.focus();
                widget.querySelector('.qtype_speakup-stop-button').disabled = false;
                break;

            case 'screen':
                mediaElement.play();
                mediaElement.controls = false;
                startSaving();
                widget.querySelector('.qtype_speakup-stop-button').disabled = false;
                break;
        }

        // Make button clickable again, to allow starting/stopping recording.
        if (pauseButton) {
            pauseButton.disabled = false;
        }
    }

    /**
     * For recording types which show the media during recording,
     * this starts the loop-back display, but does not start recording it yet.
     */
    function startSaving() {
        // Initialize MediaRecorder events and start recording.
        mediaRecorder = new MediaRecorder(mediaStream, getRecordingOptions());

        mediaRecorder.ondataavailable = handleDataAvailable;
        mediaRecorder.onpause = handleDataAvailable;
        mediaRecorder.onstop = handleRecordingHasStopped;
        mediaRecorder.start(1000); // Capture in one-second chunks. Firefox requires that.

        widget.dataset.state = 'recording';
        // Until recording stops, leaving the page asks first, since it
        // would lose the recording (see qtype_speakup/uploadguard).
        beginRecording(uploadGuardId, () => {
            if (widget.dataset.state === 'recording' || widget.dataset.state === 'paused') {
                stopRecording();
            }
        });
        startSilenceDetection();
        // Initialize and start the animation.
        initProgressBarAnimation();
        progressBarAnimation.play();
        setButtonLabel('stoprecording');
        startCountdownTimer();
        if (isVideoRecording()) {
            button.parentElement.classList.add('hide');
            controlRow.classList.remove('hide');
            controlRow.classList.add('d-flex');
            timeDisplay.classList.remove('hide');
        }
    }

    /**
     * Callback that is called by the user clicking Stop screen sharing on the browser.
     */
    function handleStopSharing() {
        if (widget.dataset.state === 'starting') {
            widget.dataset.state = 'new';
            mediaElement.parentElement.classList.add('hide');
            noMediaPlaceholder.classList.remove('hide');
            setButtonLabel('startsharescreen');
            button.blur();
        } else {
            const controlEl = widget.querySelector('.qtype_speakup-control-row');
            if (!controlEl.classList.contains('hide')) {
                controlEl.querySelector('.qtype_speakup-stop-button').click();
            }
        }
        enableAllButtons();
    }

    /**
     * Function to initialise progress bar animation.
     */
    function initProgressBarAnimation() {
        progressBarAnimation = progressBar.animate([
            {clipPath: 'inset(0 0 0 0%)'},
            {clipPath: 'inset(0 0 0 100%)'},
        ], {
            duration: widget.dataset.maxRecordingDuration * 1000,
            fill: 'forwards',
            delay: 0,
        });
    }

    /**
     * Callback that is called by the media system for each Chunk of data.
     *
     * @param {BlobEvent} event
     */
    function handleDataAvailable(event) {
        if (!event.data) {
            return; // It seems this can happen around pausing.
        }

        // Check there is space to store the next chunk, and if not stop.
        bytesRecordedSoFar += event.data.size;
        if (uploadInfo.maxUploadSize >= 0 && bytesRecordedSoFar >= uploadInfo.maxUploadSize) {

            // Extra check to avoid alerting twice.
            if (!localStorage.getItem('alerted')) {
                localStorage.setItem('alerted', 'true');
                stopRecording();
                owner.showAlert('nearingmaxsize');

            } else {
                localStorage.removeItem('alerted');
            }
        }

        // Store the next chunk of data.
        chunks.push(event.data);

        // Notify form-change-checker that there is now unsaved data.
        // But, don't do this in question preview where it is just annoying.
        if (typeof M.core_formchangechecker !== 'undefined' &&
            !window.location.pathname.endsWith('/question/bank/previewquestion/preview.php')) {
            M.core_formchangechecker.set_form_changed();
        }
    }

    /**
     * Pause recording.
     */
    function pause() {
        // Stop the count-down timer.
        stopCountdownTimer();
        setPauseButtonLabel('resume');
        mediaRecorder.pause();
        widget.dataset.state = 'paused';
        // Pause animate.
        toggleProgressbarState();
    }

    /**
     * Continue recording.
     */
    function resume() {
        // Stop the count-down timer.
        resumeCountdownTimer();
        widget.dataset.state = 'recording';
        setPauseButtonLabel('pause');
        mediaRecorder.resume();
        // Resume animate.
        toggleProgressbarState();
    }

    /**
     * Start recording (because the button was clicked or because we have reached a limit).
     */
    function stopRecording() {
        // Disable the button while things change.
        button.disabled = true;

        // From now until the recording is saved, students cannot leave the
        // page, which would lose it (see qtype_speakup/uploadguard).
        beginUpload(uploadGuardId);
        endRecording(uploadGuardId);

        stopSilenceDetection();

        // Stop the count-down timer.
        stopCountdownTimer();

        // Update the button.
        button.classList.remove('btn-danger');
        button.classList.add('btn-outline-danger');
        if (pauseButton) {
            setPauseButtonLabel('pause');
            pauseButton.parentElement.classList.add('hide');
        }

        // Stop animate.
        progressBarAnimation.cancel();

        // Ask the recording to stop.
        mediaRecorder.stop();

        // Also stop each individual MediaTrack.
        const tracks = mediaStream.getTracks();
        for (let i = 0; i < tracks.length; i++) {
            tracks[i].stop();
        }
    }

    /**
     * If the question stops recording after a silence (uploadInfo.silenceStop
     * seconds), watch the loudness of the microphone while recording, and
     * stop once it has been quiet for that long.
     *
     * Silence only counts after the student has started speaking, so that
     * they are not cut off while thinking what to say. Background noise
     * varies, so "silence" is anything not clearly louder than the quietest
     * moment heard so far. A pause (with the pause button) does not count.
     */
    function startSilenceDetection() {
        // Clear the message from an earlier recording, if any.
        widget.parentElement.querySelector('.qtype_speakup-silence-message')?.remove();

        const seconds = parseFloat(uploadInfo.silenceStop || 0);
        if (!(seconds > 0) || !mediaStream || !mediaStream.getAudioTracks().length) {
            return;
        }
        const context = getAudioContext();
        if (!context) {
            return;
        }
        const analyser = context.createAnalyser();
        analyser.fftSize = 2048;
        const source = context.createMediaStreamSource(mediaStream);
        source.connect(analyser);
        const samples = new Float32Array(analyser.fftSize);

        let noiseFloor = Infinity;
        let hasSpoken = false;
        let silentSince = null;
        const interval = setInterval(() => {
            if (widget.dataset.state !== 'recording') {
                silentSince = null; // Paused.
                return;
            }
            analyser.getFloatTimeDomainData(samples);
            let sum = 0;
            for (let i = 0; i < samples.length; i++) {
                sum += samples[i] * samples[i];
            }
            const level = Math.sqrt(sum / samples.length);
            noiseFloor = Math.min(noiseFloor, level);
            const threshold = Math.max(noiseFloor * 3, 0.01);
            if (level > threshold) {
                hasSpoken = true;
                silentSince = null;
            } else if (hasSpoken) {
                silentSince = silentSince || Date.now();
                if (Date.now() - silentSince >= seconds * 1000) {
                    stopRecording();
                    showSilenceMessage(seconds);
                }
            }
        }, 100);
        silenceDetector = {source: source, interval: interval};
    }

    /**
     * Stop watching for silence.
     */
    function stopSilenceDetection() {
        if (silenceDetector) {
            clearInterval(silenceDetector.interval);
            // The audio context is shared, and kept for the next recording.
            silenceDetector.source.disconnect();
            silenceDetector = null;
        }
    }

    /**
     * Tell the student that recording stopped after a silence.
     *
     * @param {number} seconds
     */
    function showSilenceMessage(seconds) {
        let message = widget.parentElement.querySelector('.qtype_speakup-silence-message');
        if (!message) {
            message = document.createElement('div');
            message.className = 'qtype_speakup-silence-message small text-muted mt-1';
            message.setAttribute('role', 'status');
            widget.after(message);
        }
        message.textContent = M.util.get_string('silencestopped', 'qtype_speakup', seconds);
    }

    /**
     * Callback that is called by the media system once recording has finished.
     */
    function handleRecordingHasStopped() {
        if (widget.dataset.state === 'new') {
            // This can happens if an error occurs when recording is starting. Do nothing.
            endRecording(uploadGuardId);
            endUpload(uploadGuardId, false);
            return;
        }

        const blob = new Blob(chunks, {type: mediaRecorder.mimeType});
        // Make blob seekable.
        makeBlobSeekable(blob).then(newBlob => {
            // Set source of the media player.
            mediaElement.srcObject = null;
            mediaElement.src = URL.createObjectURL(newBlob);

            // Show audio player with controls enabled, and unmute.
            mediaElement.muted = false;
            mediaElement.controls = true;
            mediaElement.parentElement.classList.remove('hide');
            noMediaPlaceholder.classList.add('hide');
            mediaElement.focus();

            if (mediaSettings.name === 'audio') {
                timeDisplay.classList.add('hide');

            } else {
                button.parentElement.classList.remove('hide');
                controlRow.classList.add('hide');
                controlRow.classList.remove('d-flex');
            }

            // Ensure the button while things change.
            button.disabled = true;
            button.classList.remove('btn-danger');
            button.classList.add('btn-outline-danger');
            widget.dataset.state = 'recorded';

            if (chunks.length > 0) {
                owner.notifyRecordingComplete(recorder);
            } else {
                endUpload(uploadGuardId, false);
            }
            return true;
        }).catch(() => {
            endUpload(uploadGuardId, false);
            return false;
        });
    }

    /**
     * From the given blob, use EBML library to make it seekable.
     *
     * @param {Blob} originalBlob The recorded blob that need to be adjusted.
     * @returns {Promise} The seekable blob promise.
     */
    async function makeBlobSeekable(originalBlob) {
        const ebml = await getEBMLJs();
        return new Promise((resolve) => {
            if (!isVideoRecording()) {
                // We only make changes with video recording.
                resolve(originalBlob);
                return;
            }
            const reader = new ebml.Reader();
            const decoder = new ebml.Decoder();
            const tools = ebml.tools;
            const fileReader = new FileReader();
            fileReader.onload = function() {
                try {
                    // Try to decode.
                    const ebmlElms = decoder.decode(this.result);
                    ebmlElms.forEach(function(element) {
                        reader.read(element);
                    });
                    reader.stop();
                    // Make seekable.
                    const refinedMetadataBuf = tools.makeMetadataSeekable(reader.metadatas, reader.duration, reader.cues);
                    const body = this.result.slice(reader.metadataSize);
                    const seekableBlob = new Blob([refinedMetadataBuf, body], {type: mediaRecorder.mimeType});
                    resolve(seekableBlob);
                } catch (e) {
                    // The browser can not make video seekable.
                    resolve(originalBlob);
                }
            };
            // Read blob.
            fileReader.readAsArrayBuffer(originalBlob);
        });
    }

    /**
     * Helper to get the ebml library.
     *
     * @returns {Promise<*>} access to the ebml library.
     */
    async function getEBMLJs() {
        return await import(M.cfg.wwwroot + '/question/type/speakup/js/ebml/EBML.min.js');
    }

    /**
     * Function that handles errors from the recorder.
     *
     * @param {DOMException} error
     */
    function handleCaptureFailed(error) {
        Log.debug('Audio/video/screen question: error received');
        Log.debug(error);

        setPlaceholderMessage('recordingfailed');
        setButtonLabel('recordagainx');
        button.classList.remove('btn-danger');
        button.classList.add('btn-outline-danger');
        widget.dataset.state = 'new';
        // Hide time display.
        timeDisplay.classList.add('hide');

        if (mediaRecorder && mediaRecorder.state !== 'inactive') {
            mediaRecorder.stop();
        }

        // Changes 'CertainError' -> 'gumcertain' to match language string names.
        const stringName = 'gum' + error.name.replace('Error', '').toLowerCase();

        owner.showAlert(stringName);
        enableAllButtons();
        endUpload(uploadGuardId, false);
    }

    /**
     * Start the countdown timer.
     */
    function startCountdownTimer() {
        timeRemaining = widget.dataset.maxRecordingDuration * 1000;
        resumeCountdownTimer();
        updateTimerDisplay();
    }

    /**
     * Stop the countdown timer.
     */
    function stopCountdownTimer() {
        timeRemaining = stopTime - Date.now();
        if (countdownTicker !== 0) {
            clearInterval(countdownTicker);
            countdownTicker = 0;
        }
    }

    /**
     * Start or resume the countdown timer.
     */
    function resumeCountdownTimer() {
        stopTime = Date.now() + timeRemaining;
        if (countdownTicker === 0) {
            countdownTicker = setInterval(updateTimerDisplay, 100);
        }
    }

    /**
     * Update the countdown timer, and stop recording if we have reached 0.
     */
    function updateTimerDisplay() {
        const millisecondsRemaining = stopTime - Date.now();
        const secondsRemaining = Math.round(millisecondsRemaining / 1000);
        const secondsStart = widget.dataset.maxRecordingDuration - secondsRemaining;
        // Set time label for elements.
        setLabelForTimer(secondsStart, secondsRemaining);
        if (millisecondsRemaining <= 0) {
            stopRecording();
        }
    }

    /**
     * Get time label for timer.
     *
     * @param {number} seconds The time in seconds.
     * @return {string} The label for timer. e.g. '00:00' or '10:00'.
     */
    function getTimeLabelForTimer(seconds) {
        const secs = seconds % 60;
        const mins = Math.round((seconds - secs) / 60);

        return M.util.get_string('timedisplay', 'qtype_speakup',
            {mins: pad(mins), secs: pad(secs)});
    }

    /**
     * Set time label for timer.
     * We need to update the labels for both the timer back(whose background color is white) and
     * timer front (with blue background) to create a text effect that contrasts with the background color.
     *
     * @param {Number} secondsStart The second start. e.g: With duration 1 minute
     * secondsStart will start from 0 and increase up to 60.
     * @param {Number} secondsRemaining The second remaining. e.g: With duration 1 minute
     * secondsRemaining will decrease from 60 to 0.
     */
    function setLabelForTimer(secondsStart, secondsRemaining) {
        // Set time label for timer back.
        backTimeEnd.innerText = getTimeLabelForTimer(secondsRemaining);
        backtimeStart.innerText = getTimeLabelForTimer(secondsStart);
        // Set time label for timer front.
        frontTimeEnd.innerText = getTimeLabelForTimer(secondsRemaining);
        fronttimeStart.innerText = getTimeLabelForTimer(secondsStart);
    }

    /**
     * Zero-pad a string to be at least two characters long.
     *
     * @param {number} val e.g. 1 or 10
     * @return {string} e.g. '01' or '10'.
     */
    function pad(val) {
        const valString = val + '';

        if (valString.length < 2) {
            return '0' + valString;
        } else {
            return '' + valString;
        }
    }

    /**
     * Trigger the upload of the recorded media back to Moodle.
     */
    async function uploadMediaToServer() {
        setButtonLabel('uploadpreparing');
        // In case the upload was not started by stopRecording().
        beginUpload(uploadGuardId);

        try {
            if (widget.dataset.convertToMp3) {
                const mp3DataBlob = await convertOggToMp3(mediaElement.src);
                mediaElement.src = URL.createObjectURL(mp3DataBlob);
                uploadBlobToRepository(mp3DataBlob, widget.dataset.recordingFilename.replace(/\.ogg$/, '.mp3'));
            } else {
                // First we need to get the media data from the media element.
                const oggDataBlob = await fetchOggData(mediaElement.src, 'blob');
                uploadBlobToRepository(oggDataBlob, widget.dataset.recordingFilename);
            }
        } catch (e) {
            handleUploadError();
        }
    }

    /**
     * Convert audio data to MP3.
     *
     * @param {string} sourceUrl URL from which to fetch the Ogg audio file to convert.
     * @returns {Promise<Blob>}
     */
    async function convertOggToMp3(sourceUrl) {
        const lamejs = await getLameJs();
        const oggData = await fetchOggData(sourceUrl, 'arraybuffer');
        const audioBuffer = await (new AudioContext()).decodeAudioData(oggData);
        const [left, right] = getRawAudioDataFromBuffer(audioBuffer);
        return await createMp3(lamejs, audioBuffer.numberOfChannels, audioBuffer.sampleRate, left, right);
    }

    /**
     * Helper to wrap loading the lamejs library.
     *
     * @returns {Promise<*>} access to the lamejs library.
     */
    async function getLameJs() {
        return await import(M.cfg.wwwroot + '/question/type/speakup/js/lamejs@1.2.1a-7-g582bbba/lame.min.js');
    }

    /**
     * Load Ogg data from a URL and return as an ArrayBuffer or a Blob.
     *
     * @param {string} sourceUrl URL from which to fetch the Ogg audio data.
     * @param {XMLHttpRequestResponseType} responseType 'arraybuffer' or 'blob'.
     * @returns {Promise<ArrayBuffer|Blob>} the audio data in the requested structure.
     */
    function fetchOggData(sourceUrl, responseType) {
        return new Promise((resolve) => {
            const fetchRequest = new XMLHttpRequest();
            fetchRequest.open('GET', sourceUrl);
            fetchRequest.responseType = responseType;
            fetchRequest.addEventListener('load', () => {
                resolve(fetchRequest.response);
            });
            fetchRequest.send();
        });
    }

    /**
     * Extract the raw sample data from an AudioBuffer.
     *
     * @param {AudioBuffer} audioIn an audio buffer, e.g. from a call to decodeAudioData.
     * @returns {Int16Array[]} for each audio channel, a Int16Array of the samples.
     */
    function getRawAudioDataFromBuffer(audioIn) {
        const channelData = [];

        for (let channel = 0; channel < audioIn.numberOfChannels; channel++) {
            const rawChannelData = audioIn.getChannelData(channel);
            channelData[channel] = new Int16Array(audioIn.length);
            for (let i = 0; i < audioIn.length; i++) {
                // This is not the normal code given for this conversion (which can be
                // found in git history) but this is 10x faster, and surely good enough.
                channelData[channel][i] = rawChannelData[i] * 0x7FFF;
            }
        }

        return channelData;
    }

    /**
     * Convert some audio data to MP3.
     *
     * @param {*} lamejs lamejs library from getLameJs().
     * @param {int} channels number of audio channels (1 or 2 supported).
     * @param {int} sampleRate sample rate of the audio to encode.
     * @param {Int16Array} left audio data for the left or only channel.
     * @param {Int16Array|null} right audio data for the right channel, if any.
     * @returns {Blob} representing an MP3 file.
     */
    async function createMp3(lamejs, channels, sampleRate, left, right = null) {
        const buffer = [];
        const mp3enc = new lamejs.Mp3Encoder(channels, sampleRate, mediaSettings.bitRate / 1000);
        let remaining = left.length;
        const samplesPerFrame = 1152;
        let mp3buf;

        await setPreparingPercent(0, left.length);
        for (let i = 0; remaining >= samplesPerFrame; i += samplesPerFrame) {
            if (channels === 1) {
                const mono = left.subarray(i, i + samplesPerFrame);
                mp3buf = mp3enc.encodeBuffer(mono);
            } else {
                const leftChunk = left.subarray(i, i + samplesPerFrame);
                const rightChunk = right.subarray(i, i + samplesPerFrame);
                mp3buf = mp3enc.encodeBuffer(leftChunk, rightChunk);
            }
            if (mp3buf.length > 0) {
                buffer.push(mp3buf);
            }
            remaining -= samplesPerFrame;
            if (i % (10 * samplesPerFrame) === 0) {
                await setPreparingPercent(i, left.length);
            }
        }
        const d = mp3enc.flush();
        if (d.length > 0) {
            buffer.push(new Int8Array(d));
        }
        await setPreparingPercent(left.length, left.length);

        return new Blob(buffer, {type: "audio/mp3"});
    }

    /**
     * Set the label on the upload button to a progress message including a percentage.
     *
     * @param {number} current number done so far.
     * @param {number} total number to do in total.
     */
    async function setPreparingPercent(current, total) {
        setButtonLabel('uploadpreparingpercent', Math.round(100 * current / total));
        // Next like is a hack to ensure the screen acutally updates.
        await new Promise(resolve => requestAnimationFrame(resolve));
    }

    /**
     * Upload the audio file to the Moodle draft file repository.
     *
     * @param {Blob} blob data to upload.
     * @param {string} recordingFilename the filename to use for the uplaod.
     */
    async function uploadBlobToRepository(blob, recordingFilename) {
        // In a browser, this uses the student's session. In the Moodle
        // app's frame, it uses the app's token (see qtype_speakup/draftfiles).
        let upload;
        try {
            upload = await getUploadRequest(blob, recordingFilename, uploadInfo);
        } catch (e) {
            handleUploadError();
            return;
        }
        const uploadRequest = new XMLHttpRequest();
        uploadRequest.addEventListener('readystatechange', handleUploadReadyStateChanged);
        uploadRequest.upload.addEventListener('progress', handleUploadProgress);
        uploadRequest.addEventListener('error', handleUploadError);
        uploadRequest.addEventListener('abort', handleUploadAbort);
        uploadRequest.open('POST', upload.url);
        uploadRequest.send(upload.formData);
    }

    /**
     * Callback for when the upload completes.
     * @param {ProgressEvent} e
     */
    function handleUploadReadyStateChanged(e) {
        const uploadRequest = e.target;
        if (uploadRequest.readyState !== 4) {
            return; // Not finished yet. We will get more of these events when it is.
        }

        let response = null;
        try {
            response = JSON.parse(uploadRequest.responseText);
        } catch (error) {
            response = null;
        }
        if (uploadRequest.status === 200 && isUploadError(response)) {
            handleUploadError(); // Moodle sends back errors with a 200 status code for some reason!
            return;
        }

        if (uploadRequest.status === 200) {
            // When request finished and successful.
            setButtonLabel('recordagainx');
            button.classList.remove('btn-outline-danger');
            enableAllButtons();
            // Tell anything that counts responses (see qtype_speakup/promptcontrol).
            widget.dispatchEvent(new CustomEvent('qtype_speakup:responsesaved', {bubbles: true}));
            endUpload(uploadGuardId, true);
        } else if (uploadRequest.status === 404) {
            setPlaceholderMessage('uploadfailed404');
            enableAllButtons();
            endUpload(uploadGuardId, false);
        } else {
            handleUploadError();
        }
    }

    /**
     * Callback for updating the upload progress.
     * @param {ProgressEvent} e
     */
    function handleUploadProgress(e) {
        setButtonLabel('uploadprogress', Math.round(e.loaded / e.total * 100) + '%');
    }

    /**
     * Callback for when the upload fails with an error.
     */
    function handleUploadError() {
        setPlaceholderMessage('uploadfailed');
        enableAllButtons();
        endUpload(uploadGuardId, false);
    }

    /**
     * Callback for when the upload fails with an error.
     */
    function handleUploadAbort() {
        setPlaceholderMessage('uploadaborted');
        enableAllButtons();
        endUpload(uploadGuardId, false);
    }

    /**
     * Change the label on the start/stop button.
     *
     * @param {string} langString
     * @param {string|null} [a] optional variable to populate placeholder with
     */
    function setButtonLabel(langString, a) {
        if (a === undefined) {
            // Seemingly unnecessary space inside the span is needed for screen-readers, and it must be a non-breaking space.
            a = '<span class="sr-only visually-hidden">&nbsp;' + widget.dataset.widgetName + '</span>';
        }
        button.innerHTML = M.util.get_string(langString, 'qtype_speakup', a);
    }

    /**
     * Change the label on the pause button.
     *
     * @param {string} langString
     */
    function setPauseButtonLabel(langString) {
        pauseButton.innerText = M.util.get_string(langString, 'qtype_speakup');
    }

    /**
     * Display a message in the upload progress area.
     *
     * @param {string} langString
     */
    function setPlaceholderMessage(langString) {
        noMediaPlaceholder.textContent = M.util.get_string(langString, 'qtype_speakup');
        mediaElement.parentElement.classList.add('hide');
        noMediaPlaceholder.classList.remove('hide');
    }

    /**
     * Select best options for the recording codec.
     *
     * @returns {Object}
     */
    function getRecordingOptions() {
        const options = {};

        // Get the relevant bit rates from settings.
        if (mediaSettings.name === 'audio') {
            options.audioBitsPerSecond = mediaSettings.bitRate;
        } else if (isVideoRecording()) {
            options.videoBitsPerSecond = mediaSettings.bitRate;
            options.videoWidth = mediaSettings.width;
            options.videoHeight = mediaSettings.height;

            // Go through our list of mimeTypes, and take the first one that will work.
            for (let i = 0; i < mediaSettings.mimeTypes.length; i++) {
                if (MediaRecorder.isTypeSupported(mediaSettings.mimeTypes[i])) {
                    options.mimeType = mediaSettings.mimeTypes[i];
                    break;
                }
            }
        }

        return options;
    }

    /**
     * Enable all buttons in the question.
     */
    function enableAllButtons() {
        disableOrEnableButtons(true);
        owner.notifyButtonStatesChanged();
    }

    /**
     * Disable all buttons in the question.
     */
    function disableAllButtons() {
        disableOrEnableButtons(false);
    }

    /**
     * Disables/enables other question buttons when current widget started recording/finished recording.
     *
     * @param {boolean} enabled true if the button should be enabled.
     */
    function disableOrEnableButtons(enabled = false) {
        // The buttons in every SpeakUp question on the page, and in this
        // recorder itself, which may not be in a question (e.g. the audio
        // prompt recorder on the question form).
        const areas = new Set(document.querySelectorAll('.que.speakup'));
        areas.add(widget);
        areas.forEach(area => {
            area.querySelectorAll('button, input[type=submit], input[type=button]').forEach(button => {
                button.disabled = !enabled;
            });
        });
    }

    /**
     * Pause/resume the progressbar state.
     */
    function toggleProgressbarState() {
        const animationState = progressBarAnimation.playState || 'running';
        if (animationState === 'running') {
            progressBarAnimation.pause();
        } else {
            progressBarAnimation.play();
        }
    }

    /**
     * Check if media setting is video or screen.
     */
    function isVideoRecording() {
        return mediaSettings.name === 'video' || mediaSettings.name === 'screen';
    }
}

/**
 * Object that controls the settings for recording audio.
 *
 * @param {string} bitRate desired audio bitrate.
 * @constructor
 */
function AudioSettings(bitRate) {
    this.name = 'audio';
    this.bitRate = parseInt(bitRate, 10);
    this.mediaConstraints = {
        audio: true
    };
    this.mimeTypes = [
        'audio/webm;codecs=opus',
        'audio/ogg;codecs=opus'
    ];
}

/**
 * Object that controls the settings for recording video.
 *
 * @param {string} bitRate desired video bitrate.
 * @param {string} width desired width.
 * @param {string} height desired height.
 * @constructor
 */
function VideoSettings(bitRate, width, height) {
    this.name = 'video';
    this.bitRate = parseInt(bitRate, 10);
    this.width = parseInt(width, 10);
    this.height = parseInt(height, 10);
    this.mediaConstraints = {
        audio: true,
        video: {
            width: {ideal: this.width},
            height: {ideal: this.height}
        }
    };
    this.mimeTypes = [
        'video/webm;codecs=vp9,opus',
        'video/webm;codecs=h264,opus',
        'video/webm;codecs=vp8,opus'
    ];
}

/**
 * Object that controls the settings for recording screen.
 *
 * @param {string} bitRate desired screen bitrate.
 * @param {string} width desired width.
 * @param {string} height desired height.
 * @constructor
 */
function ScreenSettings(bitRate, width, height) {
    this.name = 'screen';
    this.bitRate = parseInt(bitRate, 10);
    this.width = parseInt(width, 10);
    this.height = parseInt(height, 10);
    this.mediaConstraints = {
        audio: true,
        systemAudio: 'exclude',
        video: {
            displaySurface: 'monitor',
            frameRate: {ideal: 24},
            // Currently, Safari does not support ideal constraints for width and height with screen sharing feature.
            // It may be supported in version 16.4.
            width: {max: this.width},
            height: {max: this.height},
        }
    };

    // We use vp8 as the default codec. If it is not supported, we will switch to another codec.
    this.mimeTypes = [
        'video/webm;codecs=vp8,opus',
        'video/webm;codecs=vp9,opus',
        'video/webm;codecs=h264,opus',
    ];
}

/**
 * Represents one record audio or video question.
 *
 * @param {string} questionId id of the outer question div.
 * @param {Object} settings like audio bit rate.
 * @constructor
 */
function RecordRtcQuestion(questionId, settings) {
    const questionDiv = document.getElementById(questionId);

    // Check if the RTC API can work here.
    const result = checkCanWork();
    if (result === 'nothttps') {
        questionDiv.querySelector('.https-warning').classList.remove('hide');
        return;
    } else if (result === 'nowebrtc') {
        questionDiv.querySelector('.no-webrtc-warning').classList.remove('hide');
        return;
    }

    // Make the callback functions available.
    this.showAlert = showAlert;
    this.notifyRecordingComplete = notifyRecordingComplete;
    this.notifyButtonStatesChanged = setSubmitButtonState;
    const thisQuestion = this;

    // We may have more than one widget in a question.
    questionDiv.querySelectorAll('.qtype_speakup-audio-widget, .qtype_speakup-video-widget, .qtype_speakup-screen-widget')
        .forEach(function(widget) {
            // Get the appropriate options.
            let typeInfo;
            switch (widget.dataset.mediaType) {
                case 'audio':
                    typeInfo = new AudioSettings(settings.audioBitRate);
                    break;
                case 'screen':
                    typeInfo = new ScreenSettings(settings.screenBitRate, settings.screenWidth, settings.screenHeight);
                    break;
                default:
                    typeInfo = new VideoSettings(settings.videoBitRate, settings.videoWidth, settings.videoHeight);
                    break;
            }

            // Create the recorder.
            new Recorder(widget, typeInfo, thisQuestion, settings);
            return 'Not used';
        });
    setSubmitButtonState();

    /**
     * Set the state of the question's submit button.
     *
     * If any recorder does not yet have a recording, then disable the button.
     * Otherwise, enable it.
     */
    function setSubmitButtonState() {
        let anyRecorded = false;
        questionDiv.querySelectorAll('.qtype_speakup-audio-widget, .qtype_speakup-video-widget, .qtype_speakup-screen-widget')
            .forEach(function(widget) {
                if (widget.dataset.state === 'recorded') {
                    anyRecorded = true;
                }
            });

        // Before 4.2, the submitButton is a input tag.
        // After 4.2, the submitButton is a button tag.
        // So we are using class and submit attribute as a selector.
        const submitButton = questionDiv.querySelector('.im-controls .submit[type=submit]');
        if (submitButton) {
            submitButton.disabled = !anyRecorded;
        }
    }

    /**
     * Callback called when the recording is completed.
     *
     * @param {Recorder} recorder the recorder.
     */
    function notifyRecordingComplete(recorder) {
        recorder.uploadMediaToServer();
    }
}

/**
 * Show a modal alert.
 *
 * @param {string} subject Subject is the content of the alert (which error the alert is for).
 * @return {Promise}
 */
function showAlert(subject) {
    return Notification.alert(
        M.util.get_string(subject + '_title', 'qtype_speakup'),
        M.util.get_string(subject, 'qtype_speakup')
    );
}

/**
 * Set up one audio recorder widget outside a question attempt, e.g. the
 * audio prompt on the question form (see qtype_speakup/audioprompt).
 *
 * @param {HTMLElement} widget the .qtype_speakup-audio-widget element.
 * @param {Object} settings with audioBitRate, and the upload information:
 *      uploadRepositoryId, contextId, draftItemId and maxUploadSize.
 * @param {Object} [callbacks] optional functions: beforeUpload (awaited
 *      before the recording is uploaded, e.g. to remove an earlier file),
 *      and onButtonStatesChanged (called when the buttons are re-enabled,
 *      e.g. after an upload).
 * @return {Recorder|null} the recorder, or null if this browser can't record.
 */
function initRecorder(widget, settings, callbacks = {}) {
    if (checkCanWork() !== 'ok') {
        const button = widget.querySelector('button.qtype_speakup-main-button');
        if (button) {
            button.disabled = true;
        }
        return null;
    }
    const owner = {
        showAlert: showAlert,
        notifyRecordingComplete: async function(recorder) {
            if (callbacks.beforeUpload) {
                try {
                    await callbacks.beforeUpload();
                } catch (e) {
                    // Upload the recording anyway, rather than leave the
                    // recorder waiting for ever.
                    window.console.error(e);
                }
            }
            recorder.uploadMediaToServer();
        },
        notifyButtonStatesChanged: function() {
            if (callbacks.onButtonStatesChanged) {
                callbacks.onButtonStatesChanged();
            }
        },
    };
    return new Recorder(widget, new AudioSettings(settings.audioBitRate), owner, settings);
}

/**
 * Setup video playback, catching errors if the device can't playback this format.
 *
 * @param {string} questionId id of the outer question div.
 */
function addPlaybackErrorHandlingToVideoElements(questionId) {
    const questionDiv = document.getElementById(questionId);
    // Retrieve all video and screen widgets.
    const mediaElements = questionDiv.querySelectorAll('.qtype_speakup-screen-widget, .qtype_speakup-video-widget');

    // We only need to do some if any have a recording.
    if (!Array.prototype.some.call(mediaElements, media => (media.querySelector('video:not([data-source=""])') !== null))) {
        return;
    }

    // Load the template once, before we use the hTML.
    // In the app's frame, the video needs the app's token.
    getToken().then(() => Templates.renderForPromise('core/notification_error', {
            closebutton: true,
            announce: true,
            message: questionDiv.querySelector(
                '.qtype_speakup-video-widget, .qtype_speakup-screen-widget').dataset.errorMessage,
        }
    )).then(({html}) => {
        // Loop through the mediaElements list.
        mediaElements.forEach(widget => {
            const videoElement = widget.querySelector('video');

            // Just handle the case when the video has been recorded.
            if (videoElement.dataset.source === '') {
                return;
            }

            const buttonElement = widget.querySelector('button.qtype_speakup-main-button[disabled]');

            const sourceElement = document.createElement('source');
            sourceElement.addEventListener('error', () => {
                // Append error template into element.
                Templates.appendNodeContents(widget.querySelector('.qtype_speakup-media-player'), html, '');
                if (buttonElement) {
                    buttonElement.disabled = false;
                }
            });

            videoElement.addEventListener('loadeddata', () => {
                // Show video element.
                videoElement.classList.remove('d-none');
                if (buttonElement) {
                    buttonElement.disabled = false;
                }
            });

            sourceElement.setAttribute('src', tokenFileUrl(videoElement.dataset.source));
            videoElement.appendChild(sourceElement);
        });
        return true;
    }).catch((error) => {
        Log.debug("Could not load error template");
        Log.debug(error);
    });
}

/**
 * Initialise a record audio or video question.
 *
 * @param {string} questionId id of the outer question div.
 * @param {Object} settings like audio bit rate.
 */
function init(questionId, settings) {
    M.util.js_pending('init-' + questionId);
    new RecordRtcQuestion(questionId, settings);
    M.util.js_complete('init-' + questionId);
}

export {
    init,
    initRecorder,
    addPlaybackErrorHandlingToVideoElements
};
