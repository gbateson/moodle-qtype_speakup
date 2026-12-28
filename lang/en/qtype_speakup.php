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
 * English language strings for qtype_speakup.
 *
 * The recorder widget strings follow qtype_recordrtc (The Open University, GPL v3+).
 *
 * @package   qtype_speakup
 * @copyright 2026 Gordon Bateson and contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['addmoreitem1'] = '1 more target item';
$string['addmoreitems'] = '{$a} more target items';
$string['addmorephrase1'] = '1 more target phrase';
$string['addmorephrases'] = '{$a} more target phrases';
$string['aiassessment'] = 'Use AI assessment';
$string['aiassessment_help'] = 'If checked, the response is also assessed by AI, using the rubric and provider below. This happens in the background, after the response is submitted. The AI\'s feedback is shown as the grading comment, and its score counts towards the grade according to the weighting below.';
$string['aiassessmentfailed'] = 'Your response could not be processed. It will be graded manually by your teacher.';
$string['aiassessmentfailedreason'] = 'The response could not be assessed, so it needs to be graded manually. Reason: {$a}';
$string['aiassessmentpending'] = 'Your response is waiting to be assessed. Your grade and feedback will appear here when they are ready.';
$string['aiassessmentpendingnote'] = 'This usually takes a few minutes. This page will update when they are ready.';
$string['aiassessmentready'] = 'Your grade and feedback are ready. Pull down to refresh the page and see them.';
$string['aiassessmentretrying'] = 'Assessing the response failed, and will be tried again later. Reason: {$a}';
$string['aiaudioonly'] = 'Send only the sound of videos to the AI';
$string['aiaudioonly_help'] = 'If checked, only the sound of a video response is sent to the AI provider, to be transcribed and assessed. This is quicker and costs less, and works with providers that accept audio but not video. Use it when only what the student says is assessed, and the video is there to show who is speaking.

Leave it unchecked if the AI should also assess what it can see, e.g. gestures and eye contact.

Teachers always see the whole video. Taking out the sound needs ffmpeg on the server (see the SpeakUp site settings); without it, the whole video is sent.';
$string['aipolicylink'] = 'read and accept the AI policy';
$string['aipolicynotice'] = 'Your response will be sent to an AI service, to be assessed or transcribed. Please {$a} first; until you do, your response cannot be sent, and a teacher will grade it instead.';
$string['aipromptinstructions'] = 'Assess the response according to the instructions above, out of 100. If the recording or transcript does not actually attempt the task (e.g. it is silent, off-topic, or the student is asking about the task itself rather than doing it), still give a score reflecting that (typically 0, or low if a partial genuine attempt is present) and explain why in the feedback - never omit the score. End your reply with a line reading exactly "SCORE: N" where N is a whole number from 0 to 100, after any explanatory feedback. This line is mandatory in every response, with no exceptions.';
$string['aipromptoverlong'] = 'Note: the recording is {$a->duration} seconds long, but the time limit for this task was {$a->limit} seconds.';
$string['aiprompttranscribe'] = 'First, transcribe exactly what the student says in the recording (or in the audio track of the video). The student is expected to speak {$a}. Do not correct any mistakes in grammar, vocabulary or pronunciation: write what the student actually says, with punctuation. Begin your reply with a line reading exactly "TRANSCRIPT:", followed by the transcript. Then write a line reading exactly "FEEDBACK:", followed by your feedback.';
$string['aiprompttranscribeimage'] = 'The student\'s response is their handwritten (or drawn) work in the attached file(s), which may be photos, scans or PDFs, with one or more pages. The student is expected to write {$a}. First, transcribe exactly what the student wrote, page by page, under headings such as "Page 1:". Do not correct any mistakes in spelling, grammar or vocabulary: write what the student actually wrote. Describe any drawings briefly in [square brackets]. If a word cannot be read, write [unclear]. Begin your reply with a line reading exactly "TRANSCRIPT:", followed by the transcript. Then write a line reading exactly "FEEDBACK:", followed by your feedback.';
$string['aiprompttranscribeonly'] = 'Transcribe exactly what the speaker says in this recording (or in the audio track of this video). The speaker is expected to speak {$a}. Do not correct any mistakes in grammar, vocabulary or pronunciation: write what is actually said, with punctuation. Reply with the transcript only.';
$string['aiprompttranscribeonlyimage'] = 'Transcribe exactly what is written in the attached file(s), which may be photos, scans or PDFs of handwriting, with one or more pages, page by page under headings such as "Page 1:". The writer is expected to write {$a}. Do not correct any mistakes in spelling, grammar or vocabulary: write what is actually written. Describe any drawings briefly in [square brackets]. If a word cannot be read, write [unclear]. Reply with the transcript only.';
$string['aiprompttranscriptlabel'] = 'Transcript of the student\'s spoken response:';
$string['aiproviderauto'] = 'Automatic';
$string['aiproviderid'] = 'AI provider';
$string['aiproviderid_help'] = 'The AI provider that assesses responses to this question. Providers, and their API keys, are set up in the AI bridge, by the site or by teachers for their courses; here you only choose one. "Automatic" lets the AI bridge choose: Moodle\'s own AI, if the site has set it up, or else the providers shared here, nearest first.

Only providers shared where the question is are listed, not personal providers, since responses are assessed for students.';
$string['aiprovidersheading'] = 'AI providers';
$string['aiprovidersheading_desc'] = 'SpeakUp sends responses and audio prompts to AI providers through the AI bridge (tool_aibridge). Providers, and their API keys, are set up there, by the site or by teachers for their courses. The AI bridge also has the AI policy, the rate limits and the log of AI requests.';
$string['airubric'] = 'AI assessment rubric / instructions';
$string['airubric_help'] = 'Instructions sent to the AI assessment engine together with the transcript, e.g. what aspects of fluency, grammar, vocabulary or pronunciation to evaluate, and how to score them.

You can include all or part of the question text, as plain text, with these placeholders:

* "{{questiontext}}" - the whole question text
* "{{questiontext.rubric}}" - the first element with class="rubric"
* "{{questiontext#task}}" - the element with id="task"
* "{{questiontext div.rubric}}" - the first "div" with class="rubric"

To share a rubric between many questions, write it once in another question, e.g. a Description question at the start of the quiz, and give that question an ID number, e.g. "quickfire-rubric". Then put the ID number and a slash in front, e.g. "{{quickfire-rubric/questiontext.rubric}}", or "{{quickfire-rubric/questiontext}}" for its whole question text. The question is looked for in this question\'s category, then in the category above it, and so on, so a rubric in a parent category can be used by all the questions in its subcategories. Its latest "Ready" version is used, so changes to it apply to responses assessed from then on.

You can also include the question\'s settings, in words:

* "{{questionname}}" - the question name
* "{{audioprompt}}" - the transcript of the audio prompt
* "{{timelimit}}" - e.g. "30 seconds"
* "{{promptplays}}" - e.g. "once", "twice"
* "{{responses}}" - e.g. "1 response"
* "{{language}}" - e.g. "English (en-US)"
* "{{target.words}}" - the highest target for words, e.g. "30 words" (or another item type, e.g. "{{target.longwords}}")

