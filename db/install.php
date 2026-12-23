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
 * Set up qtype_speakup when it is installed.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the presets in db/presets.php to the site, and SpeakUp's prompt and output
 * format to the AI bridge's library, if the bridge is there already. (If the bridge
 * is installed later, it adds them itself.)
 *
 * @return bool always true.
 */
function xmldb_qtype_speakup_install() {
    global $DB;
    \qtype_speakup\preset::seed();
    if ($DB->get_manager()->table_exists('tool_aibridge_templates')) {
        \tool_aibridge\library::sync_component('qtype_speakup');
    }
    return true;
}
