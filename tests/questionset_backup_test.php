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

use backup;
use backup_controller;
use mod_quiz\quiz_attempt;
use question_bank;
use question_engine;
use question_state;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/type/speakup/tests/helper.php');

/**
 * Tests for backing up and restoring question sets with SpeakUp parts.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup\questionset\embeddable
 * @covers    \backup_qtype_speakup_plugin
 * @covers    \restore_qtype_speakup_plugin
 */
final class questionset_backup_test extends \advanced_testcase {
    /** The question set, with a target phrase, a target item and an audio prompt. */
    const TEXT = '[[Q1]]. {1:SA:=frog} [[Q2]]. {4:SPEAKUP:TIMELIMIT=45~TARGETPHRASE=("frogs", 50%)~TARGETITEM=(words, 3, 50%)} ' .
        '[[Q3]]. {5:SPEAKUP:AUDIO=Say it.~VOICE=Kore~TARGETPHRASE=("green", 100%)}';

    /**
     * The parts of a set, their audio prompts, and students' recordings, answers and marks are all restored.
     */
    public function test_backup_and_restore_with_attempts(): void {
        global $CFG, $DB, $USER;
        if (!\core_component::get_component_directory('qtype_questionset')) {
            $this->markTestSkipped('This needs qtype_questionset.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $fs = get_file_storage();

        // A quiz with a question set in the quiz's own question bank.
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'grade' => 100]);
        $qgenerator = $generator->get_plugin_generator('core_question');
        $category = $qgenerator->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $qgenerator->create_question('questionset', 'three', [
            'category' => $category->id, 'questiontext' => ['text' => self::TEXT, 'format' => FORMAT_HTML],
        ]);
        $parts = array_values(question_bank::load_question_data($question->id)->options->questions);
        $fs->create_file_from_string(['contextid' => $category->contextid, 'component' => 'qtype_speakup',
                'filearea' => 'audioprompt', 'itemid' => $parts[2]->id, 'filepath' => '/',
                'filename' => 'audioprompt.mp3'], 'ID3 prompt audio');
        \qtype_speakup_test_helper::add_to_quiz($question->id, $quiz);

        // An attempt: 1 + 4 + 0, out of 10.
        $this->setUser($student);
        [$attempt, $quba] = \qtype_speakup_test_helper::start_quiz_attempt($quiz, $student);
        $prefix = $quba->get_field_prefix(1);
        $post = ['slots' => '1', $prefix . 'sub1_answer' => 'frog',
                $prefix . ':sequencecheck' => $quba->get_question_attempt(1)->get_sequence_check_count()];
        foreach ([2 => 'I like frogs.', 3 => 'They are blue.'] as $part => $transcript) {
            $draftid = file_get_unused_draft_itemid();
            $fs->create_file_from_string(['contextid' => \context_user::instance($student->id)->id,
                    'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
                    'filename' => 'recording.mp3'], "ID3 recording $part");
            $post[$prefix . "sub{$part}_recording"] = $draftid;
            $post[$prefix . "sub{$part}_browsertranscript"] = $transcript;
        }
        $quba->process_all_actions(null, $post);
        question_engine::save_questions_usage_by_activity($quba);
        quiz_attempt::create($attempt->id)->process_finish(time(), false);
        $this->setAdminUser();
        $check = function (int $usageid) use ($fs): void {
            $quba = question_engine::load_questions_usage_by_activity($usageid);
            $qa = $quba->get_question_attempt(1);
            $this->assertSame(question_state::$gradedpartial, $qa->get_state());
            $this->assertEqualsWithDelta(0.5, $qa->get_fraction(), 0.00001);
            $this->assertSame('frog', $qa->get_last_qt_var('sub1_answer'));
            $this->assertSame('I like frogs.', $qa->get_last_qt_var('sub2_browsertranscript'));
            foreach ([2, 3] as $part) {
                $files = $qa->get_last_qt_files("sub{$part}_recording", $quba->get_owning_context()->id);
                $this->assertCount(1, $files, "Recording of part $part");
                $this->assertSame("ID3 recording $part", reset($files)->get_content());
            }
        };
        $check((int) $attempt->uniqueid);

        // Back it up with the student's attempt, and delete the originals, so the restore has to create new ones.
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id
        );
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $folder = 'speakupquestionset';
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $folder);
        delete_course($course, false);
        $this->assertFalse($DB->record_exists('question', ['qtype' => 'questionset']));
        $this->assertFalse($DB->record_exists('quiz_attempts', []));

        $newcourseid = restore_dbops::create_new_course('Restored', 'RESTORED', $course->category);
        $rc = new restore_controller(
            $folder,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        // The question set.
        $restored = question_bank::load_question_data($DB->get_field('question', 'id', ['qtype' => 'questionset'], MUST_EXIST));
        $this->assertEquals(3, $restored->length);
        $newparts = array_values($restored->options->questions);
        $this->assertSame(['shortanswer', 'speakup', 'speakup'], array_column($newparts, 'qtype'));
        foreach ($newparts as $index => $part) {
            $this->assertEquals($restored->id, $part->parent);
            $this->assertNotEquals($parts[$index]->id, $part->id);
            $this->assertEquals($parts[$index]->defaultmark, $part->defaultmark);
        }
        $this->assertEquals(45, $newparts[1]->options->timelimitinseconds);
        $this->assertSame(['frogs'], array_column($newparts[1]->options->phrases, 'phrasetext'));
        $this->assertSame(['words'], array_column($newparts[1]->options->targetitems, 'itemtype'));
        $this->assertSame('Say it.', $newparts[2]->options->prompttranscript);
        $this->assertSame('Kore', $newparts[2]->options->promptvoice);
        $files = $fs->get_area_files($restored->contextid, 'qtype_speakup', 'audioprompt', $newparts[2]->id, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame('ID3 prompt audio', reset($files)->get_content());

        // The student's attempt, which can also be graded again.
        $newattempt = $DB->get_record('quiz_attempts', ['userid' => $student->id], '*', MUST_EXIST);
        $this->assertEquals(quiz_attempt::FINISHED, $newattempt->state);
        $check((int) $newattempt->uniqueid);
        $quba = question_engine::load_questions_usage_by_activity($newattempt->uniqueid);
        $quba->regrade_all_questions();
        question_engine::save_questions_usage_by_activity($quba);
        $check((int) $newattempt->uniqueid);
    }
}