The names used in GIFT also work, e.g. "{{AUDIO}}" and "{{TIMELIMIT}}", and case does not matter. In a shared rubric, these are filled in with each question\'s own settings.

Multilang content (lang="xx") is sent to the AI in English, so every student is graded against the same rubric. For another language, add it after a colon, e.g. "{{questiontext.rubric:ja}}". &lt;summary&gt; labels and media players are left out. To keep part of the question text away from students, put it in an element with the "d-none" class, e.g. &lt;div class="rubric d-none"&gt;...&lt;/div&gt;.';
$string['aisettings'] = 'AI assessment settings';
$string['aisettings_help'] = 'Settings for assessing the response by AI, as part of automated grading.';
$string['aiweighting'] = 'AI weighting';
$string['aiweighting_help'] = 'The percentage of the question grade given by the AI assessment. For example, with a weighting of 50%, an AI score of 80 adds 40% to the grade. With a weighting of 0%, the AI\'s feedback is shown, but it does not affect the grade.';
$string['assessmentdonemessage'] = 'Your response to the question "{$a->question}" in the quiz "{$a->quiz}" has been assessed. Review your attempt to see your grade and feedback: {$a->url}';
$string['assessmentdonemessages'] = 'Your responses to {$a->count} questions in the quiz "{$a->quiz}" have been assessed. Review your attempt to see your grades and feedback: {$a->url}';
$string['assessmentdonesubject'] = 'Your response has been assessed';
$string['assessmentdonesubjects'] = 'Your responses have been assessed';
$string['assessmentfailedmessage'] = 'The response of {$a->student} to the question "{$a->question}" in the quiz "{$a->quiz}" could not be assessed, so it needs to be graded manually.

Reason: {$a->reason}

Grade it here: {$a->url}';
$string['assessmentfailedpreviewmessage'] = 'Your preview of the question "{$a->question}" could not be assessed.

Reason: {$a->reason}';
$string['assessmentfailedsubject'] = 'A SpeakUp response could not be assessed';
$string['audioprompt'] = 'Audio prompt (optional)';
$string['audioprompt_help'] = 'An optional audio prompt the student hears instead of, or as well as, the written question text. Record it here, or upload an audio file. It is shown as an audio player under the question text.';
$string['audiopromptdeleted'] = 'Audio prompt deleted.';
$string['audiopromptfailedmessage'] = 'The audio prompt of the question "{$a->question}" could not be generated from its transcript. You can record or upload one on the question\'s edit page, or save the question again to try again.

