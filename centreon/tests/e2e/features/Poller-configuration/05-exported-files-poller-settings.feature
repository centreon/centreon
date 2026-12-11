Feature: Engine and Broker settings of a poller in the exported files
  As a Centreon administrator
  I want the exported configuration files to hold the Engine and Broker settings of the poller
  So that a setting changed in the interface is the one the poller runs with

  # Pending: saving the Engine or Broker configuration of a poller does not flag it as "Conf changed"
  @MON-214300 @system @ignore
  Scenario: The exported configuration files reflect the poller's Engine and Broker settings
    Given an administrator is logged in a Centreon server
    And a poller is declared, exported and running
    When the user sets the service check timeout of the poller's Engine configuration to 120
    And the user sets the "core" log level of the poller's Broker module to "debug"
    Then the poller is flagged as "Conf changed" in the pollers list
    When the user exports the poller configuration with the generate, debug, move and restart steps
    Then the export log reports no error
    And the poller's centengine.cfg contains the service check timeout 120
    And the poller's Broker module file contains the "core" log level "debug"
    And the poller is displayed as running with a new PID
