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
 * Tells apart the SpeakUp questions in one question attempt.
 *
 * Usually, a question attempt has one SpeakUp question, which is number 0.
 * But in a question set (qtype_questionset), each part can be one. Those are
 * numbered as in the set, from 1, and each is seen through an object that
 * looks like a question attempt of its own, with the set's id.
 *
 * SpeakUp does not depend on qtype_questionset, so everything that needs to
 * know about it, outside classes/questionset, is here.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class part {
    /**
     * Get the number of a SpeakUp question in its question attempt.
     *
     * @param \question_attempt $qa an attempt at a question, or at a part of a question set.
     * @return int the number of the part, or 0 if it is not in a question set.
     */
    public static function get_subquestion(\question_attempt $qa): int {
        return self::is_part($qa) ? $qa->get_subquestion_index() : 0;
    }

    /**
     * Is this an attempt at a part of a question set?
     *
     * @param \question_attempt $qa
     * @return bool
     */
    public static function is_part(\question_attempt $qa): bool {
        // If qtype_questionset is not installed, this is just false.
        return $qa instanceof \qtype_questionset\subquestion_attempt;
    }

    /**
     * Get the attempt at a SpeakUp question.
     *
     * @param \question_attempt $qa the whole question attempt.
     * @param int $subquestion the number of the part, or 0 if it is not in a question set.
     * @return \question_attempt|null null if there is no SpeakUp question there (e.g. the question was changed).
     */
    public static function get_attempt(\question_attempt $qa, int $subquestion): ?\question_attempt {
        if ($subquestion) {
            if (!class_exists(\qtype_questionset\subquestion_attempt::class)) {
                return null;
            }
            $qa = \qtype_questionset\subquestion_attempt::create($qa, $subquestion);
        }
        return ($qa && $qa->get_question(false) instanceof \qtype_speakup_question) ? $qa : null;
    }

    /**
     * Get the record of how a response was assessed in the background.
     *
     * @param \question_attempt $qa
     * @return \stdClass|null a record from qtype_speakup_response, or null if there is none yet.
     */
    public static function get_response_record(\question_attempt $qa): ?\stdClass {
        global $DB;
        return $DB->get_record('qtype_speakup_response', [
            'questionattemptid' => $qa->get_database_id(),
            'subquestion' => self::get_subquestion($qa),
        ]) ?: null;
    }

    /**
     * Get the name of the file area that has the response's files.
     *
     * @param \question_attempt $qa
     * @return string
     */
    public static function get_response_filearea(\question_attempt $qa): string {
        $subquestion = self::get_subquestion($qa);
        return 'response_' . ($subquestion ? 'sub' . $subquestion . '_' : '') . 'recording';
    }

    /**
     * Get the question text. For a part of a question set, this is the text
     * of the whole set, with blanks in place of its parts.
     *
     * @param \question_attempt $qa
     * @return string HTML
     */
    public static function get_question_text(\question_attempt $qa): string {
        return self::is_part($qa) ? $qa->get_set_text() : (string) $qa->get_question()->questiontext;
    }
}