Reason: {$a->reason}';
$string['audiopromptfailedsubject'] = 'A SpeakUp audio prompt could not be generated';
$string['audiopromptgeneratenote'] = 'If there is no audio prompt when you save the question, it will be generated from this transcript.';
$string['audiopromptnotready'] = 'The audio prompt is being prepared. Please try again in a few minutes.';
$string['audiopromptpending'] = 'The audio prompt is being generated from this transcript. It should be ready in a few minutes.';
$string['autorecord'] = 'Start recording when the prompt finishes';
$string['autorecord_help'] = 'If checked, recording starts as soon as the prompt has finished playing, so the student must respond straight away. The prompt is the audio prompt above, if there is one, or else the first audio player in the question text. Students can still start recording themselves before the prompt finishes.';
$string['autorecordnote'] = 'Recording starts as soon as the prompt finishes.';
$string['awaitingaiassessment'] = 'Your recording has been transcribed and sent for assessment.';
$string['awaitingtranscription'] = 'Your recording has been received and is being processed. This can take a minute or two.';
$string['browsertranscript'] = 'Live transcript (from browser speech recognition)';
$string['cachedef_voicesamples'] = 'Samples of the voices for audio prompts';
$string['calccapped'] = 'This is more than 100%, so it was reduced to 100%.';
$string['calcgrade'] = 'Therefore, the automatic grade for this response was set to {$a->grade} ({$a->percent}% of {$a->maxgrade}).';
$string['calcholistic'] = '{$a->percent}% for the overall quality of your answer ({$a->score} out of 100, weighted at {$a->weighting}%)';
$string['calcitemfirst'] = '{$a->percent}% for the first {$a->amount}';
$string['calcitemfirstpart'] = '{$a->percent}% for {$a->progress} of the first {$a->amount} ({$a->progress}/{$a->width} × {$a->award}%)';
$string['calcitemnext'] = '{$a->percent}% for the next {$a->amount}';
$string['calcitemnextpart'] = '{$a->percent}% for {$a->progress} of the next {$a->amount} ({$a->progress}/{$a->width} × {$a->award}%)';
$string['calcitemreached'] = '{$a->percent}% for reaching {$a->amount}';
$string['calcitemreachedpart'] = '{$a->percent}% for {$a->amount} ({$a->progress}/{$a->width} × {$a->award}%)';
$string['calcmaxgrade'] = 'The maximum grade for this question is {$a}.';
$string['calcoverride'] = 'Later, on {$a->date}, the grade was manually set to {$a->grade}.';
$string['calcpenalty'] = 'However, {$a}% was deducted for showing the transcript of the audio prompt.';
$string['calcphrase'] = '{$a->percent}% for using "{$a->phrase}"';
$string['calcrawpercent'] = 'The raw percentage grade for this response is {$a}%.';
$string['calcrawpercentdetails'] = 'The raw percentage grade for this response is {$a->percent}%<br>= {$a->details}';
$string['calculation'] = 'Grade calculation';
$string['confirmtranscript'] = 'Viewing the transcript will reduce your grade by {$a}%. Are you sure you want to see it?';
$string['confirmtranscripttitle'] = 'Show the transcript?';
$string['convertvideos'] = 'Convert videos to MP4';
$string['convertvideos_desc'] = 'If checked, students\' videos that are not MP4 (e.g. WebM videos recorded in Chrome, Edge or Firefox) are converted to MP4, whatever their size, in the background, after the quiz is submitted. iPhones and iPads cannot play WebM videos, in the browser or in the Moodle app, but they can play MP4. This needs ffmpeg (see above).';
$string['detailsband'] = 'Band';
$string['detailsgrade'] = 'Grade';
$string['detailsitem'] = 'Item';
$string['detailspercentof'] = '{$a->percent}% (of {$a->max}%)';
$string['detailsphrase'] = 'Target phrase';
$string['detailsprogress'] = '{$a->progress} / {$a->width}';
$string['detailsrange'] = '{$a->lower} – {$a->upper}';
$string['detailsresponse'] = 'Your response';
$string['detailsresult'] = 'Result';
$string['detailsstatistic'] = 'Statistic';
$string['detailsvalue'] = 'Value';
$string['divisor1'] = 'exactly';
$string['divisorn'] = 'divided by {$a}';
$string['downloadrecording'] = 'Download {$a}';
$string['durationtoolong'] = 'This recording is {$a->duration} seconds long. The time limit is {$a->limit} seconds.';
$string['err_compatibility'] = 'While iOS/iPadOS devices can record video files in open formats, they cannot currently play them back. Until Apple fix this, you will have to use another device to view this video.';
$string['err_invalidregex'] = 'This does not look like a valid regular expression: {$a}';
$string['err_itemduplicate'] = 'There is already a target of {$a} for this item. Each target for the same item must be different.';
$string['err_itemneedsai'] = 'This item counts sentences, which needs a transcript with punctuation. The browser\'s live transcript has none, so use AI assessment, or "Upload", or choose a different item.';
$string['err_itempercent'] = 'Choose a percent for this item.';
$string['err_itemtarget'] = 'Enter a target greater than 0 for this item.';
$string['err_phrasebrackets'] = 'Each "(" in this phrase needs a ")" after it, and each ")" needs a "(" before it.';
$string['err_phraseoperator'] = 'OR, AND and commas need words on both sides, e.g. "Then OR Next" and "First AND Finally".';
$string['err_phrasepercent'] = 'Choose a percent for this phrase.';
$string['err_presetexists'] = 'There is already a preset with this short name there: "{$a}". Choose another short name, or tick "Replace the preset with the same short name".';
$string['err_presetexistsrename'] = 'There is already a preset with this short name there: "{$a}". Choose another short name.';
$string['err_presetshortname'] = 'Use lower-case letters, digits, "-" and "_", starting with a letter or digit, e.g. instant-response.';
$string['err_rubricplaceholders'] = 'These placeholders cannot be filled in: {$a}. Check their spelling, and that the question has a target for each item type in {{target...}}.';
$string['err_rubricquestion'] = 'There is no question with the ID number "{$a}" in this question\'s category, or in the categories above it.';
$string['err_speechrateimage'] = 'Speech rate cannot be used for image responses.';
$string['err_uploadneedsmultimodal'] = 'Uploaded files have no live transcript, so they need an AI provider that receives the audio or video file itself. Choose a different provider, or "Record".';
$string['err_uploadneedsprovider'] = 'Uploaded files need an AI provider that receives the files themselves, to transcribe them, but none is shared here. Choose "Record", or "Manual" grading, or add a provider in the AI bridge.';
$string['erroraiprovider'] = 'The AI provider returned an error: {$a}';
$string['erroraiscoreunparseable'] = 'The AI did not return a score in the expected format.';
$string['errornoproviders'] = 'No AI provider could take this request here. Check that a provider is shared in this course (or the whole site), and that it can receive files, if the response is uploaded.';
$string['errornotimelimit'] = 'You must set a time limit greater than zero.';
$string['errornotranscript'] = 'No transcript is available to assess (the student\'s browser may not have supported live transcription).';
$string['errorpolicynotaccepted'] = 'The student has not accepted the AI policy, so the response was not sent to the AI.';
$string['errorproviderconfig'] = 'No AI provider is configured for this question, or the configured provider could not be found.';
$string['errorrubricquestion'] = 'The AI rubric uses the question text of the question with the ID number "{$a}", but there is no such question in this question\'s category, or in the categories above it.';
$string['fileuploaded'] = 'File uploaded.';
$string['giftarchetypenotspeakup'] = 'ARCHETYPE={$a}: that question is not a SpeakUp question, so its settings were not used.';
$string['giftbadparts'] = 'not recognised: {$a}';
$string['giftbadvalue'] = '{$a->name}={$a->value} ({$a->error})';
$string['giftexpectarchetype'] = 'expected the ID number of a SpeakUp question, e.g. quickfire-archetype';
$string['giftexpectlanguage'] = 'expected a language code, e.g. en-US';
$string['giftexpectnumber'] = 'expected a whole number from {$a->min} to {$a->max}';
$string['giftexpectoneof'] = 'expected one of: {$a}';
$string['giftexpectpreset'] = 'expected the short name of a preset, e.g. instant-response';
$string['giftexpecttargetitem'] = 'expected (itemtype, target, percent%, /divisor), e.g. (words, 50, 40%, /1)';
$string['giftexpecttargetphrase'] = 'expected ("phrase", percent%, /divisor, full|partial, case|nocase, "label"), e.g. ("I have played", 10%, /1, partial, nocase) or ("Then OR Next", 5%), where the label is optional';
$string['giftexpectyesno'] = 'expected yes or no';
$string['giftnearestvalue'] = 'not allowed, so {$a} was used';
$string['giftnoarchetype'] = 'ARCHETYPE={$a}: there is no question with this ID number in this category, or the categories above it, so the usual defaults were used. An archetype in the same GIFT file must come before the questions that use it.';
$string['giftnoaudioprompt'] = 'This question has an audio prompt file but no transcript, so the audio prompt is not included.';
$string['giftnoprovider'] = 'there is no AI provider called "{$a}" on this site';
$string['giftunknownline'] = 'This line was not recognised, and was skipped: {$a}';
$string['giftunknownsetting'] = 'This setting was not recognised, and was skipped: {$a}';
$string['giftwarning'] = 'SpeakUp question "{$a->name}": {$a->message}';
$string['gradeitnow'] = 'Grade it now';
$string['gradingheader'] = 'Grading';
$string['gradingmethod'] = 'Grading method';
$string['gradingmethod_auto'] = 'Automated';
$string['gradingmethod_help'] = 'How the response is graded:

* **Automated** - the grade is made up of the target phrases found in a transcript of the response, plus (if used) the AI assessment\'s score multiplied by its weighting. The total is capped at 100%. A teacher can still change the grade afterwards.
* **Manual** - a teacher listens and grades by hand; no automatic grading is attempted.';
$string['gradingmethod_manual'] = 'Manual';
$string['gumabort'] = 'Something strange happened which prevented the webcam/microphone from being used';
$string['gumabort_title'] = 'Something happened';
$string['gumnotallowed'] = 'You must allow the browser access to the webcam/microphone';
$string['gumnotallowed_title'] = 'Wrong permissions';
$string['gumnotfound'] = 'There is no input device connected or enabled';
$string['gumnotfound_title'] = 'Device missing';
$string['gumnotreadable'] = 'Something is preventing the browser from accessing the webcam/microphone';
$string['gumnotreadable_title'] = 'Hardware error';
$string['gumnotsupported'] = 'Your browser does not support recording over an insecure connection and must close the plugin';
$string['gumnotsupported_title'] = 'No support for insecure connection';
$string['gumoverconstrained'] = 'The current webcam/microphone can not produce a stream with the required constraints';
$string['gumoverconstrained_title'] = 'Problem with constraints';
$string['gumsecurity'] = 'Your browser does not support recording over an insecure connection and must close the plugin';
$string['gumsecurity_title'] = 'No support for insecure connection';
$string['gumtype'] = 'Tried to get stream from the webcam/microphone, but no constraints were specified';
$string['gumtype_title'] = 'No constraints specified';
$string['hintitem'] = 'Aim for {$a} next time.';
$string['hintphrase'] = 'Try to use: {$a}';
$string['hintphrases'] = 'Try to use all the target phrases.';
$string['hintsheader'] = 'Hints to improve your grade';
$string['imageshrunk'] = '"{$a->name}" was too big to upload ({$a->before}), so it was made smaller ({$a->after}).';
$string['imagetoobig'] = '"{$a->name}" is {$a->size}, and could not be made small enough to upload. The largest file you can upload is {$a->limit}.';
$string['importnopreset'] = 'Preset "{$a}": there is no preset with this short name that you can use here, so its settings were not used.';
$string['insecurewarning'] = 'Your browser will not allow this plugin to work unless it is used over HTTPS.';
$string['insecurewarningtitle'] = 'Insecure connection';
$string['itemaward'] = 'Target item [{no}] award';
$string['itemchars'] = 'Characters';
$string['itemcharspersentence'] = 'Characters per sentence';
$string['itemfogindex'] = 'Fog index';
$string['itemgroup'] = 'Target item [{no}]';
$string['itemgroup_help'] = 'The award for this item is the percent divided by the divisor. It is given in full when the response reaches the target. Below the target, the award is in proportion to the value. For example, "Target for Words is 100. Award up to 20% exactly" awards 10% for 50 words, 15% for 75 words, and 20% for 100 words or more. "Divided by 2" would halve each of these. "Divided by" makes awards that are not whole numbers, e.g. 100% divided by 3 is 33.33%.

