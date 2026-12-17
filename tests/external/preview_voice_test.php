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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->dirroot . '/question/type/speakup/tests/helper.php');

/**
 * Tests for the voice samples in the question form.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup\external\preview_voice
 */
final class preview_voice_test extends \advanced_testcase {
    /**
     * Teachers who can edit questions get a sample; students cannot.
     */
    public function test_execute(): void {
        $this->resetAfterTest();
        \qtype_speakup_test_helper::allow_any_curl_url();
        \qtype_speakup_test_helper::create_speech_provider();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $contextid = \context_course::instance($course->id)->id;

        $this->setUser($teacher);
        \curl::mock_response("ID3\x04\x00\x00\x00\x00\x00\x00audio");
        $result = preview_voice::execute($contextid, 'nova', 'Hello.', 'en-US');
        $result = external_api::clean_returnvalue(preview_voice::execute_returns(), $result);
        $this->assertStringStartsWith('data:audio/mpeg;base64,', $result['audio']);
        $this->assertSame('', $result['error']);

        // A provider error is shown, not thrown.
        \curl::mock_response('<html>Error</html>');
        $result = preview_voice::execute($contextid, 'echo', 'Hello.', 'en-US');
        $this->assertSame('', $result['audio']);
        $this->assertNotSame('', $result['error']);

        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        preview_voice::execute($contextid, 'nova', 'Hello.', 'en-US');
    }
}
