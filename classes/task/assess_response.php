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

namespace qtype_speakup\task;

use qtype_speakup\ai_caller;
use qtype_speakup\ai_provider;
use qtype_speakup\file_reducer;
use qtype_speakup\part;
use qtype_speakup\rubric_placeholders;
use qtype_speakup\task_failure;

/**
 * Adhoc task: assess one SpeakUp question's response with AI, then post the
 * result the same way a human teacher's manual grade is posted.
 *
 * Queued by \qtype_speakup\observer::quiz_attempt_submitted() - runs via
 * cron rather than inline in the submit request, since an AI provider call
 * is slow and can fail transiently; it should never block the student's
 * submit action.
 *
 * custom_data required: usageid, slot (identify the question_attempt to
 * assess), userid and contextid (passed through to the core AI subsystem,
 * if that is the configured provider type). For a part of a question set
 * (qtype_questionset), also subquestion: which part. Then the grade and
 * feedback of the part are only saved in SpeakUp's own table, and the set
 * gets its mark when all of its parts have been graded.
 *
 * If assessing fails for a reason that may go away (e.g. no connection, or
 * the provider is busy), the task fails, and Moodle tries it again later,
 * up to {@see task_failure::MAX_TRIES} times. Otherwise, or after the last
 * try, the response is marked as failed, with the reason, which teachers
 * see when they review it; the teachers are sent a message; and the task
 * ends without failing, so it is not tried again. Either way, the reason
 * is written to the task's log.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assess_response extends \core\task\adhoc_task {
    #[\Override]
    public function get_name() {
        return get_string('taskassessresponse', 'qtype_speakup');
    }

    #[\Override]
    public function execute() {
        global $CFG, $DB;

        // Cron doesn't load the question engine, so load it here.
        require_once($CFG->libdir . '/questionlib.php');

        $data = $this->get_custom_data();
        $usageid = (int) $data->usageid;
        $slot = (int) $data->slot;
        $subquestion = (int) ($data->subquestion ?? 0);

        // The attempt may have been deleted (e.g. with its quiz, or by a
        // teacher), or the question of a preview, since this task was queued.
        // Then there is nothing to do, and trying again would not help.
        if (!\qtype_speakup\task_cleanup::response_exists($usageid, $slot)) {
            mtrace('qtype_speakup: the response at usage ' . $usageid . ' slot ' . $slot .
                    ' no longer exists (e.g. its attempt, or the question of a preview, was deleted), so it was not assessed.');
            return;
        }
        $quba = \question_engine::load_questions_usage_by_activity($usageid);
        if (!in_array($slot, $quba->get_slots())) {
            mtrace('qtype_speakup: usage ' . $usageid . ' has no slot ' . $slot . ', so it was not assessed.');
            return;
        }
        $qa = part::get_attempt($quba->get_question_attempt($slot), $subquestion);
        /** @var \qtype_speakup_question|null $question */
        $question = $qa ? $qa->get_question() : null;

        if (!$question || !$question->is_graded_later()) {
            // Question was changed (e.g. its grading settings edited) since
            // this task was queued - nothing to do.
            mtrace('qtype_speakup: question at usage ' . $usageid . ' slot ' . $slot .
                    ' is no longer graded in the background, skipping.');
            return;
        }

        $record = part::get_response_record($qa);
        if (!$record) {
            $record = new \stdClass();
            $record->questionattemptid = $qa->get_database_id();
            $record->subquestion = $subquestion;
            $record->timecreated = time();
            $record->timemodified = $record->timecreated;
            $record->id = $DB->insert_record('qtype_speakup_response', $record);
        }

        // Replace large files by smaller ones first, if the site does so,
        // since the smaller ones are quicker to send, and less likely to be too
        // big for the AI provider.
        file_reducer::reduce_response($qa, (int) $data->contextid);

        $fraction = null;
        $feedback = '';
        try {
            $transcript = (string) $qa->get_last_qt_var('browsertranscript', '');
            // The recording, or the pages of an image response, in order.
            $files = array_values($qa->get_last_qt_files('recording', $data->contextid));
            $file = reset($files) ?: null;
            $isimage = $question->is_image();
            // Say what is being done, so that if something goes badly wrong
            // (e.g. the server runs out of memory), the log shows where.
            foreach ($files as $f) {
                mtrace('qtype_speakup: response file: ' . $f->get_filename() . ' (' . $f->get_mimetype() . ', ' .
                        display_size($f->get_filesize()) . ')');
            }
            if (!$isimage && $file) {
                mtrace('qtype_speakup: reading the length of the recording ...');
            }
            $duration = $isimage ? null
                    : \qtype_speakup_question::best_duration($file, $qa->get_last_qt_var('browserduration'));
            $aifraction = null;
            $aitranscript = null;

            if ($question->uses_ai()) {
                $providerid = (int) $question->aiproviderid;
                if ($providerid && !ai_provider::get($providerid)) {
                    throw new \moodle_exception('errorproviderconfig', 'qtype_speakup');
                }
                // Only a provider that takes files receives the recording
                // itself, and so can transcribe it. With "Automatic", the
                // files are sent if any such provider can be used.
                $multimodal = ai_provider::takes_files($providerid, (int) $data->contextid, (int) $data->userid, $files);

                // Fill in any {{questiontext...}} placeholders, and add any
                // notes and instructions the AI needs.
                $rubric = rubric_placeholders::expand(
                    (string) $question->airubric,
                    part::get_question_text($qa),
                    (int) $question->category,
                    $question->get_rubric_values()
                );
                if ($question->is_too_long($duration)) {
                    $rubric .= "\n\n" . get_string('aipromptoverlong', 'qtype_speakup', (object) [
                        'duration' => round($duration),
                        'limit' => (int) $question->timelimitinseconds,
                    ]);
                }
                if ($multimodal) {
                    $rubric .= "\n\n" . get_string(
                        $isimage ? 'aiprompttranscribeimage' : 'aiprompttranscribe',
                        'qtype_speakup',
                        $question->get_language_name()
                    );
                }

                $providername = $providerid ? ai_provider::get_name($providerid) : get_string('aiproviderauto', 'qtype_speakup');
                mtrace('qtype_speakup: asking "' . $providername . '" to assess the response ...');
                [$aifraction, $feedback] = ai_caller::assess(
                    $providerid,
                    (int) $data->contextid,
                    (int) $data->userid,
                    $rubric,
                    $transcript,
                    $multimodal ? $this->get_ai_files($question, $files, (int) $record->id, $data) : []
                );

                if ($multimodal) {
                    [$aitranscript, $feedback] = ai_caller::split_transcript($feedback);
                }

                // The AI may reply in Markdown, even when told not to.
                if (\qtype_speakup\feedback_format::detect($feedback) == FORMAT_MARKDOWN) {
                    $feedback = \qtype_speakup\feedback_format::tidy_markdown($feedback);
                }
            } else if ($question->is_upload() && $file) {
                // Without AI assessment, an uploaded file still needs a
                // transcript, for the target phrases and items. The
                // transcription provider is stored in aiproviderid.
                $providerid = (int) $question->aiproviderid;
                if ($providerid && !ai_provider::get($providerid)) {
                    throw new \moodle_exception('errorproviderconfig', 'qtype_speakup');
                }
                $providername = $providerid ? ai_provider::get_name($providerid) : get_string('aiproviderauto', 'qtype_speakup');
                mtrace('qtype_speakup: asking "' . $providername . '" to transcribe the response ...');
                $aitranscript = ai_caller::transcribe(
                    $providerid,
                    (int) $data->contextid,
                    (int) $data->userid,
                    $this->get_ai_files($question, $files, (int) $record->id, $data),
                    $question->get_language_name(),
                    $isimage
                );
            }

            // The grade combines the target phrases and items with the AI's
            // score. Phrases and items are checked in the AI's transcript if
            // there is one, since it is usually more accurate than the live
            // transcript, and has punctuation for counting sentences.
            $gradingtranscript = ($aitranscript !== null && $aitranscript !== '') ? $aitranscript : $transcript;
            [$phrasefraction, ] = $question->grade_transcript($gradingtranscript);
            [$itemfraction, ] = $question->grade_by_items($gradingtranscript, $duration);
            $fraction = $question->combine_fractions($phrasefraction, $itemfraction, $aifraction);

            // Take off the penalty for showing the audio prompt transcript,
            // unless the student is exempt (e.g. they cannot hear the prompt).
            $viewed = !empty($qa->get_last_qt_var('prompttranscriptviewed'));
            $exempt = \qtype_speakup_question::is_exempt_from_transcript_penalty(
                (int) $data->userid,
                \context::instance_by_id((int) $data->contextid)
            );
            if ($question->transcript_penalty_applies($viewed, $exempt)) {
                $fraction = $question->apply_transcript_penalty($fraction);
            }

            $record->transcript = $transcript;
            $record->aitranscript = $aitranscript;
            $record->transcriptstatus = ($gradingtranscript !== '') ? 'done' : 'failed';
            $record->aifeedback = $feedback;
            $record->aiscore = $aifraction; // Stored as a 0..1 fraction, not a 0..100 percentage.
            $record->fraction = $fraction;
            $record->aistatus = 'done';
            $record->aierror = null;
            $record->timenotified = null; // The student is told, with the attempt's other responses.
        } catch (\Throwable $e) {
            $reason = task_failure::describe($e);
            $record->aierror = $reason;
            $record->timemodified = time();

            if (task_failure::retry($e, $this)) {
                // E.g. no connection, or the provider is busy. Save the
                // reason, for teachers, and fail, so that Moodle tries again.
                $record->aistatus = 'pending';
                $DB->update_record('qtype_speakup_response', $record);
                mtrace('qtype_speakup: assessing the response at usage ' . $usageid . ' slot ' . $slot .
                        ' failed, and will be tried again later (' . ($this->get_attempts_available() - 1) .
                        ' tries left): ' . $reason);
                throw $e;
            }

            // It won't work, or this was the last try. The question stays
            // as "Needs grading", for a teacher to grade by hand; the
            // renderer says so, and shows teachers the reason.
            $record->aistatus = 'failed';
            $record->fraction = null;
            $DB->update_record('qtype_speakup_response', $record);
            mtrace('qtype_speakup: the response at usage ' . $usageid . ' slot ' . $slot .
                    ' could not be assessed, so it needs to be graded manually: ' . $reason);
            $count = task_failure::notify_assessment_failed($qa, $usageid, $slot, (int) $data->userid, $reason);
            mtrace('qtype_speakup: ' . $count . ' teacher(s) were sent a message about this.');

            // If this was the last response in the attempt to be assessed,
            // tell the student about the others.
            $count = \qtype_speakup\assessment_notifier::notify_done($usageid);
            mtrace('qtype_speakup: ' . ($count ? 'the student was' : 'nobody was') . ' told about the other responses.');
            return;
        } finally {
            file_reducer::delete_ai_files((int) $data->contextid, (int) $record->id);
        }

        $record->timemodified = time();
        $DB->update_record('qtype_speakup_response', $record);

        if ($subquestion) {
            // Only the whole set can have a mark, so it gets one when all of its parts have been graded.
            $posted = \qtype_questionset\later_grades::post($usageid, $slot);
            mtrace('qtype_speakup: part ' . $subquestion . ' of the question set was assessed. ' . ($posted
                    ? 'The set now has a mark.'
                    : 'The set was not marked, because other parts are not graded yet, or a teacher has to mark it.'));
            $count = \qtype_speakup\assessment_notifier::notify_done($usageid);
            mtrace('qtype_speakup: ' . ($count ? 'the student was' : 'nobody was') . ' told that the attempt was assessed.');
            return;
        }

        // Post the result, unless there is neither a grade nor a comment.
        if ($fraction !== null || $feedback !== '') {
            // Post the AI's result the same way a human teacher's grading
            // action would - manual_grade() works via process_action(),
            // the same mechanism the grading UI itself uses, so a teacher
            // can subsequently override it in the completely ordinary way,
            // with full grading history. This sidesteps a real limitation
            // of grade_response(): it is only ever given $response, never
            // the question_attempt itself or its database id, so it has
            // no way to look up a per-attempt stored AI result - posting
            // via manual_grade() here, where $qa is directly available,
            // avoids needing that at all.
            // If there is nothing to grade from (e.g. AI weighting 0% and no
            // target phrases), only the comment is posted, and a teacher
            // gives the grade.
            $mark = ($fraction === null) ? null : $fraction * $qa->get_max_mark();
            $qa->manual_grade($feedback, $mark, \qtype_speakup\feedback_format::detect($feedback), time());
            \question_engine::save_questions_usage_by_activity($quba);

            // The manual_grade() method only updates the question engine's own data
            // (the per-question mark, visible immediately) - it does NOT
            // touch mod_quiz's own separate, cached attempt-level and
            // gradebook-facing totals (quiz_attempts.sumgrades, and the
            // grade shown in the gradebook). Those are normally kept in
            // sync by mod_quiz's own code paths (e.g. the manual-grading
            // comment form, or the student finishing their attempt) -
            // since we are updating a grade from a background task,
            // bypassing all of that, we need to explicitly ask mod_quiz to
            // resync them, via its own public grade_calculator class.
            $attemptrecord = $DB->get_record('quiz_attempts', ['uniqueid' => $usageid]);
            if ($attemptrecord) {
                $quizobj = \mod_quiz\quiz_settings::create((int) $attemptrecord->quiz);
                $gradecalculator = $quizobj->get_grade_calculator();
                $gradecalculator->recompute_all_attempt_sumgrades();
                $gradecalculator->recompute_final_grade((int) $attemptrecord->userid);

                // Tell the student that their grades and feedback are ready,
                // if this was the last response in the attempt to be assessed.
                $count = \qtype_speakup\assessment_notifier::notify_done($usageid);
                mtrace('qtype_speakup: ' . ($count ? 'the student was' : 'nobody was') . ' told that the attempt was assessed.');
            } else {
                // An attempt at another activity, e.g. mod_vocab, which
                // updates its own grades; or a preview.
                \qtype_speakup\activity_attempt::assessed($usageid, $slot);
                $count = \qtype_speakup\assessment_notifier::notify_done($usageid);
                mtrace('qtype_speakup: ' . ($count ? 'the student was' : 'nobody was') . ' told that the attempt was assessed.');
            }
        }
    }

    /**
     * Get the files to send to the AI: smaller copies of large files, if the
     * site keeps the originals, and only the sound of videos, if the question
     * asks for that.
     *
     * @param \qtype_speakup_question $question
     * @param \stored_file[] $files
     * @param int $recordid the id of the record in qtype_speakup_response.
     * @param \stdClass $data the task's custom data.
     * @return \stored_file[]
     */
    protected function get_ai_files(
        \qtype_speakup_question $question,
        array $files,
        int $recordid,
        \stdClass $data
    ): array {
        $audioonly = ($question->mediatype === SPEAKUP_MEDIA_VIDEO) && !empty($question->aiaudioonly);
        return file_reducer::get_ai_files($files, (int) $data->contextid, $recordid, $audioonly);
    }
}