Several targets for the same item work as grade bands, as in the Essay (auto-grade) question type. Each band runs from the previous target (or 0) to its own target, and awards its percent in proportion to how much of that range the response covers. For example, with "Target for Words is 100. Award up to 15%" and "Target for Words is 130. Award up to 5%":

* 83 words earn 15% × 83/100 = 12.5%
* 106 words earn 15% + 5% × 6/30 = 16%
* 130 words or more earn 15% + 5% = 20%

The awards of all the target items add up, together with the target phrases and the AI assessment (if used), and the total is capped at 100%.';
$string['itemlexicaldensity'] = 'Lexical density (%)';
$string['itemlongwords'] = 'Long words';
$string['itemlongwordspersentence'] = 'Long words per sentence';
$string['itemparagraphs'] = 'Paragraphs';
$string['itemscore'] = '{$a->item}: {$a->value} ({$a->percent}% of the question grade).';
$string['itemsentences'] = 'Sentences';
$string['itemsentencesperparagraph'] = 'Sentences per paragraph';
$string['itemsheader'] = 'Target items';
$string['itemsheader_help'] = 'Target items award part of the question grade for how much the student says, e.g. the number of words, or the speech rate. They are counted in a transcript of the response.';
$string['itemspeechrate'] = 'Speech rate (words per minute)';
$string['itemtext1'] = 'Target for';
$string['itemtext2'] = 'is';
$string['itemtext3'] = '.';
$string['itemtext4'] = 'Award up to';
$string['itemtext5'] = 'of the question grade.';
$string['itemuniquewords'] = 'Unique words';
$string['itemunknown'] = 'unknown';
$string['itemwords'] = 'Words';
$string['itemwordspersentence'] = 'Words per sentence';
$string['listenfirst'] = 'Listen to the prompt first. Recording will start when it finishes.';
$string['manageaiproviders'] = 'AI providers (AI bridge)';
$string['managepresets'] = 'Manage presets';
$string['maxfiles'] = 'Maximum number of files';
$string['maxfiles_help'] = 'For image responses: the most files a student can upload, e.g. one for each page of their handwriting. A PDF counts as one file, however many pages it has.';
$string['maxfilesnote'] = 'You can upload up to {$a} files, e.g. one for each page.';
$string['maxpromptplays'] = 'Number of times the prompt can be played';
$string['maxpromptplays_help'] = 'How many times students can play the prompt (the audio prompt above, or else the first audio player in the question text). Pausing and resuming counts as one play.';
$string['maxpromptplaysnote'] = 'You can play the prompt {$a} time(s).';
$string['maxresponses'] = 'Number of responses allowed';
$string['maxresponses_help'] = 'How many times students can record (or upload) a response. Once they have used them all, they can no longer record again.';
$string['maxresponsesnote'] = 'You can give {$a} response(s).';
$string['mediatype'] = 'Response type';
$string['mediatype_audio'] = 'Audio only';
$string['mediatype_help'] = 'What students give as their response:

* **Audio only**: they speak.
* **Audio + video (webcam)**: they speak on camera, so AI assessment can also consider non-verbal communication, such as facial expressions and gestures.
* **Image**: they upload one or more images or PDFs, e.g. scans or photos of their handwriting, or a drawing. Images are always uploaded, and need a multimodal AI provider to read them for automated grading.';
$string['mediatype_image'] = 'Image (e.g. a handwriting scan)';
$string['mediatype_video'] = 'Audio + video (webcam)';
$string['messageprovider:assessmentdone'] = 'SpeakUp responses of yours that have been assessed';
$string['messageprovider:assessmentfailed'] = 'SpeakUp responses that could not be assessed';
$string['messageprovider:audiopromptfailed'] = 'SpeakUp audio prompts that could not be generated';
$string['mobileapp'] = 'Allow SpeakUp questions in the Moodle app';
$string['mobileapp_desc'] = 'If this is on, and the site meets the conditions above, students can answer SpeakUp questions in the Moodle app. Otherwise, the app offers to open quizzes with SpeakUp questions in the browser.';
$string['mobilebadkey'] = 'This page can only be opened from the Moodle app. Please go back to the question, and try again.';
$string['mobilecondition_framembedding'] = '"Allow frame embedding" is on (Site administration > General > Security > {$a}).';
$string['mobilecondition_mobileapp'] = '"Allow SpeakUp questions in the Moodle app" (below) is on.';
$string['mobilecondition_mobileservice'] = 'Web services for mobile devices are enabled (Site administration > General > {$a}).';
$string['mobileheading'] = 'Moodle app';
$string['mobileheading_desc'] = 'In the Moodle app, students answer SpeakUp questions in a frame from this site, so that the recorder and uploader work just as they do in a browser. The frame does not need cookies: the app opens it with a single-use key, and it uses the app\'s own login for files. This needs all of these:';
$string['mobileloading'] = 'Loading...';
$string['mobilenoattempt'] = 'This question cannot be answered here: it is not in one of your quiz attempts that is still in progress.';
$string['mobilenotsupported'] = 'Not all of these are met, so the Moodle app offers to open quizzes with SpeakUp questions in the browser.';
$string['mobilesupported'] = 'All of these are met, so students can answer SpeakUp questions in the Moodle app (version 4.2 or later).';
$string['name'] = 'Name';
$string['nearingmaxsize'] = 'You have attained the maximum size limit for file uploads';
$string['nearingmaxsize_title'] = 'Recording stopped';
$string['noaiproviders'] = 'No AI providers are shared here yet. Teachers and administrators can add one on the <a href="{$a}">AI providers</a> page of the AI bridge.';
$string['nofileuploaded'] = 'No file uploaded.';
$string['noitemtranscript'] = 'No transcript is available for this response, so the target items could not be counted.';
$string['nopresets'] = 'There are no presets here yet. To add one, save a question as a preset.';
$string['norecording'] = 'No recording submitted.';
$string['norecordingpermission'] = 'This browser or device could not access the microphone. Please check permissions and try again.';
$string['notimagefile'] = 'An uploaded file is not an image or a PDF. Please remove it, and upload a different file.';
$string['notmediafile'] = 'The uploaded file is not an audio or video file. Please upload a different file.';
$string['nowebrtc'] = 'Your browser offers limited or no support for WebRTC technologies yet, and cannot be used with this type of question. Please switch or upgrade your browser.';
$string['nowebrtctitle'] = 'WebRTC not supported';
$string['pageremoved'] = 'Page removed.';
$string['pagerotated'] = 'The page was rotated.';
$string['pagex'] = 'Page {$a}';
$string['pause'] = 'Pause';
$string['phrasecasesensitive0'] = 'Match is case-insensitive.';
$string['phrasecasesensitive1'] = 'Match is case-sensitive.';
$string['phrasefullmatch0'] = 'Match full or partial words.';
$string['phrasefullmatch1'] = 'Match full words only.';
$string['phrasegroup'] = 'Target phrase [{no}]';
$string['phrasegroup_help'] = 'The share of the question grade awarded if this phrase is used in the response. The shares of all the target phrases that are used add up, together with the target items and the AI assessment (if used), and the total is capped at 100%. "Divided by" makes shares that are not whole numbers, e.g. 100% divided by 3 is 33.33%.

