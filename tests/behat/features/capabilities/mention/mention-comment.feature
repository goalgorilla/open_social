@api @no-update
Feature: Create Mention in a Comment
  Benefit: In order to make sure that mentioned person will read the comment
  Role: As a Verified
  Goal/desire: I want to be able to mention a Verified in a comment

  Scenario: Successfully create mention in a comment
    Given users:
      | name     | mail               | status | field_profile_first_name | field_profile_last_name | roles    |
      | user_1   | mail_1@example.com | 1      | Albert                   | Einstein                | verified |
      | user_2   | mail_2@example.com | 1      | Isaac                    | Newton                  | verified |
      | user_3   | mail_3@example.com | 1      | Stephen                  | Hawking                 | verified |
    And I am logged in as "user_1"
    And topics authored by current user:
      | title                             | body                  | field_content_visibility | field_topic_type | status |
      | Mention in a comment test topic 2 | Body description text | public                   | News             | 1      |
    And I am viewing the topic "Mention in a comment test topic 2"

    When I fill in the following:
      | Add a comment | [~user_2], [~user_3], see my comment. |
    And I press "Comment"
    And I should see the link "user_2"
    And I should see the link "user_3"
    And I should see "user_2" in the ".comment__text" element
    And I should see "user_3" in the ".comment__text" element
    And I should see "see my comment." in the ".comment__text" element
    And I click "user_3"
    And I should see "Stephen Hawking"
    And I logout
    And I am on "/all-topics"
    And I click "Mention in a comment test topic 2"
    And I should not see the link "user_2"
    And I should not see the link "user_3"
    And I should see "user_2" in the ".comment__text" element
    And I should see "user_3" in the ".comment__text" element
    And I should see "see my comment." in the ".comment__text" element
#    Then I should see "Albert Einstein mentioned Stephen Hawking in a comment"
#    And I should see "user_2, user_3, see my comment."

  @javascript
  Scenario: Reply shows the author name as text in the comment form
    Given users:
      | name         | mail                     | status | field_profile_first_name | field_profile_last_name | roles    |
      | reply_author | reply_author@example.com | 1      | <b>Ada</b>               | Lovelace                | verified |
      | reply_reader | reply_reader@example.com | 1      | Grace                    | Hopper                  | verified |
    And I am logged in as "reply_reader"
    And topics authored by current user:
      | title                 | body                  | field_content_visibility | field_topic_type | status |
      | Reply name test topic | Body description text | public                   | News             | 1      |
    And comments:
      | target_type | target_label          | author       | status | subject       | field_comment_body | parent_subject | comment_type |
      | node:topic  | Reply name test topic | reply_reader | 1      | First comment | First comment text |                | comment      |
      | node:topic  | Reply name test topic | reply_author | 1      | Reply comment | Reply comment text | First comment  | comment      |
    And I am viewing the topic "Reply name test topic"

    When I click the element with css selector ".mention-reply"

    Then the "Add a comment" field should contain "<b>Ada</b> Lovelace "
    And I should see "<b>Ada</b> Lovelace" in the ".highlighter" element
    And I should not see a ".highlighter b" element
