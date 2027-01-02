import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

before(() => {
  cy.startContainers();
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: '/centreon/api/administration/databases'
  }).as('getDatabases');
});

after(() => {
  cy.stopContainers();
});

Given('a user is logged in a Centreon server', () => {
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: false
  });
});

When('the user visits the database informations page', () => {
  cy.visit(PAGES.configuration.databasesPlatformStatus);
  cy.wait('@getDatabases').its('response.statusCode').should('eq', 200);
});

Then('partitioning tables are displayed', () => {
  // no alert: a new platform splits its tables by day
  cy.contains('Every table is split by day, and cleaned on time.')
    .scrollIntoView()
    .should('be.visible');
  ['data_bin', 'logs', 'log_archive_host', 'log_archive_service'].forEach(
    (table) => {
      cy.contains('button[aria-pressed]', table).click();
      cy.get(
        `[role="img"][aria-label="Size of each day of ${table}, from the oldest to the newest"]`
      )
        .scrollIntoView()
        .should('be.visible');
    }
  );
});

Then(
  'more general information on the state of health of the databases is also present',
  () => {
    ['Database server', 'Storage', 'Biggest tables'].forEach((title) => {
      cy.contains('section', title).scrollIntoView().should('be.visible');
    });
  }
);
