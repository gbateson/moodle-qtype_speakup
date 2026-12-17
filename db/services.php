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

/**
 * Web service functions for SpeakUp questions.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_speakup_get_response_key' => [
        'classname' => \qtype_speakup\external\get_response_key::class,
        'description' => 'Get a single-use key for answering a SpeakUp question in a frame in the Moodle app.',
        'type' => 'write',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'qtype_speakup_get_assessment_status' => [
        'classname' => \qtype_speakup\external\get_assessment_status::class,
        'description' => 'Say whether a SpeakUp response that is graded in the background has been assessed yet.',
        'type' => 'read',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'qtype_speakup_preview_voice' => [
        'classname' => \qtype_speakup\external\preview_voice::class,
        'description' => 'Make a short sample of a voice for the audio prompt of a SpeakUp question, for the question form.',
        'type' => 'write',
        'ajax' => true,
    ],
];
