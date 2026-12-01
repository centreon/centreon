import { Given } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import {
  checkPlatformVersion,
  getCentreonMinorVersions,
  getWebDependenciesImage,
  installCentreon
} from '../common';

beforeEach(() => {
  // clear network cache to avoid chunk loading issues
  cy.wrap(
    Cypress.automation('remote:debugger:protocol', {
      command: 'Network.clearBrowserCache'
    })
  );

  cy.getWebVersion().then(({ major_version }) => {
    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.api.navigation_list
    }).as('getNavigationList');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.time_zone
    }).as('getTimeZone');

    cy.intercept({
      method: 'GET',
      url: `${INTERCEPTORS.api.events_view_users}?page=1&limit=100`
    }).as('getLastestUserFilters');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.step1_upgrade
    }).as('getStep1');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.step2_upgrade
    }).as('getStep2');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.step3_upgrade
    }).as('getStep3');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.step4_upgrade
    }).as('getStep4');

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.pages.step5_upgrade
    }).as('getStep5');

    // Only the clearCache call of process_modules.php generates the cache.
    cy.intercept(
      { method: 'POST', url: INTERCEPTORS.pages.upgrade_modules },
      (request) => {
        if (String(request.body).includes('action=clearCache')) {
          request.alias = 'generatingCache';
        }
      }
    );

    cy.intercept({
      method: 'POST',
      url: INTERCEPTORS.pages.upgrade_migrations
    }).as('migrateDatabases');

    cy.intercept(`${INTERCEPTORS.api.monitor_resources}*`).as(
      'monitoringEndpoint'
    );

    cy.intercept({
      method: 'GET',
      url: INTERCEPTORS.api.generate_reload_pollers
    }).as('generateAndReloadPollers');

    // A failed afterEach can leave the previous web container running.
    return cy
      .stopContainer({ name: 'web' })
      .startContainer({
        command: 'tail -f /dev/null',
        image: getWebDependenciesImage(major_version),
        name: 'web',
        portBindings: [
          {
            destination: 4000,
            source: 80
          }
        ]
      })
      .then(() => {
        Cypress.config('baseUrl', 'http://127.0.0.1:4000');

        return cy
          .intercept('/waiting-page', {
            headers: { 'content-type': 'text/html' },
            statusCode: 200
          })
          .visit('/waiting-page');
      });
  });
});

Given(
  'a running platform in {string} version',
  (versionFromExpression: string) => {
    return cy.getWebVersion().then(({ major_version, minor_version }) => {
      if (minor_version === '0') {
        cy.log(
          `current centreon web version is ${major_version}.${minor_version}, then update cannot be tested`
        );

        return cy.stopContainer({ name: 'web' }).wrap('skipped');
      }

      return getCentreonMinorVersions(major_version).then(
        (stableMinorVersions) => {
          // Cloud builds and unreleased majors are not in the stable repositories.
          if (stableMinorVersions.length === 0) {
            cy.log(`No stable ${major_version} version is published yet.`);

            return cy.stopContainer({ name: 'web' }).wrap('skipped');
          }

          let minorVersionIndex = 0;
          if (versionFromExpression === 'first minor') {
            // Versions below 24.10.21 aren't installable on MySQL 8.4 (see MON-209081).
            const firstMysql84CompatibleIndex = stableMinorVersions.findIndex(
              (minor) => minor >= 21
            );
            minorVersionIndex =
              firstMysql84CompatibleIndex === -1
                ? 0
                : firstMysql84CompatibleIndex;
          } else {
            switch (versionFromExpression) {
              case 'last stable':
                minorVersionIndex = stableMinorVersions.length - 1;
                break;
              case 'penultimate stable':
                minorVersionIndex = stableMinorVersions.length - 2;
                break;
              case 'antepenultimate stable':
                minorVersionIndex = stableMinorVersions.length - 3;
                break;
              default:
                throw new Error(`${versionFromExpression} not managed.`);
            }
            if (minorVersionIndex <= 0) {
              cy.log(`Not needed to test ${versionFromExpression} version.`);

              return cy.stopContainer({ name: 'web' }).wrap('skipped');
            }
          }

          if (stableMinorVersions[minorVersionIndex] >= Number(minor_version)) {
            cy.log(
              `${versionFromExpression} version is not older than ${major_version}.${minor_version}.`
            );

            return cy.stopContainer({ name: 'web' }).wrap('skipped');
          }

          cy.log(
            `${versionFromExpression} version is ${stableMinorVersions[minorVersionIndex]}`
          );

          const installedVersion = `${major_version}.${stableMinorVersions[minorVersionIndex]}`;
          Cypress.expose('installed_version', installedVersion);
          cy.log('installed_version', installedVersion);

          return installCentreon(installedVersion).then(() => {
            return checkPlatformVersion(installedVersion).then(() =>
              cy.visit('/')
            );
          });
        }
      );
    });
  }
);

afterEach(() => {
  cy.stopContainers().stopContainer({ name: 'web' });
});