A phrase matches anywhere in the transcript, and spaces in the phrase match any spaces in the transcript.

> **e.g.** If [I have played] is used, award [10% of the question grade.]

A phrase can be written in plain English, as in Essay (auto-grade), using these words and symbols:

* **OR**, or a comma, separates alternatives.

> **e.g.** If [Finally OR In the end] is used, award [5% of the question grade.]

* **AND** means that what follows comes later in the response. **ANY** means the same as AND.

> **e.g.** If [First AND Finally] is used, award [5% of the question grade.]

* **Brackets** group parts of a phrase.

> **e.g.** If [First AND (Then OR Next) AND (Finally OR In the end)] is used, award [10% of the question grade.]

* **\*** in a word matches any number of letters (including none), and **?** matches one letter (or none). On its own, \* matches any one word.

> **e.g.** If [walk\*] is used, award [5% of the question grade.] This matches "walk", "walks", "walked" and "walking".

OR, AND and ANY must be in capital letters; in lower case, they are ordinary words. AND binds more tightly than OR, so "Hello OR Good AND bye" means "Hello", or "Good" followed later by "bye". Since a comma means OR, a phrase can not include a comma itself; this is rarely a problem, as transcripts do not reliably include punctuation.

Students see the phrase itself in their feedback and hints, unless it has a label.

For more control, a phrase can be a regular expression: start it with "/" and end it with "/" plus optional flags.

> **e.g.** If [/\\bgood (morning|afternoon)\\b/i] is used, award [5% of the question grade.]';
$string['phraselabel'] = 'Target phrase label';
$string['phraselabel_help'] = 'Shown to students in place of the target phrase, e.g. "Relative clause (who, which, whose, where)". This is useful when the phrase is a regular expression, which students would not understand, or when a phrase written in plain English would give the answer away. If there is no label, students see the phrase itself, or, for a regular expression, "Target phrase 1", "Target phrase 2" and so on. Teachers always see the phrase.';
$string['phraselabelno'] = 'Target phrase [{no}] label';
$string['phraselabelplaceholder'] = 'Label for students (optional)';
$string['phrasenotused'] = 'Not used';
$string['phrasenumber'] = 'Target phrase {$a}';
$string['phraseoptions'] = 'Target phrase [{no}] options';
$string['phrasesheader'] = 'Target phrases';
$string['phrasesheader_help'] = 'Each target phrase that is used in the response awards its own share of the question grade. The shares add up, capped at 100%. The phrases are checked in a transcript of the response: the live transcript from the browser for recordings, or a transcript made by the AI provider.

A phrase can be a single word or phrase, or use OR, AND and brackets, e.g. "First AND (Then OR Next) AND (Finally OR In the end)". See the help for each target phrase for details.';
$string['phrasesmatched'] = 'Target phrases used: {$a->matched} of {$a->total} ({$a->percent}% of the question grade).';
$string['phrasetext1'] = 'If';
$string['phrasetext2'] = 'is used, award';
$string['phrasetext3'] = 'of the question grade.';
$string['phraseused'] = 'Used: "{$a}"';
$string['phraseusedplain'] = 'Used';
$string['playprompt'] = 'Play the prompt';
$string['playpromptagain'] = 'Play the prompt again';
$string['pluginname'] = 'SpeakUp - spoken response';
$string['pluginname_help'] = 'Students record a spoken response, within a time limit, to a written or audio prompt. The response can be graded automatically against model answers/patterns, by an AI assessment engine, or reviewed manually by a teacher.';
$string['pluginname_link'] = 'question/type/speakup';
$string['pluginnameadding'] = 'Adding a SpeakUp spoken response question';
$string['pluginnameediting'] = 'Editing a SpeakUp spoken response question';
$string['pluginnamesummary'] = 'Students give a timed spoken response, graded automatically (target phrases and AI) or by a teacher.';

$string['preset'] = 'Start from a preset';
$string['preset_help'] = 'A preset is a set of saved settings, target items and target phrases for a new question, e.g. for a short spoken answer, or a talk on video. Choose one to fill in the form with its settings. You can then change any of them before saving the question.

