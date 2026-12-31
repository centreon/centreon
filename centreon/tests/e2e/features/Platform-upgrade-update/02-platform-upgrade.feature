@REQ_MON-22196 @system @upgrade
Feature: Upgrade platform from major version A to major version B

  @MON-22198
  Scenario Outline: Administrator performs a platform update procedure
    Given a running platform in major '<major_from>' with '<version_from>' version
    And the central broker is '<broker_link>' to the cbd daemon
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
      | major_from | version_from    | broker_link |
      | n - 1      | last stable     | linked      |
      | n - 1      | last stable - 1 | not linked  |

  @MON-214613
  Scenario: Administrator resumes a platform update after a failing database migration
    Given a running platform in major 'n - 1' with 'last stable' version
    When administrator updates packages to current version
    And a database migration fails
    And administrator runs the update procedure up to the database migrations
    Then the update procedure should stop on the failing migration
    And the platform version should stay at the one of the legacy scripts
    And the failing migration should leave no trace in the database

    When the failing migration is fixed
    And administrator resumes the update procedure
    Then the fixed migration should be executed
    And every database migration should be executed
