@qtype @qtype_speakup @qtype_speakup_media @javascript
Feature: Leaving the page while recording
  As a student
  In order not to lose my recording
  I need to be asked before I leave the page while recording, and my recording to be saved if I go on

  # Recording needs a microphone. The Behat profile for Firefox in config.php
  # gives it a fake one (see Readme.md).

  Background:
    Given the following "users" exist:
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
      | questioncategory | qtype   | name        | template | autorecord | maxpromptplays | maxresponses | silencestop | questiontext   |
      | Test questions   | speakup | speakup-001 | basic    | 0          | 0              | 0            | 0           | First question |
    And the following "questions" exist:
      | questioncategory | qtype       | name     | questiontext |
      | Test questions   | description | info-001 | Second page  |

  Scenario: Keep recording, then stop recording and go on to the next page
    Given the following "activities" exist:
      | activity | name   | course |
      | quiz     | Quiz 1 | C1     |
    And quiz "Quiz 1" contains the following questions:
      | question    | page |
      | speakup-001 | 1    |
      | info-001    | 2    |
    When I am on the "Quiz 1" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    And I click on "button.qtype_speakup-main-button" "css_element"
    And the SpeakUp recorder should be "recording"
    And I wait "2" seconds
    And I press "Next page"
    Then I should see "Do you want to stop recording, and go on?" in the "You are recording" "dialogue"
    And I click on "Keep recording" "button" in the "You are recording" "dialogue"
    And "You are recording" "dialogue" should not exist
    And I should see "First question"
    And the SpeakUp recorder should be "recording"
    # A link that leaves the page asks too.
    And I click on "Finish attempt ..." "link"
    And I should see "Do you want to stop recording, and go on?" in the "You are recording" "dialogue"
    And I click on "Keep recording" "button" in the "You are recording" "dialogue"
    And the SpeakUp recorder should be "recording"
    And I press "Next page"
    And I click on "Stop recording and go on" "button" in the "You are recording" "dialogue"
    And I should see "Second page"
    And I press "Previous page"
    And I should see "First question"
    And "source[src*='recording.mp3']" "css_element" should exist

  Scenario: When the quiz's time is up, the recording is saved before the attempt is submitted
    Given the following "activities" exist:
      | activity | name   | course | timelimit | overduehandling |
      | quiz     | Quiz 1 | C1     | 20        | autosubmit      |
    And quiz "Quiz 1" contains the following questions:
      | question    | page |
      | speakup-001 | 1    |
    When I am on the "Quiz 1" "quiz activity" page logged in as student
    And I press "Attempt quiz"
    And I press "Start attempt"
    And I click on "button.qtype_speakup-main-button" "css_element"
    And the SpeakUp recorder should be "recording"
    And I wait "25" seconds
    Then I should see "Finished"
    And "source[src*='recording.mp3']" "css_element" should exist
