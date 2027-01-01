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
 * Attempts at SpeakUp questions in activities other than the quiz, e.g. mod_vocab.
 *
 * Such an activity calls {@see ai_queue::queue_attempt()} when an attempt is finished, and may have these functions in
 * its lib.php:
 *
 * - COMPONENT_qtype_speakup_attempt(int $usageid): ?stdClass describes an attempt, for messages. The object has userid,
 *   cm (the course module), reviewurl (where the student sees the results), gradeurl (where teachers can give a grade)
 *   and gradecapability (what teachers need, to do so).
 * - COMPONENT_qtype_speakup_assessed(int $usageid, int $slot) is called after a response has been graded, so that the
 *   activity can update its own grades.
 *
 * @package   qtype_speakup
 * @copyright 2027 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_attempt {
    /**
     * Describe an attempt.
     *
     * @param int $usageid
     * @return \stdClass|null see above, or null if it is not an attempt at such an activity, e.g. if it is a preview.
     */
    public static function get(int $usageid): ?\stdClass {
        $component = self::get_component($usageid);
        return $component ? component_callback($component, 'qtype_speakup_attempt', [$usageid]) : null;
    }

    /**
     * Tell the activity that a response has been graded.
     *
     * @param int $usageid
     * @param int $slot
     */
    public static function assessed(int $usageid, int $slot): void {
        if ($component = self::get_component($usageid)) {
            component_callback($component, 'qtype_speakup_assessed', [$usageid, $slot]);
        }
    }

    /**
     * Get the activity that a question usage belongs to.
     *
     * @param int $usageid
     * @return string e.g. "mod_vocab", or '' if it is not an activity, or is the quiz.
     */
    protected static function get_component(int $usageid): string {
        global $DB;
        $component = (string) $DB->get_field('question_usages', 'component', ['id' => $usageid]);
        return (strpos($component, 'mod_') === 0 && $component !== 'mod_quiz') ? $component : '';
    }
}
