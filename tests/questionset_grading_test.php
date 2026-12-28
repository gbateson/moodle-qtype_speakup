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

use mod_quiz\quiz_attempt;
use qtype_speakup\external\get_assessment_status;
use qtype_speakup\task\assess_response;
use question_bank;
use question_display_options;
use question_engine;
use question_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/type/speakup/tests/helper.php');

/**
 * Tests for grading the SpeakUp parts of a question set in the background.
 *
 * The set is worth 10 marks: 1 for a short answer, 4 for part 2, and 5 for
 * part 3. The AI's replies are mocked.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup\part
 * @covers    \qtype_speakup\questionset\embeddable
 * @covers    \qtype_speakup\task\assess_response
 */
final class questionset_grading_test extends \advanced_testcase {
    /** The question set. */
    const TEXT = '[[Q1]]. {1:SA:=frog} [[Q2]]. {4:SPEAKUP:AI=yes} [[Q3]]. {5:SPEAKUP:AI=yes}';

    /** @var \stdClass the student. */
    protected $student;

    /** @var \stdClass the quiz. */
    protected $quiz;

    /** @var int the id of the attempt's question usage. */
    protected $usageid;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        if (!\core_component::get_component_directory('qtype_questionset')) {
            $this->markTestSkipped('This needs qtype_questionset.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        \qtype_speakup_test_helper::allow_any_curl_url();
        $this->preventResetByRollback(); // Needed to send messages.
    }

    /**
     * Create a quiz with a question set, and submit an attempt.
     *
     * @param array $transcripts part => live transcript. Parts that are left out have no recording.
     * @param string $text the question set.
     * @param string $filename the name of each file in the response.
     * @param string $content the content of each file.
     * @return \question_attempt
     */
    protected function submit_quiz(
        array $transcripts,
        string $text = self::TEXT,
        string $filename = 'recording.mp3',
        string $content = "ID3\x04\x00\x00\x00\x00\x00\x00audio"
    ): \question_attempt {
        global $DB;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->student = $generator->create_and_enrol($course, 'student');
        $this->quiz = $generator->create_module('quiz', ['course' => $course->id, 'grade' => 100]);

        $provider = \qtype_speakup_test_helper::create_provider();
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category();
        $question = $questiongenerator->create_question('questionset', 'three', [
            'category' => $category->id, 'questiontext' => ['text' => $text, 'format' => FORMAT_HTML],
        ]);
        $ids = $DB->get_fieldset_select('question', 'id', 'parent = ?', [$question->id]);
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $DB->set_field_select('qtype_speakup_options', 'aiproviderid', $provider->id, "questionid $insql", $params);
        $DB->set_field_select('qtype_speakup_options', 'aiweighting', 100, "questionid $insql", $params);
        question_bank::notify_question_edited($question->id);
        array_map([question_bank::class, 'notify_question_edited'], $ids);
        \qtype_speakup_test_helper::add_to_quiz($question->id, $this->quiz);

        $this->setUser($this->student);
        [$attempt, $quba] = \qtype_speakup_test_helper::start_quiz_attempt($this->quiz, $this->student);
        $this->usageid = (int) $quba->get_id();
        $response = ['sub1_answer' => 'frog'];
        foreach ($transcripts as $part => $transcript) {
            $draftid = file_get_unused_draft_itemid();
            get_file_storage()->create_file_from_string(['contextid' => \context_user::instance($this->student->id)->id,
                    'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/',
                    'filename' => $filename], $content);
            $response["sub{$part}_recording"] = $draftid;
            $response["sub{$part}_browsertranscript"] = $transcript;
        }
        $prefix = $quba->get_field_prefix(1);
        $post = ['slots' => '1', $prefix . ':sequencecheck' => $quba->get_question_attempt(1)->get_sequence_check_count()];
        foreach ($response as $name => $value) {
            $post[$prefix . $name] = $value;
        }
        $quba->process_all_actions(null, $post);
        question_engine::save_questions_usage_by_activity($quba);
        quiz_attempt::create($attempt->id)->process_finish(time(), false);
        $this->setAdminUser();
        return $this->load_attempt();
    }

    /**
     * Load the attempt at the question set.
     *
     * @return \question_attempt
     */
    protected function load_attempt(): \question_attempt {
        return question_engine::load_questions_usage_by_activity($this->usageid)->get_question_attempt(1);
    }

    /**
     * Get the parts that are queued to be assessed.
     *
     * @return int[]
     */
    protected function get_queued_parts(): array {
        $tasks = \core\task\manager::get_adhoc_tasks(assess_response::class);
        $parts = array_map(fn($task) => (int) ($task->get_custom_data()->subquestion ?? 0), array_values($tasks));
        sort($parts);
        return $parts;
    }

    /**
     * Run the queued task for one part, and remove it from the queue.
     *
     * @param int $part
     * @param string $reply the AI's reply.
     * @return \question_attempt the attempt at the set, loaded again.
     */
    protected function assess(int $part, string $reply): \question_attempt {
        global $DB;
        foreach (\core\task\manager::get_adhoc_tasks(assess_response::class) as $task) {
            if ((int) $task->get_custom_data()->subquestion !== $part) {
                continue;
            }
            \curl::mock_response(json_encode(['choices' => [['message' => ['content' => $reply]]]]));
            $task->set_attempts_available(1);
            ob_start();
            try {
                $task->execute();
            } finally {
                ob_end_clean();
            }
            $DB->delete_records('task_adhoc', ['id' => $task->get_id()]);
        }
        return $this->load_attempt();
    }

    /**
     * Display the question set, as in a review.
     *
     * @param \stdClass $user
     * @param int $marks which marks to show.
     * @param string|null $commentlink the page where teachers can comment.
     * @return string HTML
     */
    protected function render(
        \stdClass $user,
        int $marks = question_display_options::MARK_AND_MAX,
        ?string $commentlink = null
    ): string {
        global $PAGE;
        $this->setUser($user);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/');
        $context = \context_module::instance($this->quiz->cmid);
        $PAGE->set_context($context);
        $options = new question_display_options();
        $options->readonly = true;
        $options->context = $context;
        $options->marks = $marks;
        $options->manualcommentlink = $commentlink;
        $html = question_engine::load_questions_usage_by_activity($this->usageid)->render_question(1, $options, '1');
        $this->setAdminUser();
        return $html;
    }

    /**
     * Each part has a result of its own. The set gets its mark after the last one, and the student is told once.
     */
    public function test_two_parts(): void {
        global $DB;
        $qa = $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $this->assertSame([2, 3], $this->get_queued_parts());
        $this->assertSame(question_state::$needsgrading, $qa->get_state());
        $this->assertSame(2, substr_count($this->render($this->student), 'data-qtype-speakup-pending'));
        $sink = $this->redirectMessages();

        // The first result is shown, but the set has no mark yet.
        $qa = $this->assess(3, "Good **colours**.\nSCORE: 60");
        $this->assertSame(question_state::$needsgrading, $qa->get_state());
        $html = $this->render($this->student);
        $this->assertStringContainsString('Good <strong>colours</strong>.', $html);
        $this->assertStringContainsString('Mark 3.00 out of 5.00', $html);
        $this->assertStringContainsString('Mark 1.00 out of 1.00', $html);
        $this->assertStringNotContainsString('out of 4.00', $html);
        $this->assertSame(1, substr_count($html, 'data-qtype-speakup-pending'));
        $this->assertCount(0, $sink->get_messages());
        $qaid = (int) $qa->get_database_id();
        $this->assertSame('done', get_assessment_status::execute($qaid, 3)['status']);
        $this->assertSame('pending', get_assessment_status::execute($qaid, 2)['status']);

        // 1 + 80% of 4 + 60% of 5, out of 10.
        $qa = $this->assess(2, "Nice.\nSCORE: 80");
        $this->assertSame(question_state::$mangrpartial, $qa->get_state());
        $this->assertEqualsWithDelta(0.72, $qa->get_fraction(), 0.00001);
        $this->assertEqualsWithDelta(0.72, $DB->get_field('quiz_attempts', 'sumgrades', ['uniqueid' => $this->usageid]), 0.0001);
        $grades = quiz_get_user_grades($this->quiz, $this->student->id);
        $this->assertEqualsWithDelta(72, $grades[$this->student->id]->rawgrade, 0.001);
        $html = $this->render($this->student);
        $this->assertStringContainsString('Mark 3.20 out of 4.00', $html);
        $this->assertStringContainsString('Nice.', $html);
        $this->assertStringNotContainsString('data-qtype-speakup-pending', $html);
        $messages = $sink->get_messages();
        $this->assertCount(1, $messages);
        $this->assertEquals($this->student->id, $messages[0]->useridto);

        // Each part has its own row, with its own transcript.
        $conditions = ['questionattemptid' => $qaid];
        $rows = $DB->get_records('qtype_speakup_response', $conditions, 'subquestion', 'subquestion, transcript');
        $this->assertSame([2, 3], array_map('intval', array_keys($rows)));
        $this->assertSame('I like frogs.', $rows[2]->transcript);
        $this->assertSame('They are green.', $rows[3]->transcript);
    }

    /**
     * If the AI cannot grade one part, a teacher marks the set, and sees the marks of the other parts.
     */
    public function test_failure(): void {
        $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $this->redirectMessages();
        $this->assess(2, 'I cannot score this.');
        $qa = $this->assess(3, "Good.\nSCORE: 60");
        $this->assertSame(question_state::$needsgrading, $qa->get_state());
        $this->assertNull($qa->get_fraction());

        $html = $this->render(get_admin());
        $this->assertStringContainsString('Mark 3.00 out of 5.00', $html);
        $this->assertStringNotContainsString('out of 4.00', $html);
        $this->assertStringContainsString(s(get_string('erroraiscoreunparseable', 'qtype_speakup')), $html);
        $this->assertStringNotContainsString('data-qtype-speakup-pending', $html);
        $this->assertStringContainsString(
            get_string('aiassessmentfailed', 'qtype_speakup'),
            $this->render($this->student)
        );
    }

    /**
     * A mark from a teacher is kept, but the AI's feedback is still added.
     */
    public function test_teacher_is_first(): void {
        $this->submit_quiz([2 => 'I like frogs.']);
        $quba = question_engine::load_questions_usage_by_activity($this->usageid);
        $quba->manual_grade(1, 'By me', 0.3, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($quba);

        $this->redirectMessages();
        $qa = $this->assess(2, "Nice.\nSCORE: 80");
        $this->assertEqualsWithDelta(0.3, $qa->get_fraction(), 0.00001);
        $this->assertSame('By me', $qa->get_manual_comment()[0]);
        $this->assertStringContainsString('Nice.', $this->render($this->student));
    }

    /**
     * A part with no recording gets no marks, and does not wait for the AI.
     */
    public function test_part_without_recording(): void {
        $this->submit_quiz([2 => 'I like frogs.']);
        $this->assertSame([2], $this->get_queued_parts());
        $this->assertSame(1, substr_count($this->render($this->student), 'data-qtype-speakup-pending'));
        $this->redirectMessages();
        $qa = $this->assess(2, "Nice.\nSCORE: 80");
        $this->assertEqualsWithDelta(0.42, $qa->get_fraction(), 0.00001);
        $this->assertStringContainsString('Mark 0.00 out of 5.00', $this->render($this->student));
    }

    /**
     * A preview is queued when it is first shown.
     */
    public function test_preview(): void {
        global $DB;
        $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $DB->delete_records('task_adhoc');
        $this->render($this->student);
        $this->assertSame([], $this->get_queued_parts());
        $DB->set_field('quiz_attempts', 'preview', 1, ['uniqueid' => $this->usageid]);
        $this->render($this->student);
        $this->render($this->student);
        $this->assertSame([2, 3], $this->get_queued_parts());
    }

    /**
     * The AI is told the text of the whole set, but not the answers.
     */
    public function test_question_text(): void {
        $qa = $this->submit_quiz([2 => 'I like frogs.']);
        $part = part::get_attempt($qa, 2);
        $this->assertSame(2, part::get_subquestion($part));
        $this->assertSame('1. _____ 2. _____ 3. _____', part::get_question_text($part));
        $this->assertSame('response_sub2_recording', part::get_response_filearea($part));

        // There is no SpeakUp question in these places.
        $this->assertNull(part::get_attempt($qa, 0));
        $this->assertNull(part::get_attempt($qa, 1));
        $this->assertNull(part::get_attempt($qa, 9));
        $this->expectException(\moodle_exception::class);
        get_assessment_status::execute((int) $qa->get_database_id(), 1);
    }

    /**
     * Large files are replaced in the part that they belong to.
     */
    public function test_reduce_files(): void {
        // A photo with some noise, which is much smaller as a JPEG.
        $image = imagecreatetruecolor(600, 400);
        mt_srand(1);
        for ($i = 0; $i < 600 * 400; $i++) {
            imagesetpixel($image, $i % 600, intdiv($i, 600), (intdiv($i % 600, 3) + mt_rand(0, 40)) * 0x10101);
        }
        ob_start();
        imagepng($image);
        $content = ob_get_clean();

        set_config('reducefiles', 1, 'qtype_speakup');
        set_config('replaceoriginals', 1, 'qtype_speakup');
        set_config('reducethreshold', 0.01, 'qtype_speakup');
        $text = '{1:SA:=frog} {4:SPEAKUP:MEDIA=image~GRADING=manual} {5:SPEAKUP:GRADING=manual}';
        $this->submit_quiz([2 => ''], $text, 'photo.png', $content);
        $tasks = \core\task\manager::get_adhoc_tasks(task\reduce_response_files::class);
        $this->assertCount(1, $tasks);
        ob_start();
        reset($tasks)->execute();
        ob_end_clean();
        $contextid = \context_module::instance($this->quiz->cmid)->id;
        $files = $this->load_attempt()->get_last_qt_files('sub2_recording', $contextid);
        $this->assertSame(['photo.jpg'], array_values(array_map(fn($file) => $file->get_filename(), $files)));
    }

    /**
     * The results of the parts are exported separately.
     */
    public function test_privacy_export(): void {
        $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $this->redirectMessages();
        $this->assess(2, "Nice.\nSCORE: 80");
        $qa = $this->assess(3, "Good.\nSCORE: 60");
        $context = \context_module::instance($this->quiz->cmid);
        $contextlist = new \core_privacy\local\request\approved_contextlist($this->student, 'qtype_speakup', [$context->id]);
        privacy\provider::export_user_data($contextlist);
        $writer = \core_privacy\local\request\writer::with_context($context);
        $path = [get_string('pluginname', 'qtype_speakup'), $qa->get_database_id()];
        $this->assertSame('I like frogs.', $writer->get_data([...$path, 2])->transcript);
        $this->assertSame('They are green.', $writer->get_data([...$path, 3])->transcript);
        $this->assertEqualsWithDelta(0.6, $writer->get_data([...$path, 3])->fraction, 0.00001);
    }

    /**
     * The marks and feedback are also in the comment, which is only shown if SpeakUp's own records are missing,
     * as they are after a restore.
     */
    public function test_results_are_kept_in_the_comment(): void {
        global $DB;
        $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $qa = $this->assess(3, "Good **colours**.<script>alert(1)</script>\nSCORE: 60");
        $this->assertFalse($qa->has_manual_comment());
        $DB->set_field_select(
            'qtype_speakup_options',
            'showcomment',
            SPEAKUP_SHOW_TEACHERS_ONLY,
            'questionid = ?',
            [$qa->get_question()->subquestions[2]->id]
        );
        question_bank::notify_question_edited($qa->get_question()->id);
        question_bank::notify_question_edited($qa->get_question()->subquestions[2]->id);
        $qa = $this->assess(2, "Only for teachers.\nSCORE: 80");
        [$comment] = $qa->get_manual_comment();
        $this->assertStringContainsString('Good <strong>colours</strong>.', $comment);
        $this->assertStringNotContainsString('<script', $comment);
        $this->assertStringNotContainsString('Only for teachers', $comment);

        // Everything is shown once, beside its part, and there is no empty comment.
        $html = $this->render($this->student);
        $this->assertSame(1, substr_count($html, 'Good <strong>colours</strong>.'));
        $this->assertSame(1, substr_count($html, 'Mark 3.00 out of 5.00'));
        $this->assertStringNotContainsString('questionset-results', $html);
        $this->assertStringNotContainsString('Comment:', $html);

        // Without SpeakUp's records, the comment is shown instead.
        $DB->delete_records('qtype_speakup_response');
        $html = $this->render($this->student);
        $this->assertStringContainsString('questionset-results', $html);
        $this->assertSame(1, substr_count($html, 'Good <strong>colours</strong>.'));
        $this->assertSame(1, substr_count($html, 'Mark 3.00 out of 5.00'));
        $this->assertSame(1, substr_count($html, 'Mark 3.20 out of 4.00'));
        $this->assertStringNotContainsString('data-qtype-speakup-pending', $html);
        $this->assertStringNotContainsString('Mark 3.00', $this->render($this->student, question_display_options::MAX_ONLY));

        // A teacher's own comment is always shown.
        $quba = question_engine::load_questions_usage_by_activity($this->usageid);
        $quba->manual_grade(1, 'See me.', 0.5, FORMAT_HTML);
        question_engine::save_questions_usage_by_activity($quba);
        $html = $this->render($this->student);
        $this->assertStringContainsString('See me.', $html);
        $this->assertStringNotContainsString('questionset-results', $html);
    }

    /**
     * Teachers can still comment on a set, or change its mark, when the comment is hidden.
     */
    public function test_comment_link(): void {
        $this->submit_quiz([2 => 'I like frogs.', 3 => 'They are green.']);
        $this->assess(3, "Good.\nSCORE: 60");
        $this->assess(2, "Nice.\nSCORE: 80");
        $html = $this->render(get_admin(), question_display_options::MARK_AND_MAX, '/mod/quiz/comment.php');
        $this->assertSame(1, substr_count($html, 'class="commentlink"'));
        $this->assertStringNotContainsString('questionset-results', $html);
    }
}