Choose a preset before filling in the rest of the form: anything already typed in the form is cleared.';
$string['presetcontextid'] = 'Who can use it';
$string['presetcontextid_help'] = 'Who can start new questions from the preset: only you, the teachers in this course, everyone who makes questions in a category of courses, or everyone on the site. Sharing a preset needs the capability "qtype/speakup:sharepresets" there.';
$string['presetdelete'] = 'Delete the preset "{$a}"';
$string['presetdeleteconfirm'] = 'Delete the preset "{$a}"? Questions that were started from it are not changed.';
$string['presetdeleted'] = 'The preset "{$a}" has been deleted.';
$string['presetdescription'] = 'Description of the preset';
$string['presetedit'] = 'Edit the preset "{$a}"';
$string['presethandwritingsample'] = 'Handwriting sample';
$string['presethandwritingsample_desc'] = 'A photo or scan of a handwritten answer, transcribed and assessed by an AI provider that can read images.';
$string['presetinstantresponse'] = 'Instant spoken response';
$string['presetinstantresponse_desc'] = 'A short spoken answer, recorded as soon as the prompt has been played once, e.g. a quick reply in a conversation.';
$string['presetname'] = 'Name of the preset';
$string['presetnone'] = 'None (the usual settings)';
$string['presetowner'] = 'Owner';
$string['presetreplace'] = 'Replace the preset with the same short name';
$string['presetreplace_help'] = 'If checked, and there is already a preset with this short name for the same people, it is replaced with the settings of this question. This is how to change the settings of a preset: start a new question from it, change the settings, and save it as a preset again, with the same short name.';
$string['presets'] = 'SpeakUp presets';
$string['presetsave'] = 'Save a preset';
$string['presetsavecategory'] = 'Teachers in the category: {$a}';
$string['presetsavecourse'] = 'Teachers in the course: {$a}';
$string['presetsaved'] = 'The preset "{$a}" has been saved.';
$string['presetsaveheader'] = 'Save as a preset';
$string['presetsavesystem'] = 'Everyone on this site';
$string['presetsaveuser'] = 'Only me';
$string['presetsettingsnote'] = 'To change the settings of a preset, start a new question from it, change the settings, and save it as a preset again, with the same short name, ticking "Replace the preset with the same short name".';
$string['presetsheading_desc'] = 'Presets are settings, target items and target phrases that new SpeakUp questions can start from. Teachers save them from the question form: for themselves, for a course or category, or (with the capability "qtype/speakup:sharepresets" for the site) for everyone on the site.';
$string['presetshortname'] = 'Short name of the preset';
$string['presetshortname_help'] = 'A short name for the preset, e.g. instant-response. It names the preset when questions are imported from a GIFT or Moodle XML file.';
$string['presetsintro'] = 'These are the presets that new SpeakUp questions here can start from. You can change the name, short name, description and sharing of the presets that you could save. To add a preset, or change its settings, save a question as a preset.';
$string['presetvideomonologue'] = 'Video monologue';
$string['presetvideomonologue_desc'] = 'A longer talk on video, e.g. a self-introduction or a short presentation, assessed by AI from its sound.';
$string['presetwithowner'] = '{$a->name} ({$a->owner})';
$string['privacy:metadata:ai_provider'] = 'For questions using AI assessment, the student\'s recording and/or its transcript is sent, through the AI bridge, to an AI service (Moodle\'s own AI subsystem, or a provider such as OpenAI or Google Gemini, as set up by the site or the teacher) for transcription, assessment and feedback. The transcripts of audio prompts, written by teachers, are sent to the speech provider to generate the audio; these contain no data about students.';
$string['privacy:metadata:ai_provider:recording'] = 'The student\'s audio/video recording, or the images of their written work, sent to the AI provider for providers that can process them directly.';
$string['privacy:metadata:ai_provider:transcript'] = 'A transcript of the student\'s spoken response, sent to the AI provider to be assessed.';
$string['privacy:metadata:audiofile'] = 'The audio recording itself, stored as a Moodle file, containing the student\'s voice.';
$string['privacy:metadata:externalai'] = 'If AI holistic assessment is used, the transcript (and possibly audio) of the student\'s response is sent to an external AI/transcription service for assessment.';
$string['privacy:metadata:externalai:audio'] = 'The audio recording, if the configured service performs its own transcription.';
$string['privacy:metadata:externalai:transcript'] = 'The transcript of the spoken response.';
$string['privacy:metadata:qtype_speakup_presets'] = 'Presets: settings that new SpeakUp questions can start from, saved by teachers, for themselves or to share with others.';
$string['privacy:metadata:qtype_speakup_presets:description'] = 'The description of the preset.';
$string['privacy:metadata:qtype_speakup_presets:name'] = 'The name of the preset.';
$string['privacy:metadata:qtype_speakup_presets:settings'] = 'The settings of the preset, with its target items and target phrases.';
$string['privacy:metadata:qtype_speakup_presets:shortname'] = 'The short name of the preset, used when questions are imported.';
$string['privacy:metadata:qtype_speakup_presets:timecreated'] = 'The time the preset was saved for the first time.';
$string['privacy:metadata:qtype_speakup_presets:timemodified'] = 'The time the preset was last changed.';
$string['privacy:metadata:qtype_speakup_presets:userid'] = 'The teacher who owns the preset, whose initials are shown with its name.';
$string['privacy:metadata:qtype_speakup_response'] = 'Per-attempt information about a spoken response: its transcript, and the AI\'s assessment of it.';
$string['privacy:metadata:qtype_speakup_response:aifeedback'] = 'Feedback generated by the AI provider about this specific response.';
$string['privacy:metadata:qtype_speakup_response:aiscore'] = 'The score (0-1) generated by the AI provider for this response.';
$string['privacy:metadata:qtype_speakup_response:fraction'] = 'The final grade (0-1) for this response, from the background grading.';
$string['privacy:metadata:qtype_speakup_response:questionattemptid'] = 'The question attempt this response belongs to.';
$string['privacy:metadata:qtype_speakup_response:subquestion'] = 'Which part of a question set this response belongs to, if any.';
$string['privacy:metadata:qtype_speakup_response:timecreated'] = 'The time this record was created.';
$string['privacy:metadata:qtype_speakup_response:timemodified'] = 'The time this record was last updated.';
$string['privacy:metadata:qtype_speakup_response:transcript'] = 'A text transcript of the student\'s spoken response.';
$string['privacy:metadata:speakup_response'] = 'Information about a student\'s spoken response to a SpeakUp question.';
$string['privacy:metadata:speakup_response:aifeedback'] = 'Feedback generated by the AI assessment engine.';
$string['privacy:metadata:speakup_response:questionattemptid'] = 'The question attempt this response belongs to.';
$string['privacy:metadata:speakup_response:transcript'] = 'The automatic transcript generated from the student\'s recording.';
$string['promptheader'] = 'Prompt';
$string['promptpause'] = 'Allow pausing the prompt';
$string['promptpause_help'] = 'If checked, students can pause the prompt (the audio prompt above, or else the first audio player in the question text), and move back and forward in it. If not, the prompt has a "Play" button instead of the usual player: once started, it plays to the end, so that students cannot stop it to get more time to prepare their answer.';
$string['promptplaying'] = 'Playing the prompt... {$a}';
$string['promptplaysused'] = 'You have played the prompt as many times as allowed.';
$string['prompttranscript'] = 'Transcript of the audio prompt';
$string['prompttranscript_help'] = 'A transcript of the audio prompt, e.g. for students who cannot hear it. While you record the prompt, the browser\'s speech recognition (if available) writes the transcript here. Please check it, and correct any mistakes.

If the site has a speech provider, and there is no audio prompt when the question is saved, the audio prompt is generated from this transcript.';
$string['prompttranscriptcollapsed'] = 'Yes, collapsed';
$string['prompttranscriptdisplay'] = 'Show audio prompt transcript';
$string['prompttranscriptdisplay_help'] = 'How the transcript of the audio prompt is shown to students:

* **No** - the transcript is not shown.
* **Yes, collapsed** - students see a "Show transcript" link, and can choose to show it.
* **Yes, expanded** - the transcript is always shown under the audio prompt.';
$string['prompttranscriptexpanded'] = 'Yes, expanded';
$string['prompttranscriptpenalty'] = 'Penalty for showing the transcript';
$string['prompttranscriptpenalty_help'] = 'The percentage of the question grade taken off if a student shows the collapsed transcript of the audio prompt.

Students who need the transcript, e.g. because they cannot hear the prompt, can be exempted from the penalty: give them the capability "qtype/speakup:viewtranscriptwithoutpenalty", e.g. with a role for those students in the course. Teachers can see whether a student showed the transcript.

