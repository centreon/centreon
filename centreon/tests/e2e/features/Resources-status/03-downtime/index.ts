import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import { checkServicesAreMonitored } from '../../../commons';
import {
  actionBackgroundColors,
  checkIfUserNotificationsAreEnabled,
  searchInput
} from '../common';

const serviceInDtName = 'service1';
const secondServiceInDtName = 'service2';

beforeEach(() => {
  cy.startContainers();

  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');

  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.events_view_users}?page=1&limit=100`
  }).as('getLastestUserFilters');

  cy.intercept({
    method: 'POST',
    url: `${INTERCEPTORS.api.monitor_resources}/downtime`
  }).as('postSaveDowntime');
});

Given('the user have the necessary rights to page Resource Status', () => {
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: true
  }).wait('@getLastestUserFilters');

  cy.disableListingAutoRefresh();

  cy.get(searchInput).should('exist');
});

Given('the user have the necessary rights to set downtime', () => {
  cy.getByTestId({ testId: 'mainSetDowntime' }).should('be.visible');
});

Given('minimally one resource with notifications enabled on user', () => {
  cy.addHost({
    activeCheckEnabled: false,
    checkCommand: 'check_centreon_cpu',
    name: 'host1',
    template: 'generic-host'
  })
    .addService({
      activeCheckEnabled: false,
      host: 'host1',
      maxCheckAttempts: 1,
      name: serviceInDtName,
      template: 'SNMP-DISK-/'
    })
    .addService({
      activeCheckEnabled: false,
      host: 'host1',
      maxCheckAttempts: 1,
      name: secondServiceInDtName,
      template: 'Ping-LAN'
    })
    .applyPollerConfiguration();

  checkServicesAreMonitored([
    {
      name: serviceInDtName
    },
    {
      name: secondServiceInDtName
    }
  ]);

  checkIfUserNotificationsAreEnabled();

  cy.refreshListing();

  cy.getByLabel({ label: 'State filter' }).click();

  cy.get('[data-value="all"]').click();
});

Given('a resource is selected', () => {
  cy.contains(serviceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();
});

When('the user click on the "Set downtime" action', () => {
  cy.getByTestId({ testId: 'mainSetDowntime' }).last().click();
});

When(
  'the user fill in the required fields on the start date now, and validate it',
  () => {
    cy.getByLabel({ label: 'Set downtime' }).last().click();
  }
);

Then('the user must be notified of the sending of the order', () => {
  cy.wait('@postSaveDowntime').then(() => {
    cy.contains('Downtime command sent').should('have.length', 1);
  });
});

Then('I see the resource as downtime in the listing', () => {
  checkServicesAreMonitored([
    {
      inDowntime: true,
      name: serviceInDtName
    }
  ]);

  cy.refreshListing()
    .then(() => cy.contains(serviceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.inDowntime;
    });
});

Given('multiple resources are selected', () => {
  cy.contains(serviceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();

  cy.contains(secondServiceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();
});

Then(
  'the user should see the downtime resources appear in the listing after a refresh',
  () => {
    checkServicesAreMonitored([
      {
        inDowntime: true,
        name: serviceInDtName
      },
      {
        inDowntime: true,
        name: secondServiceInDtName
      }
    ]);

    cy.refreshListing()
      .then(() => cy.contains(serviceInDtName))
      .parent()
      .then((val) => {
        return (
          val.css('background-color') === actionBackgroundColors.inDowntime
        );
      })
      .then(() => cy.contains(secondServiceInDtName))
      .parent()
      .then((val) => {
        return (
          val.css('background-color') === actionBackgroundColors.inDowntime
        );
      });

    cy.waitForDowntime({
      host: 'host1',
      service: serviceInDtName
    });
    cy.waitForDowntime({
      host: 'host1',
      service: secondServiceInDtName
    });
  }
);

Given('a resource is in downtime', () => {
  cy.contains(serviceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();

  cy.getByTestId({ testId: 'mainSetDowntime' }).last().click();

  cy.getByLabel({ label: 'Set downtime' }).last().click();

  cy.wait('@postSaveDowntime').then(() => {
    cy.contains('Downtime command sent').should('have.length', 1);
  });

  checkServicesAreMonitored([
    {
      inDowntime: true,
      name: serviceInDtName
    }
  ]);

  cy.refreshListing()
    .then(() => cy.contains(serviceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.inDowntime;
    });

  cy.waitForDowntime({
    host: 'host1',
    service: serviceInDtName
  });
});

Given('that you have to go to the downtime page', () => {
  cy.visit(PAGES.monitoring.downtimes);
});

// The downtimes page is a React page: its listing is in the page, not in a legacy iframe.
const downtimeRowCheckbox = (name: string): Cypress.Chainable =>
  cy.contains('tr, [role="row"]', name).find('input[type="checkbox"]').first();

// The listing selects a row on the click of its checkbox cell and prevents
// the click's default: the native input stays unchecked, the checkbox shows
// the selection.
const selectDowntimeRow = (alias: string): void => {
  cy.get(alias).click();
  cy.get(alias).parent().should('have.class', 'Mui-checked');
};

// The engine applies a cancellation asynchronously: reload until the rows are
// gone. Absence only counts on a loaded listing: rows that can be selected, or
// the empty state.
const waitUntilNotListed = (names: Array<string>): void => {
  cy.waitUntil(
    () =>
      cy
        .get('body')
        .should(($body) => {
          const hasRows =
            $body.find(
              'tr input[type="checkbox"], [role="row"] input[type="checkbox"]'
            ).length > 0;
          const isEmpty = $body.text().includes('No downtime scheduled');
          expect(hasRows || isEmpty, 'the listing is loaded').to.eq(true);
        })
        .then(($body) => {
          const listing = $body.find('table, [role="table"]').text();
          const isGone = names.every((name) => !listing.includes(name));
          if (!isGone) {
            return cy.reload().then(() => false);
          }

          return true;
        }),
    {
      interval: 5000,
      timeout: 30000
    }
  );
};

When('I search for the resource currently "In Downtime" in the list', () => {
  downtimeRowCheckbox(serviceInDtName).as('serviceInDT');
});

Then('the user starts downtime configuration on the resource', () => {
  selectDowntimeRow('@serviceInDT');
});

Then('the user cancels the downtime configuration', () => {
  cy.get('[data-testid="cancel-downtimes"]').click();
  // the cancellation is confirmed in a dialog first
  cy.get('[role="dialog"]')
    .contains('button', /^Cancel downtimes?$/)
    .click();
});

Then('the line disappears from the listing', () => {
  waitUntilNotListed([serviceInDtName]);
});

Then('the user goes to the Resource Status page', () => {
  cy.visit(PAGES.monitoring.resourcesStatus);
});

Then('the resource should not be in Downtime anymore', () => {
  checkServicesAreMonitored([
    {
      inDowntime: false,
      name: serviceInDtName
    }
  ]);

  cy.refreshListing()
    .then(() => cy.contains(serviceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.normal;
    });
});

Given('multiple resources are in downtime', () => {
  cy.contains(serviceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();

  cy.contains(secondServiceInDtName)
    .parent()
    .parent()
    .find('input[type="checkbox"]:first')
    .click();

  cy.getByTestId({ testId: 'mainSetDowntime' }).last().click();

  cy.getByLabel({ label: 'Set downtime' }).last().click();

  cy.wait('@postSaveDowntime').then(() => {
    cy.contains('Downtime command sent').should('have.length', 1);
  });

  checkServicesAreMonitored([
    {
      inDowntime: true,
      name: serviceInDtName
    },
    {
      inDowntime: true,
      name: secondServiceInDtName
    }
  ]);

  cy.refreshListing()
    .then(() => cy.contains(serviceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.inDowntime;
    })
    .then(() => cy.contains(secondServiceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.inDowntime;
    });

  cy.waitForDowntime({
    host: 'host1',
    service: serviceInDtName
  });
  cy.waitForDowntime({
    host: 'host1',
    service: secondServiceInDtName
  });
});

When('I search for the resources currently "In Downtime" in the list', () => {
  downtimeRowCheckbox(serviceInDtName).as('serviceInDT');
  downtimeRowCheckbox(secondServiceInDtName).as('secondServiceInDT');
});

Then('the user starts downtime configuration on the resources', () => {
  selectDowntimeRow('@serviceInDT');
  selectDowntimeRow('@secondServiceInDT');
});

Then('the lines disappears from the listing', () => {
  waitUntilNotListed([serviceInDtName, secondServiceInDtName]);
});

Then('the resources should not be in Downtime anymore', () => {
  checkServicesAreMonitored([
    {
      inDowntime: false,
      name: serviceInDtName
    },
    {
      inDowntime: false,
      name: secondServiceInDtName
    }
  ]);

  cy.refreshListing()
    .then(() => cy.contains(serviceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.normal;
    })
    .then(() => cy.contains(secondServiceInDtName))
    .parent()
    .then((val) => {
      return val.css('background-color') === actionBackgroundColors.normal;
    });
});

afterEach(() => {
  cy.stopContainers();
});
