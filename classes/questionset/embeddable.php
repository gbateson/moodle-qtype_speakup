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

namespace qtype_speakup\questionset;

use qtype_questionset\subquestion_attempt;
use qtype_speakup\ai_queue;
use qtype_speakup\feedback_format;
use qtype_speakup\file_reducer;
use qtype_speakup\part;
use question_automatically_gradable;
use question_bank;
use stdClass;

/**
 * Lets SpeakUp questions be embedded in a question set (qtype_questionset).
 *
 * The settings are the same as in GIFT, each after a ~ or on a new line, for example
 * {5:SPEAKUP:TIMELIMIT=30~TARGETPHRASE=("guitar", 50%)~TARGETITEM=(words, 20, 50%)}. The question itself is
 * the text around the code.
 *
 * This class is only loaded by the question set question type, so SpeakUp does not depend on it.
 *
 * Some responses are graded in a background task (see \qtype_speakup_question::is_graded_later()), for example by AI.
 * The task saves the grade in qtype_speakup_response, and then the set gets its mark.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embeddable extends \qtype_questionset\embeddable_base {
    #[\Override]
    public function get_codes(): array {
        return ['SPEAKUP', 'SPK'];
    }

    #[\Override]
    public function get_example(): string {
        return '{5:SPEAKUP:TIMELIMIT=30~TARGETPHRASE=("guitar", 50%)~TARGETITEM=(words, 20, 50%)}';
    }

    #[\Override]
    public function parse(string $code, string $body): stdClass {
        // The HTML editor may have put the settings on separate lines, or added other tags.
        $body = preg_replace('/<br\b[^>]*>|<\/(?:p|div|li)>/i', "\n", $body);
        $settings = str_replace("\u{a0}", ' ', implode("\n", $this->split_items(strip_tags($body))));

        question_bank::get_qtype('speakup'); // Loads the parent class of this importer.
        $importer = new class extends \qtype_speakup {
            /** @var string[] warnings about the settings. */
            public array $warnings = [];

            #[\Override]
            public function name() {
                return 'speakup';
            }

            #[\Override]
            protected function gift_warning(stdClass $question, string $message): void {
                // Keep the warnings for the question form, instead of displaying them.
                $this->warnings[] = $message;
            }
        };
        $subquestion = $importer->import_from_gift([], new stdClass(), null, "SPEAKUP\n" . $settings);
        $subquestion->embeddedwarnings = $importer->warnings;
        $subquestion->embeddedsettings = array_values(array_filter(array_map('trim', explode("\n", $settings))));
        return $subquestion;
    }

    #[\Override]
    public function validate(stdClass $subquestion): array {
        return array_map('s', $subquestion->embeddedwarnings);
    }

    #[\Override]
    public function get_preview(stdClass $subquestion): array {
        return $subquestion->embeddedsettings;
    }

    #[\Override]
    public function is_graded_later(question_automatically_gradable $subq): bool {
        return $subq->is_graded_later();
    }

    #[\Override]
    public function get_later_fraction(subquestion_attempt $subqa): ?float {
        $record = part::get_response_record($subqa);
        return ($record && $record->aistatus === 'done' && $record->fraction !== null) ? (float) $record->fraction : null;
    }

    /**
     * Get the AI's feedback on this part, to keep in the comment on the question set, so that it is in backups.
     *
     * @param subquestion_attempt $subqa the attempt at this part.
     * @return string HTML, or an empty string if students are not allowed to see the feedback.
     */
    public function get_later_feedback(subquestion_attempt $subqa): string {
        $feedback = trim((string) (part::get_response_record($subqa)->aifeedback ?? ''));
        $show = (int) $subqa->get_question()->showcomment;
        if ($feedback === '' || !in_array($show, [SPEAKUP_SHOW_STUDENTS_ONLY, SPEAKUP_SHOW_TEACHERS_AND_STUDENTS])) {
            return '';
        }
        // This is cleaned here, because Moodle does not clean comments when it shows them. Filters are left for later.
        $options = ['filter' => false, 'context' => \context_system::instance()];
        return format_text($feedback, feedback_format::detect($feedback), $options);
    }

    #[\Override]
    public function response_submitted(subquestion_attempt $subqa, int $userid, int $contextid): void {
        $question = $subqa->get_question();
        if (!$question->is_complete_response($subqa->get_last_qt_data())) {
            // The files are not of the right type, so a teacher has to look at them.
            return;
        }
        $usageid = (int) $subqa->get_usage_id();
        $slot = (int) $subqa->get_slot();
        if ($question->is_graded_later()) {
            // This also makes large files smaller, first.
            ai_queue::queue($usageid, $slot, $userid, $contextid, $subqa->get_subquestion_index());
        } else if (file_reducer::replaces_files()) {
            ai_queue::queue_reduce_files($usageid, $slot, $contextid, $subqa->get_subquestion_index());
        }
    }

    #[\Override]
    public function allows_multiple_tries(): bool {
        return false;
    }

    #[\Override]
    public function clear_wrong(question_automatically_gradable $subq, array $response): array {
        return $response;
    }
}
