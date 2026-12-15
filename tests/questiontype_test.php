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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->libdir . '/xmlize.php');
require_once($CFG->dirroot . '/question/format.php');
require_once($CFG->dirroot . '/question/format/gift/format.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/question/type/speakup/tests/helper.php');

/**
 * Tests for the SpeakUp question type: saving and loading questions,
 * GIFT and XML import and export, and generating audio prompts.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers    \qtype_speakup
 */
final class questiontype_test extends \advanced_testcase {
    /** @var array the settings compared after import. */
    const FIELDS = ['timelimitinseconds', 'mediatype', 'responsemethod', 'gradingmethod', 'sttlanguage', 'responsepause',
            'airubric', 'aiproviderid', 'aiassessment', 'aiweighting', 'showcalculation', 'showphrases',
            'showitems', 'showcomment', 'showtranscript', 'showstats', 'statstypes', 'prompttranscript',
            'promptvoice', 'prompttranscriptdisplay', 'prompttranscriptpenalty', 'autorecord', 'maxpromptplays',
            'maxresponses', 'silencestop', 'maxfiles', 'aiaudioonly', 'promptpause'];

    /**
     * Create a test question in a new category.
     *
     * @param string $which
     * @param array $overrides
     * @return \stdClass the question data, as loaded from the database.
     */
    protected function create_question(string $which = 'basic', array $overrides = []): \stdClass {
        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('speakup', $which, ['category' => $category->id] + $overrides);
        return question_bank::load_question_data($question->id);
    }

    /**
     * Parse some GIFT, as qformat_gift does when importing a file.
     *
     * @param string $gift
     * @return array the questions.
     */
    protected function read_gift(string $gift): array {
        $format = new \qformat_gift();
        $method = new \ReflectionMethod($format, 'readquestions');
        return $method->invoke($format, preg_split('/\r?\n/', $gift));
    }

    /**
     * Test the question type's name and capabilities.
     */
    public function test_basics(): void {
        $qtype = question_bank::get_qtype('speakup');
        $this->assertSame('speakup', $qtype->name());
        $this->assertSame('questionid', $qtype->questionid_column_name());
        $fields = $qtype->extra_question_fields();
        $this->assertSame('qtype_speakup_options', array_shift($fields));
        $this->assertEqualsCanonicalizing(self::FIELDS, $fields);
    }

    /**
     * Test saving and loading a question, with its target phrases and items.
     */
    public function test_save_and_load(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question();

        $this->assertSame(SPEAKUP_GRADING_AUTO, $qdata->options->gradingmethod);
        $this->assertEquals(60, $qdata->options->timelimitinseconds);
        $this->assertSame('', (string) $qdata->options->statstypes);

        $phrases = $qdata->options->phrases;
        $this->assertCount(3, $phrases);
        $this->assertSame('guitar', $phrases[0]->phrasetext);
        $this->assertEquals(1, $phrases[0]->fullmatch);
        $this->assertEquals(0, $phrases[0]->isregex);
        $this->assertEquals(1, $phrases[2]->isregex);
        $this->assertEquals(2, $phrases[2]->divisor);
        $this->assertSame('', (string) $phrases[2]->phraselabel);

        $items = $qdata->options->targetitems;
        $this->assertCount(1, $items);
        $this->assertSame('words', $items[0]->itemtype);
        $this->assertEquals(20, $items[0]->itemtarget);

        // The question definition gets the phrases and items too.
        $question = question_bank::load_question($qdata->id);
        $this->assertCount(3, $question->phrases);
        $this->assertCount(1, $question->targetitems);
    }

    /**
     * Phrases that award nothing, and items without a target, are not saved.
     */
    public function test_save_skips_empty_rows(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question('basic', [
            'phrasematch' => ['kept', '', 'zero'],
            'phrasepercent' => [10, 50, 0],
            'phrasedivisor' => [1, 1, 1],
            'phrasefullmatch' => [0, 0, 0],
            'phrasecasesensitive' => [0, 0, 0],
            'itemtype' => ['words', 'chars', 'nosuchtype'],
            'itemtarget' => [10, 0, 5],
            'itempercent' => [20, 20, 20],
            'itemdivisor' => [1, 1, 1],
        ]);
        $this->assertSame(['kept'], array_column($qdata->options->phrases, 'phrasetext'));
        $this->assertSame(['words'], array_column($qdata->options->targetitems, 'itemtype'));
    }

