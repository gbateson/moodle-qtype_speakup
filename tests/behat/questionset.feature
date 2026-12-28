@qtype @qtype_speakup @qtype_speakup_media @javascript
Feature: Record a response in a question set
  As a student
  In order to answer different types of question about one stimulus
  I need to record spoken responses inside a question set

  # Recording needs a microphone. The Behat profile for Firefox in config.php
  # gives it a fake one (see Readme.md).

  Background:
    Given the qtype_questionset plugin is installed
    And the following "users" exist:
      | username |
      | student  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype       | name    | template | questiontext                                                                            |
      | Test questions   | questionset | set-001 | three    | One: {1:SA:=frog} Two: {4:SPEAKUP:TIMELIMIT=30~GRADING=manual} Three: {4:SPK:GRADING=manual} |
    And the following "activities" exist:
      | activity | name   | course |
      | quiz     | Quiz 1 | C1     |
    And quiz "Quiz 1" contains the main question "set-001" on page "1"

  Scenario: Record a response to one of two SpeakUp questions in a set
    When I am on the "Quiz 1" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    And I click on "[id$='-sub2'] button.qtype_speakup-main-button" "css_element"
    And the SpeakUp recorder should be "recording"
    And I wait "2" seconds
    And I click on "[id$='-sub2'] button.qtype_speakup-main-button" "css_element"
    And I wait until the SpeakUp recording is uploaded
    And I follow "Finish attempt ..."
    And I press "Return to attempt"
    Then "[id$='-sub2'] source[src*='recording.mp3']" "css_element" should exist
    And "[id$='-sub3'] source[src*='recording.mp3']" "css_element" should not exist
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    And "[id$='-sub2'] [src*='response_sub2_recording']" "css_element" should exist
    And "[src*='response_sub3_recording']" "css_element" should not exist

  Scenario: An uploaded response in a set waits to be assessed in the background
    Given the following "questions" exist:
      | questioncategory | qtype       | name    | template | questiontext                                                       |
      | Test questions   | questionset | set-002 | three    | One: {1:SA:=frog} Two: {4:SPEAKUP:RESPONSE=upload} Three: {4:SPK:} |
    And the following "activities" exist:
      | activity | name   | course |
      | quiz     | Quiz 2 | C1     |
    And quiz "Quiz 2" contains the main question "set-002" on page "1"
    When I am on the "Quiz 2" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    And I upload "question/type/speakup/tests/fixtures/audioprompt.wav" as the SpeakUp response
    And I follow "Finish attempt ..."
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "Your response is waiting to be assessed." in the "[id$='-sub2']" "css_element"
    And I should not see "Your response is waiting to be assessed." in the "[id$='-sub3']" "css_element"
    And I should see "Mark 0.00 out of 4.00" in the "[id$='-sub3']" "css_element"
