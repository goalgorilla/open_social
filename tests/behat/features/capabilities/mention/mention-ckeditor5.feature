@api @javascript
Feature: Mention people in a CKEditor 5 field
  Benefit: In order to make sure that mentioned people read my content
  Role: As a Verified
  Goal/desire: I want to mention people in a text field that uses CKEditor 5

  Background:
    Given users:
      | name   | mail               | status | field_profile_first_name | field_profile_last_name | roles    |
      | user_1 | mail_1@example.com | 1      | Albert                   | Einstein                | verified |
      | user_2 | mail_2@example.com | 1      | Isaac                    | Newton                  | verified |
      | user_3 | mail_3@example.com | 1      | Stephen                  | Hawking                 | verified |

  Scenario: Mention a person in a topic description
    Given mentions are enabled on the "basic_html" text format
    And I am logged in as "user_1"
    And I am on "node/add/topic"
    And I fill in "Title" with "Mention topic"
    And I check the box "News"

    When I type "Hi @Isa" in the "Description" WYSIWYG editor
    And I should see "Isaac Newton" with a picture in the mention suggestions
    And I select "Isaac Newton" from the mention suggestions

    Then I should see "Isaac Newton" in the ".ck-editor__editable .mention" element
    And I press "Create topic"
    And the description of topic "Mention topic" should be stored as "<p>Hi [~{profile:user_2}]&nbsp;</p>"
    And I should see the link "Isaac Newton"

  Scenario Outline: The stored mention follows the suggestions format
    Given mentions are enabled on the "basic_html" text format
    And I am logged in as an "administrator"
    And I am on "admin/config/people/mentions"
    And I select the radio button "<format>"
    And I press "Save configuration"
    And I am logged in as "user_1"
    And I am on "node/add/topic"
    And I fill in "Title" with "Format topic"
    And I check the box "News"

    When I type "Hi @<typed>" in the "Description" WYSIWYG editor
    And I select "<suggestion>" from the mention suggestions
    And I press "Create topic"

    Then the description of topic "Format topic" should be stored as "<p>Hi <stored>&nbsp;</p>"

    Examples:
      | format                          | typed  | suggestion   | stored              |
      | Only username                   | user_2 | user_2       | [~user_2]           |
      | Only full name (first and last) | Isa    | Isaac Newton | [~{profile:user_2}] |

  Scenario: Mentions saved before CKEditor 5 show as names and are kept on save
    Given mentions are enabled on the "basic_html" text format
    And topics:
      | title        | body        | author | field_topic_type | field_content_visibility | langcode |
      | Old mentions | Placeholder | user_1 | News             | public                   | en       |
    And the description of topic "Old mentions" is stored as "<p>Hello [~{profile:user_2}] and [~user_3]</p>"
    And I am logged in as "user_1"

    When I am editing the topic "Old mentions"

    Then I should see 2 elements matching css ".ck-editor__editable .mention"
    And I should see "Isaac Newton" in the ".ck-editor__editable" element
    And I should see "Stephen Hawking" in the ".ck-editor__editable" element
    And I should not see "[~" in the ".ck-editor__editable" element
    And I press "Save"
    And the description of topic "Old mentions" should be stored as "<p>Hello [~{profile:user_2}] and [~user_3]</p>"
    And I should see the link "Isaac Newton"
    And I logout
    And I am viewing the topic "Old mentions"
    And I should see "Isaac Newton"
    And I should not see the link "Isaac Newton"

  Scenario: Removing part of a mention removes the stored mention
    Given mentions are enabled on the "basic_html" text format
    And topics:
      | title        | body        | author | field_topic_type | field_content_visibility | langcode |
      | Old mentions | Placeholder | user_1 | News             | public                   | en       |
    And the description of topic "Old mentions" is stored as "<p>Hello [~{profile:user_2}] and [~user_3]</p>"
    And I am logged in as "user_1"
    And I am editing the topic "Old mentions"

    When I press backspace in the "Description" WYSIWYG editor

    Then I should see 1 elements matching css ".ck-editor__editable .mention"
    And I press "Save"
    And the description of topic "Old mentions" should be stored as "<p>Hello [~{profile:user_2}] and Stephen Hawkin</p>"

  Scenario: Mentions are only offered on a text format that enables them
    Given I am logged in as "user_1"
    And I am on "node/add/topic"

    When I type "Hi @Isa" in the "Description" WYSIWYG editor
    And I wait for "2" seconds

    Then I should not see a ".ck-mentions" element
    And mentions are enabled on the "basic_html" text format
    And I am on "node/add/topic"
    And I type "Hi @Isa" in the "Description" WYSIWYG editor
    And I select "Isaac Newton" from the mention suggestions

  Scenario: Site managers switch mentions on in the text format settings
    Given mentions are enabled on the "basic_html" text format
    And I am logged in as an "administrator"

    When I am on "admin/config/content/formats/manage/basic_html"

    Then the "Enable mentions" checkbox should be checked
    And I press "Save configuration"
    And I should see "The text format Basic HTML has been updated."
