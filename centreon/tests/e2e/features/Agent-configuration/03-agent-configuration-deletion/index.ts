import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import agentsConfiguration from '../../../fixtures/agents-configuration/agent-config.json';

before(() => {
  cy.startContainers();
  cy.setUserTokenApiV1().executeCommandsViaClapi(
    'resources/clapi/config-ACL/ac-acl-user.json'
  );
  cy.setUserTokenApiV1().executeCommandsViaClapi(
    'resources/clapi/pollers/poller-5.json'
  );
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.agent_configurations}?*`
  }).as('getAgentsPage');
  cy.intercept({
    method: 'POST',
    url: INTERCEPTORS.api.agent_configurations
  }).as('addAgents');
  cy.intercept({
    method: 'DELETE',
    url: `${INTERCEPTORS.api.agent_configurations}/*`
  }).as('deleteAgents');
});

after(() => {
  cy.stopContainers();
});

Given('a non-admin user is in the Agents Configuration page', () => {
  cy.loginByTypeOfUser({
    jsonName: 'user-non-admin-for-AC',
    loginViaApi: false
  });
  cy.visit(PAGES.configuration.agentConfigurations);
  cy.wait('@getAgentsPage');
});

Given('an already existing agent configuration', () => {
  cy.getByTestId({ tag: 'button', testId: 'add-resource' }).click();
  cy.addTelegrafAgent({
    ...agentsConfiguration.telegraf1,
    certificateFileName: agentsConfiguration.telegraf1.certfFileName,
    privateKeyFileName: agentsConfiguration.telegraf1.privateKFileName,
    publicCertificationFileName:
      agentsConfiguration.telegraf1.publicCertfFileName
  });
  cy.getByTestId({ tag: 'button', testId: 'form-panel-save' }).click();
  cy.wait('@addAgents');
});

When('the user deletes the agent configuration', () => {
  cy.get('button[data-testid^="listing-action-delete_"]').eq(1).click();
});

When('the user confirms on the pop-up', () => {
  cy.contains('button', 'Delete').click();
  cy.wait('@deleteAgents');
});

Then(
  'the agent configuration is no longer displayed in the listing page',
  () => {
    cy.contains('telegraf-001').should('not.exist');
  }
);

When('the user cancel on the pop-up', () => {
  cy.contains('button', 'Cancel').click();
});

Then('the agent configuration is still displayed in the listing page', () => {
  cy.get('*[role="rowgroup"]').should('contain', 'telegraf-001');
  cy.get('*[role="rowgroup"]').should('contain', 'Telegraf');
});
