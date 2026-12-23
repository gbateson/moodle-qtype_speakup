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
 * Tests for the code that sets up SpeakUp when it is installed.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    ::xmldb_qtype_speakup_install
 */
final class install_test extends \advanced_testcase {
    /**
     * If the AI bridge is there already, SpeakUp adds its prompt and output format to the bridge's library.
     */
    public function test_install_adds_prompt_to_aibridge(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/question/type/speakup/db/install.php');
        $this->resetAfterTest();

        $table = 'tool_aibridge_templates';
        if (!$DB->get_manager()->table_exists($table)) {
            $this->markTestSkipped('The AI bridge is not installed.');
        }
        $DB->delete_records($table, ['component' => 'qtype_speakup']);

        $this->assertTrue(xmldb_qtype_speakup_install());
        $types = $DB->get_fieldset_select($table, 'type', 'component = ? ORDER BY type', ['qtype_speakup']);
        $this->assertSame(['format', 'prompt'], $types);
    }
}