Questions with a penalty are graded after the response is submitted, in the background.';
$string['promptvoice'] = 'Voice';
$string['promptvoice_help'] = 'The voice used to generate the audio prompt from its transcript. Choose one of the speech provider\'s voices, or choose "Another voice" and type its name. "Listen" plays the chosen voice saying the start of the transcript, so that you can hear it before saving the question. Choose "Default" to use the site\'s voice for the question\'s language, or else the site\'s default voice.';
$string['promptvoicedefault'] = 'Default';
$string['promptvoicedefaultlanguage'] = 'Default for the question\'s language';
$string['promptvoicedefaultname'] = 'Default ({$a})';
$string['promptvoiceother'] = 'Name of the voice';
$string['promptvoiceotheroption'] = 'Another voice...';
$string['promptvoiceotherrequired'] = 'Please type the name of the voice.';
$string['questionidnumber'] = 'Question ID number';
$string['recordagain'] = 'Re-record';
$string['recordagainx'] = 'Re-record {$a}';
$string['recordaudioprompt'] = 'Record the audio prompt';
$string['recordingfailed'] = 'Recording failed';
$string['recordingleave'] = 'You are still recording. Do you want to stop recording, and go on? Your recording will be saved first.';
$string['recordingleavekeep'] = 'Keep recording';
$string['recordingleavestop'] = 'Stop recording and go on';
$string['recordingleavetitle'] = 'You are recording';
$string['recordingsubmitted'] = 'Recording submitted';
$string['recordyouranswer'] = 'Record your answer';
$string['reducefiles'] = 'Make large response files smaller';
$string['reducefiles_desc'] = 'Make students\' large audio, video, image and PDF files smaller, in the background, after the quiz is submitted. Audio becomes mono MP3, video becomes MP4 at 720p, images become JPEG at most 2000 pixels wide or tall, and PDFs have their images at 150 dpi. A file is only replaced if the result is clearly smaller. Files whose tools are missing (see above) are kept as they are.';
$string['reducefilesheading'] = 'Large response files';
$string['reducefilesheading_desc'] = 'Students often upload very large files, e.g. long videos or photos straight from a phone. Making them smaller saves space, makes them quicker for teachers to open, and means AI providers are less likely to refuse them. This uses programs on the server:';
$string['reducesettings'] = 'Where ffmpeg is, and how other media is converted, is set in the <a href="{$a}">AI bridge\'s settings</a> (Media files).';
$string['reducethreshold'] = 'Make files smaller if they are bigger than';
$string['reducethreshold_desc'] = 'Smaller files are kept as they are.';
$string['removepage'] = 'Remove';
$string['removepagex'] = 'Remove page {$a}';
$string['replaceoriginals'] = 'Replace the original files';
$string['replaceoriginals_desc'] = 'If checked, a large file is replaced by the smaller one, which saves space. If not, the original file is kept, and the smaller one is only made for the AI provider, when the response is assessed.';
$string['responseheader'] = 'Response';
$string['responsemethod'] = 'Response method';
$string['responsemethod_help'] = 'How students give their response:

* **Record** - students record their response live, in the browser.
* **Upload** - students upload an audio or video file. On a smartphone, choosing a file usually also offers to record one there and then.

Uploaded files have no live transcript. So, unless they are graded manually, they are first transcribed by an AI provider that receives the audio or video file itself, and then graded by target phrases and/or AI. This happens in the background, after the response is submitted. The time limit still applies to uploads: files that are longer than the time limit are flagged when the response is reviewed.';
$string['responsemethod_record'] = 'Record';
$string['responsemethod_upload'] = 'Upload';
$string['responsepause'] = 'Allow pausing';
$string['responsepause_help'] = 'Whether the student can pause and resume mid-recording. Off by default: pausing/resuming mid-recording is a more fragile code path (it also restarts live browser transcription, if used), so leave this off unless a student genuinely needs to pause partway through.';
$string['responsesused'] = 'You have given as many responses as allowed.';
$string['resume'] = 'Resume';
$string['rotateleft'] = 'Rotate left';
$string['rotateleftx'] = 'Rotate page {$a} left';
$string['rotateright'] = 'Rotate right';
$string['rotaterightx'] = 'Rotate page {$a} right';
$string['rubricitemchars'] = '{$a} characters';
$string['rubricitemcharspersentence'] = '{$a} characters per sentence';
$string['rubricitemlexicaldensity'] = 'a lexical density of {$a}%';
$string['rubricitemlongwords'] = '{$a} long words';
$string['rubricitemlongwordspersentence'] = '{$a} long words per sentence';
$string['rubricitemsentences'] = '{$a} sentences';
$string['rubricitemspeechrate'] = '{$a} words per minute';
$string['rubricitemuniquewords'] = '{$a} unique words';
$string['rubricitemwords'] = '{$a} words';
$string['rubricitemwordspersentence'] = '{$a} words per sentence';
$string['rubricplays1'] = 'once';
$string['rubricplays2'] = 'twice';
$string['rubricplaysany'] = 'as many times as they liked';
$string['rubricplaysn'] = '{$a} times';
$string['rubricresponses1'] = '1 response';
$string['rubricresponses2'] = '2 responses';
$string['rubricresponsesany'] = 'any number of responses';
$string['rubricresponsesn'] = '{$a} responses';
$string['rubrictimeminute'] = '1 minute';
$string['rubrictimeminutes'] = '{$a} minutes';
$string['rubrictimenolimit'] = 'no time limit';
$string['rubrictimesecond'] = '1 second';
$string['rubrictimeseconds'] = '{$a} seconds';
$string['savepreset'] = 'Save these settings as a preset';
$string['savepreset_help'] = 'If checked, the settings of this question, with its target items and target phrases, are also saved as a preset, which new questions can start from. The question name, the question text and the audio prompt are not saved in the preset.';
$string['showcalculation'] = 'Show grade calculation';
$string['showcalculation_help'] = 'Show how the grade was calculated: the maximum grade, the share of it earned by each target item, target phrase and the holistic (AI) assessment, and the resulting grade.';
$string['showcomment'] = 'Show AI feedback';
$string['showcomment_help'] = 'Show the feedback from the AI assessment. It is saved as the grading comment, so this setting also applies to a comment added by a teacher.';
$string['showheader'] = 'Grading details';
$string['showheader_help'] = 'Choose who sees each detail of an automated grade, when the response is reviewed. Viewers who can grade quizzes count as teachers; everyone else counts as a student.';
$string['showitems'] = 'Show target items';
$string['showitems_help'] = 'Show each target item (or grade band) for the response, e.g. the number of words: how much of it the response covers, and the share of the question grade it earned. Students are also given hints for the targets they did not reach.';
$string['showphrases'] = 'Show target phrases';
$string['showphrases_help'] = 'Show which target phrases were used in the response, the words that matched, and the share of the question grade each one earned. Students see each phrase\'s label, if it has one. Students are also given hints for the phrases they did not use.';
$string['showstats'] = 'Show statistics';
$string['showstats_help'] = 'Show statistics about the transcript of the response, e.g. the number of words, when the response is reviewed. Choose which statistics to show below.';
$string['showtostudentsonly'] = 'Yes, show to students only';
$string['showtoteachersandstudents'] = 'Yes, show to teachers and students';
$string['showtoteachersonly'] = 'Yes, show to teachers only';
$string['showtranscript'] = 'Show transcript';
$string['showtranscript_help'] = 'Show the transcript of the response: the transcript made by the AI provider, if there is one, or else the live transcript from the browser\'s speech recognition.';
$string['showtranscriptpenalty'] = '(penalty -{$a}%)';
$string['silencestop'] = 'Stop recording after a silence of';
$string['silencestop_help'] = 'Recording stops automatically when the student has been silent for this long. Silence only counts once the student has started speaking, so they are not cut off while they think. Pausing the recording (if allowed) does not count as silence.';
$string['silencestopped'] = 'Recording stopped after {$a} seconds of silence.';
$string['speakup:downloadrecordings'] = 'Download recordings';
$string['speakup:sharepresets'] = 'Share presets for SpeakUp questions';
$string['speakup:viewtranscriptwithoutpenalty'] = 'Show the audio prompt transcript without the penalty';
$string['startcamerax'] = 'Start camera {$a}';
$string['startrecording'] = 'Start recording';
$string['startrecordingx'] = 'Start recording {$a}';
$string['startsharescreen'] = 'Start screen recording';
$string['statistics'] = 'Statistics';
$string['statsaigroup'] = 'If an AI transcript is available';
$string['statsaigroup_help'] = 'These statistics need sentences, which can only be counted in a transcript with punctuation. Only a transcript made by the AI provider has punctuation, so these statistics are only shown when there is one.

