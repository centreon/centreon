Feature: Check period
  As a Centreon administrator
  I want Engine to check a service only inside its check period
  So that no check runs when the service is not expected to be monitored

  # Pending: after the time period is opened and the configuration reloaded,
  # Engine keeps the next check computed from the former ranges (status.dat:
  # next_check three days later at 00:00), so the service is not checked
  @MON-214308 @system @ignore
  Scenario: A service is not checked outside its check period
    Given an administrator is logged in a Centreon server
    # Engine treats a time period without any time range as always valid for
    # checks (centreon-collect timeperiod_utils.hh, get_next_valid_time falls
    # back to the preferred time), so the closed period gets a range three days
    # from today only: no time of the current day is covered, whatever the timezone
    And a time period "rbt-tp-closed" open only on the day three days from today
    And a host "rbt-tp-host" with two services checked every minute, "rbt-tp-open" on the check period "24x7" and "rbt-tp-closed" on the check period "rbt-tp-closed"
    When the configuration of the Central is exported and reloaded
    Then timeperiods.cfg contains "rbt-tp-closed" with a time range on that day only and services.cfg sets the check_period of "rbt-tp-closed" on it
    And within 3 minutes "rbt-tp-open" is Ok with a last check and "rbt-tp-closed" is still Pending without a last check
    When the time period "rbt-tp-closed" is given the range 00:00-24:00 on every day and the configuration is exported again
    Then within 2 minutes "rbt-tp-closed" is checked and leaves the Pending state
