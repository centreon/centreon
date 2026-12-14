Feature: Export of a command line written on several lines
  As a Centreon administrator
  I want a command written on several lines to be exported on one valid line
  So that the plugin receives every option

  # Exporting the configuration and reading the generated files is an administrator task,
  # so only the administrator persona is covered.

  Background:
    Given an administrator is logged in a Centreon server

  @MON-220020 @system
  Scenario Outline: Export a check command written on several lines
    Given a check command whose command line spans several lines with shell "<shell>"
    And a host monitored by the Central poller uses this command
    When the administrator exports the configuration of the Central poller
    Then the command line of the command in commands.cfg is on a single line without a backslash
    And the command line still holds the warning and critical options

    Examples:
      | shell    |
      | disabled |
      | enabled  |
