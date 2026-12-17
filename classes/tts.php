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

use tool_aibridge\action\generate_speech;
use tool_aibridge\manager;

/**
 * Turns text into speech through the AI bridge (tool_aibridge), e.g. to make
 * an audio prompt from its transcript.
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tts {
    /** How speech providers should read audio prompts: a little slowly, e.g. for CEFR A1-A2 learners. */
    const SPEECH_STYLE = 'Say this clearly, a little slower than normal conversation';

    /** The most characters of the transcript in a voice sample, to keep samples short and cheap. */
    const SAMPLE_LENGTH = 150;

    /**
     * Turn text into speech.
     *
     * @param int $providerid the speech provider, or 0 for any.
     * @param int $contextid where the question is.
     * @param int $userid the teacher.
     * @param string $text
     * @param string $voice the voice name, or '' for the provider's default.
     * @param string $language the language code, e.g. "en-US".
     * @return array [string $audio, string $extension, string $mimetype]
     * @throws \moodle_exception
     */
    public static function generate(
        int $providerid,
        int $contextid,
        int $userid,
        string $text,
        string $voice,
        string $language
    ): array {
        $action = new generate_speech($contextid, $userid, $text, $voice, $language);
        $action->set_purpose('qtype_speakup', 'audioprompt');
        $action->set_token('STYLE', self::SPEECH_STYLE);
        $response = manager::process($action, $providerid);
        if (!$response->get_success()) {
            throw ai_request_exception::from_response($response);
        }
        return [$response->get_audio(), $response->get_extension(), $response->get_mimetype()];
    }

    /**
     * Make a short sample of a voice, for teachers choosing one in the
     * question form. Samples are cached, so the same voice saying the same
     * words is only paid for once.
     *
     * @param \context $context where the question is.
     * @param int $userid the teacher.
     * @param string $voice the voice, or '' for the voice the question would get.
     * @param string $text the transcript; only its start is used, or a stock sentence if it is empty.
     * @param string $language e.g. "en-US".
     * @return string the audio, as a data URL.
     * @throws \moodle_exception
     */
    public static function sample(\context $context, int $userid, string $voice, string $text, string $language): string {
        $providerid = ai_provider::get_tts_providerid();
        if ($providerid < 0) {
            throw new \moodle_exception('noproviders', 'tool_aibridge');
        }
        // Use the provider whose voices are in the menu.
        if ($provider = ai_provider::get_tts_provider($context, $userid)) {
            $providerid = $provider->get_id();
        }
        $voice = self::choose_voice($voice, $language);
        $text = self::sample_text($text, $language);
        $cache = \cache::make('qtype_speakup', 'voicesamples');
        $key = sha1(json_encode([$providerid, $voice, $language, $text]));
        $url = $cache->get($key);
        if (is_string($url) && $url !== '') {
            return $url;
        }
        [$audio, , $mimetype] = self::generate($providerid, $context->id, $userid, $text, $voice, $language);
        $url = 'data:' . $mimetype . ';base64,' . base64_encode($audio);
        $cache->set($key, $url);
        return $url;
    }

    /**
     * Get the words for a voice sample: the start of the transcript, up to
     * the end of a word, or else a stock sentence, in the question's
     * language if Moodle has that language.
     *
     * @param string $text
     * @param string $language e.g. "ja-JP".
     * @return string
     */
    public static function sample_text(string $text, string $language): string {
        $text = trim(preg_replace('/\s+/u', ' ', $text));
        if ($text === '') {
            $lang = strtolower(str_replace('-', '_', $language));
            $manager = get_string_manager();
            foreach ([$lang, explode('_', $lang)[0]] as $code) {
                if ($code !== '' && $manager->translation_exists($code, false)) {
                    return $manager->get_string('voicesampletext', 'qtype_speakup', null, $code);
                }
            }
            return get_string('voicesampletext', 'qtype_speakup');
        }
        if (\core_text::strlen($text) > self::SAMPLE_LENGTH) {
            $text = \core_text::substr($text, 0, self::SAMPLE_LENGTH);
            // Cut at a space, if there is one, so the last word is whole.
            if (preg_match('/^(.+)\s\S*$/us', $text, $matches)) {
                $text = $matches[1];
            }
        }
        return $text;
    }

    /**
     * Choose the voice for an audio prompt: the question's own voice, or
     * else the site's voice for the question's language, or else the
     * site's default voice.
     *
     * The site's voices for each language are set one per line, e.g.
     * "en-GB=fable" or "ja=Kore". A line for "en" is used for any English
     * that has no line of its own, such as "en-AU".
     *
     * @param string|null $questionvoice
     * @param string|null $language e.g. "en-US".
     * @return string the voice, or '' to use the provider's default.
     */
    public static function choose_voice(?string $questionvoice, ?string $language): string {
        $questionvoice = trim((string) $questionvoice);
        if ($questionvoice !== '') {
            return $questionvoice;
        }
        $voices = [];
        foreach (preg_split('/[\r\n]+/', (string) get_config('qtype_speakup', 'ttsvoices')) as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_-]+)\s*=\s*(.+?)\s*$/', $line, $matches)) {
                $voices[strtolower($matches[1])] = $matches[2];
            }
        }
        $language = strtolower(str_replace('_', '-', trim((string) $language)));
        if ($language !== '') {
            if (isset($voices[$language])) {
                return $voices[$language];
            }
            $base = explode('-', $language)[0];
            if (isset($voices[$base])) {
                return $voices[$base];
            }
        }
        return trim((string) get_config('qtype_speakup', 'ttsvoice'));
    }
}
