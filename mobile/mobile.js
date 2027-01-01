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
 * SpeakUp questions in the Moodle app (see classes/output/mobile.php).
 *
 * The app gets the question's HTML from the site. This shows its question
 * text. When the question is being attempted, the response (the recorder or
 * uploader, and the audio prompt) is shown in a frame, from respond.php on
 * the site, so that it works just as it does in a browser. The frame uses
 * the same draft file area as the response, so the files are where the quiz
 * expects them, and it sends the response's other values (e.g. how many
 * times the prompt was played) back here, to the hidden fields that the app
 * sends with the quiz.
 *
 * Phones may not keep cookies in frames, so the frame has no session: it is
 * opened with a single-use key from the site, and when it is ready, it is
 * sent the app's web service token, which it uses for files. The token is
 * only sent to the site's own address.
 *
 * The frame also says whether it is recording or saving. Before the app
 * sends the quiz's answers (e.g. when "Next" is tapped), it checks: if the
 * student is recording, they are asked whether to keep recording, or to
 * stop and go on; when they go on, or the quiz's time is up, the frame is
 * asked to stop and save, and its final values are sent with the answers.
 *
 * When the question is reviewed, the site's HTML is shown as it is.
 *
 * This file is plain JavaScript, run by the app, not an AMD module.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

var that = this;

/** The seconds to wait before each check of an assessment; the last one is repeated. */
var CHECK_DELAYS = [10, 15, 20, 30, 45, 60];

/** Stop checking an assessment after this many minutes. */
var CHECK_MINUTES = 15;

/**
 * While a response is waiting to be assessed in the background, check now
 * and then whether it has been (as amd/src/assessmentstatus.js does on the
 * site). When it has, say that the grade and feedback are ready, and
 * refresh the review page, as pulling it down does, so that they appear.
 *
 * @param {Object} question
 * @param {number} questionattemptid
 */
function checkAssessment(question, questionattemptid) {
    var site = that.CoreSitesProvider.getCurrentSite();
    var stop = Date.now() + CHECK_MINUTES * 60 * 1000;
    var count = 0;
    var element = null;

    // The review page's own refresher: firing its event makes the page
    // clear its cached data and load it again.
    var getRefresher = function() {
        var page = element ? element.closest('.ion-page') : null;
        return page ? page.querySelector('ion-refresher') : null;
    };

    var check = function() {
        // Stop if the page has been left.
        element = element || document.querySelector('[data-qtype-speakup-pending="' + questionattemptid + '"]');
        if (element && !document.body.contains(element)) {
            return;
        }
        site.read('qtype_speakup_get_assessment_status', {questionattemptid: questionattemptid},
                {getFromCache: false, saveToCache: false}).then(function(result) {
            if (result.status === 'pending') {
                wait();
                return result;
            }
            // Say so, in case the page cannot be refreshed. If it can, the
            // refreshed page shows the grade instead.
            question.speakupGradeReady = true;
            var refresher = getRefresher();
            if (refresher) {
                refresher.dispatchEvent(new CustomEvent('ionRefresh', {detail: refresher}));
            }
            return result;
        }).catch(function() {
            // E.g. no connection: stop checking.
        });
    };

    var wait = function() {
        if (Date.now() < stop) {
            setTimeout(check, CHECK_DELAYS[Math.min(count++, CHECK_DELAYS.length - 1)] * 1000);
        }
    };

    wait();
}

/** How long to wait for a frame to stop recording and save, in milliseconds. */
var STOP_WAIT = 30000;

/**
 * The state of each question's frame, by the start of its field names,
 * e.g. "q123:4_". Kept on the window, as this file is run more than once.
 *
 * @return {Object}
 */
function getFrames() {
    window.qtypeSpeakupFrames = window.qtypeSpeakupFrames || {};
    return window.qtypeSpeakupFrames;
}

/**
 * Get the state of a question's frame, if it is shown.
 *
 * @param {Object} question
 * @return {Object|null}
 */
function getFrame(question) {
    var prefix = '';
    if (question.speakupFields && question.speakupFields.length) {
        var name = question.speakupFields[0].name;
        prefix = name.substring(0, name.indexOf('_') + 1);
    } else {
        var match = String(question.html || '').match(/name="(q\d+:\d+_)recording"/);
        prefix = match ? match[1] : '';
    }
    var frame = prefix ? getFrames()[prefix] : null;
    if (!frame) {
        return null;
    }
    var iframe = document.getElementById(frame.frameid + '-iframe');
    return iframe && iframe.contentWindow ? frame : null;
}

/**
 * Whether the quiz's time is up. The app's timer then says so.
 *
 * @return {boolean}
 */
function isTimeUp() {
    return Array.prototype.some.call(document.querySelectorAll('.core-timesup'), function(element) {
        return element.offsetParent !== null;
    });
}

/**
 * Ask whether to stop recording and go on. If the student would rather keep
 * recording, the promise is rejected, with the app's "canceled" error, so
 * the app stays on the page and says nothing.
 *
 * @return {Promise}
 */
