@REQ_MON-211296
Feature: Top counter
  As a Centreon user
  I want each top counter status bubble to name its status and counts
  So that I can read the monitoring state without relying on colors only

  # Admin only: the tooltip content does not depend on the user role.

  Background:
    Given an admin user is logged in a Centreon server
    And a host in down status and a service in critical status are monitored

  @MON-191931
  Scenario: Navigation - Top counter - Resources status
    When the user opens the Resources Status page
    Then each status bubble of the hosts top counter names its status and counts in a tooltip
    And each status bubble of the services top counter names its status and counts in a tooltip
    When the user clicks on the down status bubble of the hosts top counter
    Then the listing shows as many resources as the unhandled down hosts
    When the user clicks on the critical status bubble of the services top counter
    Then the listing shows as many resources as the unhandled critical services