The fog index estimates how hard the language is to follow: 0.4 x (words per sentence + 100 x long words / words).';
$string['statsgroup'] = 'Statistics';
$string['statsgroup_help'] = 'The statistics to show, counted in the transcript of the response.';
$string['stoprecording'] = 'Stop recording';
$string['sttlanguage'] = 'Response language';
$string['sttlanguage_help'] = 'The language the student is expected to speak, as a language tag, e.g. "en-US", "en-GB", "ja-JP".

For live recordings, the browser\'s built-in speech recognition (if available) uses it to make an instant transcript. If the student\'s browser does not support speech recognition, or this language, live transcription is skipped, and the response is still recorded normally.

For uploaded files, it is given to the AI provider as a hint when transcribing.';
$string['subtotal'] = 'Up to {$a}%';
$string['suggestedmatch_none'] = 'No transcript is available for this response, so the target phrases could not be checked.';
$string['taskassessresponse'] = 'Assess SpeakUp responses';
$string['taskgenerateaudioprompt'] = 'Generate audio prompts from their transcripts';
$string['taskreduceresponsefiles'] = 'Make large SpeakUp response files smaller';
$string['timedisplay'] = '{$a->mins}:{$a->secs}';
$string['timelimitinseconds'] = 'Response time limit';
$string['timelimitinseconds_help'] = 'The maximum time, in seconds, the student has to record their spoken response after they start recording.';
$string['timeremaining'] = 'Time remaining: {$a}';
$string['toomanyfiles'] = 'You can upload up to {$a} files.';
$string['transcript'] = 'Transcript';
$string['transcriptionproviderid'] = 'Transcription provider';
$string['transcriptionproviderid_help'] = 'Uploaded files have no live transcript, so an AI provider transcribes them first, and the transcript is then graded by the target phrases and items.

* Without AI assessment, choose the AI provider here. It must be one that receives the audio or video file itself. "Automatic" lets the AI bridge choose one.
* With AI assessment, the AI provider in the AI assessment settings transcribes the file, as well as assessing it.';
$string['transcriptionprovidernote'] = 'Uploaded files will be transcribed by the "AI provider" in the <a href="#id_aisettings">AI assessment settings</a> below.';
$string['transcriptviewed'] = 'Transcript viewed.';
$string['transcriptviewedexempt'] = 'Transcript viewed (exempt: no penalty).';
$string['ttsheading'] = 'Text-to-speech';
$string['ttsheading_desc'] = 'A speech provider can generate audio prompts from their transcripts, e.g. for questions imported from GIFT, or questions saved with a transcript but no audio prompt. The audio is generated in the background, usually within a few minutes. Speech providers are set up in the AI bridge, with the capability "Speech".';
$string['ttsproviderid'] = 'Speech provider';
$string['ttsproviderid_desc'] = 'The provider that generates audio prompts from their transcripts. "Any speech provider" uses the speech providers that the teacher can use where the question is. Choose "None" to turn this off.';
$string['ttsprovidersany'] = 'Any speech provider';
$string['ttsvoice'] = 'Default voice';
$string['ttsvoice_desc'] = 'The voice used for audio prompts, if neither the question nor the voices for each language below give one, e.g. "alloy" for OpenAI or "Kore" for Gemini. Leave this empty to use the provider\'s own default.';
$string['ttsvoices'] = 'Voices for each language';
$string['ttsvoices_desc'] = 'One per line, the language code, "=", and the voice, e.g. "en-GB=fable" or "ja=Kore". A line for "en" is used for any English without a line of its own, e.g. "en-AU".';
$string['uploadaborted'] = 'Saving aborted';
$string['uploadanotherimage'] = 'Upload another page';
$string['uploadcomplete'] = 'Recording uploaded';
$string['uploaddifferentfile'] = 'Upload a different file';
$string['uploadfailed'] = 'Upload failed';
$string['uploadfailed404'] = 'Upload failed (file too big?)';
$string['uploadfile'] = 'Upload a file';
$string['uploadimage'] = 'Upload an image or PDF';
$string['uploadpreparing'] = 'Preparing upload ...';
$string['uploadpreparingpercent'] = 'Preparing upload ({$a}%)';
$string['uploadprogress'] = 'Uploading ({$a})';
$string['uploadtoobig'] = 'This file is too big. The largest file you can upload is {$a}.';
$string['uploadtoobigmedia'] = 'This file is {$a->size}, but the largest file you can upload is {$a->limit}. Please upload a shorter recording, or make the file smaller, e.g. by recording at a lower quality.';
$string['uploadtoobigpdf'] = '"{$a->name}" is {$a->size}, but the largest file you can upload is {$a->limit}. Please make it smaller, e.g. by scanning at a lower resolution, or in black and white.';
$string['uploadtoolong'] = 'This file is {$a->duration} seconds long, but the time limit is {$a->limit} seconds. It has been uploaded, but it will be marked as too long.';
$string['uploadwait'] = 'Saving your answer. Please wait: you will go on as soon as it has been saved.';
$string['uploadwrongtype'] = 'Please choose an audio or video file.';
$string['uploadwrongtypeaudio'] = 'Please choose an audio file.';








$string['uploadwrongtypeimage'] = 'Please choose an image or a PDF file.';
$string['usepreset'] = 'Use this preset';
$string['voicesall'] = 'Hear all the voices on the provider\'s website';
$string['voicesample'] = 'Listen';
$string['voicesampleloading'] = 'Making a sample...';
$string['voicesamplestop'] = 'Stop';
$string['voicesampletext'] = 'Hello. This is how I will read the audio prompt.';
$string['voicesdefault'] = 'Default voice';
$string['voicesfemale'] = 'Female voices';
$string['voicesmale'] = 'Male voices';
$string['voicesother'] = 'Other voices';
