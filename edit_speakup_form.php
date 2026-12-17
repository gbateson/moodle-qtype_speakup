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
 * SpeakUp question editing form.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/repository/lib.php');

/**
 * The edit form for SpeakUp questions.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_speakup_edit_form extends question_edit_form {
    /** Longest audio prompt a teacher can record on this form, in seconds. */
    const AUDIO_PROMPT_MAX_SECONDS = 300;

    /** @var \qtype_speakup\preset|null the preset that a new question starts from, if any. */
    protected $preset = null;

    #[\Override]
    protected function definition_inner($mform) {
        $plugin = 'qtype_speakup';

        // Set form id for precise CSS targeting.
        // Id will be set to 'speakup_edit_form'.
        $this->set_form_id($mform);

        // Subtotals of the target items and phrases, phrase boxes that grow
        // to fit their text, and scrolling to new rows after "Add".
        global $PAGE;
        $PAGE->requires->strings_for_js(['subtotal'], 'qtype_speakup');
        $PAGE->requires->js_call_amd('qtype_speakup/editform', 'init');

        // The core form adds the "ID number" field before calling this method.
        if ($mform->elementExists('idnumber')) {
            $mform->getElement('idnumber')->setLabel(get_string('questionidnumber', $plugin));
        }

        // A new question can start from a preset.
        $this->add_preset_menu($mform);

        $name = 'promptheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->setExpanded($name, true);

        $this->add_audio_prompt($mform, $plugin);

        $name = 'responseheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->setExpanded($name, true);

        $name = 'mediatype';
        $label = get_string($name, $plugin);
        $options = [
            SPEAKUP_MEDIA_AUDIO => get_string('mediatype_audio', $plugin),
            SPEAKUP_MEDIA_VIDEO => get_string('mediatype_video', $plugin),
            SPEAKUP_MEDIA_IMAGE => get_string('mediatype_image', $plugin),
        ];
        $mform->addElement('select', $name, $label, $options);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, SPEAKUP_MEDIA_AUDIO);

        $name = 'responsemethod';
        $label = get_string($name, $plugin);
        $options = [
            SPEAKUP_RESPONSE_RECORD => get_string('responsemethod_record', $plugin),
            SPEAKUP_RESPONSE_UPLOAD => get_string('responsemethod_upload', $plugin),
        ];
        $mform->addElement('select', $name, $label, $options);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, SPEAKUP_RESPONSE_RECORD);

        $name = 'timelimitinseconds';
        $label = get_string($name, $plugin);
        $mform->addElement('duration', $name, $label);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 60);

        $name = 'responsepause';
        $label = get_string($name, $plugin);
        $mform->addElement('advcheckbox', $name, $label);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        // Pausing only applies to live recording.
        $mform->hideIf($name, 'responsemethod', 'eq', SPEAKUP_RESPONSE_UPLOAD);

        // Stop recording after a silence (see startSilenceDetection() in
        // amd/src/avrecording.js).
        $name = 'silencestop';
        $menu = [0 => get_string('never')];
        foreach ([2, 3, 4, 5, 7, 10, 15] as $seconds) {
            $menu[$seconds] = get_string('numseconds', 'moodle', $seconds);
        }
        $mform->addElement('select', $name, get_string($name, $plugin), $menu);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'responsemethod', 'eq', SPEAKUP_RESPONSE_UPLOAD);

        $name = 'maxresponses';
        $menu = [0 => get_string('unlimited')];
        for ($i = 1; $i <= 10; $i++) {
            $menu[$i] = $i;
        }
        $mform->addElement('select', $name, get_string($name, $plugin), $menu);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);

        // Images (e.g. scans of handwriting) are always uploaded, and have
        // no length. When "Image" is chosen, the form's JavaScript also sets
        // the response method to "Upload" (see amd/src/editform.js), so the
        // settings that depend on it are shown or hidden too.
        foreach (['timelimitinseconds', 'responsepause', 'responsemethod', 'silencestop', 'maxresponses'] as $field) {
            $mform->hideIf($field, 'mediatype', 'eq', SPEAKUP_MEDIA_IMAGE);
        }

        // For images: the most files (e.g. pages) a student can upload.
        $name = 'maxfiles';
        $menu = [];
        for ($i = 1; $i <= SPEAKUP_MAX_IMAGE_FILES; $i++) {
            $menu[$i] = $i;
        }
        $mform->addElement('select', $name, get_string($name, $plugin), $menu);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 1);
        $mform->hideIf($name, 'mediatype', 'neq', SPEAKUP_MEDIA_IMAGE);

        // The language the student is expected to speak. Used for live
        // browser transcription, and as a hint to the AI when transcribing.
        $name = 'sttlanguage';
        $label = get_string($name, $plugin);
        $mform->addElement('text', $name, $label, ['size' => 10]);
        $mform->setType($name, PARAM_ALPHANUMEXT); // Restricts to e.g. en-US, ja-JP style tags.
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 'en-US');

        // Uploaded files have no live transcript, so an AI provider must
        // transcribe them. Without AI assessment, it is chosen here, and saved
        // in the same aiproviderid field as the AI provider (see
        // data_preprocessing() and qtype_speakup::save_question_options()).
        // With AI assessment, the AI provider in the AI assessment settings
        // does it, so a note says so instead. The menu and the note are two
        // rows with the same label, of which only one is shown. (They cannot
        // be one group, as hideIf() cannot hide a static element in a group.)
        $name = 'transcriptionproviderid';
        $label = get_string($name, $plugin);
        $this->add_provider_menu($name, $label, true);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->hideIf($name, 'aiassessment', 'checked');

        // The "form-control-plaintext" class lines the note up with its label.
        $note = 'transcriptionprovidernote';
        $mform->addElement('static', $note, $label, html_writer::div(get_string($note, $plugin), 'form-control-plaintext'));
        $mform->addHelpButton($note, $name, $plugin);
        $mform->hideIf($note, 'aiassessment', 'notchecked');

        foreach ([$name, $note] as $field) {
            $mform->hideIf($field, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
            $mform->hideIf($field, 'responsemethod', 'neq', SPEAKUP_RESPONSE_UPLOAD);
        }

        $name = 'gradingheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->setExpanded($name, true);

        $name = 'gradingmethod';
        $label = get_string($name, $plugin);
        $options = [
            SPEAKUP_GRADING_AUTO => get_string('gradingmethod_auto', $plugin),
            SPEAKUP_GRADING_MANUAL => get_string('gradingmethod_manual', $plugin),
        ];
        $mform->addElement('select', $name, $label, $options);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, SPEAKUP_GRADING_AUTO);

        $percentmenu = $this->get_percent_menu();

        // Target items, shown only for automated grading: "Target for
        // [item] is [count]. Award up to [percent] [divided by n] of the
        // question grade", e.g. for words, unique words or speech rate.
        $name = 'itemsheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setExpanded($name, true);

        $itemmenu = [];
        foreach (\qtype_speakup\text_stats::get_item_types() as $type) {
            $itemmenu[$type] = get_string('item' . $type, $plugin);
        }
        $divisormenu = $this->get_divisor_menu();
        // Two rows per item, as for target phrases: "Target for [item] is
        // [count]." and "Award up to [percent] [divided by n] of the
        // question grade." The second row's label is hidden on medium and
        // larger screens (see styles.css).
        $elements = [
            $mform->createElement('group', 'itemgroup', get_string('itemgroup', $plugin), [
                $mform->createElement('static', '', '', get_string('itemtext1', $plugin)),
                $mform->createElement('select', 'itemtype', '', $itemmenu),
                $mform->createElement('static', '', '', get_string('itemtext2', $plugin)),
                $mform->createElement('text', 'itemtarget', '', ['size' => 4]),
                $mform->createElement('static', '', '', get_string('itemtext3', $plugin)),
            ], [' ', ' ', ' ', ''], false), // No space before the full stop.
            $mform->createElement('group', 'itemaward', get_string('itemaward', $plugin), [
                $mform->createElement('static', '', '', get_string('itemtext4', $plugin)),
                $mform->createElement('select', 'itempercent', '', $percentmenu),
                $mform->createElement('select', 'itemdivisor', '', $divisormenu),
                $mform->createElement('static', '', '', get_string('itemtext5', $plugin)),
            ], ' ', false),
        ];
        // The default item depends on the response language: characters
        // for languages written without spaces (e.g. Japanese), else words.
        $lang = $this->question->options->sttlanguage ?? 'en-US';
        $options = [
            'itemgroup' => ['helpbutton' => ['itemgroup', $plugin]],
            'itemtype' => ['type' => PARAM_ALPHA],
            'itemtarget' => ['type' => PARAM_RAW_TRIMMED],
            'itempercent' => ['type' => PARAM_INT],
            'itemdivisor' => ['type' => PARAM_INT],
        ];
        $saved = count($this->question->options->targetitems ?? []);
        $defaults = [
            'itemtype' => \qtype_speakup\text_stats::get_default_item_type($lang),
            'itempercent' => 0,
            'itemdivisor' => 1,
        ];
        $repeatno = $this->add_repeat_rows($mform, 'item', $elements, $options, $saved, $defaults);
        for ($i = 0; $i < $repeatno; $i++) {
            $mform->hideIf('itemgroup[' . $i . ']', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
            $mform->hideIf('itemaward[' . $i . ']', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        }
        $mform->hideIf('itemaddgroup', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);

        // Target phrases, shown only for automated grading.
        // Modelled on qtype_essayautograde's target phrases: "If [phrase] is
        // used, award [percent] [divided by n] of the question grade".
        $name = 'phrasesheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setExpanded($name, true);
        // If all elements in a section are hidden, using the "d-none" class,
        // we want to hide the section header, but this cannot be done using
        // hideIf() or by adding a CSS class. Instead, a separate CSS rule is
        // added to styles.css for each header that must be hidden when empty.

        $fullmatchmenu = [
            0 => get_string('phrasefullmatch0', $plugin),
            1 => get_string('phrasefullmatch1', $plugin),
        ];
        $casesensitivemenu = [
            0 => get_string('phrasecasesensitive0', $plugin),
            1 => get_string('phrasecasesensitive1', $plugin),
        ];

        $elements = [
            $mform->createElement('group', 'phrasegroup', get_string('phrasegroup', $plugin), [
                $mform->createElement('static', '', '', get_string('phrasetext1', $plugin)),
                $mform->createElement('text', 'phrasematch', '', ['size' => 15]),
                $mform->createElement('static', '', '', get_string('phrasetext2', $plugin)),
                $mform->createElement('select', 'phrasepercent', '', $percentmenu),
                $mform->createElement('select', 'phrasedivisor', '', $divisormenu),
                $mform->createElement('static', '', '', get_string('phrasetext3', $plugin)),
            ], ' ', false),
            $mform->createElement('group', 'phraseoptions', get_string('phraseoptions', $plugin), [
                $mform->createElement('select', 'phrasefullmatch', '', $fullmatchmenu),
                $mform->createElement('select', 'phrasecasesensitive', '', $casesensitivemenu),
            ], ' ', false),
            $mform->createElement('text', 'phraselabel', get_string('phraselabelno', $plugin), [
                // Without JavaScript; with it, the box fits its placeholder or text.
                'size' => 30,
                'placeholder' => get_string('phraselabelplaceholder', $plugin),
            ]),
        ];
        $options = [
            'phrasegroup' => ['helpbutton' => ['phrasegroup', $plugin]],
            'phrasematch' => ['type' => PARAM_RAW_TRIMMED],
            'phraselabel' => ['type' => PARAM_TEXT, 'helpbutton' => ['phraselabel', $plugin]],
            'phrasepercent' => ['type' => PARAM_INT],
            'phrasedivisor' => ['type' => PARAM_INT],
            'phrasefullmatch' => ['type' => PARAM_INT],
            'phrasecasesensitive' => ['type' => PARAM_INT],
        ];

        $saved = count($this->question->options->phrases ?? []);
        $defaults = ['phrasepercent' => 0, 'phrasedivisor' => 1];
        $repeatno = $this->add_repeat_rows($mform, 'phrase', $elements, $options, $saved, $defaults);
        for ($i = 0; $i < $repeatno; $i++) {
            $mform->hideIf('phrasegroup[' . $i . ']', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
            $mform->hideIf('phraseoptions[' . $i . ']', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
            $mform->hideIf('phraselabel[' . $i . ']', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        }
        $mform->hideIf('phraseaddgroup', 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);

        // AI assessment settings, shown only for automated grading.
        $name = 'aisettings';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setExpanded($name, true);
        // See styles.css for the CSS rule (#id_aisettings) that hides this
        // header when every field within it is hidden by hideIf() below.

        $name = 'aiassessment';
        $label = get_string($name, $plugin);
        $mform->addElement('advcheckbox', $name, $label);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);

        $name = 'aiweighting';
        $label = get_string($name, $plugin);
        $options = [];
        for ($i = 100; $i >= 0; $i--) {
            $options[$i] = $i . '%';
        }
        $mform->addElement('select', $name, $label, $options);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 100);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        $mform->hideIf($name, 'aiassessment', 'notchecked');

        $name = 'airubric';
        $label = get_string($name, $plugin);
        $options = ['rows' => 6];
        $mform->addElement('textarea', $name, $label, $options);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        $mform->hideIf($name, 'aiassessment', 'notchecked');

        $name = 'aiproviderid';
        $label = get_string($name, $plugin);
        $this->add_provider_menu($name, $label, false);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        $mform->hideIf($name, 'aiassessment', 'notchecked');

        // For video responses: whether the AI also sees the video (e.g. to
        // assess gestures and eye contact), or only hears the sound.
        $name = 'aiaudioonly';
        $mform->addElement('advcheckbox', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        $mform->hideIf($name, 'mediatype', 'neq', SPEAKUP_MEDIA_VIDEO);

        // Who sees each grading detail, for automated grading. As in
        // qtype_essayautograde: nobody, students only, teachers only, or both.
        $name = 'showheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setExpanded($name, false);

        $showmenu = [
            SPEAKUP_SHOW_NONE => get_string('no'),
            SPEAKUP_SHOW_STUDENTS_ONLY => get_string('showtostudentsonly', $plugin),
            SPEAKUP_SHOW_TEACHERS_ONLY => get_string('showtoteachersonly', $plugin),
            SPEAKUP_SHOW_TEACHERS_AND_STUDENTS => get_string('showtoteachersandstudents', $plugin),
        ];
        foreach (['showcomment', 'showtranscript', 'showitems', 'showphrases', 'showcalculation'] as $name) {
            $mform->addElement('select', $name, get_string($name, $plugin), $showmenu);
            $mform->addHelpButton($name, $name, $plugin);
            $mform->setDefault($name, SPEAKUP_SHOW_TEACHERS_AND_STUDENTS);
            $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
        }

        // Statistics about the transcript: whether to show them, and which
        // ones. Those that need sentences are only shown when the transcript
        // was made by AI, since the live transcript has no punctuation.
        $name = 'showstats';
        $mform->addElement('selectyesno', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);

        foreach (['statsgroup' => false, 'statsaigroup' => true] as $name => $needsai) {
            $checkboxes = [];
            foreach (\qtype_speakup\text_stats::get_stat_types($needsai) as $type) {
                // No setDefault() here: a default for "statstypes[...]" would
                // override the saved value. See data_preprocessing() instead.
                $checkboxes[] = $mform->createElement(
                    'advcheckbox',
                    'statstypes[' . $type . ']',
                    '',
                    get_string('item' . $type, $plugin)
                );
            }
            // As in qtype_essayautograde, a full-width span between the
            // checkboxes puts each one on its own line.
            $linebreak = html_writer::tag('span', '', ['class' => 'w-100']);
            $mform->addGroup($checkboxes, $name, get_string($name, $plugin), $linebreak, false);
            $mform->addHelpButton($name, $name, $plugin);
            $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);
            $mform->hideIf($name, 'showstats', 'eq', 0);
        }
        $mform->setType('statstypes', PARAM_BOOL);

        $this->add_save_preset($mform);
    }

    /**
     * For a new question, add a menu of the presets it can start from, at
     * the top of the form, with a button to use the chosen one. The button
     * reloads the form with the preset's settings, target items and target
     * phrases (see set_data()). With JavaScript, choosing a preset is enough.
     *
     * The preset is given by the "preset" parameter: the menu itself, or
     * the URL after the button has been pressed.
     *
     * @param MoodleQuickForm $mform
     */
    protected function add_preset_menu($mform): void {
        global $PAGE, $USER;
        if (!empty($this->question->id)) {
            return;
        }
        $presets = \qtype_speakup\preset::get_visible($this->context, (int) $USER->id);
        if (!$presets) {
            return;
        }

        $presetid = optional_param('preset', 0, PARAM_INT);
        if ($presetid && !isset($presets[$presetid])) {
            $presetid = 0;
        }

        // The button reloads the page with the chosen preset in the URL,
        // so that the form starts again from its settings.
        if (optional_param('usepreset', '', PARAM_RAW) !== '') {
            $url = new moodle_url($PAGE->url);
            if ($presetid) {
                $url->param('preset', $presetid);
            } else {
                $url->remove_params('preset');
            }
            redirect($url);
        }

        if ($presetid) {
            $this->preset = $presets[$presetid];
            $this->question->options = $this->add_preset_options($this->question->options ?? new stdClass());
        }

        $plugin = 'qtype_speakup';
        $menu = [0 => get_string('presetnone', $plugin)];
        foreach ($presets as $id => $preset) {
            $menu[$id] = $preset->get_display_name();
        }
        // Register the button before making it, so that it skips the
        // form's validation in the browser, as "Cancel" does.
        $mform->registerNoSubmitButton('usepreset');
        $group = $mform->createElement('group', 'presetgroup', get_string('preset', $plugin), [
            $mform->createElement('select', 'preset', '', $menu),
            $mform->createElement('submit', 'usepreset', get_string('usepreset', $plugin)),
        ], ' ', false);
        $first = $mform->elementExists('category') ? 'category' : 'name';
        $mform->insertElementBefore($group, $first);
        $mform->addHelpButton('presetgroup', 'preset', $plugin);
        $mform->setType('preset', PARAM_INT);
        $mform->setDefault('preset', $presetid);
    }

    /**
     * Add a section where the teacher can save the settings, target items and
     * target phrases of the question as a preset, for new questions to start
     * from: a new preset, or one that replaces a preset with the same short
     * name. It is saved with the question (see qtype_speakup::save_question_options()).
     *
     * @param MoodleQuickForm $mform
     */
    protected function add_save_preset($mform): void {
        global $USER;
        $plugin = 'qtype_speakup';

        $name = 'presetsaveheader';
        $mform->addElement('header', $name, get_string($name, $plugin));
        $mform->setExpanded($name, false);

        $name = 'savepreset';
        $mform->addElement('advcheckbox', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);

        $name = 'presetname';
        $mform->addElement('text', $name, get_string($name, $plugin), ['size' => 40]);
        $mform->setType($name, PARAM_TEXT);

        $name = 'presetshortname';
        $mform->addElement('text', $name, get_string($name, $plugin), ['size' => 20]);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setType($name, PARAM_RAW_TRIMMED);

        $name = 'presetdescription';
        $mform->addElement('textarea', $name, get_string($name, $plugin), ['rows' => 2, 'cols' => 60]);
        $mform->setType($name, PARAM_TEXT);

        $name = 'presetcontextid';
        $menu = \qtype_speakup\preset::get_save_contexts($this->context, (int) $USER->id);
        $mform->addElement('select', $name, get_string($name, $plugin), $menu);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setType($name, PARAM_INT);

        $name = 'presetreplace';
        $mform->addElement('advcheckbox', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);

        foreach (['presetname', 'presetshortname', 'presetdescription', 'presetcontextid', 'presetreplace'] as $name) {
            $mform->hideIf($name, 'savepreset', 'notchecked');
        }

        // A link to the page that manages presets, in a new tab, so that
        // what is typed on this form is kept.
        $link = html_writer::link(
            \qtype_speakup\local\presets_page::get_url($this->context),
            get_string('managepresets', $plugin),
            ['target' => '_blank']
        );
        $mform->addElement('static', 'managepresets', '', $link);
    }

    /**
     * Add the settings, target items and target phrases of the preset to the
     * options of a new question, as if they had been saved.
     *
     * @param stdClass $options the options of the question.
     * @return stdClass the options, with those of the preset.
     */
    protected function add_preset_options(stdClass $options): stdClass {
        foreach ($this->preset->get_settings($this->context) as $field => $value) {
            $options->$field = $value;
        }
        $options->targetitems = [];
        foreach ($this->preset->items as $item) {
            $options->targetitems[] = (object) $item;
        }
        $options->phrases = [];
        foreach ($this->preset->phrases as $phrase) {
            $options->phrases[] = (object) $phrase;
        }
        return $options;
    }

    #[\Override]
    public function set_data($question) {
        // A new question starts from the preset, if one was chosen. The
        // core form copies the options to the form's fields.
        if ($this->preset && empty($question->id)) {
            $question->options = $this->add_preset_options($question->options ?? new stdClass());
        }
        parent::set_data($question);
    }

    /**
     * Set the id of this form. This is useful for CSS styling.
     * Default ID is class name with backslashes converted to
     * underscore minus initial underscore and plugin type.
     *
     * @param object $mform representing the Moodle form
     * @param string $id (optional, default='') the new form id
     * @return mixed default value of setting
     */
    public function set_form_id($mform, $id = '') {
        if ($id == '') {
            $id = str_replace('\\', '_', get_called_class());
            $id = substr($id, strpos($id, '_', 1) + 1);
        }
        $attributes = $mform->getAttributes();
        $attributes['id'] = $id;
        $mform->setAttributes($attributes);
    }

    /**
     * Add the audio prompt: a widget to record the prompt, upload an audio
     * file, or delete the prompt (see amd/src/audioprompt.js).
     *
     * Like a file picker, it works on a draft file area, whose id is in the
     * hidden "audioprompt" field (see data_preprocessing()), and which is
     * saved by qtype_speakup::save_question_options().
     *
     * @param MoodleQuickForm $mform
     * @param string $plugin
     */
    protected function add_audio_prompt($mform, string $plugin) {
        global $CFG, $OUTPUT, $PAGE, $USER;

        $name = 'audioprompt';
        $mform->addElement('hidden', $name);
        $mform->setType($name, PARAM_INT);

        $id = 'qtype_speakup-audioprompt';
        $extensions = array_values(array_unique(file_get_typegroup('extension', ['audio'])));
        $html = $OUTPUT->render_from_template('qtype_speakup/audioprompt_editor', [
            'id' => $id,
            'accept' => implode(',', array_merge(['audio/*'], $extensions)),
            'recorder' => [
                'filename' => 'audioprompt.ogg', // Converted to audioprompt.mp3 before it is uploaded.
                'widgetname' => get_string('recordaudioprompt', $plugin),
                'maxrecordingduration' => self::AUDIO_PROMPT_MAX_SECONDS,
                'allowpausing' => true,
                'hasrecording' => false, // The JavaScript shows any existing prompt.
                'recordingurl' => '',
                'candownload' => true,
            ],
        ]);
        $mform->addElement('static', 'audiopromptwidget', get_string($name, $plugin), $html);
        $mform->addHelpButton('audiopromptwidget', $name, $plugin);

        // A transcript of the prompt, e.g. for students who cannot hear it.
        // While the teacher records, the browser's speech recognition fills
        // it in (see amd/src/audioprompt.js), and the teacher can correct it.
        $name = 'prompttranscript';
        $mform->addElement('textarea', $name, get_string($name, $plugin), ['rows' => 3, 'cols' => 60]);
        $mform->setType($name, PARAM_TEXT);
        $mform->addHelpButton($name, $name, $plugin);

        // Without an audio prompt, one is generated from the transcript when
        // the question is saved, if a speech provider is set up (see
        // classes/task/generate_audio_prompt.php).
        if (\qtype_speakup\ai_provider::is_tts_available($this->context, (int) $USER->id)) {
            $questionid = (int) ($this->question->id ?? 0);
            if ($questionid && \qtype_speakup\task\generate_audio_prompt::is_pending($questionid)) {
                $note = get_string('audiopromptpending', $plugin);
            } else {
                $note = get_string('audiopromptgeneratenote', $plugin);
            }
            $mform->addElement('static', 'audiopromptgenerate', '', html_writer::div($note, 'small text-muted'));

            $this->add_voice_menu($mform, $plugin);
        }

        $name = 'prompttranscriptdisplay';
        $mform->addElement('select', $name, get_string($name, $plugin), [
            SPEAKUP_PROMPTTRANSCRIPT_HIDE => get_string('no'),
            SPEAKUP_PROMPTTRANSCRIPT_COLLAPSED => get_string('prompttranscriptcollapsed', $plugin),
            SPEAKUP_PROMPTTRANSCRIPT_EXPANDED => get_string('prompttranscriptexpanded', $plugin),
        ]);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, SPEAKUP_PROMPTTRANSCRIPT_COLLAPSED);

        // The penalty only applies to the collapsed transcript (students
        // choose to show it), and only to automated grading.
        $name = 'prompttranscriptpenalty';
        $mform->addElement('select', $name, get_string($name, $plugin), $this->get_percent_menu());
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'prompttranscriptdisplay', 'neq', SPEAKUP_PROMPTTRANSCRIPT_COLLAPSED);
        $mform->hideIf($name, 'gradingmethod', 'neq', SPEAKUP_GRADING_AUTO);

        // Whether students can pause the prompt (see amd/src/promptcontrol.js).
        // Without pausing, the prompt plays to the end once started, so that
        // students cannot stop it to get more time to prepare their answer.
        $name = 'promptpause';
        $mform->addElement('advcheckbox', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 1);

        $menu = [0 => get_string('unlimited')];
        for ($i = 1; $i <= 10; $i++) {
            $menu[$i] = $i;
        }
        $name = 'maxpromptplays';
        $mform->addElement('select', $name, get_string($name, $plugin), $menu);
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);

        // The prompt is the audio prompt, or else the first audio player in
        // the question text (see amd/src/promptcontrol.js).
        $name = 'autorecord';
        $mform->addElement('advcheckbox', $name, get_string($name, $plugin));
        $mform->addHelpButton($name, $name, $plugin);
        $mform->setDefault($name, 0);
        $mform->hideIf($name, 'responsemethod', 'eq', SPEAKUP_RESPONSE_UPLOAD);
        $mform->hideIf($name, 'mediatype', 'eq', SPEAKUP_MEDIA_IMAGE);

        $repositories = repository::get_instances(['type' => 'upload', 'currentcontext' => $this->context]);
        if (empty($repositories)) {
            return;
        }
        $settings = [
            'audioBitRate' => SPEAKUP_AUDIO_BITRATE,
            'uploadRepositoryId' => (int) reset($repositories)->id,
            'contextId' => $this->context->id,
            'maxUploadSize' => (int) get_user_max_upload_file_size($this->context, $CFG->maxbytes),
            'acceptedTypes' => $extensions,
        ];
        $strings = array_merge(
            $PAGE->get_renderer('qtype_speakup')->strings_for_js(),
            ['audiopromptdeleted', 'fileuploaded', 'uploadfile', 'uploadwrongtypeaudio', 'uploadtoobig']
        );
        $PAGE->requires->strings_for_js(array_unique($strings), 'qtype_speakup');
        $PAGE->requires->js_call_amd('qtype_speakup/audioprompt', 'init', [$id, $settings]);
    }

    /**
     * Add the voice for audio prompts made from their transcripts: a menu of
     * the speech provider's voices, in groups of male and female voices,
     * with "Another voice" at the end, which shows a box to type the voice
     * in, a "Listen" button that plays a sample of the chosen voice saying the
     * start of the transcript (see amd/src/voicesample.js), and a link to a
     * page where all the provider's voices can be heard. Without a list of
     * voices, e.g. for a provider made from no preset, the voice is typed.
     *
     * @param MoodleQuickForm $mform
     * @param string $plugin
     */
    protected function add_voice_menu($mform, string $plugin) {
        global $PAGE, $USER;

        $name = 'promptvoice';
        $label = get_string($name, $plugin);
        $provider = \qtype_speakup\ai_provider::get_tts_provider($this->context, (int) $USER->id);
        $voices = $provider ? $provider->get_voices() : [];

        // The question's own voice stays in the menu, even if the provider does not list it.
        $current = trim((string) ($this->question->options->promptvoice ?? ''));
        if ($current !== '' && !isset($voices[$current])) {
            $voices[$current] = ['name' => $current, 'gender' => ''];
        }

        if (empty($voices)) {
            $mform->addElement('text', $name, $label, ['size' => 20]);
            $mform->setType($name, PARAM_TEXT);
            $mform->addHelpButton($name, $name, $plugin);
        } else {
            // Empty groups are left out of the menu.
            $groups = [
                'default' => ['' => $this->get_default_voice_label($voices, $provider)],
                'male' => [],
                'female' => [],
                '' => [],
            ];
            foreach ($voices as $voice => $info) {
                $groups[$info['gender']][$voice] = $info['name'];
            }
            $groups[''][SPEAKUP_VOICE_OTHER] = get_string('promptvoiceotheroption', $plugin);
            $menu = [];
            foreach ($groups as $group => $options) {
                $menu[get_string('voices' . ($group === '' ? 'other' : $group), $plugin)] = $options;
            }
            $mform->addElement('selectgroups', $name, $label, $menu);
            $mform->setType($name, PARAM_TEXT);
            $mform->addHelpButton($name, $name, $plugin);

            $other = $name . 'other';
            $mform->addElement('text', $other, get_string($other, $plugin), ['size' => 20]);
            $mform->setType($other, PARAM_TEXT);
            $mform->hideIf($other, $name, 'neq', SPEAKUP_VOICE_OTHER);
        }

        // The "Listen" button, and the page with all the voices.
        $html = html_writer::tag('button', get_string('voicesample', $plugin), [
            'type' => 'button',
            'class' => 'btn btn-secondary btn-sm',
            'data-action' => 'qtype_speakup-voicesample',
        ]);
        $html .= html_writer::span('', 'small text-muted ms-2 ml-2', [
            'data-region' => 'qtype_speakup-voicesamplestatus',
            'aria-live' => 'polite',
        ]);
        $url = $provider ? $provider->get_voices_url() : '';
        if ($url !== '') {
            $html .= html_writer::div(html_writer::link($url, get_string('voicesall', $plugin), [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
                'title' => get_string('opensinnewwindow'),
            ]), 'small mt-1');
        }
        $mform->addElement('static', 'promptvoicesample', '', $html);

        $PAGE->requires->strings_for_js(['voicesampleloading', 'voicesamplestop', 'voicesample'], $plugin);
        $PAGE->requires->js_call_amd('qtype_speakup/voicesample', 'init', [$this->context->id]);
    }

    /**
     * Get the label of the default voice in the voice menu: the voice that a
     * question with no voice gets, if it does not depend on the question's
     * language.
     *
     * @param array $voices voice => ['name' => string, 'gender' => string].
     * @param \tool_aibridge\provider|null $provider
     * @return string
     */
    protected function get_default_voice_label(array $voices, ?\tool_aibridge\provider $provider): string {
        $plugin = 'qtype_speakup';
        if (trim((string) get_config($plugin, 'ttsvoices')) !== '') {
            return get_string('promptvoicedefaultlanguage', $plugin);
        }
        $voice = trim((string) get_config($plugin, 'ttsvoice'));
        if ($voice === '' && $provider) {
            $voice = trim($provider->get_token_defaults()['VOICE'] ?? '');
        }
        if ($voice === '') {
            return get_string('promptvoicedefault', $plugin);
        }
        return get_string('promptvoicedefaultname', $plugin, $voices[$voice]['name'] ?? $voice);
    }

    /**
     * Add a menu of the AI providers that can be used where the question is,
     * from the AI bridge, with "Automatic" first. If there are none, say where
     * to set one up.
     *
     * @param string $name
     * @param string $label
     * @param bool $multimodalonly only providers that receive the files themselves.
     */
    protected function add_provider_menu(string $name, string $label, bool $multimodalonly): void {
        $mform = $this->_form;
        $plugin = 'qtype_speakup';
        if (!\qtype_speakup\ai_provider::is_available($this->context, $multimodalonly)) {
            $url = \qtype_speakup\ai_provider::get_manage_url($this->context);
            $mform->addElement('static', $name, $label, get_string('noaiproviders', $plugin, $url->out()));
            return;
        }
        $menu = [0 => get_string('aiproviderauto', $plugin)]
                + \qtype_speakup\ai_provider::get_menu($this->context, $multimodalonly);
        // Keep the question's own provider, even if it is not shared here.
        $current = (int) ($this->question->options->aiproviderid ?? 0);
        if ($current && !isset($menu[$current])) {
            $providername = \qtype_speakup\ai_provider::get_name($current);
            if ($providername !== '') {
                $menu[$current] = $providername;
            }
        }
        $mform->addElement('select', $name, $label, $menu);
        $mform->setType($name, PARAM_INT);
    }

    /**
     * Get a menu of percentages, 100% down to 0%.
     *
     * @return array percent => label
     */
    protected function get_percent_menu(): array {
        $menu = [];
        for ($i = 100; $i >= 0; $i--) {
            $menu[$i] = $i . '%';
        }
        return $menu;
    }

    /**
     * Get a menu of divisors for target items and phrases: "exactly",
     * "divided by 2" ... "divided by 20".
     *
     * @return array divisor => label
     */
    protected function get_divisor_menu(): array {
        $menu = [];
        for ($i = 1; $i <= 20; $i++) {
            $menu[$i] = ($i == 1) ? get_string('divisor1', 'qtype_speakup') : get_string('divisorn', 'qtype_speakup', $i);
        }
        return $menu;
    }

    /**
     * Add repeated rows (e.g. target phrases), with an "Add [n more]"
     * button and menu, as in qtype_essayautograde.
     *
     * Element names follow the $type: e.g. for "phrase", the number of rows
     * is in "phraserepeats", the button is "phraseadd", the menu is
     * "phraseaddcount", and both are in the group "phraseaddgroup". The
     * menu labels use the strings "addmore{$type}1" and "addmore{$type}s".
     * (The number of rows is not "{$type}count", because target items
     * already have an "itemtarget" field: the target.)
     *
     * Defaults are only set on new rows, i.e. those after the saved ones.
     * (repeat_elements()'s own "default" option would also overwrite the
     * values of saved rows.)
     *
     * @param MoodleQuickForm $mform
     * @param string $type e.g. "phrase"
     * @param array $elements the elements in each row.
     * @param array $options options for repeat_elements().
     * @param int $saved number of rows the question already has.
     * @param array $defaults element name => default value, for new rows.
     * @return int the number of rows added.
     */
    protected function add_repeat_rows(
        $mform,
        string $type,
        array $elements,
        array $options,
        int $saved,
        array $defaults
    ): int {
        // Only the saved rows are shown at first, with no empty row (as in
        // qtype_essayautograde). Teachers add rows with the "Add" button.
        $repeats = $saved;
        $plugin = 'qtype_speakup';
        $addname = $type . 'add';
        $addcountname = $type . 'addcount';
        $addcount = optional_param($addcountname, 1, PARAM_INT);

        $repeatno = $this->repeat_elements(
            $elements,
            $repeats,
            $options,
            $type . 'repeats',
            $addname,
            $addcount,
            get_string('add'),
            true
        );

        // Replace repeat_elements()'s own "Add" button with a button and a
        // menu of how many rows to add.
        $mform->removeElement($addname);
        $menu = [];
        for ($i = 1; $i <= 10; $i++) {
            $menu[$i] = ($i == 1) ? get_string('addmore' . $type . '1', $plugin)
                                  : get_string('addmore' . $type . 's', $plugin, $i);
        }
        $mform->addGroup([
            $mform->createElement('submit', $addname, get_string('add')),
            $mform->createElement('select', $addcountname, '', $menu),
        ], $addname . 'group', '', ' ', false);
        $mform->registerNoSubmitButton($addname);
        $mform->setDefault($addcountname, $addcount);
        $mform->setType($addcountname, PARAM_INT);

        for ($i = $saved; $i < $repeatno; $i++) {
            foreach ($defaults as $name => $value) {
                $mform->setDefault($name . '[' . $i . ']', $value);
            }
        }

        return $repeatno;
    }

    #[\Override]
    public function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);

        // Copy the saved audio prompt (if any) into a draft file area, for
        // the audio prompt widget (see add_audio_prompt()).
        $draftitemid = file_get_submitted_draft_itemid('audioprompt');
        file_prepare_draft_area(
            $draftitemid,
            $this->context->id,
            'qtype_speakup',
            'audioprompt',
            empty($question->id) ? null : (int) $question->id,
            ['subdirs' => 0, 'maxfiles' => 1]
        );
        $question->audioprompt = $draftitemid;

        // The transcription provider is stored in aiproviderid.
        if (isset($question->options->aiproviderid)) {
            $question->transcriptionproviderid = $question->options->aiproviderid;
        }

        // Target phrases.
        $question->phrasematch = [];
        $question->phraselabel = [];
        $question->phrasepercent = [];
        $question->phrasedivisor = [];
        $question->phrasefullmatch = [];
        $question->phrasecasesensitive = [];
        foreach ($question->options->phrases ?? [] as $row) {
            $question->phrasematch[] = $row->phrasetext;
            $question->phraselabel[] = (string) $row->phraselabel;
            $question->phrasepercent[] = (int) $row->percent;
            $question->phrasedivisor[] = (int) $row->divisor;
            $question->phrasefullmatch[] = (int) $row->fullmatch;
            $question->phrasecasesensitive[] = (int) $row->casesensitive;
        }

        // Statistics to show: the saved list, e.g. "words,uniquewords", as
        // checkboxes. For a new question, they are all ticked.
        // Null means the statistics have never been chosen (a new question,
        // or one saved before this setting existed), so the defaults for the
        // response language are ticked. An empty string means none were ticked.
        if (isset($question->options->statstypes)) {
            $ticked = explode(',', $question->options->statstypes);
        } else {
            $lang = $question->options->sttlanguage ?? 'en-US';
            $ticked = \qtype_speakup\text_stats::get_default_stat_types($lang);
        }
        $question->statstypes = [];
        foreach ([false, true] as $needsai) {
            foreach (\qtype_speakup\text_stats::get_stat_types($needsai) as $type) {
                $question->statstypes[$type] = in_array($type, $ticked) ? 1 : 0;
            }
        }

        // Target items. Numbers are shown without needless decimals, e.g.
        // 50 rather than 50.00.
        $question->itemtype = [];
        $question->itemtarget = [];
        $question->itempercent = [];
        $question->itemdivisor = [];
        foreach ($question->options->targetitems ?? [] as $row) {
            $question->itemtype[] = $row->itemtype;
            $question->itemtarget[] = format_float((float) $row->itemtarget, 2, false, true);
            $question->itempercent[] = (int) $row->percent;
            $question->itemdivisor[] = (int) $row->divisor;
        }

        return $question;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (($data['promptvoice'] ?? '') === SPEAKUP_VOICE_OTHER && trim($data['promptvoiceother'] ?? '') === '') {
            $errors['promptvoiceother'] = get_string('promptvoiceotherrequired', 'qtype_speakup');
        }

        // Images are always uploaded, and have no length.
        $isimage = (($data['mediatype'] ?? '') === SPEAKUP_MEDIA_IMAGE);
        $isupload = $isimage || (($data['responsemethod'] ?? SPEAKUP_RESPONSE_RECORD) === SPEAKUP_RESPONSE_UPLOAD);

        if (!$isimage && (empty($data['timelimitinseconds']) || $data['timelimitinseconds'] <= 0)) {
            $errors['timelimitinseconds'] = get_string('errornotimelimit', 'qtype_speakup');
        }

        $isautomated = ($data['gradingmethod'] === SPEAKUP_GRADING_AUTO);
        $usesai = $isautomated && !empty($data['aiassessment']);

        // Target items: a row with neither a target nor a percent is empty,
        // and is ignored when the question is saved. Otherwise, it needs
        // both. Items that count sentences need a transcript with
        // punctuation, which only AI makes: the live transcript has none.
        if ($isautomated && !empty($data['itemtype'])) {
            // The targets for each item type, which must be different, as
            // they are the tops of its grade bands.
            $targets = [];
            foreach ($data['itemtype'] as $key => $itemtype) {
                $count = trim($data['itemtarget'][$key] ?? '');
                $percent = (int) ($data['itempercent'][$key] ?? 0);
                if ($count === '' && $percent == 0) {
                    continue;
                }
                if (!is_numeric($count) || (float) $count <= 0) {
                    $errors["itemgroup[$key]"] = get_string('err_itemtarget', 'qtype_speakup');
                } else if ($percent == 0) {
                    $errors["itemaward[$key]"] = get_string('err_itempercent', 'qtype_speakup');
                } else if (\qtype_speakup\text_stats::needs_sentences($itemtype) && !$usesai && !$isupload) {
                    $errors["itemgroup[$key]"] = get_string('err_itemneedsai', 'qtype_speakup');
                } else if ($isimage && $itemtype === \qtype_speakup\text_stats::ITEM_SPEECHRATE) {
                    $errors["itemgroup[$key]"] = get_string('err_speechrateimage', 'qtype_speakup');
                } else if (in_array((float) $count, $targets[$itemtype] ?? [])) {
                    $errors["itemgroup[$key]"] = get_string('err_itemduplicate', 'qtype_speakup', $count);
                }
                if (is_numeric($count)) {
                    $targets[$itemtype][] = (float) $count;
                }
            }
        }

        // Target phrases: a row with no phrase is empty, and is ignored when
        // the question is saved. Otherwise, it needs a percent.
        if ($isautomated && !empty($data['phrasematch'])) {
            foreach ($data['phrasematch'] as $key => $phrase) {
                $phrase = trim($phrase);
                if ($phrase === '') {
                    continue;
                }
                if ($error = \qtype_speakup\phrase_pattern::get_error($phrase)) {
                    $errors["phrasegroup[$key]"] = $error;
                } else if (empty($data['phrasepercent'][$key])) {
                    $errors["phrasegroup[$key]"] = get_string('err_phrasepercent', 'qtype_speakup');
                }
            }
        }

        // An uploaded file has no live browser transcript. So, for
        // automated grading, it needs an AI provider that receives the file
        // itself and can transcribe it: with AI assessment, the AI
        // provider; without, the transcription provider.
        if ($isautomated && $isupload) {
            $field = ($usesai ? 'aiproviderid' : 'transcriptionproviderid');
            if (!isset($errors[$field])) {
                $providerid = (int) ($data[$field] ?? 0);
                if (!\qtype_speakup\ai_provider::is_available($this->context, true)) {
                    $errors[$isimage ? 'mediatype' : 'responsemethod'] = get_string('err_uploadneedsprovider', 'qtype_speakup');
                } else if ($providerid) {
                    $provider = \qtype_speakup\ai_provider::get($providerid);
                    if ($provider && $provider->get_capability() !== \qtype_speakup\ai_provider::CAPABILITY_MULTIMODAL) {
                        $errors[$field] = get_string('err_uploadneedsmultimodal', 'qtype_speakup');
                    }
                }
            }
        }

        // A preset needs a name and a short name, and somewhere to be saved.
        // A preset with the same short name there is only replaced if asked.
        if (!empty($data['savepreset'])) {
            $errors += $this->validate_save_preset($data);
        }

        // Other questions named in the rubric's placeholders, e.g.
        // {{xyz/questiontext.rubric}}, must be in this question's category,
        // or a category above it.
        if ($usesai && !empty($data['airubric'])) {
            $messages = [];
            if (!empty($data['category'])) {
                $categoryid = (int) explode(',', $data['category'])[0];
                $missing = \qtype_speakup\rubric_placeholders::get_missing_questions($data['airubric'], $categoryid);
                if ($missing) {
                    $messages[] = get_string('err_rubricquestion', 'qtype_speakup', implode(', ', $missing));
                }
            }
            // Other placeholders, e.g. {{timelimit}}, must be spelled right,
            // and {{target.words}} needs a target for words.
            $itemtypes = [];
            foreach ($data['itemtype'] ?? [] as $key => $itemtype) {
                if ((float) ($data['itemtarget'][$key] ?? 0) > 0) {
                    $itemtypes[] = $itemtype;
                }
            }
            $unknown = \qtype_speakup\rubric_placeholders::get_unknown_placeholders($data['airubric'], $itemtypes);
            if ($unknown) {
                $messages[] = get_string('err_rubricplaceholders', 'qtype_speakup', implode(', ', $unknown));
            }
            if ($messages) {
                $errors['airubric'] = implode(' ', $messages);
            }
        }

        return $errors;
    }

    /**
     * Check the fields for saving the question's settings as a preset.
     *
     * @param array $data the data from the form.
     * @return string[] field name => error.
     */
    protected function validate_save_preset(array $data): array {
        global $USER;
        $plugin = 'qtype_speakup';
        $errors = [];
        if (trim($data['presetname'] ?? '') === '') {
            $errors['presetname'] = get_string('required');
        }
        $shortname = (string) ($data['presetshortname'] ?? '');
        if (trim($shortname) === '') {
            $errors['presetshortname'] = get_string('required');
        } else if (!\qtype_speakup\preset::is_valid_shortname($shortname)) {
            $errors['presetshortname'] = get_string('err_presetshortname', $plugin);
        }
        $contextid = (int) ($data['presetcontextid'] ?? 0);
        $contexts = \qtype_speakup\preset::get_save_contexts($this->context, (int) $USER->id);
        if (!isset($contexts[$contextid])) {
            $errors['presetcontextid'] = get_string('required');
        }
        if (!$errors && empty($data['presetreplace'])) {
            $preset = \qtype_speakup\preset::get_in_context($shortname, $contextid);
            if ($preset) {
                $errors['presetshortname'] = get_string('err_presetexists', $plugin, format_string($preset->name));
            }
        }
        return $errors;
    }

    #[\Override]
    public function qtype() {
        return 'speakup';
    }
}
