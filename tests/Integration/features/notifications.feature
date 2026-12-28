# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
Feature: notifications
  Background:
    Given user "test1" exists
    And user "test2" exists
    And user "test1" creates calendar "team"

  Scenario: Sharee is notified when the owner creates, updates and deletes an event
    Given user "test1" shares calendar "team" with user "test2"
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    And user "test1" updates upcoming event "Party" in calendar "team" of "test1"
    And user "test1" deletes event "Party" in calendar "team" of "test1"
    Then user "test2" has the following notifications
      | app                       | object_type | subject                       |
      | event_update_notification | calendar    | test1 created Party in team   |
      | event_update_notification | calendar    | test1 updated Party in team   |
      | event_update_notification | calendar    | test1 deleted Party from team |
    And user "test1" has no notifications

  Scenario: Owner is notified when the sharee changes an event
    Given user "test1" shares calendar "team" with user "test2"
    When user "test2" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test1" has the following notifications
      | subject                     |
      | test2 created Party in team |
    And user "test2" has no notifications

  Scenario: Members of a group the calendar is shared with are notified
    Given user "test2" is member of group "team-group"
    And user "test1" shares calendar "team" with group "team-group"
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test2" has the following notifications
      | subject                     |
      | test1 created Party in team |

  Scenario: Members of a team the calendar is shared with are notified
    Given user "test1" creates team "team-circle"
    And user "test2" is member of team "team-circle"
    And user "test1" shares calendar "team" with team "team-circle"
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test2" has the following notifications
      | subject                     |
      | test1 created Party in team |

  Scenario: Users without access to the calendar are not notified
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test2" has no notifications

  Scenario: Past events do not trigger notifications
    Given user "test1" shares calendar "team" with user "test2"
    When user "test1" creates past event "Party" in calendar "team" of "test1"
    Then user "test2" has no notifications

  Scenario: Private events are only announced to the owner
    Given user "test1" shares calendar "team" with user "test2"
    When user "test1" creates private event "Party" in calendar "team" of "test1"
    Then user "test2" has no notifications

  Scenario: Confidential events hide their name from sharees
    Given user "test1" shares calendar "team" with user "test2"
    When user "test1" creates confidential event "Party" in calendar "team" of "test1"
    Then user "test2" has the following notifications
      | subject                    |
      | test1 created Busy in team |

  Scenario: Muted calendars do not trigger notifications
    Given user "test1" creates calendar "other"
    And user "test1" shares calendar "team" with user "test2"
    And user "test1" shares calendar "other" with user "test2"
    And user "test2" mutes calendar "team (test1)"
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    And user "test1" creates upcoming event "Lunch" in calendar "other" of "test1"
    Then user "test2" has the following notifications
      | subject                      |
      | test1 created Lunch in other |

  Scenario: Calendars shared after muting another one notify by default
    Given user "test1" shares calendar "team" with user "test2"
    And user "test2" mutes calendar "team (test1)"
    And user "test1" creates calendar "other"
    And user "test1" shares calendar "other" with user "test2"
    When user "test1" creates upcoming event "Lunch" in calendar "other" of "test1"
    Then user "test2" has the following calendar settings
      | calendar      | notify |
      | team (test1)  | no     |
      | other (test1) | yes    |
    And user "test2" has the following notifications
      | subject                      |
      | test1 created Lunch in other |

  Scenario: Owners can mute their own calendar
    Given user "test1" shares calendar "team" with user "test2"
    And user "test1" mutes calendar "team"
    When user "test2" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test1" has no notifications

  Scenario: Users can disable all notifications
    Given user "test1" shares calendar "team" with user "test2"
    And user "test2" disables event update notifications
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test2" has no notifications

  Scenario: Users can enable the notifications again
    Given user "test1" shares calendar "team" with user "test2"
    And user "test2" disables event update notifications
    And user "test2" enables event update notifications
    When user "test1" creates upcoming event "Party" in calendar "team" of "test1"
    Then user "test2" has the following notifications
      | subject                     |
      | test1 created Party in team |
