@execTimeout(300000)
@REQ_MON-22132 @system @update
Feature: Update platform from version A to version B of the same MAJOR
  An admin user can update a platform, from a version A to version B
  which is higher than version A, within the same MAJOR.

  @MON-22197
  Scenario Outline: Administrator performs a platform update procedure
    Given a running platform in '<version_from>' version
    When administrator updates packages to current version
    And a module is outdated
    And administrator runs the update procedure
    Then the outdated module should be upgraded
    And monitoring should be up and running after update procedure is complete to current version
    And every database migration should be executed
    And legacy services grid page should still work

    When administrator exports Poller configuration
    Then Poller configuration should be fully generated

    Examples:
      | version_from           |
      | first minor            |
      | last stable            |
      | penultimate stable     |
      | antepenultimate stable |

  @MON-214613
  Scenario: Administrator resumes a platform update after a failing database migration
    Given a running platform in 'first minor' version
    When administrator updates packages to current version
    And a database migration fails
    And administrator runs the update procedure up to the database migrations
    Then the update procedure should stop on the failing migration
    And the platform version should stay at the one of the legacy scripts
    And the failing migration should leave no trace in the database

    When the failing migration is removed
    And administrator resumes the update procedure
    Then every database migration should be executed
