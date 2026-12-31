import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import {
  checkHostsAreMonitored,
  checkServicesAreMonitored
} from '../../../commons';
import dashboards from '../../../fixtures/dashboards/creation/dashboards.json';
import genericTextWidgets from '../../../fixtures/dashboards/creation/widgets/genericText.json';
import statusGridWidget from '../../../fixtures/dashboards/creation/widgets/status-grid-widget.json';
import statusGridWidgetWithNewAddedHost from '../../../fixtures/dashboards/creation/widgets/statusGridWidgetWithNewAddedHost.json';
import dashboardAdministratorUser from '../../../fixtures/users/user-dashboard-administrator.json';

const services = {
  serviceCritical: {
    host: 'host3',
    name: 'service3',
    template: 'SNMP-Linux-Load-Average'
  },
  serviceOk: { host: 'host2', name: 'service_test_ok', template: 'Ping-LAN' },
  serviceWarning: {
    host: 'host2',
    name: 'service2',
    template: 'SNMP-Linux-Memory'
  }
};
const resultsToSubmit = [
  {
    host: services.serviceWarning.host,
    output: 'submit_status_2',
    service: services.serviceCritical.name,
    status: 'critical'
  },
  {
    host: services.serviceWarning.host,
    output: 'submit_status_2',
    service: services.serviceWarning.name,
    status: 'warning'
  },
  {
    host: services.serviceWarning.host,
    output: 'submit_status_2',
    service: services.serviceOk.name,
    status: 'ok'
  },
  {
    host: services.serviceCritical.host,
    output: 'submit_status_2',
    service: services.serviceOk.name,
    status: 'ok'
  }
];

