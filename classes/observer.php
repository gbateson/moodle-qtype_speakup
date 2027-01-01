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

namespace qtype_speakup;

/**
 * Event observer for qtype_speakup.
 *
 * The natural trigger point for queuing AI assessment is a quiz attempt
 * being submitted - there is no generic "question attempt finished" core
 * event to hook into directly, so this listens for mod_quiz's own
 * attempt_submitted event and scans the attempt for any SpeakUp questions
 * using AI grading with a real recording to assess.
 *
 * It also removes queued background tasks that are no longer needed,
 * when attempts, quizzes, courses or questions are deleted, and presets
 * whose owner, course or category is deleted.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * When a quiz attempt is submitted, queue AI assessment of its SpeakUp responses.
     *
     * @param \mod_quiz\event\attempt_submitted $event
     */
    public static function quiz_attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        global $DB;

        $attempt = $DB->get_record('quiz_attempts', ['id' => $event->objectid]);
        if (!$attempt) {
            return;
        }

        ai_queue::queue_attempt((int) $attempt->uniqueid, (int) $attempt->userid, (int) $event->contextid);
    }

    /**
     * Remove the tasks for a quiz attempt that was deleted.
     *
     * @param \mod_quiz\event\attempt_deleted $event
     */
    public static function quiz_attempt_deleted(\mod_quiz\event\attempt_deleted $event): void {
        try {
            $attempt = $event->get_record_snapshot('quiz_attempts', $event->objectid);
        } catch (\Throwable $e) {
            $attempt = null;
        }
        if ($attempt && !empty($attempt->uniqueid)) {
            task_cleanup::remove_assessments((int) $attempt->uniqueid);
        } else {
            task_cleanup::remove_orphans();
        }
    }

    /**
     * Remove the tasks for attempts or questions that no longer exist, after
     * an activity was deleted (e.g. a quiz, with its attempts), or a course
     * was reset or deleted.
     *
     * @param \core\event\base $event
     */
    public static function remove_orphaned_tasks(\core\event\base $event): void {
        $modulename = $event->other['modulename'] ?? '';
        if ($event instanceof \core\event\course_module_deleted && !in_array($modulename, ['quiz', 'vocab'])) {
            return;
        }
        task_cleanup::remove_orphans();
    }

    /**
     * Remove the tasks for a question that was deleted.
     *
     * @param \core\event\question_deleted $event
     */
    public static function question_deleted(\core\event\question_deleted $event): void {
        task_cleanup::remove_audio_prompts((int) $event->objectid);
        // Its previews should be deleted with it, but are not (in Moodle 4.5),
        // so remove the tasks for responses that can no longer be loaded.
        task_cleanup::remove_orphans();
    }

    /**
     * When a user is deleted, delete their own presets, and keep those they
     * shared, without an owner.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        preset::delete_user((int) $event->objectid, (int) $event->contextid);
    }

    /**
     * When a course or a category is deleted, delete the presets shared there.
     *
     * @param \core\event\base $event course_deleted or course_category_deleted.
     */
    public static function delete_presets(\core\event\base $event): void {
        preset::delete_context((int) $event->contextid);
    }
}
