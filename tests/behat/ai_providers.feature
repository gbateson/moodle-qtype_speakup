@qtype @qtype_speakup
Feature: Choose AI providers from the AI bridge, including speech providers
  As a teacher
  In order to use AI assessment and generate audio prompts
  I need to choose AI providers that are set up in the AI bridge

  Background:
    Given the following "users" exist:
      | username |
      | teacher  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype   | name        | template |
      | Test questions   | speakup | speakup-001 | prompt   |

  Scenario: The settings page links to the AI bridge, and offers its speech providers
    Given the following "qtype_speakup > providers" exist:
      | name        | capability |
      | Test chat   | text       |
      | Test voices | speech     |
    When I log in as "admin"
    And I navigate to "Plugins > Question types > SpeakUp - spoken response" in site administration
    Then "AI providers (AI bridge)" "link" should exist
    And the "Speech provider" select box should contain "Any speech provider"
    And the "Speech provider" select box should contain "Test voices"
    And the "Speech provider" select box should not contain "Test chat"

  Scenario: Speech providers are not offered for assessing responses
    Given the following "qtype_speakup > providers" exist:
      | name        | capability |
      | Test chat   | text       |
      | Test voices | speech     |
    When I am on the "speakup-001" "core_question > edit" page logged in as teacher
    Then the "AI provider" select box should contain "Automatic"
    And the "AI provider" select box should contain "Test chat"
    And the "AI provider" select box should not contain "Test voices"

  Scenario: The voice and a note about generating audio are only shown when a speech provider is set up
    When I am on the "speakup-001" "core_question > edit" page logged in as teacher
    Then I should not see "it will be generated from this transcript"
    And "Voice" "field" should not exist
    And "Listen" "button" should not exist
    And the following "qtype_speakup > providers" exist:
      | name        | capability | tts |
      | Test voices | speech     | 1   |
    And I am on the "speakup-001" "core_question > edit" page
    And I should see "If there is no audio prompt when you save the question, it will be generated from this transcript."
    And "Listen" "button" should exist
    And I should not see "Hear all the voices on the provider's website"
    And I set the field "Voice" to "Another voice..."
    And I press "id_submitbutton"
    And I should see "Please type the name of the voice."
    And I set the field "Name of the voice" to "Kore"
    And I press "id_submitbutton"
    And I choose "Edit question" action for "speakup-001" in the question bank
    And the field "Voice" matches value "Kore"

  @javascript
  Scenario: Teachers choose from the voices of the speech provider's preset, and can hear them all on its website
    Given the following "qtype_speakup > providers" exist:
      | name   | capability | tts | url                                                                          |
      | Gemini | speech     | 1   | https://generativelanguage.googleapis.com/v1beta/models/{{MODEL}}:generateContent |
    When I am on the "speakup-001" "core_question > edit" page logged in as teacher
    Then "Listen" "button" should exist
    And "Hear all the voices on the provider's website" "link" should exist
    And the "Voice" select box should contain "Kore (firm)"
    And "Kore (firm)" "option" should exist in the "//optgroup[@label='Female voices']" "xpath_element"
    And "Puck (upbeat)" "option" should exist in the "//optgroup[@label='Male voices']" "xpath_element"
    And "Name of the voice" "field" should not be visible
    And I set the field "Voice" to "Another voice..."
    And "Name of the voice" "field" should be visible
    And I set the field "Voice" to "Puck (upbeat)"
    And I press "id_submitbutton"
    And I choose "Edit question" action for "speakup-001" in the question bank
    And the field "Voice" matches value "Puck (upbeat)"
