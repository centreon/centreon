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
    'resources/clapi/pollers/poller-1.json'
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
    method: 'GET',
    url: `${INTERCEPTORS.api.agent_configurations}/**`
  }).as('getAgentsDetails');
  cy.intercept({
    method: 'PUT',
    url: `${INTERCEPTORS.api.agent_configurations}/*`
  }).as('updateAgents');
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
  cy.contains('button', 'Add').click();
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

When('the user clicks on the line of the agent configuration', () => {
  cy.get('*[role="row"]').eq(2).click({ force: true });
  cy.wait('@getAgentsDetails');
});

Then('a pop up is displayed with all of the agent information', () => {
  cy.getByTestId({ testId: 'form-panel' }).should('be.visible');
  cy.getByTestId({ testId: 'form-panel-header' }).should(
    'contain',
    agentsConfiguration.telegraf1.name
  );
  cy.getByLabel({ label: 'Agent type', tag: 'input' }).should(
    'have.value',
    'Telegraf'
  );
  cy.getByLabel({ label: 'Name', tag: 'input' }).should(
    'have.value',
    agentsConfiguration.telegraf1.name
  );
  cy.getByTestId({ testId: 'form-panel' })
    .find('[class^="MuiChip-label MuiChip-labelMedium"]')
    .should('have.text', 'Poller-5');
  cy.getByLabel({
    label: 'Public certificate (.crt, .cert, .cer)',
    tag: 'input'
  })
    .eq(0)
    .should(
      'have.value',
      `/etc/pki/${agentsConfiguration.telegraf1.publicCertfFileName}`
    );
  cy.getByLabel({ label: 'CA (.crt, .cert, .cer)', tag: 'input' }).should(
    'have.value',
    `/etc/pki/${agentsConfiguration.telegraf1.caFileName}`
  );
  cy.getByLabel({ label: 'Private key (.key)', tag: 'input' })
    .eq(0)
    .should(
      'have.value',
      `/etc/pki/${agentsConfiguration.telegraf1.privateKFileName}`
    );
  cy.getByLabel({ label: 'Port', tag: 'input' }).should('have.value', '1443');
  cy.getByLabel({
    label: 'Public certificate (.crt, .cert, .cer)',
    tag: 'input'
  })
    .eq(1)
    .should(
      'have.value',
      `/etc/pki/${agentsConfiguration.telegraf1.certfFileName}`
    );
  cy.getByLabel({ label: 'Private key (.key)', tag: 'input' })
    .eq(1)
    .should(
      'have.value',
      `/etc/pki/${agentsConfiguration.telegraf1.privateKFileName}`
    );
});

When('the user updates some information', () => {
  cy.updateTelegrafAgent({
    ...agentsConfiguration.telegraf2,
    certificateFileName: agentsConfiguration.telegraf2.certfFileName,
    privateKeyFileName: agentsConfiguration.telegraf2.privateKFileName,
    publicCertificationFileName:
      agentsConfiguration.telegraf2.publicCertfFileName
  });
});

When('the user clicks on Save', () => {
  cy.getByTestId({ tag: 'button', testId: 'form-panel-save' }).click();
  cy.wait('@updateAgents');
});

Then('the form is closed', () => {
  cy.getByTestId({ testId: 'form-panel' }).should('not.exist');
});

Then('the information are successfully saved', () => {
  cy.get('*[role="rowgroup"]').should(
    'contain',
    agentsConfiguration.telegraf2.name
  );
  cy.get('*[role="rowgroup"]').should('contain', '2 pollers');
  cy.get('*[role="rowgroup"]').should('contain', 'Telegraf');
});