function confirmStop() {
    var translate = that.TranslateService;
    var message = translate.instant('plugin.qtype_speakup.recordingleave');
    var header = translate.instant('plugin.qtype_speakup.recordingleavetitle');
    var okText = translate.instant('plugin.qtype_speakup.recordingleavestop');
    var cancelText = translate.instant('plugin.qtype_speakup.recordingleavekeep');
    if (that.CoreAlertsService && typeof that.CoreAlertsService.confirm === 'function') {
        // Moodle app 5.0 and later.
        return that.CoreAlertsService.confirm(message, {header: header, okText: okText, cancelText: cancelText});
    }
    if (that.CoreDomUtilsProvider && typeof that.CoreDomUtilsProvider.showConfirm === 'function') {
        return that.CoreDomUtilsProvider.showConfirm(message, header, okText, cancelText);
    }
    return Promise.resolve();
}

/**
 * Ask a frame to stop recording, and wait until it has saved.
 *
 * @param {Object} frame
 * @return {Promise} resolved with whether it was saved.
 */
function stopFrame(frame) {
    return new Promise(function(resolve) {
        var timer = setTimeout(function() {
            resolve(false);
        }, STOP_WAIT);
        frame.waiters.push(function(saved) {
            clearTimeout(timer);
            resolve(saved);
        });
        var iframe = document.getElementById(frame.frameid + '-iframe');
        iframe.contentWindow.postMessage({type: 'qtype_speakup_stop', prefix: frame.prefix}, frame.origin);
    });
}

