import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

const wrongProxyAdress = 'squad';
const wrongProxyPort = '9999';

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
    url: INTERCEPTORS.pages.time_zone
  }).as('getTimeZone');
  cy.intercept({
    method: 'POST',
    url: `${INTERCEPTORS.pages.centreon_proxy}&action=checkConfiguration`
  }).as('testProxy');
});

after(() => {
  cy.stopContainers();
});

Given('a user is logged in a Centreon server with a configured proxy', () => {
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: false
  });
});

When('the user tests the proxy configuration in the interface', () => {
  cy.visit(PAGES.configuration.centreonUiLegacy);
  cy.wait('@getTimeZone');
  cy.waitForElementInIframe('#main-content', 'input[name="test_proxy"]');
  cy.getIframeBody().find('input[name="test_proxy"]').click();
  cy.wait('@testProxy');
});

Then('a popin displays a successful connexion', () => {
  cy.getIframeBody()
    .find('span.msg-field.success2')
    .should('be.visible')
    .and('contain.text', 'Connection Successful');
});

Given(
  'a user is logged in a Centreon server with a wrongly configured proxy',
  () => {
    cy.loginByTypeOfUser({
      jsonName: 'admin',
      loginViaApi: false
    });
    cy.visit(PAGES.configuration.centreonUiLegacy);
    cy.wait('@getTimeZone');
    cy.waitForElementInIframe('#main-content', 'input[name="test_proxy"]');
    cy.getIframeBody()
      .find('input[name="proxy_url"]')
      .clear()
      .type(wrongProxyAdress);
    cy.getIframeBody()
      .find('input[name="proxy_port"]')
      .clear()
      .type(wrongProxyPort);
    cy.getIframeBody().find('#submitGeneralOptionsForm').click();
    // Saving redirects to a read-only copy of the form; wait for it, or the
    // next visit gets that copy instead of the editable form.
    cy.waitForElementInIframe('#main-content', 'input[name="change"]');
  }
);

Then('a popin displays an error message', () => {
  cy.getIframeBody()
    .find('span.msg-field.error')
    .should('be.visible')
    .and(
      'contain.text',
      'Could not establish connection to Centreon IMP servers (Page not found)'
    );
});
