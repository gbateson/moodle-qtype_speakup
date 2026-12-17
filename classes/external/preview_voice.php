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

namespace qtype_speakup\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_speakup\tts;

/**
 * Make a short sample of a voice saying the start of an audio prompt's
 * transcript, so that teachers can hear the voices in the question form
 * (see amd/src/voicesample.js).
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class preview_voice extends external_api {
    /** The capabilities, any of which lets a teacher hear samples where questions are. */
    const CAPABILITIES = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];

    /**
     * Describe the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context of the question.'),
            'voice' => new external_value(PARAM_TEXT, 'The voice, or empty for the default.', VALUE_DEFAULT, ''),
            'text' => new external_value(PARAM_TEXT, 'The transcript; only its start is used.', VALUE_DEFAULT, ''),
            'language' => new external_value(PARAM_ALPHANUMEXT, 'The language, e.g. "en-US".', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Make the sample.
     *
     * @param int $contextid
     * @param string $voice
     * @param string $text
     * @param string $language
     * @return array with "audio" (a data URL) or "error".
     */
    public static function execute(int $contextid, string $voice = '', string $text = '', string $language = ''): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'voice' => $voice, 'text' => $text, 'language' => $language]
        );
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        if (!has_any_capability(self::CAPABILITIES, $context)) {
            throw new \required_capability_exception($context, self::CAPABILITIES[0], 'nopermissions', '');
        }
        try {
            $audio = tts::sample($context, (int) $USER->id, $params['voice'], $params['text'], $params['language']);
            return ['audio' => $audio, 'error' => ''];
        } catch (\moodle_exception $e) {
            return ['audio' => '', 'error' => $e->getMessage()];
        }
    }

    /**
     * Describe the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'audio' => new external_value(PARAM_RAW, 'The sample, as a data URL, or empty if it could not be made.'),
            'error' => new external_value(PARAM_TEXT, 'Why the sample could not be made, or empty.'),
        ]);
    }
}
