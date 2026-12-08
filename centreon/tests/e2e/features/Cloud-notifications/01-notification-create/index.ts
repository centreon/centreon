import { CopyToContainerContentType } from '@centreon/e2e-config/cypress/e2e/enums';

import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import {
  checkHostsAreMonitored,
  checkServicesAreMonitored
} from '../../../commons';
import data from '../../../fixtures/notifications/data-for-notification.json';
import {
  enableNotificationFeature,
  initializeDataFiles,
  notificationSentCheck,
  notificationSentCount,
  setBrokerNotificationsOutput,
  waitUntilLogFileChange
} from '../common';

let globalResourceType = '';
let globalContactSettings = '';

beforeEach(() => {
  cy.startContainers();
  enableNotificationFeature();
  setBrokerNotificationsOutput({
    configName: 'central-broker-master',
    name: 'central-cloud-notifications-output'
  });

  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.loginByTypeOfUser({ jsonName: 'admin' });
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.notifications_configuration}?page=1&limit=10*`
  }).as('getNotifications');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.users_configuration}?page=1*`
  }).as('getUsers');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.timeperiods_configuration}*`
  }).as('getTimeperiods');

  globalResourceType = '';
  globalContactSettings = '';
});

afterEach(() => {
  cy.stopContainers();
});

Given('a user with access to the Notification Rules page', () => {
  cy.visit(PAGES.configuration.cloudNotifications);
});

Given(
  'a {string} with hosts and {string}',
  (resourceType: string, contactSettings: string) => {
    globalResourceType = resourceType;
    globalContactSettings = contactSettings;

    if (contactSettings === 'two contacts') {
      cy.addContact({
        email: data.contacts.contact1.email,
        name: data.contacts.contact1.name,
        password: data.contacts.contact1.password
      });
      cy.addContact({
        email: data.contacts.contact2.email,
        name: data.contacts.contact2.name,
        password: data.contacts.contact2.password
      });
    } else {
      throw new Error(`${contactSettings} not managed`);
    }

    cy.addHostGroup({
      name: data.hostGroups.hostGroup1.name
    });

    cy.addHost({
      activeCheckEnabled: false,
      checkCommand: 'check_centreon_cpu',
      hostGroup: data.hostGroups.hostGroup1.name,
      name: data.hosts.host1.name,
      template: 'generic-host'
    })
      .addService({
        activeCheckEnabled: false,
        host: data.hosts.host1.name,
        maxCheckAttempts: 1,
        name: data.services.service1.name,
        template: 'Ping-LAN'
      })
      .applyPollerConfiguration();

    cy.addHost({
      activeCheckEnabled: false,
      checkCommand: 'check_centreon_cpu',
      hostGroup: data.hostGroups.hostGroup1.name,
      name: data.hosts.host2.name,
      template: 'generic-host'
    })
      .addService({
        activeCheckEnabled: false,
        host: data.hosts.host2.name,
        maxCheckAttempts: 1,
        name: data.services.service2.name,
        template: 'Ping-LAN'
      })
      .applyPollerConfiguration();

    checkHostsAreMonitored([
      {
        name: data.hosts.host1.name
      },
      {
        name: data.hosts.host2.name
      }
    ]);

    checkServicesAreMonitored([
      {
        name: data.services.service1.name
      },
      {
        name: data.services.service2.name
      }
    ]);
  }
);

When('the user defines a name for the rule', () => {
  cy.contains('Add').click();
  const notificationName = globalResourceType
    ? `Notification for ${globalResourceType} and ${globalContactSettings}`
    : 'Notification for 1000 services';
  cy.get('#Notificationname').type(notificationName);
});

When(
  'the user selects a {string} with associated events on which to notify',
  (resourceType: string) => {
    if (resourceType === 'host group and services for these hosts') {
      cy.get('#Searchhostgroups').click();
      cy.contains(data.hostGroups.hostGroup1.name).click();
      cy.get('#Searchhostgroups').blur();
      cy.contains('Include services for these hosts').click();
      cy.get('[data-testid="Extra events services"] >').each((el) => {
        cy.wrap(el).click();
      });
    } else {
      throw new Error(`${resourceType} not managed`);
    }
  }
);

When('the user defines a time period', () => {
  cy.getByLabel({ label: 'Select time period' }).click();
  cy.wait('@getTimeperiods');
  cy.contains(data.timeperiod.name).click();
});

When('the user selects the {string}', (contactSettings: string) => {
  if (contactSettings === 'two contacts') {
    cy.get('#Searchcontacts').click();
    cy.wait('@getUsers');
    cy.contains(data.contacts.contact1.name).click();
    cy.contains(data.contacts.contact2.name).click();
    cy.get('[aria-label="Close"]').click();
  } else {
    throw new Error(`${contactSettings} not managed`);
  }
});

When('the user defines a mail subject', () => {
  const subject = globalResourceType
    ? `{selectAll}{backspace}Subject notification for ${globalResourceType} and ${globalContactSettings}`
    : '{selectAll}{backspace}Subject notification for 1000 services';
  cy.getByLabel({ label: 'Subject' }).type(subject);
});

When('the user defines a mail body', () => {
  const body = globalResourceType
    ? `{selectAll}{backspace}Body notification for ${globalResourceType} and ${globalContactSettings}`
    : '{selectAll}{backspace}Body notification for 1000 services';
  cy.getByLabel({ label: 'EmailBody' }).type(body);
});

When('the user clicks on the "Save" button to confirm', () => {
  cy.get('#Save').should('be.enabled').click();
});

Then(
  'a success message is displayed and the created Notification Rule is displayed in the listing',
  () => {
    cy.get('.MuiAlert-message').should(
      'have.text',
      'The notification was successfully added'
    );

    cy.wait('@getNotifications');

    const notificationName = globalResourceType
      ? `Notification for ${globalResourceType} and ${globalContactSettings}`
      : 'Notification for 1000 services';
    cy.contains(notificationName).should('exist');
  }
);

When(
  'changes occur in the configured statuses for the selected {string}',
  (resourceType) => {
    if (resourceType === 'host group and services for these hosts') {
      cy.submitResults([
        {
          host: data.hosts.host1.name,
          output: 'submit_status_2',
          service: data.services.service1.name,
          status: 'critical'
        }
      ]);

      checkServicesAreMonitored([
        {
          name: data.services.service1.name,
          status: 'critical'
        }
      ]);
    } else {
      throw new Error(`${resourceType} not managed`);
    }
  }
);

When('the hard state has been reached', () => {
  if (globalResourceType === 'host group and services for these hosts') {
    checkServicesAreMonitored([
      {
        name: data.services.service1.name,
        status: 'critical',
        statusType: 'hard'
      }
    ]);
  } else {
    cy.fixture('notifications/payload-check.json').then((payloadCheck) => {
      // One count query: a condition per service made the logged query exhaust the browser memory
      cy.waitUntil(
        () =>
          cy
            .requestOnDatabase({
              database: 'centreon_storage',
              query: `SELECT COUNT(resource_id) AS count_services FROM resources WHERE enabled = 1 AND type = 0 AND name REGEXP '^service_[0-9]+$' AND CAST(SUBSTRING(name, 9) AS UNSIGNED) BETWEEN 13 AND 999 AND status = 0 AND status_confirmed = 1`
            })
            .then(([rows]) => {
              if (rows[0].count_services >= 987) {
                return true;
              }

              // Checks sent while the engine reloads are lost: send them again.
              // A 5xx during the reload must not fail the test: keep polling.
              return cy
                .request({
                  body: payloadCheck,
                  failOnStatusCode: false,
                  method: 'POST',
                  timeout: 120000,
                  url: INTERCEPTORS.api.monitor_resources_check
                })
                .then(() => false);
            }),
        { interval: 20000, timeout: 600000 }
      );
    });
  }
});

When('the notification refresh_delay has been reached', () => {
  waitUntilLogFileChange();
});

Then(
  'an email is sent to the configured {string} with the configured format',
  (contactSettings) => {
    if (contactSettings === 'two contacts') {
      if (globalResourceType) {
        notificationSentCheck({
          logs: `<<${data.hosts.host1.name}/${data.services.service1.name}`
        });
      } else {
        notificationSentCount(1000);
      }
      notificationSentCheck({
        logs: `[{"email_address":"${data.contacts.contact1.email}","full_name":"${data.contacts.contact1.name}"},{"email_address":"${data.contacts.contact2.email}","full_name":"${data.contacts.contact2.name}"}]`
      });
    } else {
      throw new Error(`${contactSettings} not managed`);
    }
  }
);

Given(
  'a minimum of 1000 services linked to a host group and {string}',
  (contactSettings) => {
    if (contactSettings === 'two contacts') {
      cy.addContact({
        email: data.contacts.contact1.email,
        name: data.contacts.contact1.name,
        password: data.contacts.contact1.password
      });
      cy.addContact({
        email: data.contacts.contact2.email,
        name: data.contacts.contact2.name,
        password: data.contacts.contact2.password
      });
    } else {
      throw new Error(`${contactSettings} not managed`);
    }

    cy.addHostGroup({
      name: data.hostGroups.hostGroup1.name
    });

    cy.addHost({
      activeCheckEnabled: false,
      checkCommand: 'check_centreon_cpu',
      hostGroup: data.hostGroups.hostGroup1.name,
      name: data.hosts.host1.name,
      template: 'generic-host'
    }).applyPollerConfiguration();

    checkHostsAreMonitored([
      {
        name: data.hosts.host1.name
      }
    ]);

    initializeDataFiles();

    cy.copyToContainer({
      destination: '/tmp/centreon_storage_services.txt',
      name: 'db',
      source: './fixtures/notifications/centreon_storage_services.txt',
      type: CopyToContainerContentType.File
    });

    const queryCentreonStorageService = `LOAD DATA INFILE '/tmp/centreon_storage_services.txt'
    INTO TABLE services
    FIELDS TERMINATED BY '\t'
    LINES TERMINATED BY '\n'
    (host_id, description, service_id, acknowledged, acknowledgement_type, action_url, active_checks, check_attempt, check_command, check_freshness, check_interval, check_period, check_type, checked, default_active_checks, default_event_handler_enabled, default_flap_detection, default_notify, default_passive_checks, display_name, enabled, event_handler, event_handler_enabled, execution_time, first_notification_delay, flap_detection, flap_detection_on_critical, flap_detection_on_ok, flap_detection_on_unknown, flap_detection_on_warning, flapping, freshness_threshold, high_flap_threshold, icon_image, icon_image_alt, last_hard_state, last_update, latency, low_flap_threshold, max_check_attempts, next_check, no_more_notifications, notification_interval, notification_number, notification_period, notify, notify_on_critical, notify_on_downtime, notify_on_flapping, notify_on_recovery, notify_on_unknown, notify_on_warning, obsess_over_service, output, passive_checks, percent_state_change, perfdata, retain_nonstatus_information, retain_status_information, retry_interval, scheduled_downtime_depth, should_be_scheduled, stalk_on_critical, stalk_on_ok, stalk_on_unknown, stalk_on_warning, state, state_type, volatile);
    `;
    cy.requestOnDatabase({
      database: 'centreon_storage',
      query: queryCentreonStorageService
    });

    cy.copyToContainer({
      destination: '/tmp/centreon_services.txt',
      name: 'db',
      source: './fixtures/notifications/centreon_services.txt',
      type: CopyToContainerContentType.File
    });

    const queryCentreonService = `LOAD DATA INFILE '/tmp/centreon_services.txt'
    INTO TABLE service
    FIELDS TERMINATED BY '\t'
    LINES TERMINATED BY '\n'
    (service_id, service_template_model_stm_id, service_description, service_is_volatile, service_max_check_attempts, service_active_checks_enabled, service_passive_checks_enabled, service_parallelize_check, service_obsess_over_service, service_check_freshness, service_event_handler_enabled, service_flap_detection_enabled, service_process_perf_data, service_retain_status_information, service_retain_nonstatus_information, service_notifications_enabled, contact_additive_inheritance, cg_additive_inheritance, service_inherit_contacts_from_host, service_use_only_contacts_from_host, service_locked, service_register, service_activate)`;
    cy.requestOnDatabase({
      database: 'centreon',
      query: queryCentreonService
    });

    cy.copyToContainer({
      destination: '/tmp/host_service_relation.txt',
      name: 'db',
      source: './fixtures/notifications/host_service_relation.txt',
      type: CopyToContainerContentType.File
    });

    const queryHostServiceRelation = `LOAD DATA INFILE '/tmp/host_service_relation.txt'
    INTO TABLE host_service_relation
    FIELDS TERMINATED BY '\t'
    LINES TERMINATED BY '\n'
    (host_host_id,service_service_id)`;
    cy.requestOnDatabase({
      database: 'centreon',
      query: queryHostServiceRelation
    });

    cy.applyPollerConfiguration();

    const servicesToBeChecked = Array.from({ length: 1000 }, (_, i) => ({
      name: `service_${i}`
    }));

    checkServicesAreMonitored(servicesToBeChecked);
  }
);

When(
  'the user selects a host group with its linked services and with associated events on which to notify',
  () => {
    cy.get('#Searchhostgroups').click();
    cy.contains(data.hostGroups.hostGroup1.name).click();
    cy.get('#Searchhostgroups').blur();
    cy.contains('Include services for these hosts').click();
    cy.get('[data-testid="Extra events services"] >').each((el) => {
      cy.wrap(el).click();
    });
  }
);

When(
  'changes occur in the configured statuses for the selected host group',
  () => {
    const query = `UPDATE services SET output = 'submit_status', state = 2 WHERE description LIKE 'service_%'`;
    cy.requestOnDatabase({
      database: 'centreon_storage',
      query
    });

    cy.applyPollerConfiguration();

    cy.fixture('notifications/payload-check.json').then((payloadCheck) => {
      cy.request({
        body: payloadCheck,
        method: 'POST',
        timeout: 120000,
        url: INTERCEPTORS.api.monitor_resources_check
      }).then((response) => {
        expect(response.status).to.eq(204);
      });
    });
  }
);
