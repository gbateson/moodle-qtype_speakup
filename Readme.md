# qtype_speakup - Spoken English practice/assessment question type

A Moodle question type where students give a **timed spoken response** to a
written or audio prompt. Responses can be graded by:

- **Pattern matching** - transcript compared against target phrases, in plain English (e.g. `First AND (Then OR Next)`) or as regular expressions.
- **AI holistic assessment** - transcript (and/or audio) sent to an AI engine with a rubric.
- **Manual only** - teacher listens and grades by hand.

## Status

Early development / alpha. Not yet installable end-to-end - see Roadmap below.

## Provenance and licensing

This plugin is GPL v3+, same as Moodle core. The audio-recording UI (browser
microphone capture via MediaRecorder, cross-device warnings) is based on, and
reuses code from, [qtype_recordrtc](https://github.com/moodleou/moodle-qtype_recordrtc)
by The Open University, also GPL v3+. Where files are copied or adapted from
that project, the original OU copyright header is retained alongside ours.
The question/grading logic, database schema, and AI-assessment integration
are original to this project.

## Architecture

- **Recording**: browser MediaRecorder API (`amd/src/`, based on qtype_recordrtc)
  captures audio, or audio+video, client-side depending on the question's
  `mediatype` setting, and uploads via the standard Moodle draft-file-area
  mechanism. Unlike our original plan, we are keeping recordrtc's video and
  screen-recording code rather than stripping it to audio-only, since a
  planned use case is AI assessment of non-verbal communication (facial
  expression, gesture) alongside spoken language.
- **Storage**: recordings are stored as Moodle files against the question
  attempt, same pattern as any file-upload question type.
- **Transcription + AI assessment**: run asynchronously via a Moodle adhoc
  task (`classes/task/assess_response.php`), never inline in the request that
  handles the student's submission. Results are written to
  `qtype_speakup_response` and picked up on next view/regrade. Video
  assessment (frames/clip sent to a multimodal model) is a distinct pipeline
  from audio transcription+text assessment and is not yet designed in detail.
- **Grading modes**: `SPEAKUP_GRADING_EXACT`, `SPEAKUP_GRADING_AI`,
  `SPEAKUP_GRADING_MANUAL`, set per question in `qtype_speakup_options`.
- **Media type**: `SPEAKUP_MEDIA_AUDIO` or `SPEAKUP_MEDIA_VIDEO`, also set per
  question in `qtype_speakup_options`.

## AI providers

SpeakUp sends responses to the AI, and makes audio prompts, through the
[AI bridge](https://github.com/gbateson/moodle-tool_aibridge)
(`tool_aibridge`), which must be installed. Providers, and their API keys,
are set up there, by the site, or by teachers for their courses; the
bridge also has the AI policy, rate limits and a log of AI requests.

- On the question form, "AI provider" lists the providers shared where the
  question is (not teachers' personal providers, since responses are
  assessed for students). "Automatic" lets the bridge choose: Moodle's own
  AI, if the site has set it up, or else the providers shared there,
  nearest first. With files to send, only providers that take files are used.
- Students who have not accepted the AI policy are asked to, above the
  recorder. Until they do, their responses are not sent to the AI, and a
  teacher grades them instead.
- Requests that fail for a while (no connection, a busy provider, rate
  limits) are tried again later; others are reported to teachers at once.
- The speech provider for audio prompts is set in SpeakUp's settings:
  "None", "Any speech provider", or one of the bridge's speech providers
  shared with the whole site.
- In the question form, teachers choose the voice of an audio prompt from
  the speech provider's voices (or type another), and "Listen" plays a
  short sample of that voice saying the start of the transcript. Samples
  are cached for a week, so each is only paid for once. A link opens the
  provider's own page of voices (e.g. openai.fm for OpenAI).
- Request templates get `{{PROMPT}}`: the rubric, the instructions for the
  score, and the transcript. Templates written for SpeakUp's own providers
  can still use `{{RUBRIC}}` and `{{TRANSCRIPT}}`.

When SpeakUp is upgraded, its own providers are moved to the bridge, as
providers for the whole site, with their API keys encrypted. Providers that
used Moodle's own AI become "Automatic". If the bridge is installed in the
same upgrade, the move is done when the bridge is installed.

## Embedding in a question set

A SpeakUp question can be one part of a question set
([qtype_questionset](https://github.com/gbateson/moodle-qtype_questionset)),
with other questions about the same text, image or recording:

    Look at the picture. Describe what you see.
    {5:SPEAKUP:TIMELIMIT=30~LANGUAGE=en-US~TARGETPHRASE=("guitar", 50%)~TARGETITEM=(words, 20, 50%)}

The settings are the same as in GIFT, each after a `~` or on a new line.
`PRESET=shortname` uses a saved preset. Put a backslash before any `}` or
`~` that is part of a setting.

- The response is graded from the browser's live transcript, when the
  attempt is finished. If there is no transcript, or with `GRADING=manual`,
  a teacher grades the whole set.
- With AI grading, uploaded files or a penalty for showing the transcript,
  the response is graded in the background after the attempt is submitted.
  The AI's feedback is shown beside that part. The set gets its mark when
  all of its parts have been graded. If one cannot be graded, a teacher
  grades the whole set, and sees the marks of the other parts. If a teacher
  grades the set first, that mark is kept.
- In an AI rubric, `{{questiontext}}` is the text of the whole set, with
  `_____` in place of each part. If the set has several SpeakUp parts, say
  in each rubric which one it is for.
- The set is always graded at the end of the attempt, unless the quiz uses
  immediate feedback.
- Audio prompts are made from their transcripts (`AUDIO=text`). When the set
  is edited, they are only made again if the text, voice or language of the
  prompt has changed.
- The AI's feedback and mark for each part are also saved in the comment on
  the set, because Moodle's backups contain comments. The comment is only
  shown if the results beside each part are missing, e.g. after a restore.
  Feedback that only teachers can see is not saved there.

## Other activities

Responses in Moodle's quiz are assessed when an attempt is submitted. Other
activities that use questions can have SpeakUp responses assessed too, as the
quiz game of `mod_vocab` does:

- When an attempt is finished, the activity calls
  `\qtype_speakup\ai_queue::queue_attempt()`.
- After each response is graded, SpeakUp calls the activity's function
  `mod_NAME_qtype_speakup_assessed()`, if it has one, so that it can update its
  own grades.
- The activity's function `mod_NAME_qtype_speakup_attempt()` gives SpeakUp what it
  needs to tell the student that the grades are ready, or the teachers that a
  response could not be assessed.

See `\qtype_speakup\activity_attempt`.

If the activity shows its page in a frame in the Moodle app, without a session,
SpeakUp questions work straight in that frame, with the app's token. See
`\qtype_speakup\mobile_support::works_in_frames()` and `amd/src/appframe.js`.

## Image responses

With the response type "Image", students upload one or more images or PDFs
(up to the question's "Maximum number of files"), e.g. scans or photos of
their handwriting, or a drawing. Large photos are made smaller in the
browser before they are uploaded. For automated grading, a multimodal AI
provider transcribes the handwriting, page by page, and assesses it; the
target phrases and items are checked in that transcript.

To send several files in one request, a provider's request template uses
`{{FILE_PARTS}}`, which is replaced by its "file template" once for each
file. The AI bridge's presets fill in working settings for Gemini, ChatGPT
and Claude (with files), Gemini for large files (uploaded first), and
OpenAI's, Gemini's and ElevenLabs' speech.

## Rubric placeholders

A question's AI rubric can include its settings, in words, so that one
rubric fits many questions:

| Placeholder | Example |
|---|---|
| `{{questionname}}` | Favorite season |
| `{{audioprompt}}` | What's your favorite season? (the audio prompt's transcript) |
| `{{timelimit}}` | 30 seconds |
| `{{promptplays}}` | once, twice, 3 times |
| `{{responses}}` | 1 response |
| `{{language}}` | English (en-US) |
| `{{target.words}}` | 30 words (the highest target for words; or another item type) |

The names used in GIFT also work, e.g. `{{AUDIO}}`, `{{TIMELIMIT}}`,
`{{MAXPROMPTPLAYS}}` and `{{TARGETITEM.words}}`, and case does not matter.
The question form says if a placeholder cannot be filled in, e.g. because
it is misspelled, or the question has no target for that item type.

## Shared rubrics

A question's AI rubric can include all or part of its question text, e.g.
`{{questiontext.rubric}}` for the element with `class="rubric"`, in
English, or `{{questiontext.rubric:ja}}` in Japanese.

To write a rubric once for many questions, put it in another question,
e.g. a Description question at the start of the quiz, which students also
see, and give that question an ID number, e.g. `quickfire-rubric`. Then
each SpeakUp question's rubric can use
`{{quickfire-rubric/questiontext.rubric}}`: the question, then its text,
then the part with `class="rubric"`.

The question is looked for by its ID number in the SpeakUp question's own
category, then in the category above it, and so on to the top of the
question bank, so a rubric in a parent category serves all its
subcategories, and a subcategory can have its own. Placeholders for
settings in a shared rubric, e.g. `{{timelimit}}`, are filled in with each
question's own settings. The latest "Ready"
version is used, so a rubric can be refined over time. The question form
says if no such question can be found; if it has gone when a response is
assessed, the assessment fails, and teachers are told why. In GIFT, give
the Description its ID number with `// [id:quickfire-rubric]` on the line
before it.

## Saving recordings and files

Recordings and files are saved as soon as they are made or chosen. While
one is being saved, students cannot leave the page by mistake, e.g. by
clicking "Next page" just after recording: the click is held, the page
says it is saving, and then goes where the student meant to go
(`amd/src/uploadguard.js`). If saving fails, the student stays on the page
to try again.

While a recording is being made, clicking a link or button that would leave
the page (e.g. "Next page" or "Finish attempt ...") asks the student whether
to keep recording, or to stop recording and go on. If they go on, the
recording is stopped and saved, as above, before they leave. When the quiz's
time is up, any recording is stopped and saved without asking, and then the
attempt is submitted (after at most 20 seconds, even if saving has not
finished). Closing the tab, or the browser's Back button, cannot be held
back, but the browser asks first.

## Large files

Students' files are uploaded as they are, except that images bigger than
the upload limit are made smaller in the browser until they fit, and HEIC
photos are turned into JPEG. Audio, video and PDF files bigger than the
limit are refused, with a message saying how big they are and what to do.
Students can rotate images before submitting.

After the quiz is submitted, large files (by default, over 5 MB) are made
smaller in the background, by `\qtype_speakup\file_reducer`: in the
assessment task, before the files are sent to the AI, or, for questions
graded by hand, in the task `reduce_response_files`.

- Audio becomes mono MP3 (ffmpeg).
- Video becomes MP4 (H.264) at 720p (ffmpeg).
- Images become JPEG, at most 2000 pixels wide or tall (PHP's GD).
- PDFs have their images at 150 dpi (Ghostscript, from Moodle's "Path to
  ghostscript" setting).

A file is only replaced if the result is clearly smaller. If PHP cannot run
programs (`exec()`), or a tool is missing, files are kept as they are; the
plugin's settings page shows what is available. On Ubuntu or Debian:

    sudo apt install ffmpeg ghostscript

With "Replace the original files" unchecked, the originals are kept, and
smaller copies are made only for the AI, then deleted. Video questions with
"Send only the sound of videos to the AI" send only the sound (as MP3),
which also needs ffmpeg; teachers still see the whole video.

The tests for audio and video need ffmpeg at `/usr/bin/ffmpeg`, and are
skipped without it.

## Presets

A preset is a set of saved settings, target items and target phrases that
a new SpeakUp question can start from: choose it at the top of the
question form ("Start from a preset"). The question name, question text
and audio prompt are never part of a preset.

- Three presets are added when the plugin is installed, for everyone on the
  site: Instant spoken response, Video monologue and Handwriting sample
  (see `db/presets.php`). Admins can change or delete them.
- To save a preset, tick "Save these settings as a preset" at the end of
  the question form. A preset can be for the teacher alone, or shared with
  the teachers in a course or category, or everyone on the site; sharing
  needs the capability `qtype/speakup:sharepresets` there (editing
  teachers have it in their courses, managers everywhere).
- To change a preset's settings, start a new question from it, change the
  settings, and save it as a preset with the same short name, ticking
  "Replace the preset with the same short name".
- Presets are renamed, shared, reordered and deleted on the presets page:
  "Manage presets" on the question form, or Site administration > Plugins >
  Question types > SpeakUp presets for the site's presets.
- Questions imported from GIFT or Moodle XML can name a preset too (see
  below).
- When a teacher is deleted (or their data is deleted through the privacy
  API), their own presets are deleted, and those they shared are kept,
  without an owner. When a course or category is deleted, so are the
  presets shared there. Presets are not part of course backups.

## GIFT format

SpeakUp questions can be imported and exported in GIFT. The settings go
inside the braces, one per line. The first line must be the audio prompt
transcript, `AUDIO: text` (or `AUDIO(voice=name): text`), or `SPEAKUP` for a
question without an audio prompt. Every other setting is optional: settings
that are left out get their usual defaults.

    ::Weekend::Listen and answer.{AUDIO: What did you do last weekend?}

    ::String instruments::[html]<p>Listen to the prompt and record your answer.</p>{
    AUDIO: Talk about a string instrument that you can play.
    TIMELIMIT=60
    MEDIA=audio
    RESPONSE=record
    LANGUAGE=en-US
    PAUSE=no
    AUTORECORD=yes
    MAXPROMPTPLAYS=1
    PROMPTPAUSE=no
    MAXRESPONSES=2
    SILENCESTOP=5
    PROMPTTRANSCRIPT=collapsed
    PROMPTTRANSCRIPTPENALTY=30%
    GRADING=auto
    AI=Gemini, 100%
    RUBRIC=Score the answer out of 100.\nThen give two suggestions.
    TARGETITEM=(words, 50, 40%, x1)
    TARGETPHRASE=("I have played", 10%, /1, partial, nocase)
    SHOW=calculation:both, phrases:both, items:both, comment:both, transcript:both
    STATS=no; words, longwords, uniquewords, lexicaldensity
    #### <p>General feedback, as in standard GIFT.</p>
    }

- Settings can be given by their field names (e.g. `TIMELIMITINSECONDS`,
  `STTLANGUAGE`, `AIRUBRIC`) or by short names (e.g. `TIMELIMIT`, `LANGUAGE`,
  `RUBRIC`). Unrecognised settings and values are reported as warnings, and
  skipped.
- Yes/no settings take `yes` or `no`. `SHOW` takes `none`, `students`,
  `teachers` or `both`, for all five details at once or for each one.
  `PROMPTTRANSCRIPT` takes `hide`, `collapsed` or `expanded`.
- `PROMPTPAUSE=no` (or `PAUSEPROMPT=no`) stops students pausing the
  prompt: it has a "Play" button instead of the usual player, and once
  started, plays to the end. Without it, the prompt can be paused.
- `AI` takes `no`, or the provider's name and/or the weighting, e.g.
  `AI=Gemini, 50%`. Providers are matched by name; credentials are never
  exported.
- `MEDIA` takes `audio`, `video` or `image`. Image responses (e.g. scans
  of handwriting) can have `MAXFILES=1` to `5`, and leave out the settings
  for recordings, such as `TIMELIMIT`. Video responses can have
  `AIAUDIOONLY=yes` (or `AUDIOONLY=yes`), to send only the sound to the AI.
- `TARGETITEM` is `(itemtype, target, percent%, /divisor)`, e.g.
  `(words, 50, 100%, /3)` awards up to 33.33%. Several targets for the
  same item type are grade bands, as in Essay (auto-grade): e.g.
  `(words, 100, 15%)(words, 130, 5%)` awards 15% for the first 100
  words, and 5% for the next 30, in proportion. Files from before items
  had a divisor have a multiplier instead, e.g. `x2`: it is put into the
  percent, up to 100%.
- `TARGETPHRASE` is `("phrase", percent%, /divisor, full|partial,
  case|nocase, "label")`. The label is optional: students see it in place
  of the phrase, e.g. when the phrase is a regular expression. Repeat the
  line, or put several in one line, for more.
- A phrase can use the plain-English syntax of Essay (auto-grade): `OR`
  (or a comma) for alternatives, `AND` for "later in the response",
  brackets, and the wildcards `*` and `?` in words, e.g.
  `("First AND (Then OR Next) AND (Finally OR In the end)", 5%)`. A phrase
  written as `/pattern/flags` is a regular expression.
- As usual in GIFT, a blank line ends the question, so write line breaks as
  `\n`, and escape `{`, `}`, `=`, `#`, `~` and `:` in values with a
  backslash (only `{` and `}` are essential).
- `ARCHETYPE=idnumber` gives a question the settings of another SpeakUp
  question, its archetype, for the settings it does not give itself. The
  archetype is found by its ID number, in the question's category or a
  category above it; it can be earlier in the same file (with
  `// [id:idnumber]` on the line before it), or already in the question
  bank. The question keeps its own name, question text and audio prompt,
  and takes the archetype's target items and phrases only if it has none
  of its own. The settings are copied when the question is imported, so
  later changes to the archetype do not change it. For example:

      // [id:quickfire-archetype]
      ::Quickfire archetype::Settings shared by the quickfire questions.{
      SPEAKUP
      TIMELIMIT=30
      AUTORECORD=yes
      MAXPROMPTPLAYS=1
      AI=Gemini, 70%
      TARGETITEM=(words, 30, 30%, x1)
      }

      ::Favorite season::Listen, then answer.{
      AUDIO: What's your favorite season?
      ARCHETYPE=quickfire-archetype
      }

- `PRESET=shortname` gives a question the settings of a preset (see
  Presets), for the settings it does not give itself, e.g.
  `PRESET=instant-response`. The preset is one of the importing teacher's
  own, or one shared in the question's course or category, or the site's;
  if there are several with the same short name, the nearest one is used.
  As with an archetype, the question takes the preset's target items and
  phrases only if it has none of its own. A question can have both: its
  own settings come first, then the archetype's, then the preset's. In
  Moodle XML, a preset is given by `<preset>shortname</preset>`, and gives
  the settings that are not in the file.
- GIFT cannot hold files, so the audio prompt file is not exported. When a
  question is imported (or saved) with a transcript but no audio prompt, the
  audio prompt is generated from the transcript in the background, by the
  speech provider set in the plugin's settings (Site administration >
  Plugins > Question types > SpeakUp), as the teacher who saved it.

## The Moodle app

In the Moodle app, students answer SpeakUp questions in a frame from the
site (`respond.php`), so that the recorder, uploader and audio prompt work
just as they do in a browser. The app shows the question text, sends the
response with the quiz, and shows the review.

Phones may not keep cookies in frames, so the frame has no session. The app
gets a single-use key for it from the web service
`qtype_speakup_get_response_key`, and when the frame is ready, sends it the
app's web service token (only to the site's address), which the frame uses
to upload, list and delete files in the response's draft area, and to play
the audio prompt.

This needs:

- the setting "Allow SpeakUp questions in the Moodle app" (on by default);
- web services for mobile devices;
- "Allow frame embedding" (Site administration > General > Security >
  HTTP security);
- Moodle app 4.2 or later.

The plugin's settings page shows which of these are met. If any is not,
SpeakUp tells the app it is not supported (see `db/mobile.php` and
`classes/output/mobile.php`), and the app offers to open the quiz in the
browser instead.

The frame also tells the app when it is recording or saving. Before the app
sends the quiz's answers (e.g. when "Next" or "Finish attempt ..." is
tapped), a student who is recording is asked, as in a browser, whether to
keep recording, or to stop recording and go on; if they go on, or the
quiz's time is up, the frame stops, saves the recording, and sends its
final values, which the app then sends with the quiz. The app's Back button
cannot wait for this: after "Keep recording", the app asks whether to leave
anyway. Closing the app cannot be held back.

On phones, recording in the frame also needs the app to allow the
microphone (and camera) there. The app posts the frame's values (the key, and
which question it is) to `respond.php`, rather than putting them in its
address, so that the address is always the same. On iOS, the Moodle app
(5.3 and later) remembers, for each address, that the student allowed the
microphone, so it only asks once; older apps leave it to iOS, which asks
each time a page with a recorder is opened. Where it does not, students can still
upload a recording, photo or file.

To try SpeakUp in the app without a phone, use the version of the app for
browsers, at <https://latest.apps.moodledemo.net>, with a site on
`http://localhost`. Chromium must be started with `--disable-web-security` and its
own profile, used only for testing. That version only allows frames from other
sites if they need no cookies, so `mobile/mobile.js` marks the frame as
`credentialless` there. Phones do not need this.

## Running the tests

PHPUnit tests are in `tests/`, one file for each class in `classes/`, plus
the question definition, question type, walkthroughs, backup and restore.
Requests to AI and speech providers get mocked responses, so no real API is
called. From Moodle's root directory:

    php admin/tool/phpunit/cli/init.php
    vendor/bin/phpunit --testsuite qtype_speakup_testsuite

Behat features are in `tests/behat/`. AI providers can be created in the
AI bridge with `Given the following "qtype_speakup > providers" exist:`, and a question
can be given an audio prompt (a 1.5-second tone) with
`Given the following "qtype_speakup > audio prompts" exist:`.

The scenarios in `media.feature` record audio, so Firefox needs a fake
microphone, allowed without asking, even on the test site's http address,
and audio that plays without a click. Add this to the Behat profile in
Moodle's `config.php`, then run `php admin/tool/behat/cli/util.php --enable`:

    $CFG->behat_profiles = [
        'default' => [
            'browser' => 'firefox',
            'wd_host' => 'http://selenium:4444/wd/hub',
            'capabilities' => [
                'extra_capabilities' => [
                    'moz:firefoxOptions' => [
                        'prefs' => [
                            'media.navigator.streams.fake' => true,
                            'media.navigator.permission.disabled' => true,
                            'media.devices.insecure.enabled' => true,
                            'media.getusermedia.insecure.enabled' => true,
                            'media.autoplay.default' => 0,
                            'media.autoplay.blocking_policy' => 0,
                        ],
                    ],
                ],
            ],
        ],
    ];

The silence detector uses Web Audio, which stays "suspended" in Firefox if
there is no sound server, so the scenario "Recording stops after a silence"
fails. Some Selenium images (e.g. `selenium/standalone-firefox:4` with
Firefox 158) have PulseAudio but do not start it. Start it after each
restart of the Selenium container:

    docker exec -u seluser <selenium container> pulseaudio --start --exit-idle-time=-1

Steps such as "I mute the SpeakUp microphone" and "the SpeakUp recorder
should be "recording"" are in `tests/behat/behat_qtype_speakup.php`.

    php admin/tool/behat/cli/init.php
    vendor/bin/behat --config <behat_dataroot>/behatrun/behat/behat.yml --tags=@qtype_speakup

GitHub Actions (`.github/workflows/ci.yml`) runs moodle-plugin-ci on Moodle
4.5 (MySQL and PostgreSQL), 5.1 (MySQL) and 5.3 (PostgreSQL). It leaves out
`media.feature`, which is tagged `@qtype_speakup_media`, because it needs the
fake microphone and sound server described above; run it locally. CI also
runs Grunt, which fails if `amd/build` does not match `amd/src`.

## Roadmap

1. Port recordrtc's `avrecording.js` + templates for the single-response case.
2. Wire up a transcription provider (Whisper API or self-hosted whisper.cpp).
3. Define a pluggable AI-assessor interface so institutions can choose a backend.
4. Regrade-on-async-result plumbing (update question_usage once AI result lands).
5. Behat tests covering add/edit, attempt, and both grading paths.
6. Mobile app compatibility check (MediaRecorder in the Moodle app webview).
7. Privacy API completeness (export/delete transcript, audio, AI feedback).

## Installation (development)

    git clone https://github.com/gbateson/moodle-tool_aibridge.git admin/tool/aibridge
    git clone https://github.com/gbateson/moodle-qtype_speakup.git question/type/speakup
    echo /question/type/speakup/ >> .git/info/exclude

Then run Moodle's upgrade process (Site administration > Notifications).

## Building the JavaScript

The JavaScript in `amd/src/` is built into `amd/build/` with Moodle's own
Grunt. Moodle loads the files in `amd/build/`, so commit them with any change
to `amd/src/`. From the plugin folder, in a Moodle checkout where `npm
install` has been run:

    npx grunt amd

This also checks the code with ESLint.

## Authors

- Gordon Bateson
- [co-developer], live testing at a university in Japan
