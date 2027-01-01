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
 * Tests for attempts at SpeakUp questions in activities other than the quiz. The whole process, with an activity, is
 * tested by vocabgame_quiz.
 *
 * @package   qtype_speakup
 * @copyright 2027 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup\activity_attempt
 */
final class activity_attempt_test extends \advanced_testcase {
    /**
     * Previews, quiz attempts, attempts that no longer exist, and activities without the functions are left alone.
     */
    public function test_other_usages(): void {
        global $DB;
        $this->resetAfterTest();
        $contextid = \context_system::instance()->id;
        foreach (['core_question_preview', 'mod_quiz', 'mod_page'] as $component) {
            $usageid = (int) $DB->insert_record('question_usages', (object) [
                'contextid' => $contextid, 'component' => $component, 'preferredbehaviour' => 'deferredfeedback',
            ]);
            $this->assertNull(activity_attempt::get($usageid), $component);
            activity_attempt::assessed($usageid, 1);
        }
        $this->assertNull(activity_attempt::get($usageid + 1));
    }
}
