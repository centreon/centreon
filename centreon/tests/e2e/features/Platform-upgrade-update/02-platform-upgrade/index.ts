import { Given } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import {
  checkPlatformVersion,
  getCentralBrokerDaemonCommand,
  getCentreonMinorVersions,
  getCentreonPreviousMajorVersion,
  getWebDependenciesImage,
  installCentreon,
  isOsAvailableInMajorVersion,
  localPackageDirectory,
  setCentralBrokerDaemonCommand
} from '../common';

before(() => {
  const webPackage = Cypress.expose('WEB_IMAGE_OS').includes('alma')
    ? /^centreon-web-.*\.rpm$/
    : /^centreon-web_.*\.deb$/;

  cy.task<Array<string>>('listFilesInDirectory', localPackageDirectory).then(
    (files) => {
      expect(
        files.some((file) => webPackage.test(file)),
        `${webPackage} in ${localPackageDirectory}`
      ).to.equal(true);
    }
  );
});

beforeEach(() => {
  // clear network cache to avoid chunk loading issues
  cy.wrap(
    Cypress.automation('remote:debugger:protocol', {
      command: 'Network.clearBrowserCache'
    })
  );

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
});

Given(
  'a running platform in major {string} with {string} version',
  (majorVersionFromExpression: string, versionFromExpression: string) => {
    if (
      Cypress.expose('IS_CLOUD') &&
      !Cypress.expose('WEB_IMAGE_OS').includes('alma')
    ) {
      cy.log('Cloud platforms are only available on almalinux');

      return cy.wrap('skipped');
    }

    cy.log(
      `Testing ${Cypress.expose('IS_CLOUD') ? 'cloud' : 'onprem'} upgrade`
    );

    const majorVersionDistance: Record<string, number> = {
      'n - 1': 1,
      'n - 2': 2
    };
    if (!(majorVersionFromExpression in majorVersionDistance)) {
      throw new Error(`${majorVersionFromExpression} not managed.`);
    }

    const getMajorVersionFrom = (
      majorVersion: string,
      distance: number
    ): Cypress.Chainable<string> =>
      distance === 0
        ? cy.wrap(majorVersion)
        : getCentreonPreviousMajorVersion(majorVersion).then(
            (previousMajorVersion) =>
              getMajorVersionFrom(previousMajorVersion, distance - 1)
          );

    // Cloud builds are only published in the internal unstable repository.
    const includeUnstable = Boolean(Cypress.expose('IS_CLOUD'));

    return cy.getWebVersion().then(({ major_version }) =>
      getMajorVersionFrom(
        major_version,
        majorVersionDistance[majorVersionFromExpression]
      ).then((majorVersionFrom) => {
        if (!isOsAvailableInMajorVersion(majorVersionFrom)) {
          cy.log(
            `Centreon ${majorVersionFrom} has no ${Cypress.expose('WEB_IMAGE_OS')} build; upgrade from it is not testable on this OS.`
          );

          return cy.wrap('skipped');
        }

        cy.task(
          'logVersion',
          `Upgrading from major ${majorVersionFrom} to ${major_version}`
        );

        // A failed afterEach can leave the previous web container running.
        return cy
          .stopContainer({ name: 'web' })
          .startContainer({
            command: 'tail -f /dev/null',
            image: getWebDependenciesImage(majorVersionFrom),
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
              .visit('/waiting-page')
              .then(() => {
                return getCentreonMinorVersions(
                  majorVersionFrom,
                  includeUnstable
                ).then((stableMinorVersions) => {
                  if (stableMinorVersions.length === 0) {
                    throw new Error(
                      `No centreon-web ${majorVersionFrom} version is published.`
                    );
                  }

                  let minorVersionIndex = 0;
                  switch (versionFromExpression) {
                    case 'last stable':
                      minorVersionIndex = stableMinorVersions.length - 1;
                      break;
                    case 'last stable - 1':
                      minorVersionIndex = stableMinorVersions.length - 2;
                      break;
                    default:
                      throw new Error(`${versionFromExpression} not managed.`);
                  }
                  if (minorVersionIndex < 0) {
                    cy.log(
                      `Not needed to test ${versionFromExpression} version.`
                    );

                    return cy.stopContainer({ name: 'web' }).wrap('skipped');
                  }

                  cy.log(
                    `${versionFromExpression} version is ${stableMinorVersions[minorVersionIndex]}`
                  );
                  const installedVersion = `${majorVersionFrom}.${stableMinorVersions[minorVersionIndex]}`;
                  Cypress.expose('installed_version', installedVersion);
                  cy.log('installed_version', installedVersion);
                  cy.task(
                    'logVersion',
                    `Installed version value is ${installedVersion}`
                  );
                  return installCentreon(installedVersion, includeUnstable)
                    .then(() => {
                      if (Cypress.expose('WEB_IMAGE_OS').includes('alma')) {
                        const distrib = `el${Cypress.expose('WEB_IMAGE_OS').replace('alma', '')}`;

                        if (Cypress.expose('IS_CLOUD')) {
                          cy.log('Configuring cloud internal repository...');

                          return cy.execInContainer({
                            command: [
                              `dnf config-manager --add-repo https://packages.centreon.com/rpm-standard-internal/${major_version}/${distrib}/centreon-${major_version}-internal.repo`,
                              `dnf config-manager --set-enabled 'centreon*'`
                            ],
                            name: 'web'
                          });
                        }

                        return cy.execInContainer({
                          command: [
                            `dnf config-manager --add-repo https://packages.centreon.com/rpm-standard/${major_version}/${distrib}/centreon-${major_version}.repo`,
                            `dnf config-manager --set-enabled 'centreon*'`
                          ],
                          name: 'web'
                        });
                      }

                      cy.execInContainer({
                        command: `bash -e <<EOF
                          echo "deb https://packages.centreon.com/apt-plugins-stable/ ${Cypress.expose('WEB_IMAGE_OS')} main" > /etc/apt/sources.list.d/centreon-plugins-stable.list
                          echo "deb https://packages.centreon.com/apt-plugins-testing/ ${Cypress.expose('WEB_IMAGE_OS')} main" > /etc/apt/sources.list.d/centreon-plugins-testing.list
                          echo "deb https://packages.centreon.com/apt-plugins-unstable/ ${Cypress.expose('WEB_IMAGE_OS')} main" > /etc/apt/sources.list.d/centreon-plugins-unstable.list
                          wget -O- https://apt-key.centreon.com/ | gpg --dearmor | tee /etc/apt/trusted.gpg.d/centreon.gpg > /dev/null 2>&1
EOF`,
                        name: 'web'
                      });

                      if (Cypress.expose('IS_CLOUD')) {
                        cy.log('Configuring cloud internal repository...');

                        return cy.execInContainer({
                          command: `bash -e <<EOF
                          echo "deb https://packages.centreon.com/apt-standard-internal/ ${Cypress.expose('WEB_IMAGE_OS')}-${major_version}-unstable main" > /etc/apt/sources.list.d/centreon-unstable.list
                          apt-get update
EOF`,
                          name: 'web'
                        });
                      }

                      return cy.execInContainer({
                        command: `bash -e <<EOF
                        echo "deb https://packages.centreon.com/apt-standard/ ${Cypress.expose('WEB_IMAGE_OS')}-${major_version}-stable main" > /etc/apt/sources.list.d/centreon-stable.list
                        echo "deb https://packages.centreon.com/apt-standard/ ${Cypress.expose('WEB_IMAGE_OS')}-${major_version}-testing main" > /etc/apt/sources.list.d/centreon-testing.list
                        echo "deb https://packages.centreon.com/apt-standard/ ${Cypress.expose('WEB_IMAGE_OS')}-${major_version}-unstable main" > /etc/apt/sources.list.d/centreon-unstable.list
                        apt-get update
EOF`,
                        name: 'web'
                      });
                    })
                    .then(() => {
                      return checkPlatformVersion(
                        `${majorVersionFrom}.${stableMinorVersions[minorVersionIndex]}`
                      ).then(() => cy.visit('/'));
                    });
                });
              });
          });
      })
    );
  }
);

Given(
  'the central broker is {string} to the cbd daemon',
  (brokerLink: string) => {
    // HA platforms default to the central broker NOT linked to the cbd daemon
    // (daemon = 0). The upgrade must still locate the broker configuration.
    if (brokerLink !== 'linked' && brokerLink !== 'not linked') {
      throw new Error(`Unsupported broker_link value: ${brokerLink}`);
    }
    const daemon = brokerLink === 'linked' ? '1' : '0';

    cy.execInContainer({
      command: setCentralBrokerDaemonCommand(daemon),
      name: 'web'
    });
    cy.execInContainer({
      command: getCentralBrokerDaemonCommand(),
      name: 'web'
    }).then(({ output }) => {
      // Pick the 0/1 result line: the client's password warning is merged into
      // the same stream, so matching on value is safer than taking the last line.
      const daemonValue = output
        .split('\n')
        .map((line) => line.trim())
        .find((line) => /^[01]$/.test(line));
      expect(daemonValue).to.equal(daemon);
    });
  }
);

afterEach(() => {
  cy.visitEmptyPage().stopContainer({ name: 'web' });
});