var result = {
    /**
     * Before the quiz's answers are sent, make sure that nothing is being
     * recorded or saved, and add the response's latest values.
     *
     * @param {Object} question
     * @param {Object} answers the answers from the page, by field name.
     * @return {Promise|undefined}
     */
    prepareAnswers: function(question, answers) {
        var frame = getFrame(question);
        if (!frame) {
            return undefined;
        }
        var addFields = function() {
            Object.keys(frame.fields).forEach(function(name) {
                answers[name] = frame.fields[name];
            });
        };
        if (frame.state === 'idle') {
            addFields();
            return undefined;
        }
        var timeUp = isTimeUp();
        var asked = (frame.state === 'recording' && !timeUp) ? confirmStop() : Promise.resolve();
        return asked.then(function() {
            return stopFrame(frame);
        }).then(function(saved) {
            addFields();
            if (!saved && !timeUp) {
                throw new Error(that.TranslateService.instant('plugin.qtype_speakup.uploadfailed'));
            }
            return saved;
        });
    },

    componentInit: function() {
        var question = this.question;
        if (!question) {
            return that.CoreQuestionHelperProvider.showComponentError(that.onAbort);
        }

        var div = document.createElement('div');
        div.innerHTML = question.html;
        that.CoreQuestionHelperProvider.replaceCorrectnessClasses(div);
        that.CoreQuestionHelperProvider.replaceFeedbackClasses(div);
        that.CoreQuestionHelperProvider.treatCorrectnessIcons(div);

        var qtext = div.querySelector('.qtext');
        question.text = qtext ? qtext.innerHTML : '';

        // The response's draft file area. If there is none, the question is
        // being reviewed: show the site's HTML, without the question text.
        var recording = div.querySelector('input[type=hidden][name$="_recording"]');
        if (!recording) {
            var formulation = div.querySelector('.formulation') || div;
            if (qtext) {
                qtext.remove();
            }
            formulation.querySelectorAll('h4.accesshide').forEach(function(heading) {
                heading.remove();
            });
            // On the site, the page's JavaScript gives each recorded video
            // its source, from data-source, and shows it once it has loaded
            // (see addPlaybackErrorHandlingToVideoElements() in
            // amd/src/avrecording.js). That does not run in the app, so give
            // the videos their sources here, as the audio players have, so
            // that the app can add its token to their URLs.
            formulation.querySelectorAll('video[data-source]').forEach(function(video) {
                if (video.dataset.source) {
                    var source = document.createElement('source');
                    source.setAttribute('src', video.dataset.source);
                    video.appendChild(source);
                    video.classList.remove('d-none');
                }
            });
            question.speakupReview = formulation.innerHTML;

            // If the response is waiting to be assessed, check now and then
            // whether it has been, and then update the page.
            var pending = formulation.querySelector('[data-qtype-speakup-pending]');
            if (pending) {
                checkAssessment(question, parseInt(pending.dataset.qtypeSpeakupPending, 10));
            }
            return true;
        }

        // The field names start with e.g. "q123:4_" for usage 123, slot 4.
        var prefix = recording.name.substring(0, recording.name.length - 'recording'.length);
        var match = prefix.match(/^q(\d+):(\d+)_$/);
        if (!match) {
            return that.CoreQuestionHelperProvider.showComponentError(that.onAbort);
        }
        var usage = match[1];
        var slot = match[2];

        // The hidden fields of the response, sent with the quiz.
        question.speakupFields = [];
        div.querySelectorAll('input[type=hidden]').forEach(function(input) {
            if (input.name.indexOf(prefix) === 0 && input.name !== prefix + ':sequencecheck') {
                question.speakupFields.push({name: input.name, value: input.value});
            }
        });

        var site = that.CoreSitesProvider.getCurrentSite();
        var siteurl = site.getURL().replace(/\/+$/, '');
        var origin = new URL(siteurl).origin;
        var frameid = 'qtype-speakup-frame-' + usage + '-' + slot;
        question.speakupFrameId = frameid;
        question.speakupLoading = true;

        // Receive the response's values, and the frame's height, from the frame.
        var frame = {prefix: prefix, frameid: frameid, origin: origin, state: 'idle', fields: {}, waiters: []};
        getFrames()[prefix] = frame;
        window.qtypeSpeakupListeners = window.qtypeSpeakupListeners || {};
        if (window.qtypeSpeakupListeners[prefix]) {
            window.removeEventListener('message', window.qtypeSpeakupListeners[prefix]);
        }
        var listener = function(e) {
            var data = e.data;
            if (e.origin !== origin || !data || data.type !== 'qtype_speakup' || data.prefix !== prefix) {
                return;
            }
            if (data.ready && e.source) {
                // The frame is ready: send it the app's token, for its files.
                e.source.postMessage({type: 'qtype_speakup_token', prefix: prefix, token: site.getToken()}, origin);
            }
            if (data.fields) {
                Object.keys(data.fields).forEach(function(name) {
                    var value = String(data.fields[name]);
                    frame.fields[name] = value;
                    question.speakupFields.forEach(function(field) {
                        if (field.name === name) {
                            field.value = value;
                        }
                    });
                    var input = document.querySelector('input[type=hidden][name="' + CSS.escape(name) + '"]');
                    if (input) {
                        input.value = value;
                    }
                });
            }
            if (data.state) {
                frame.state = String(data.state);
            }
            if (data.stopped) {
                frame.state = 'idle';
                var waiters = frame.waiters;
                frame.waiters = [];
                waiters.forEach(function(waiter) {
                    waiter(!!data.saved);
                });
            }
            if (data.height) {
                var iframe = document.getElementById(frameid + '-iframe');
                if (iframe) {
                    iframe.style.height = (Math.ceil(data.height) + 16) + 'px';
                }
            }
        };
        window.qtypeSpeakupListeners[prefix] = listener;
        window.addEventListener('message', listener);

        // Show the frame, once the template is shown, with a single-use key
        // that identifies the student to respond.php. The values are posted
        // to it, rather than put in its address, so that its address is
        // always the same: the app (5.3 and later, on iOS) remembers that the
        // student allowed the microphone for the frame's address, so then it
        // only asks once.
        var url = siteurl + '/question/type/speakup/respond.php';
        var addFrame = function(key, tries) {
            var container = document.getElementById(frameid);
            if (!container) {
                if (tries < 100) {
                    setTimeout(function() {
                        addFrame(key, tries + 1);
                    }, 100);
                }
                return;
            }
            if (container.querySelector('iframe')) {
                return;
            }
            var iframe = document.createElement('iframe');
            iframe.id = frameid + '-iframe';
            iframe.name = frameid + '-iframe';
            // Let the frame record, play the prompt, and show pictures full screen.
            // On iOS, a frame with "width: 100%" stretches to fit its content,
            // so wide content (e.g. an audio player) would make it wider than
            // the screen. With these, it is exactly as wide as the screen.
            iframe.style.width = '1px';
            iframe.style.minWidth = '100%';
            iframe.style.border = '0';
            iframe.setAttribute('scrolling', 'no');
            // The frame has no src (its values are posted to it), so each
            // feature must say where it is allowed: without that, it is only
            // allowed for the address in src, and so here for the app, not
            // the site. Not all browsers allow it when the site is named, so
            // allow it for any address: the frame only shows the site.
            iframe.setAttribute('allow', 'microphone *; camera *; autoplay *; fullscreen *');
            iframe.setAttribute('allowfullscreen', 'allowfullscreen');
            // The version of the app for browsers (not the one for phones)
            // only allows frames from other sites if they say that they need
            // no cookies. This must be set before the frame is added.
            if (!window.cordova) {
                iframe.setAttribute('credentialless', '');
            }
            iframe.addEventListener('load', function() {
                question.speakupLoading = false;
            });
            container.appendChild(iframe);

            var form = document.createElement('form');
            form.method = 'post';
            form.action = url;
            form.target = iframe.name;
            form.style.display = 'none';
            var values = {usage: usage, slot: slot, draft: recording.value, key: key};
            Object.keys(values).forEach(function(name) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = values[name];
                form.appendChild(input);
            });
            container.appendChild(form);
            form.submit();
            form.remove();
        };
        site.write('qtype_speakup_get_response_key', {usage: parseInt(usage, 10), slot: parseInt(slot, 10)}).then(function(response) {
            addFrame(response.key, 0);
            return response;
        }).catch(function(error) {
            question.speakupLoading = false;
            that.CoreDomUtilsProvider.showErrorModalDefault(error, 'Error');
        });

        return true;
    }
};

result;
