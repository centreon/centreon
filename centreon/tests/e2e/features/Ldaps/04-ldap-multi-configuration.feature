Feature: Login of an LDAP user found by several LDAP configurations
  As a company administrator
  I want an LDAP user to be checked only against the LDAP configuration it was imported from
  So that the same login in another directory can neither lock the user out nor open its session

  # The actor is an LDAP user logging in: Centreon personas and ACL do not apply.
  Background:
    Given several LDAP configurations find the same login in different OUs
    And the ldap user has been imported through its own configuration

  @MON-220652
  Scenario: A wrong password does not move the contact to another LDAP configuration
    Given the LDAP synchronization is forced for the ldap user
    When the ldap user logs in with a wrong password
    Then the login is refused
    And the contact is still linked to its own configuration and DN
    And the ldap user can still log in with its own password

  @MON-220653
  Scenario: The password of the same login in another OU does not open the session
    Given the LDAP synchronization is forced for the ldap user
    When the ldap user logs in with the password of the same login in the other OU
    Then the login is refused
    And the contact is still linked to its own configuration and DN
    And the ldap user can still log in with its own password

  @MON-220654
  Scenario: A contact without LDAP configuration is linked again at synchronization
    Given the contact has lost its LDAP configuration
    And the LDAP synchronization is forced for the ldap user
    When the ldap user logs in with its own password
    Then the login succeeds
    And the contact is still linked to its own configuration and DN
