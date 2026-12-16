import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

const dbConfiguration = 'quality-centreon_config';
const dbStorage = 'quality-centreon_storage';
const purgeScript = '/usr/share/centreon/cron/centstorage_purge.php';

let purgeOutput = '';

before(() => {
  cy.startContainers({ dbConfiguration, dbStorage });
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');

  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.generate_reload_pollers
  }).as('generateAndReloadPollers');
});

after(() => {
  cy.stopContainers();
});

Given(
  'a platform whose databases are not named centreon or centreon_storage',
  () => {
    cy.loginByTypeOfUser({ jsonName: 'admin' });
  }
);

When('the administrator exports the central poller configuration', () => {
  cy.get('header').getByLabel({ label: 'Pollers', tag: 'button' }).click();
  cy.getByTestId({ tag: 'button', testId: 'Export configuration' }).click();
  cy.getByLabel({ label: 'Export & reload', tag: 'button' }).click();
});

Then('the configuration is generated and reloaded successfully', () => {
  cy.wait('@generateAndReloadPollers');
  cy.contains('Configuration exported and reloaded').should('exist');
});

When('the nightly purge runs as its cron user', () => {
  // execInContainer fails the step on a non-zero exit code.
  cy.execInContainer({
    command: `su -s /bin/sh centreon -c "/usr/bin/php ${purgeScript}"`,
    name: 'web'
  }).then(({ output }) => {
    purgeOutput = output;
  });
});

Then('the purge completes without error', () => {
  cy.then(() => {
    expect(purgeOutput).to.contain('PURGE COMPLETED');
    expect(purgeOutput).not.to.match(/error/i);
  });
});

Then('the index_data and log_action_modification purges have run', () => {
  cy.then(() => {
    expect(purgeOutput).to.contain('index_data purged');
    expect(purgeOutput).to.contain('log_action_modification purged');
  });
});