    /**
     * The statistics checkboxes are saved as a list.
     */
    public function test_save_statstypes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question('basic', [
            'statstypes' => ['words' => 1, 'chars' => 0, 'uniquewords' => 1, 'nosuchstat' => 1],
        ]);
        $this->assertSame('words,uniquewords', $qdata->options->statstypes);
    }

    /**
     * Deleting a question deletes its phrases, items and audio prompt.
     */
    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question();
        get_file_storage()->create_file_from_string(['contextid' => $qdata->contextid, 'component' => 'qtype_speakup',
                'filearea' => 'audioprompt', 'itemid' => $qdata->id, 'filepath' => '/', 'filename' => 'a.mp3'], 'ID3');

        question_delete_question($qdata->id);
        $this->assertFalse($DB->record_exists('qtype_speakup_options', ['questionid' => $qdata->id]));
        $this->assertFalse($DB->record_exists('qtype_speakup_phrases', ['questionid' => $qdata->id]));
        $this->assertFalse($DB->record_exists('qtype_speakup_items', ['questionid' => $qdata->id]));
        $this->assertTrue(get_file_storage()->is_area_empty($qdata->contextid, 'qtype_speakup', 'audioprompt', $qdata->id));
    }

    /**
     * A question exported to GIFT and imported again has the same settings.
     */
    public function test_gift_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = \qtype_speakup_test_helper::create_provider(['name' => 'Gemini']);
        $qdata = $this->create_question('prompt', [
            'aiassessment' => 1,
            'aiproviderid' => $provider->id,
            'aiweighting' => 60,
            'airubric' => "Line one.\nLine two: {braces} = #hash ~tilde",
            'promptvoice' => 'Kore',
            'showcomment' => SPEAKUP_SHOW_STUDENTS_ONLY,
            'showstats' => 1,
            'statstypes' => ['words' => 1, 'lexicaldensity' => 1],
            'phrasematch' => ['say "hello"', '/colou?r/i', 'café'],
            'phraselabel' => ['', 'Colour (UK "u", or not)', ''],
            'phrasepercent' => [25, 10, 5],
            'phrasedivisor' => [1, 3, 1],
            'phrasefullmatch' => [1, 0, 0],
            'phrasecasesensitive' => [1, 0, 0],
        ]);

        $gift = (new \qformat_gift())->writequestion($qdata);
        $this->assertStringContainsString('AUDIO(voice=Kore): Talk about a string instrument', $gift);
        $this->assertStringContainsString('AI=Gemini, 60%', $gift);

        $questions = $this->read_gift($gift);
        $this->assertCount(1, $questions);
        $imported = $questions[0];
        $this->assertSame('speakup', $imported->qtype);
        foreach (self::FIELDS as $field) {
            $this->assertEquals($qdata->options->$field, $imported->$field, "Field $field");
        }
        $this->assertSame(['say "hello"', '/colou?r/i', 'café'], $imported->phrasematch);
        $this->assertSame(['', 'Colour (UK "u", or not)', ''], $imported->phraselabel);
        $this->assertEquals([25, 10, 5], $imported->phrasepercent);
        $this->assertEquals([1, 3, 1], $imported->phrasedivisor);
        $this->assertEquals([1, 0, 0], $imported->phrasefullmatch);
        $this->assertEquals([1, 0, 0], $imported->phrasecasesensitive);
        $this->assertSame(['words'], $imported->itemtype);
        $this->assertEquals([20], $imported->itemtarget);
        $this->assertSame($qdata->questiontext, $imported->questiontext);
        $this->assertSame($qdata->generalfeedback, $imported->generalfeedback);
    }

    /**
     * Hand-written GIFT can use short names, and leave out settings.
     */
    public function test_gift_import_short_names(): void {
        $this->resetAfterTest();
        $provider = \qtype_speakup_test_helper::create_provider(['name' => 'Gemini']);
        $gift = "::Weekend::Listen and answer.{AUDIO: What did you do last weekend?}\n\n" .
                "::Hobby::Listen.{\nAUDIO(voice=Kore): Tell me about your hobby.\nIt can be anything.\n" .
                "TIMELIMIT=2m\nLANG=en_GB\nPAUSE=yes\nPLAYS=2\nTRANSCRIPT=expanded\nAI=Gemini, 50%\n" .
                "RUBRIC=One.\\nTwo\\: three \\{x\\}.\nITEMS=(words, 40, 30%, x2)(longwords, 5, 50%, /2)\n" .
                "PHRASE=(\"I like\", 20%, /2, full, case, \"Liking\")\nPHRASE=(\"because\")\n" .
                "SHOW=calculation:teachers, comment:students\nSTATS=yes; words, uniquewords\n#### Well done!\n}\n\n" .
                "::NoPrompt::Say something.{\nSPEAKUP\nGRADING=manual\n}\n\n" .
                "::Essay::Not SpeakUp.{}\n";
        $questions = $this->read_gift($gift);
        $this->assertSame(['speakup', 'speakup', 'speakup', 'essay'], array_column($questions, 'qtype'));

        [$weekend, $hobby, $noprompt] = $questions;
        $this->assertSame('What did you do last weekend?', $weekend->prompttranscript);
        // Left out: the question form's defaults.
        $this->assertSame(SPEAKUP_GRADING_AUTO, $weekend->gradingmethod);
        $this->assertEquals(60, $weekend->timelimitinseconds);
        $this->assertNull($weekend->aiproviderid);

        $this->assertSame("Tell me about your hobby.\nIt can be anything.", $hobby->prompttranscript);
        $this->assertSame('Kore', $hobby->promptvoice);
        $this->assertSame(120, $hobby->timelimitinseconds);
        $this->assertSame('en-GB', $hobby->sttlanguage);
        $this->assertSame(1, $hobby->responsepause);
        $this->assertSame(2, $hobby->maxpromptplays);
        $this->assertSame(SPEAKUP_PROMPTTRANSCRIPT_EXPANDED, $hobby->prompttranscriptdisplay);
        $this->assertSame(1, $hobby->aiassessment);
        $this->assertSame(50, $hobby->aiweighting);
        $this->assertEquals($provider->id, $hobby->aiproviderid);
        $this->assertSame("One.\nTwo: three {x}.", $hobby->airubric);
        $this->assertSame(['words', 'longwords'], $hobby->itemtype);
        $this->assertEquals([40, 5], $hobby->itemtarget);
        // An item from before items had a divisor: 30% multiplied by 2 is 60%.
        $this->assertEquals([60, 50], $hobby->itempercent);
        $this->assertEquals([1, 2], $hobby->itemdivisor);
        $this->assertSame(['I like', 'because'], $hobby->phrasematch);
        $this->assertSame(['Liking', ''], $hobby->phraselabel);
        $this->assertEquals([20, 100], $hobby->phrasepercent);
        $this->assertEquals([2, 1], $hobby->phrasedivisor);
        $this->assertEquals([1, 0], $hobby->phrasefullmatch);
        $this->assertEquals([1, 0], $hobby->phrasecasesensitive);
        $this->assertSame(SPEAKUP_SHOW_TEACHERS_ONLY, $hobby->showcalculation);
        $this->assertSame(SPEAKUP_SHOW_STUDENTS_ONLY, $hobby->showcomment);
        $this->assertEquals(SPEAKUP_SHOW_TEACHERS_AND_STUDENTS, $hobby->showphrases);
        $this->assertSame(1, $hobby->showstats);
        $this->assertSame('words,uniquewords', $hobby->statstypes);
        $this->assertSame('Well done!', $hobby->generalfeedback);

        $this->assertNull($noprompt->prompttranscript);
        $this->assertSame(SPEAKUP_GRADING_MANUAL, $noprompt->gradingmethod);
    }

    /**
     * Video questions can send only the sound to the AI, and this is
     * exported and imported.
     */
    public function test_gift_audio_only(): void {
        $this->resetAfterTest();
        $questions = $this->read_gift("::Talk::Record a video.{\nSPEAKUP\nMEDIA=video\nAUDIOONLY=yes\n}\n");
        $this->assertEquals(SPEAKUP_MEDIA_VIDEO, $questions[0]->mediatype);
        $this->assertSame(1, $questions[0]->aiaudioonly);

        $questions = $this->read_gift("::Talk::Record a video.{\nSPEAKUP\nMEDIA=video\nAIAUDIOONLY=no\n}\n");
        $this->assertSame(0, $questions[0]->aiaudioonly);
    }

    /**
     * Whether the prompt can be paused is imported, by either name, and
     * exported. It can be paused unless GIFT says otherwise.
     */
    public function test_gift_prompt_pause(): void {
        $this->resetAfterTest();
        $questions = $this->read_gift("::A::Listen.{\nAUDIO: Hello.\nPROMPTPAUSE=no\n}\n\n" .
                "::B::Listen.{\nAUDIO: Hello.\nPAUSEPROMPT=yes\n}\n\n::C::Listen.{\nAUDIO: Hello.\n}\n");
        $this->assertSame(0, $questions[0]->promptpause);
        $this->assertSame(1, $questions[1]->promptpause);
        $this->assertEquals(1, $questions[2]->promptpause);

        $this->setAdminUser();
        $qdata = $this->create_question('prompt', ['promptpause' => 0]);
        $this->assertEquals(0, $qdata->options->promptpause);
        $this->assertStringContainsString('PROMPTPAUSE=no', (new \qformat_gift())->writequestion($qdata));
    }

    /**
     * GIFT files made before fields were renamed can still be imported, and
     * the feedback mode, which has been removed, is skipped without a warning.
     */
    public function test_gift_import_old_names(): void {
        $this->resetAfterTest();
        $gift = "::Old::Listen.{\nSPEAKUP\nAUDIOPROMPTTRANSCRIPT=Hello.\nAUDIOPROMPTVOICE=Kore\n" .
                "RECORDAFTERPROMPT=yes\nALLOWPAUSE=yes\nTRANSCRIPTPENALTY=30\nSHOW=comment:both\n" .
                "STATS=yes\nSTATSITEMS=words, sentences\nFEEDBACK=formative\nFEEDBACKMODE=summative\n}\n";
        ob_start();
        $questions = $this->read_gift($gift);
        $output = ob_get_clean();

        $this->assertSame('', $output);
        $question = $questions[0];
        $this->assertSame('Hello.', $question->prompttranscript);
        $this->assertSame('Kore', $question->promptvoice);
        $this->assertSame(1, $question->autorecord);
        $this->assertSame(1, $question->responsepause);
        $this->assertSame(30, $question->prompttranscriptpenalty);
        $this->assertSame('words,sentences', $question->statstypes);
        $this->assertFalse(property_exists($question, 'feedbackmode'));
    }

    /**
     * Unrecognised settings and values are skipped, with a warning.
     */
    public function test_gift_import_warnings(): void {
        $this->resetAfterTest();
        $gift = "::Warn::Listen.{\nAUDIO: Hello.\nCOLOUR=blue\nMEDIA=hologram\nSILENCE=6\nPAUSE=maybe\n" .
                "AI=Nobody, 40%\nITEMS=(nosuchtype, 5)\n}\n";
        ob_start();
        $questions = $this->read_gift($gift);
        $output = ob_get_clean();

        $this->assertStringContainsString('COLOUR', $output);
        $this->assertStringContainsString('MEDIA=hologram', $output);
        $this->assertStringContainsString('SILENCE=6', $output);
        $this->assertStringContainsString('PAUSE=maybe', $output);
        $this->assertStringContainsString('Nobody', $output);
        $this->assertStringContainsString('nosuchtype', $output);

        $question = $questions[0];
        $this->assertEquals(SPEAKUP_MEDIA_AUDIO, $question->mediatype);
        $this->assertSame(5, $question->silencestop);
        $this->assertEquals(0, $question->responsepause);
        $this->assertSame(40, $question->aiweighting);
        $this->assertSame([], $question->itemtype);
    }

    /**
     * A question exported to Moodle XML and imported again has the same
     * settings, phrases, items and audio prompt.
     */
    public function test_xml_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $provider = \qtype_speakup_test_helper::create_provider(['name' => 'Gemini']);
        $qdata = $this->create_question('prompt', ['aiassessment' => 1, 'aiproviderid' => $provider->id,
                'phraselabel' => ['', '', 'Violin & "viola"']]);
        get_file_storage()->create_file_from_string(
            ['contextid' => $qdata->contextid, 'component' => 'qtype_speakup',
                'filearea' => 'audioprompt', 'itemid' => $qdata->id, 'filepath' => '/', 'filename' => 'audioprompt.mp3'],
            'ID3 prompt audio'
        );

        $exporter = new \qformat_xml();
        $xml = $exporter->writequestion($qdata);
        $this->assertStringContainsString('<aiprovider>Gemini</aiprovider>', $xml);
        $this->assertStringNotContainsString('secret-key', $xml);
        $this->assertStringContainsString('<file name="audioprompt.mp3"', $xml);

        $importer = new \qformat_xml();
        $data = xmlize($xml);
        $imported = $importer->try_importing_using_qtypes($data['question'], null, null, 'speakup');
        $this->assertSame('speakup', $imported->qtype);
        foreach (self::FIELDS as $field) {
            $this->assertEquals($qdata->options->$field, $imported->$field, "Field $field");
        }
        $this->assertSame(['guitar', 'I have played', '/\bviolins?\b/i'], $imported->phrasematch);
        $this->assertSame(['', '', 'Violin & "viola"'], $imported->phraselabel);
        $this->assertSame(['words'], $imported->itemtype);

        $files = file_get_drafarea_files($imported->audioprompt);
        $this->assertSame(['audioprompt.mp3'], array_column($files->list, 'filename'));
    }

    /**
     * Saving a question with a transcript but no audio prompt queues the
     * audio prompt to be generated, if a speech provider is set up.
     */
    public function test_save_queues_audio_generation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // No speech provider: nothing queued.
        $qdata = $this->create_question('prompt');
        $this->assertFalse(task\generate_audio_prompt::is_pending($qdata->id));

        \qtype_speakup_test_helper::create_speech_provider();
        $qdata = $this->create_question('prompt');
        $this->assertTrue(task\generate_audio_prompt::is_pending($qdata->id));

        // No transcript: nothing queued.
        $qdata = $this->create_question('basic');
        $this->assertFalse(task\generate_audio_prompt::is_pending($qdata->id));
    }

    /**
     * Image responses are always uploaded, and are exported to GIFT with
     * their number of files, and without the settings for recordings.
     */
    public function test_image_question(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question('image', ['responsemethod' => SPEAKUP_RESPONSE_RECORD, 'maxfiles' => 9]);
        $this->assertSame(SPEAKUP_RESPONSE_UPLOAD, $qdata->options->responsemethod);
        $this->assertEquals(SPEAKUP_MAX_IMAGE_FILES, $qdata->options->maxfiles);

        $gift = (new \qformat_gift())->writequestion($qdata);
        $this->assertStringContainsString('MEDIA=image', $gift);
        $this->assertStringContainsString('MAXFILES=5', $gift);
        $this->assertStringNotContainsString('TIMELIMIT=', $gift);
        $this->assertStringNotContainsString('SILENCESTOP=', $gift);

        $imported = $this->read_gift($gift)[0];
        $this->assertSame(SPEAKUP_MEDIA_IMAGE, $imported->mediatype);
        $this->assertSame(5, $imported->maxfiles);

        $imported = $this->read_gift("::Scan::Write about your weekend.{\nSPEAKUP\nMEDIA=handwriting\nPAGES=2\n}\n")[0];
        $this->assertSame(SPEAKUP_MEDIA_IMAGE, $imported->mediatype);
        $this->assertSame(2, $imported->maxfiles);
    }

    /**
     * Import some GIFT into a category, as from the "Import" page.
     *
     * @param string $gift
     * @param \stdClass $category
     * @return string the import's output, e.g. warnings.
     */
    protected function import_gift(string $gift, \stdClass $category): string {
        $file = make_request_directory() . '/questions.txt';
        file_put_contents($file, $gift);
        $format = new \qformat_gift();
        $format->setCategory($category);
        $format->setContexts([\context::instance_by_id($category->contextid)]);
        $format->setCourse(get_site());
        $format->setFilename($file);
        $format->setRealfilename('questions.txt');
        $format->setMatchgrades('error');
        $format->setStoponerror(true);
        $format->set_display_progress(false);
        ob_start();
        $this->assertTrue($format->importpreprocess());
        $this->assertTrue($format->importprocess());
        return ob_get_clean();
    }

    /**
     * Get the saved settings of an imported question, by name.
     *
     * @param string $name
     * @return \stdClass
     */
    protected function imported(string $name): \stdClass {
        global $DB;
        $id = $DB->get_field('question', 'id', ['name' => $name], MUST_EXIST);
        return question_bank::load_question_data($id);
    }

    /**
     * A question imported from GIFT with ARCHETYPE=idnumber takes the
     * settings of that question, from the same file or from the question
     * bank, for those it does not give itself.
     */
    public function test_gift_archetype(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        \qtype_speakup_test_helper::create_provider(['name' => 'Gemini']);
        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $top = $generator->create_question_category();
        $sub = $generator->create_question_category(['parent' => $top->id, 'contextid' => $top->contextid]);

        $output = $this->import_gift('
// [id:quickfire-archetype]
::Archetype::Shared settings.{
SPEAKUP
TIMELIMIT=30
MAXPROMPTPLAYS=1
GRADING=auto
AI=Gemini, 70%
RUBRIC=Answer in \\{\\{timelimit\\}\\}.
TARGETITEM=(words, 30, 30%, /1)
TARGETPHRASE=("because", 10%, /1, partial, nocase)
}

::Season::Listen, then answer.{
AUDIO: What is your favorite season?
ARCHETYPE=quickfire-archetype
}

::Weekend::Listen, then answer.{
AUDIO: What did you do last weekend?
ARCHETYPE=quickfire-archetype
TIMELIMIT=45
TARGETITEM=(words, 40, 20%, /1)
}

::Lost::Listen, then answer.{
AUDIO: Where is it?
ARCHETYPE=no-such-question
}
', $top);

        $archetype = $this->imported('Archetype');
        $season = $this->imported('Season');
        $this->assertEquals(30, $season->options->timelimitinseconds);
        $this->assertEquals(1, $season->options->maxpromptplays);
        $this->assertEquals(1, $season->options->aiassessment);
        $this->assertEquals(70, $season->options->aiweighting);
        $this->assertEquals($archetype->options->aiproviderid, $season->options->aiproviderid);
        $this->assertSame('Answer in {{timelimit}}.', $season->options->airubric);
        $this->assertSame('What is your favorite season?', $season->options->prompttranscript);
        $this->assertSame('Listen, then answer.', $season->questiontext);
        $this->assertEquals([30], array_values(array_map(fn($i) => (float) $i->itemtarget, $season->options->targetitems)));
        $this->assertCount(1, $season->options->phrases);

        // Its own settings win, and its own target items replace the archetype's.
        $weekend = $this->imported('Weekend');
        $this->assertEquals(45, $weekend->options->timelimitinseconds);
        $this->assertEquals(1, $weekend->options->maxpromptplays);
        $this->assertEquals([40], array_values(array_map(fn($i) => (float) $i->itemtarget, $weekend->options->targetitems)));
        $this->assertCount(1, $weekend->options->phrases);

        // Not found: a warning, and the usual defaults.
        $this->assertStringContainsString('ARCHETYPE=no-such-question', $output);
        $this->assertEquals(0, $this->imported('Lost')->options->aiassessment);

        // An archetype already in the question bank, in a category above.
        $this->import_gift('
::Hometown::Listen, then answer.{
AUDIO: Tell me about your hometown.
ARCHETYPE=quickfire-archetype
}
', $sub);
        $hometown = $this->imported('Hometown');
        $this->assertEquals(30, $hometown->options->timelimitinseconds);
        $this->assertEquals(70, $hometown->options->aiweighting);
    }

    /**
     * A question imported from GIFT with PRESET=shortname takes the
     * settings of that preset, for those it does not give itself, or get
     * from its archetype.
     */
    public function test_gift_preset(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_user();
        $course = $generator->create_course();
        $generator->enrol_user($teacher->id, $course->id, 'editingteacher');
        $coursecontext = \context_course::instance($course->id);
        /** @var \core_question_generator $qgenerator */
        $qgenerator = $generator->get_plugin_generator('core_question');
        $category = $qgenerator->create_question_category(['contextid' => $coursecontext->id]);
        $speakup = $generator->get_plugin_generator('qtype_speakup');
        $speakup->create_preset([
            'name' => 'Course drill',
            'shortname' => 'drill',
            'contextid' => $coursecontext->id,
            'timelimitinseconds' => 25,
            'maxresponses' => 2,
            'items' => [['itemtype' => 'words', 'itemtarget' => 15, 'percent' => 60, 'divisor' => 1]],
        ]);
        $this->setUser($teacher);

        $output = $this->import_gift('
::Breakfast::Listen, then answer.{
AUDIO: What did you have for breakfast?
PRESET=Instant-Response
}

::Lunch::Listen, then answer.{
AUDIO: What will you have for lunch?
PRESET=drill
MAXRESPONSES=3
}

// [id:slow-archetype]
::Slow::Settings for slow questions.{
SPEAKUP
TIMELIMIT=90
}

::Dinner::Listen, then answer.{
AUDIO: What will you have for dinner?
ARCHETYPE=slow-archetype
PRESET=drill
}

::Snack::Listen, then answer.{
AUDIO: What is your favourite snack?
PRESET=no-such-preset
}
', $category);

        // The site's preset, whatever the case of its short name.
        $breakfast = $this->imported('Breakfast');
        $this->assertEquals(30, $breakfast->options->timelimitinseconds);
        $this->assertEquals(1, $breakfast->options->autorecord);
        $this->assertEquals(1, $breakfast->options->maxpromptplays);
        $this->assertSame('What did you have for breakfast?', $breakfast->options->prompttranscript);
        $this->assertEquals([20], array_values(array_map(fn($i) => (float) $i->itemtarget, $breakfast->options->targetitems)));

        // The course's preset; its own settings win.
        $lunch = $this->imported('Lunch');
        $this->assertEquals(25, $lunch->options->timelimitinseconds);
        $this->assertEquals(3, $lunch->options->maxresponses);
        $this->assertEquals([15], array_values(array_map(fn($i) => (float) $i->itemtarget, $lunch->options->targetitems)));

        // An archetype's settings win over a preset's, but the archetype has
        // no target items, so it takes the preset's.
        $dinner = $this->imported('Dinner');
        $this->assertEquals(90, $dinner->options->timelimitinseconds);
        $this->assertEquals(0, $dinner->options->maxresponses);
        $this->assertEquals([15], array_values(array_map(fn($i) => (float) $i->itemtarget, $dinner->options->targetitems)));

        // Not found: a warning, and the usual defaults.
        $this->assertStringContainsString('Preset "no-such-preset"', $output);
        $this->assertEquals(60, $this->imported('Snack')->options->timelimitinseconds);
    }

    /**
     * A question imported from Moodle XML with <preset> takes the settings
     * of that preset, for those that are not in the file.
     */
    public function test_xml_preset(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $qdata = $this->create_question('prompt');
        $xml = (new \qformat_xml())->writequestion($qdata);

        // Leave out the time limit and the target items, and add a preset.
        $xml = preg_replace('~\s*<timelimitinseconds>.*?</timelimitinseconds>~', '', $xml);
        $xml = preg_replace('~\s*<targetitem>.*?</targetitem>~s', '', $xml);
        $xml = str_replace('</question>', "  <preset>video-monologue</preset>\n</question>", $xml);

        $importer = new \qformat_xml();
        $data = xmlize($xml);
        $imported = $importer->try_importing_using_qtypes($data['question'], null, null, 'speakup');
        $this->assertSame('video-monologue', $imported->importpreset);
        $this->assertNotContains('timelimitinseconds', $imported->giftsettings);
        $this->assertContains('maxpromptplays', $imported->giftsettings);

        // Saved in the question's category, it takes the preset's settings.
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $imported->category = $category->id;
        $imported->context = \context::instance_by_id($category->contextid);
        $imported->name = 'From XML';
        $saved = question_bank::get_qtype('speakup')->save_question((object) ['qtype' => 'speakup'], $imported);
        $options = question_bank::load_question_data($saved->id)->options;
        $this->assertEquals(180, $options->timelimitinseconds);
        // The settings in the file win.
        $this->assertSame('audio', $options->mediatype);
        $this->assertEquals(2, $options->maxpromptplays);
        $this->assertEquals([250], array_values(array_map(fn($i) => (float) $i->itemtarget, $options->targetitems)));
        $this->assertCount(3, $options->phrases);
    }
}
