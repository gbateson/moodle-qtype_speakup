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

use question_bank;
use question_display_options;
use question_engine;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/speakup/tests/helper.php');

/**
 * Tests for SpeakUp questions that are embedded in a question set.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup\questionset\embeddable
 */
final class questionset_embeddable_test extends \advanced_testcase {
    /** A code with target phrases and items. */
    const CODE = '{4:SPEAKUP:TIMELIMIT=45~TARGETPHRASE=(&quot;guitar&quot;, 50%)<br>TARGETITEM=(words, 10, 50%)}';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!\core_component::get_component_directory('qtype_questionset')) {
            $this->markTestSkipped('This needs qtype_questionset.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        question_bank::get_qtype('questionset');
    }

    /**
     * Create a question set.
     *
     * @param string $text the question text.
     * @return \question_definition
     */
    protected function create_set(string $text): \question_definition {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('questionset', 'three', [
            'category' => $category->id, 'questiontext' => ['text' => $text, 'format' => FORMAT_HTML],
        ]);
        return question_bank::load_question($question->id);
    }

    /**
     * Start an attempt, and save it.
     *
     * @param \question_definition $question
     * @param string $behaviour the preferred behaviour.
     * @return \question_usage_by_activity
     */
    protected function start(\question_definition $question, string $behaviour = 'deferredfeedback'): \question_usage_by_activity {
        $quba = question_engine::make_questions_usage_by_activity('core_question_preview', \context_system::instance());
        $quba->set_preferred_behaviour($behaviour);
        $quba->add_question($question);
        $quba->start_all_questions();
        question_engine::save_questions_usage_by_activity($quba);
        return $quba;
    }

    /**
     * Submit a recording, as a browser does, for sub-question 2, and the right answer to sub-question 1.
     *
     * @param \question_usage_by_activity $quba
     * @param string $transcript
     * @return \question_usage_by_activity the attempt, loaded again.
     */
    protected function submit(\question_usage_by_activity $quba, string $transcript): \question_usage_by_activity {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($USER->id)->id,
                'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
                'filename' => 'recording.mp3'], "ID3\x04\x00\x00\x00\x00\x00\x00audio");
        $prefix = $quba->get_field_prefix(1);
        $quba->process_all_actions(null, [
            'slots' => '1',
            $prefix . ':sequencecheck' => $quba->get_question_attempt(1)->get_sequence_check_count(),
            $prefix . 'sub1_answer' => 'frog',
            $prefix . 'sub2_recording' => $draftid,
            $prefix . 'sub2_browsertranscript' => $transcript,
        ]);
        question_engine::save_questions_usage_by_activity($quba);
        return question_engine::load_questions_usage_by_activity($quba->get_id());
    }

    public function test_parse_and_validate(): void {
        $extract = fn($text) => \qtype_questionset::extract_question(['text' => $text, 'format' => FORMAT_HTML]);
        $question = $extract(self::CODE);
        $this->assertSame([], \qtype_questionset::validate_question($question));
        $subquestion = $question->options->questions[1];
        $this->assertSame('speakup', $subquestion->qtype);
        $this->assertEquals(4, $question->defaultmark);
        $this->assertEquals(45, $subquestion->timelimitinseconds);
        $this->assertSame(['guitar'], $subquestion->phrasematch);
        $this->assertSame(['words'], $subquestion->itemtype);
        $this->assertSame(SPEAKUP_GRADING_AUTO, $subquestion->gradingmethod);

        // With no settings at all, the defaults are used.
        $this->assertSame([], \qtype_questionset::validate_question($extract('{1:SPK:}')));

        // Mistakes are reported, and nothing is displayed.
        $this->expectOutputString('');
        $errors = \qtype_questionset::validate_question($extract('{1:SPEAKUP:TIMELIMIT=abc~NOSUCH=1}'));
        $this->assertStringContainsString('NOSUCH', $errors['sub_1_answer[0]']);
        $this->assertStringContainsString('TIMELIMIT', $errors['sub_1_answer[0]']);

        // Responses that are graded in the background.
        foreach (['AI=yes', 'RESPONSE=upload', 'MEDIA=image', 'AUDIO=Hello~TRANSCRIPT=collapsed~PENALTY=10'] as $settings) {
            $this->assertSame([], \qtype_questionset::validate_question($extract("{1:SPEAKUP:$settings}")), $settings);
        }
    }

    public function test_attempt_is_graded_with_the_set(): void {
        $question = $this->create_set('{1:SA:=frog} ' . self::CODE);
        $quba = $this->start($question);
        $options = new question_display_options();
        $options->context = \context_system::instance();
        $html = $quba->render_question(1, $options, '4');
        $prefix = $quba->get_field_prefix(1);
        $divid = $quba->get_question_attempt(1)->get_outer_question_div_unique_id() . '-sub2';
        $this->assertStringContainsString('id="' . $divid . '"', $html);
        $this->assertStringContainsString('name="' . $prefix . 'sub2_recording"', $html);
        $this->assertStringContainsString('name="' . $prefix . 'sub2_browsertranscript"', $html);
        // The target phrase must not be given away.
        $this->assertStringNotContainsString('guitar', $html);

        $quba = $this->submit($quba, 'I play the guitar');
        $this->assertSame(question_state::$complete, $quba->get_question_state(1));
        // The recording can be played again on the next visit to the page.
        $this->assertStringContainsString('recording.mp3', $quba->render_question(1, $options, '4'));

        $quba->finish_all_questions();
        question_engine::save_questions_usage_by_activity($quba);
        $quba = question_engine::load_questions_usage_by_activity($quba->get_id());
        // 1 for the short answer, and 4 x (50% for the phrase + 50% x 4/10 words).
        $this->assertEqualsWithDelta(3.8, $quba->get_question_mark(1), 0.0001);

        $options->readonly = true;
        $html = $quba->render_question(1, $options, '4');
        $this->assertStringContainsString('response_sub2_recording', $html);
        $this->assertStringContainsString('Mark 2.80 out of 4.00', $html);
        $this->assertStringContainsString(get_string('phrasesheader', 'qtype_speakup'), $html);

        // The recording can be downloaded from this sub-question, but not from the others.
        $qa = $quba->get_question_attempt(1);
        $this->assertTrue($qa->check_file_access($options, 'question', 'response_sub2_recording', [1], false));
        $this->assertFalse((bool) $qa->check_file_access($options, 'question', 'response_sub1_recording', [1], false));
        $this->assertFalse((bool) $qa->check_file_access($options, 'question', 'response_sub9_recording', [1], false));
        $subqid = $question->subquestions[2]->id;
        $this->assertTrue($qa->check_file_access($options, 'qtype_speakup', 'audioprompt', [$subqid], false));
        $this->assertFalse((bool) $qa->check_file_access($options, 'qtype_speakup', 'audioprompt', [$subqid + 100], false));
    }

    public function test_no_recording(): void {
        $quba = $this->start($this->create_set('{1:SA:=frog} ' . self::CODE));
        $quba->process_action(1, ['sub1_answer' => 'frog']);
        $quba->finish_all_questions();
        $this->assertEqualsWithDelta(1, $quba->get_question_mark(1), 0.0001);
    }

    /**
     * If the response cannot be graded automatically, a teacher grades the set.
     */
    public function test_teacher_grades_the_set(): void {
        foreach ([[self::CODE, ''], ['{4:SPEAKUP:GRADING=manual}', 'I play the guitar']] as [$code, $transcript]) {
            $quba = $this->submit($this->start($this->create_set('{1:SA:=frog} ' . $code)), $transcript);
            $quba->finish_all_questions();
            $this->assertSame(question_state::$needsgrading, $quba->get_question_state(1));
            $this->assertNull($quba->get_question_mark(1));
            $quba->manual_grade(1, 'Good', 4, FORMAT_HTML);
            $this->assertEqualsWithDelta(4, $quba->get_question_mark(1), 0.0001);
        }
    }

    public function test_behaviours(): void {
        $question = $this->create_set('{1:SA:=frog} ' . self::CODE);
        foreach (['interactive', 'adaptive', 'deferredcbm', 'deferredfeedback'] as $behaviour) {
            $quba = $this->start($question, $behaviour);
            $this->assertSame('deferredfeedback', $quba->get_question_attempt(1)->get_behaviour_name());
        }
        $quba = $this->start($question, 'immediatefeedback');
        $this->assertSame('immediatefeedback', $quba->get_question_attempt(1)->get_behaviour_name());
        // Other question sets are not affected.
        $quba = $this->start($this->create_set('{1:SA:=frog}'), 'interactive');
        $this->assertSame('interactivecountback', $quba->get_question_attempt(1)->get_behaviour_name());
    }

    /**
     * Recordings are deleted with the attempt, both in a question set and in an ordinary SpeakUp question.
     */
    public function test_recordings_are_deleted_with_the_attempt(): void {
        global $DB;
        $areas = question_engine::get_all_response_file_areas();
        $this->assertContains('response_recording', $areas);

        $quba = $this->submit($this->start($this->create_set('{1:SA:=frog} ' . self::CODE)), 'I play the guitar');
        $this->assertContains('response_sub2_recording', question_engine::get_all_response_file_areas());
        $this->assertTrue($DB->record_exists('files', ['filearea' => 'response_sub2_recording']));
        question_engine::delete_questions_usage_by_activity($quba->get_id());
        $this->assertFalse($DB->record_exists('files', ['filearea' => 'response_sub2_recording']));
    }

    /**
     * When a question set is edited, its audio prompts are only made again if they have changed.
     */
    public function test_audio_prompts_are_reused(): void {
        \qtype_speakup_test_helper::allow_any_curl_url();
        \qtype_speakup_test_helper::create_speech_provider();
        $fs = get_file_storage();
        $save = function (string $text, ?int $oldid = null): array {
            global $DB;
            $qtype = question_bank::get_qtype('questionset');
            $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
            $category = $oldid ? get_question_bank_entry($oldid)->questioncategoryid : $generator->create_question_category()->id;
            $question = (object) (['qtype' => 'questionset'] + ($oldid ? ['id' => $oldid] : []));
            $form = (object) ['name' => 'Set', 'category' => $category, 'penalty' => 0, 'hint' => [],
                    'questiontext' => ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => ''],
                    'generalfeedback' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => '']];
            $id = $qtype->save_question($question, $form)->id;
            $parts = array_keys($DB->get_records('question', ['parent' => $id, 'qtype' => 'speakup'], 'id'));
            return [$id, $parts];
        };
        $audio = function (int $questionid) use ($fs): ?string {
            $contextid = question_bank::load_question_data($questionid)->contextid;
            $files = $fs->get_area_files($contextid, 'qtype_speakup', 'audioprompt', $questionid, 'id', false);
            return $files ? reset($files)->get_content() : null;
        };
        $run = function (): string {
            global $DB;
            ob_start();
            foreach (\core\task\manager::get_adhoc_tasks(task\generate_audio_prompt::class) as $task) {
                $task->execute();
                $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
            }
            return ob_get_clean();
        };
        $one = '{1:SPEAKUP:AUDIO=One.~LANGUAGE=en-US}';
        $two = '{1:SPEAKUP:AUDIO=Two.~LANGUAGE=en-US}';

        // Saved twice before the tasks are run: the audio is only made once for each part.
        [$id] = $save("$one $two");
        [$id, $parts] = $save("Edited $one $two", $id);
        $this->assertCount(4, \core\task\manager::get_adhoc_tasks(task\generate_audio_prompt::class));
        \curl::mock_response("ID3\x04\x00\x00\x00\x00\x00\x00second");
        \curl::mock_response("ID3\x04\x00\x00\x00\x00\x00\x00first");
        $output = $run();
        $this->assertSame(2, substr_count($output, 'Generated the audio prompt'));
        $this->assertSame(2, substr_count($output, 'another version of the same question'));
        [$audioone, $audiotwo] = array_map($audio, $parts);
        $this->assertNotNull($audioone);
        $this->assertNotNull($audiotwo);
        $this->assertNotSame($audioone, $audiotwo);

        // Edited, with the parts in a different order: nothing is queued.
        [$id, $parts] = $save("Edited again {1:SA:=frog} $two $one", $id);
        $this->assertSame([$audiotwo, $audioone], array_map($audio, $parts));
        $this->assertCount(0, \core\task\manager::get_adhoc_tasks(task\generate_audio_prompt::class));

        // The text, the voice or the language has changed: it is made again.
        foreach (['AUDIO=Three.~LANGUAGE=en-US', 'AUDIO=One.~LANGUAGE=en-US~VOICE=Puck', 'AUDIO=One.~LANGUAGE=en-GB'] as $new) {
            [$id, $parts] = $save("{1:SPEAKUP:$new} $two", $id);
            $this->assertNull($audio($parts[0]));
            $this->assertSame($audiotwo, $audio($parts[1]));
            $this->assertTrue(task\generate_audio_prompt::is_pending($parts[0]));
            $this->assertFalse(task\generate_audio_prompt::is_pending($parts[1]));
        }

        // Another question set does not share the audio.
        [, $parts] = $save($two);
        $this->assertNull($audio($parts[0]));
    }
}
