@report @report_bbbanalytics
Feature: BigBlueButton recording analytics report
  In order to keep track of BigBlueButton recordings across the site
  As a manager
  I need a report of every recording with its course and category

  Background:
    Given I enable "bigbluebuttonbn" "mod" plugin
    And the following "categories" exist:
      | name               | category | idnumber |
      | Hospitality        | 0        | HOSP     |
      | Kitchen operations | HOSP     | KITCHEN  |
      | Business           | 0        | BUS      |
    And the following "courses" exist:
      | fullname                               | shortname  | category |
      | Use hygienic practices for food safety | SITXFSA005 | KITCHEN  |
      | Lead strategic transformation          | BSBLDR811  | BUS      |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Mia       | Manager  | manager1@example.com |
      | teacher1 | Tom       | Teacher  | teacher1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "course enrolments" exist:
      | user     | course     | role           |
      | teacher1 | SITXFSA005 | editingteacher |

  Scenario: The report shows a clear empty state when there are no recordings
    Given I log in as "admin"
    When I navigate to "Reports > BigBlueButton recording analytics" in site administration
    Then I should see "No recordings yet"
    And I should see "0" in the ".rba-kpis" "css_element"
    And I should not see "Apply filters"

  Scenario: An admin sees summary figures and every recording with its course and category
    Given the following "activities" exist:
      | activity        | name                | course     | idnumber |
      | bigbluebuttonbn | Week 1 live session | SITXFSA005 | BBB1     |
      | bigbluebuttonbn | Leadership webinar  | BSBLDR811  | BBB2     |
    And the following BigBlueButton recordings exist for the analytics report:
      | activity | recordingid | status | created    |
      | BBB1     | rec-alpha   | 2      | 2026-03-02 |
      | BBB1     | rec-bravo   | 0      | 2026-03-09 |
      | BBB2     | rec-charlie | 3      | 2026-04-01 |
      | BBB2     | rec-delta   | 5      | 2026-05-01 |
    And I log in as "admin"
    When I navigate to "Reports > BigBlueButton recording analytics" in site administration
    Then I should see "4 of 4 recordings match"
    And I should see "Total recordings" in the ".rba-kpis" "css_element"
    And I should see "Week 1 live session" in the "rec-alpha" "table_row"
    And I should see "Processed" in the "rec-alpha" "table_row"
    And I should see "SITXFSA005" in the "rec-alpha" "table_row"
    And I should see "Kitchen operations" in the "rec-alpha" "table_row"
    And I should see "Awaiting" in the "rec-bravo" "table_row"
    And I should see "Processing" in the "rec-charlie" "table_row"
    And I should see "Deleted" in the "rec-delta" "table_row"
    And I should see "Business" in the "rec-delta" "table_row"
    And "Download" "button" should exist

  Scenario: Filters narrow the report and can be cleared
    Given the following "activities" exist:
      | activity        | name                | course     | idnumber |
      | bigbluebuttonbn | Week 1 live session | SITXFSA005 | BBB1     |
      | bigbluebuttonbn | Leadership webinar  | BSBLDR811  | BBB2     |
    And the following BigBlueButton recordings exist for the analytics report:
      | activity | recordingid | status | created    |
      | BBB1     | rec-alpha   | 2      | 2026-03-02 |
      | BBB1     | rec-bravo   | 0      | 2026-03-09 |
      | BBB2     | rec-charlie | 2      | 2026-04-01 |
    And I log in as "admin"
    And I navigate to "Reports > BigBlueButton recording analytics" in site administration
    When I set the field "Status" to "Processed"
    And I press "Apply filters"
    Then I should see "2 of 3 recordings match"
    And I should see "rec-alpha"
    And I should not see "rec-bravo"
    When I set the field "Course category" to "Hospitality"
    And I press "Apply filters"
    Then I should see "1 of 3 recordings match"
    And I should see "rec-alpha"
    And I should not see "rec-charlie"
    When I set the field "Status" to "Deleted"
    And I press "Apply filters"
    Then I should see "No recordings match these filters"
    When I follow "Clear filters"
    Then I should see "3 of 3 recordings match"

  Scenario: Course search, date range and incremental filters work
    Given the following "activities" exist:
      | activity        | name                | course     | idnumber |
      | bigbluebuttonbn | Week 1 live session | SITXFSA005 | BBB1     |
      | bigbluebuttonbn | Leadership webinar  | BSBLDR811  | BBB2     |
    And the following BigBlueButton recordings exist for the analytics report:
      | activity | recordingid | status | created    |
      | BBB1     | rec-alpha   | 2      | 2026-03-02 |
      | BBB1     | rec-bravo   | 0      | 2026-03-09 |
      | BBB2     | rec-charlie | 2      | 2026-04-01 |
    And I log in as "admin"
    And I navigate to "Reports > BigBlueButton recording analytics" in site administration
    When I set the field "rba-course" to "strategic"
    And I press "Apply filters"
    Then I should see "1 of 3 recordings match"
    And I should see "rec-charlie"
    When I follow "Clear filters"
    And I set the field "Created from" to "2026-03-05"
    And I set the field "Created to" to "2026-03-31"
    And I press "Apply filters"
    Then I should see "1 of 3 recordings match"
    And I should see "rec-bravo"
    When I follow "Clear filters"
    And I set the field "After recording ID" to "0"
    And I press "Apply filters"
    Then I should see "3 of 3 recordings match"

  Scenario: A manager can view the report
    Given I log in as "manager1"
    When I visit "/report/bbbanalytics/index.php"
    Then I should see "BigBlueButton recording analytics"
    And I should see "No recordings yet"

  Scenario: A manager drills into a session to see participant engagement and recording views
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Aroha     | Ngata    | student1@example.com |
      | student2 | Liam      | Nguyen   | student2@example.com |
    And the following "activities" exist:
      | activity        | name                | course     | idnumber |
      | bigbluebuttonbn | Week 1 live session | SITXFSA005 | BBB1     |
    And the following BigBlueButton sessions exist for the analytics report:
      | activity | meeting   | start         | status |
      | BBB1     | meeting-1 | 1772442000000 | 2      |
    And the following BigBlueButton engagement exists for the analytics report:
      | activity | meeting   | start         | user     | duration | talktime | chats | raisehand | moderator |
      | BBB1     | meeting-1 | 1772442000000 | teacher1 | 3600     | 1500     | 12    | 0         | 1         |
      | BBB1     | meeting-1 | 1772442000000 | student1 | 3000     | 300      | 4     | 2         | 0         |
      | BBB1     | meeting-1 | 1772442000000 | student2 | 1500     | 30       | 1     | 1         | 0         |
    And the following BigBlueButton recording views exist for the analytics report:
      | activity | meeting   | start         | user     |
      | BBB1     | meeting-1 | 1772442000000 | student2 |
    And I log in as "manager1"
    And I visit "/report/bbbanalytics/index.php"
    When I follow "Week 1 live session"
    Then I should see "Week 1 live session"
    And I should see "3 participants, including 1 moderator"
    And I should see "Moderator" in the "Tom Teacher" "table_row"
    And I should see "50 min" in the "Aroha Ngata" "table_row"
    And I should see "Minutes in session per participant"
    And I should see "Interaction in this session"
    And I should see "1 view by 1 person"
    And I should see "Liam Nguyen" in the ".rba-results:last-child" "css_element"
    And "Download" "button" should exist

  Scenario: A session without engagement data shows a clear explanation
    Given the following "activities" exist:
      | activity        | name                | course     | idnumber |
      | bigbluebuttonbn | Week 1 live session | SITXFSA005 | BBB1     |
    And the following BigBlueButton sessions exist for the analytics report:
      | activity | meeting   | start         | status |
      | BBB1     | meeting-1 | 1772442000000 | 2      |
    And I log in as "admin"
    And I visit "/report/bbbanalytics/index.php"
    When I follow "Week 1 live session"
    Then I should see "No engagement data for this session"
    And I should see "Nobody has opened this recording yet."