before(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.generate_reload_pollers
  }).as('generateAndReloadPollers');
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: /\/centreon\/api\/latest\/monitoring\/resources.*$/
  }).as('resourceRequest');
  cy.startContainers();
  cy.enableDashboardFeature();
  cy.executeCommandsViaClapi(
    'resources/clapi/config-ACL/dashboard-metrics-graph.json'
  );
  cy.addHost({
    hostGroup: 'Linux-Servers',
    name: services.serviceOk.host,
    template: 'generic-host'
  })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceOk.host,
      maxCheckAttempts: 1,
      name: services.serviceOk.name,
      template: services.serviceOk.template
    })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceOk.host,
      maxCheckAttempts: 1,
      name: 'service2',
      template: services.serviceWarning.template
    })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceOk.host,
      maxCheckAttempts: 1,
      name: services.serviceCritical.name,
      template: services.serviceCritical.template
    })
    .applyPollerConfiguration();

  cy.addHost({
    hostGroup: 'Linux-Servers',
    name: services.serviceCritical.host,
    template: 'generic-host'
  })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceCritical.host,
      maxCheckAttempts: 1,
      name: services.serviceOk.name,
      template: services.serviceOk.template
    })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceCritical.host,
      maxCheckAttempts: 1,
      name: 'service2',
      template: services.serviceWarning.template
    })
    .addService({
      activeCheckEnabled: false,
      host: services.serviceCritical.host,
      maxCheckAttempts: 1,
      name: services.serviceCritical.name,
      template: services.serviceCritical.template
    })
    .applyPollerConfiguration();

  // The next calls use the API: the UI login can return before the session is set
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: true
  });

  cy.scheduleServiceCheck({ host: 'Centreon-Server', service: 'Ping' });

  checkHostsAreMonitored([
    { name: services.serviceOk.host },
    { name: services.serviceCritical.host }
  ]);
  checkServicesAreMonitored([
    { name: services.serviceCritical.name },
    { name: services.serviceOk.name }
  ]);
  cy.submitResults(resultsToSubmit);
  checkServicesAreMonitored([
    { name: services.serviceCritical.name, status: 'critical' },
    { name: services.serviceOk.name, status: 'ok' }
  ]);

  cy.logoutViaAPI();
  cy.applyAcl();
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.dashboard_configuration}**`
  }).as('listAllDashboards');
  cy.intercept({
    method: 'POST',
    url: `${INTERCEPTORS.api.dashboard_configuration}/*/access_rights/contacts`
  }).as('addContactToDashboardShareList');
  cy.intercept({
    method: 'PATCH',
    url: `${INTERCEPTORS.api.dashboard_configuration}/*`
  }).as('updateDashboard');
  cy.intercept({
    method: 'GET',
    url: /\/api\/latest\/monitoring\/dashboard\/metrics\/performances\/data\?.*$/
  }).as('performanceData');
  cy.intercept({
    method: 'GET',
    url: /\/centreon\/api\/latest\/monitoring\/resources.*$/
  }).as('resourceRequest');
  cy.loginByTypeOfUser({
    jsonName: dashboardAdministratorUser.login,
    loginViaApi: false
  });
});

afterEach(() => {
  cy.requestOnDatabase({
    database: 'centreon',
    query: 'DELETE FROM dashboard'
  });
});

after(() => {
  cy.stopContainers();
});

Given('a dashboard that includes a configured Status Grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );

  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
  cy.editWidget(1);
});

When(
  'the dashboard administrator user selects a particular status in the displayed resource status list',
  () => {
    cy.get('input[value="service"]').click();
    cy.get('input[name="success"]').click();
    cy.wait('@resourceRequest');
  }
);

Then(
  'only the resources with this particular status are displayed in the Status Grid Widget',
  () => {
    cy.get('[data-status="critical"]').should('be.visible');
    cy.get('[data-status="warning"]').should('be.visible');
  }
);

Given('a dashboard configuring Status Grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );
  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
  cy.editWidget(1);
});

When(
  'the dashboard administrator user updates the displayed resource type of the widget',
  () => {
    cy.get('input[value="service"]').click();
    cy.get('input[name="success"]').click();
    cy.wait('@resourceRequest');
  }
);

Then(
  'the list of available statuses to display is updated in the configuration properties',
  () => {
    cy.get('input[name="warning"]').should('exist');
    cy.get('input[name="problem"]').should('exist');
    cy.get('input[name="undefined"]').should('exist');
    cy.get('input[name="pending"]').should('exist');
  }
);

Then(
  'the widget is updated to reflect that change in displayed resource type',
  () => {
    cy.get('[data-status="warning"]').should('exist');
    cy.get('[data-status="critical"]').should('exist');
  }
);

Given('a dashboard featuring two Status Grid widgets', () => {
  cy.insertDashboardWithDoubleWidget(
    dashboards.default,
    statusGridWidget,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );

  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
  cy.getByTestId({ testId: 'More actions' }).eq(0).click();
});

When('the dashboard administrator user deletes one of the widgets', () => {
  cy.getByLabel({
    label: 'Delete widget',
    tag: 'li'
  }).realClick();
});

Then('only the contents of the other widget are displayed', () => {
  cy.get('[class*="resourceName"]')
    .eq(0)
    .parent()
    .parent()
    .invoke('removeAttr', 'target')
    .click({ force: true });
  cy.get('[class*="resourceName"]').contains('Centreon-Server').should('exist');
  cy.get('[class*="resourceName"]').contains('host2').should('exist');
});

Given(
  "a dashboard in the dashboard administrator user's dashboard library",
  () => {
    cy.insertDashboard({ ...dashboards.default });
    cy.visitDashboard(dashboards.default.name);
  }
);

When(
  'the dashboard administrator user selects the option to add a new widget',
  () => {
    cy.get('*[class^="react-grid-layout"]').children().should('have.length', 0);
    cy.getByTestId({ testId: 'edit_dashboard' }).click();
    cy.contains('div[class*="-addWidgetPanel"] h5', 'Add a widget').click();
  }
);

When('selects the widget type "Status Grid"', () => {
  cy.getByTestId({ testId: 'Widget type' }).click();
  cy.contains('Status grid').click();
});

Then(
  'configuration properties for the Status Grid widget are displayed',
  () => {
    cy.contains('Widget properties').should('exist');
    cy.getByLabel({ label: 'Title' }).should('exist');
    cy.get('input[value="host"]').should('exist');
    cy.get('input[value="service"]').should('exist');
    cy.get('input[name="success"]').should('exist');
    cy.get('input[name="problem"]').should('exist');
    cy.get('input[name="undefined"]').should('exist');
    cy.get('input[name="pending"]').should('exist');
    cy.get('input[value="status_severity_code"]').should('exist');
    cy.get('input[value="name"]').should('exist');
  }
);

When(
  'the dashboard administrator user selects a list of resources for the widget',
  () => {
    cy.getByLabel({ label: 'Title' }).type(genericTextWidgets.default.title);
    cy.getByLabel({ label: 'RichTextEditor' })
      .eq(0)
      .type(genericTextWidgets.default.description);
    cy.get('input[name="unhandled_problems"]').click();
    cy.get('[data-testid="Select all"]').eq(1).click();
    cy.getByTestId({ testId: 'Resource type' }).realClick();
    cy.getByLabel({ label: 'Host Group' }).click();
    cy.getByTestId({ testId: 'Select resource' }).click();
    cy.contains('Linux-Servers').realClick();
  }
);

Then(
  'a grid representing the statuses of this list of resources are displayed in the widget preview',
  () => {
    cy.get('[class*="heatMapTile"]').its('length').should('be.gte', 1);
  }
);

When('the user saves the Status Grid widget', () => {
  cy.getByTestId({ testId: 'confirm' }).click();
});

Then("the Status Grid widget is added in the dashboard's layout", () => {
  cy.get('[class*="heatMapTile"]').its('length').should('be.gte', 1);
});

Given('a dashboard with a configured Status Grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );
  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
  cy.editWidget(1);
});

When(
  'the dashboard administrator user updates the maximum number of displayed tiles in the configuration properties',
  () => {
    cy.getByLabel({
      label: 'tiles',
      tag: 'input'
    })
      .clear()
      .type('1');
    cy.wait('@resourceRequest');
  }
);

Then('the Status Grid widget displays up to that number of tiles', () => {
  // The link to Resources Status is in the widget menu.
  cy.getByLabel({ label: 'More actions', tag: 'button' })
    .first()
    .click({ force: true });
  cy.contains(
    '[role="menuitem"]',
    'See more on the Resources Status page'
  ).should('be.visible');
  cy.focused().type('{esc}');
});

Given('a dashboard having a configured Status Grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );
  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
});

When(
  'the dashboard administrator user duplicates the Status Grid widget',
  () => {
    cy.getByTestId({ testId: 'More actions' }).click();
    cy.getByTestId({ testId: 'Duplicate' }).click();
  }
);

Then('a second Status Grid widget is displayed on the dashboard', () => {
  cy.getByTestId({
    testId: 'panel_/widgets/statusgrid_1_2_move_panel'
  }).should('exist');
});

Then('the second widget has the same properties as the first widget', () => {
  cy.getByTestId({ tag: 'svg', testId: 'HostIcon' })
    .eq(0)
    .parent()
    .parent()
    .invoke('removeAttr', 'target')
    .click({ force: true });
  cy.get('[class*="resourceName"]').contains('host2').should('exist');
});

Given('a dashboard with a Status Grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidget,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );
  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
});

When('the dashboard administrator clicks on a random resource', () => {
  cy.getByTestId({ tag: 'svg', testId: 'HostIcon' })
    .eq(0)
    .parent()
    .parent()
    .invoke('removeAttr', 'target')
    .click({ force: true });
});

Then(
  'the user should be redirected to the resource status screen and all the resources must be displayed',
  () => {
    cy.contains('host2').should('exist');
  }
);

Given('a new host is successfully added and configured', () => {
  cy.logoutViaAPI();
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: false
  });
  cy.addNewHostAndReturnId().then((hostId) => {
    cy.log(`Host ID is: ${hostId}`);
    cy.getServiceIdByName('service_test_ok').then((serviceId) => {
      cy.log(`Service ID is: ${serviceId}`);
      cy.patchServiceWithHost(hostId, serviceId);
    });
  });
  cy.waitUntil(
    () => {
      return cy
        .getByLabel({ label: 'Up status hosts', tag: 'a' })
        .invoke('text')
        .then((text) => {
          if (text !== '4') {
            cy.exportConfig();
          }

          return text === '4';
        });
    },
    { interval: 10000, timeout: 600000 }
  );
});

When('the dashboard administrator adds a status grid widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    statusGridWidgetWithNewAddedHost,
    'centreon-widget-statusgrid',
    '/widgets/statusgrid'
  );

  cy.editDashboard(dashboards.default.name);
  cy.wait('@resourceRequest');
});

Then('the newly added host is displayed in the status grid widget', () => {
  cy.getByTestId({ testId: 'link to service_test_ok' }).should('be.visible');
});

Then('searches for a specific resource type', () => {
  cy.getByLabel({ label: 'Title' }).type(genericTextWidgets.default.title);
  cy.getByLabel({ label: 'RichTextEditor' })
    .eq(0)
    .type(genericTextWidgets.default.description);
  cy.getByTestId({ testId: 'Resource type' }).realClick();
  cy.getByLabel({ label: 'Host' }).eq(1).click();
  cy.getByTestId({ testId: 'Select resource' }).type('3');
  cy.wait('@resourceRequest');
});

Then(
  'only the resource that matches the search input is displayed in the results',
  () => {
    cy.waitUntil(
      () =>
        cy
          .get('.MuiAutocomplete-listbox')
          .invoke('text')
          .then((listboxText) => {
            return (
              listboxText.includes('host3') &&
              !listboxText.includes('Centreon-Server') &&
              !listboxText.includes('host2')
            );
          }),
      {
        interval: 500,
        timeout: 10000
      }
    );
  }
);

When(
  'the dashboard administrator selects a service by typing a single character',
  () => {
    cy.getByLabel({ label: 'Title' }).type(genericTextWidgets.default.title);
    cy.getByLabel({ label: 'RichTextEditor' })
      .eq(0)
      .type(genericTextWidgets.default.description);
    cy.getByTestId({ testId: 'Resource type' }).realClick();
    cy.getByLabel({ label: 'Service' }).eq(1).click();
    cy.getByLabel({ label: 'Select resource' }).type('Pin');
    cy.getByLabel({ label: 'Select resource' }).click();
  }
);

Then(
  'only the services containing the typed character should be displayed in the list',
  () => {
    const clickAndCheckForServices = () => {
      cy.getByTestId({ testId: 'Resource type' }).realClick();

      return cy
        .getByLabel({ label: 'Service' })
        .eq(1)
        .click()
        .then(() => {
          return cy.getByLabel({ label: 'Select resource' }).type('ser');
        })
        .then(() => {
          cy.intercept(
            'GET',
            '**/centreon/api/latest/monitoring/services/names**'
          ).as('getServices');
          cy.wait('@getServices');
          return cy.getByLabel({ label: 'Select resource' }).click();
        });
    };

    cy.waitUntil(
      () => {
        return clickAndCheckForServices().then(() => {
          return cy
            .get('ul.MuiAutocomplete-listbox')
            .find('li')
            .then((items) => {
              const textArray = items
                .map((_index, el) => {
                  return Cypress.$(el).find('p').text();
                })
                .get();

              cy.log(textArray.join(', '));

              // Check if all displayed services contain "ser"
              const allServicesContainSer = textArray.every((service) =>
                service.includes('ser')
              );

              // Ensure that there are no extra services that do not contain "ser"
              const noExtraServices =
                textArray.length ===
                textArray.filter((service) => service.includes('ser')).length;

              return Cypress.Promise.resolve(
                allServicesContainSer && noExtraServices
              );
            });
        });
      },
      { interval: 3000, timeout: 30000 }
    ).then((found) => {
      if (found) {
        cy.log('Only services containing "ser" are displayed in the list.');
      } else {
        cy.log('The displayed services do not match the expected criteria.');
      }
    });
  }
);
