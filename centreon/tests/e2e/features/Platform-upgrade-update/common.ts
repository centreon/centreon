import { CopyToContainerContentType } from '@centreon/e2e-config/cypress/e2e/enums';

import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { PAGES } from 'fixtures/shared/constants/pages';

import { checkIfConfigurationIsExported, insertFixture } from '../../commons';

const dateBeforeLogin = new Date();

const localPackageDirectory = 'fixtures/packages';
const containerPackageDirectory = '/tmp/packages-update-centreon';

const getCentreonPreviousMajorVersion = (majorVersionFrom: string): string => {
  const match = majorVersionFrom.match(/^(\d+)\.(\d+)$/);

  if (match === null) {
    throw new Error(`Cannot parse major version ${majorVersionFrom}`);
  }

  const year = Number(match[1]);
  const month = Number(match[2]);

  if (month <= 4) {
    return `${year - 1}.10`;
  }

  return month <= 10 ? `${year}.04` : `${year}.10`;
};

const getWebDependenciesImage = (majorVersion: string): string =>
  `ghcr.io/centreon/centreon/centreon-web-dependencies-collect:${majorVersion}-${Cypress.env('WEB_IMAGE_OS')}`;

const getCentreonStableMinorVersions = (
  majorVersion: string
): Cypress.Chainable => {
  cy.log(`Getting Centreon stable versions of ${majorVersion}...`);

  let commandResult: Cypress.Chainable;
  if (Cypress.env('WEB_IMAGE_OS').includes('alma')) {
    commandResult = cy
      .execInContainer({
        command: `dnf config-manager --set-disabled 'centreon-*-unstable*' 'centreon-*-testing*'`,
        name: 'web'
      })
      .execInContainer({
        command: `dnf --showduplicates list centreon-web | grep centreon-web | grep '${majorVersion}' | awk '{ print $2 }' | tr '\n' ' '`,
        name: 'web'
      });
  } else {
    commandResult = cy
      .execInContainer({
        command: [
          'mv /etc/apt/sources.list.d/centreon-unstable.list /etc/apt/sources.list.d/centreon-unstable.list.bak',
          'mv /etc/apt/sources.list.d/centreon-testing.list /etc/apt/sources.list.d/centreon-testing.list.bak',
          'apt-get update'
        ],
        name: 'web'
      })
      .execInContainer({
        command: `apt list -a centreon-web | grep '${majorVersion}' | awk '{ print $2 }'`,
        name: 'web'
      });
  }

  return commandResult.then(({ output }): Cypress.Chainable<Array<number>> => {
    const stableVersions: Array<number> = [];

    const versionsRegex = /\d+\.\d+\.(\d+)/g;

    [...output.matchAll(versionsRegex)].forEach((result) => {
      cy.log(`available version found: ${majorVersion}.${result[1]}`);
      stableVersions.push(Number(result[1]));
    });

    if (stableVersions.length === 0) {
      throw new Error(
        `No stable centreon-web ${majorVersion} version found. Output: ${output}`
      );
    }

    if (Cypress.env('WEB_IMAGE_OS').includes('alma')) {
      cy.execInContainer({
        command: "dnf config-manager --set-enabled 'centreon-*'",
        name: 'web'
      });
    } else {
      cy.execInContainer({
        command: [
          'mv /etc/apt/sources.list.d/centreon-unstable.list.bak /etc/apt/sources.list.d/centreon-unstable.list',
          'mv /etc/apt/sources.list.d/centreon-testing.list.bak /etc/apt/sources.list.d/centreon-testing.list',
          'apt-get update'
        ],
        name: 'web'
      });
    }

    return cy.wrap([...new Set(stableVersions)].sort((a, b) => a - b)); // remove duplicates and order
  });
};

interface DatabaseEngine {
  type: 'mariadb' | 'mysql';
  version: string;
}

const getDatabaseEngine = (): DatabaseEngine => {
  const image = Cypress.env('DATABASE_IMAGE') || '';
  const match = image.match(/(mariadb|mysql):([\d.]+)/);

  if (match === null) {
    throw new Error(
      `Cannot determine the database from DATABASE_IMAGE "${image}". Expected a value like ".../mariadb:11.8" or ".../mysql:8.0".`
    );
  }

  return { type: match[1] as DatabaseEngine['type'], version: match[2] };
};

const isAlma = (): boolean => Cypress.env('WEB_IMAGE_OS').includes('alma');

// MariaDB 11 no longer ships the mysql client alias.
const getDatabaseClient = (): string =>
  getDatabaseEngine().type === 'mysql' ? 'mysql' : 'mariadb';

const getAlmaMajorVersion = (): number =>
  Number(Cypress.env('WEB_IMAGE_OS').replace('alma', ''));

const mysqlRootGrant = `mysql -e "ALTER USER 'root'@'localhost' IDENTIFIED BY 'centreon'; GRANT ALL ON *.* TO 'root'@'localhost' WITH GRANT OPTION"`;
const mariadbRootGrant = `mariadb -e "GRANT ALL ON *.* to 'root'@'localhost' IDENTIFIED BY 'centreon' WITH GRANT OPTION"`;

const rootGrantCommand = (engine: DatabaseEngine): string =>
  engine.type === 'mysql' ? mysqlRootGrant : mariadbRootGrant;

// MySQL other than 8.0 comes from the Oracle community repository on el.
const isOracleMysqlOnAlma = (engine: DatabaseEngine): boolean =>
  isAlma() && engine.type === 'mysql' && engine.version !== '8.0';

const oracleMysqlBootstrapPassword = 'Centreon!2021Bootstrap';

// Oracle MySQL starts with an expired temporary root password and the validate_password component.
const oracleMysqlRootGrant = [
  'for attempt in $(seq 1 60); do mysqladmin ping --silent && exit 0; sleep 1; done; echo "MySQL did not start within 60 seconds" >&2; exit 1',
  `temporaryPassword=$(grep 'temporary password is generated for root@localhost' /var/log/mysqld.log | tail -1 | sed -E 's/.*root@localhost: //') && [ -n "$temporaryPassword" ] || { echo "MySQL temporary root password not found" >&2; exit 1; }; mysql --connect-expired-password -u root -p"$temporaryPassword" -e "ALTER USER 'root'@'localhost' IDENTIFIED BY '${oracleMysqlBootstrapPassword}'"`,
  `mysql -u root -p'${oracleMysqlBootstrapPassword}' -e "UNINSTALL COMPONENT 'file://component_validate_password'; ALTER USER 'root'@'localhost' IDENTIFIED BY 'centreon'; GRANT ALL ON *.* TO 'root'@'localhost' WITH GRANT OPTION"`
];

const rootGrantCommands = (engine: DatabaseEngine): Array<string> =>
  isOracleMysqlOnAlma(engine)
    ? oracleMysqlRootGrant
    : [rootGrantCommand(engine)];

const getDebianRepoTarget = (): { osType: string; osVersion: string } => {
  switch (Cypress.env('WEB_IMAGE_OS')) {
    case 'trixie':
      return { osType: 'debian', osVersion: '13' };
    default:
      throw new Error(
        `Unsupported OS "${Cypress.env('WEB_IMAGE_OS')}" for the database APT repository.`
      );
  }
};

// Downloaded first so a failed download cannot fall back to the distribution MariaDB.
const mariadbRepoSetup = (
  osType: string,
  osVersion: string,
  version: string
): string =>
  `curl -fsSL https://r.mariadb.com/downloads/mariadb_repo_setup -o /tmp/mariadb_repo_setup && bash /tmp/mariadb_repo_setup --os-type=${osType} --skip-check-installed --skip-maxscale --os-version=${osVersion} --mariadb-server-version="mariadb-${version}"`;

const installDatabase = (): void => {
  const { type, version } = getDatabaseEngine();
  let command: Array<string>;

  if (type === 'mysql') {
    if (isOracleMysqlOnAlma({ type, version })) {
      const mysqlVersion = version.replace('.', '');
      command = [
        `dnf install -y https://dev.mysql.com/get/mysql${mysqlVersion}-community-release-el${getAlmaMajorVersion()}-1.noarch.rpm`,
        'curl -fsSL https://repo.mysql.com/RPM-GPG-KEY-mysql-2025 -o /etc/pki/rpm-gpg/RPM-GPG-KEY-mysql-2023',
        'expiredKey=$(rpm -q gpg-pubkey | grep -i a8d3785c || true); [ -z "$expiredKey" ] || rpm -e $expiredKey',
        'rpm --import /etc/pki/rpm-gpg/RPM-GPG-KEY-mysql-2023',
        // The dependencies image ships the distribution MySQL client libraries.
        'if rpm -q mysql8.4-libs; then dnf swap -y mysql8.4-libs mysql-community-libs; fi',
        'dnf install -y --setopt=install_weak_deps=False mysql-server'
      ];
    } else if (isAlma()) {
      command = ['dnf install -y mysql-server mysql'];
    } else {
      command = [
        'curl -fsSLO https://dev.mysql.com/get/mysql-apt-config_0.8.34-1_all.deb',
        `echo "mysql-apt-config mysql-apt-config/select-server select mysql-${version}-lts" | debconf-set-selections`,
        'DEBIAN_FRONTEND=noninteractive apt-get install -y ./mysql-apt-config_0.8.34-1_all.deb',
        'curl -fsSL https://repo.mysql.com/RPM-GPG-KEY-mysql-2025 | gpg --dearmor > /usr/share/keyrings/mysql-apt-config.gpg',
        'apt-get update',
        'apt-get install -y mysql-server mysql-common'
      ];
    }
  } else if (isAlma() && Number(version.split('.')[0]) >= 11) {
    // Same procedure as unattended.sh: MariaDB 11+ comes from the MariaDB repository on el.
    command = [
      mariadbRepoSetup('rhel', String(getAlmaMajorVersion()), version),
      'dnf install -y mariadb-server mariadb'
    ];
  } else if (isAlma()) {
    // el10+ dropped DNF modules.
    command =
      getAlmaMajorVersion() >= 10
        ? ['dnf install -y mariadb-server mariadb']
        : [
            `dnf module enable -y mariadb:${version}`,
            'dnf install -y mariadb-server mariadb'
          ];
  } else {
    const { osType, osVersion } = getDebianRepoTarget();
    command = [
      mariadbRepoSetup(osType, osVersion, version),
      'apt-get update',
      'apt-get install -y mariadb-server mariadb-client'
    ];
  }

  cy.execInContainer({ command, name: 'web' });
};

const installCentreon = (version: string): Cypress.Chainable => {
  cy.log(`installing version ${version}...`);

  const versionMatches = version.match(/(\d+)\.(\d+)\.(\d+)/);
  if (!versionMatches) {
    throw new Error('Cannot parse version number.');
  }

  const databaseEngine = getDatabaseEngine();
  // Below 24.10 the dependencies container ships MariaDB (we don't install it).
  const databaseInstalled =
    Number(versionMatches[1]) > 24 ||
    (Number(versionMatches[1]) === 24 && Number(versionMatches[2]) >= 10);
  const activeEngine: DatabaseEngine = databaseInstalled
    ? databaseEngine
    : { type: 'mariadb', version: databaseEngine.version };

  cy.execInContainer({
    command: [
      'mkdir -p /usr/lib/centreon/plugins',
      'chmod 0755 /usr/lib/centreon/plugins'
    ],
    name: 'web'
  });

  if (databaseInstalled) {
    installDatabase();
  }

  if (Cypress.env('WEB_IMAGE_OS').includes('alma')) {
    // Weak dependencies would pull the distribution MariaDB next to Oracle MySQL.
    const dnfInstall = isOracleMysqlOnAlma(activeEngine)
      ? 'dnf install -y --setopt=install_weak_deps=False'
      : 'dnf install -y';

    cy.execInContainer({
      command: [
        "dnf config-manager --set-disabled 'centreon-*-unstable*' 'centreon-*-testing*'",
        `${dnfInstall} centreon-web-${version} centreon-poller-${version}`,
        `${dnfInstall} centreon-broker-cbd`,
        "echo 'date.timezone = Europe/Paris' > /etc/php.d/centreon.ini",
        `systemctl start ${activeEngine.type === 'mysql' ? 'mysqld' : 'mariadb'}`,
        'mkdir -p /run/php-fpm',
        'systemctl restart php-fpm',
        'systemctl restart httpd',
        ...rootGrantCommands(activeEngine),
        "dnf config-manager --set-enabled 'centreon-*'"
      ],
      name: 'web'
    });
  } else {
    let packageDistribPrefix: string;
    let packageDistribName: string;

    if (Number(versionMatches[1]) < 24) {
      packageDistribPrefix = '-';
      packageDistribName = Cypress.env('WEB_IMAGE_OS');
    } else if (
      Number(versionMatches[1]) === 24 &&
      Number(versionMatches[2]) < 10
    ) {
      packageDistribPrefix = '-1~';
      packageDistribName = Cypress.env('WEB_IMAGE_OS');
    } else if (Cypress.env('WEB_IMAGE_OS') === 'bookworm') {
      packageDistribPrefix = '-*+';
      packageDistribName = 'deb12u1';
    } else if (Cypress.env('WEB_IMAGE_OS') === 'jammy') {
      packageDistribPrefix = '-*-';
      packageDistribName = '0ubuntu.22.04';
    } else {
      throw new Error(
        `Distrib ${Cypress.env('WEB_IMAGE_OS')} not managed in update/upgrade tests.`
      );
    }

    const packageVersionSuffix = `${version}${packageDistribPrefix}${packageDistribName}`;
    // centreon-perl-libs is left to apt: it follows the gorgone release cadence
    const packagesToInstall = [
      `centreon-poller='${packageVersionSuffix}'`,
      `centreon-web='${packageVersionSuffix}'`,
      `centreon-trap='${packageVersionSuffix}'`
    ];
    if (
      Number(versionMatches[1]) < 24 ||
      (Number(versionMatches[1]) === 24 && Number(versionMatches[2]) < 10) ||
      (Number(versionMatches[1]) === 24 &&
        Number(versionMatches[2]) === 10 &&
        Number(versionMatches[3]) < 7)
    ) {
      packagesToInstall.push(`centreon-common=${packageVersionSuffix}`);
    }
    if (Number(versionMatches[1]) < 24) {
      packagesToInstall.push(`centreon-web-apache=${packageVersionSuffix}`);
    }
    const phpVersion =
      Number(versionMatches[1]) <= 24 && Number(versionMatches[2]) < 10
        ? '8.1'
        : '8.2';

    cy.execInContainer({
      command: [
        'mv /etc/apt/sources.list.d/centreon-unstable.list /etc/apt/sources.list.d/centreon-unstable.list.bak',
        'mv /etc/apt/sources.list.d/centreon-testing.list /etc/apt/sources.list.d/centreon-testing.list.bak',
        'apt-get update',
        `apt-get install -y ${packagesToInstall.join(' ')}`,
        'mkdir -p /usr/lib/centreon-connector',
        `echo "date.timezone = Europe/Paris" > /etc/php/${phpVersion}/mods-available/timezone.ini`,
        `phpenmod -v ${phpVersion} timezone`,
        `systemctl start ${activeEngine.type === 'mysql' ? 'mysql' : 'mariadb'}`,
        'mkdir -p /run/php',
        `systemctl restart php${phpVersion}-fpm`,
        'systemctl restart apache2',
        rootGrantCommand(activeEngine),
        'mv /etc/apt/sources.list.d/centreon-unstable.list.bak /etc/apt/sources.list.d/centreon-unstable.list',
        'mv /etc/apt/sources.list.d/centreon-testing.list.bak /etc/apt/sources.list.d/centreon-testing.list',
        'apt-get update',
        'usermod -a -G centreon-broker www-data' // temporary fix (MON-20769)
      ],
      name: 'web'
    });
  }

  cy.log(`Version ${version} installed on filesystem`);

  cy.intercept({
    method: 'GET',
    url: '/centreon/install/steps/step.php?action=nextStep'
  }).as('nextStep');

  cy.intercept({
    method: 'POST',
    url: '/centreon/install/steps/process/generationCache.php'
  }).as('cacheGeneration');

  // Step 1
  cy.visit(PAGES.configuration.install).get('th.step-wrapper span').contains(1);
  cy.get('#next').click();

  // Step 2
  cy.get('th.step-wrapper span').contains(2);
  cy.wait('@nextStep').get('#next').click();

  // Step 3
  cy.get('th.step-wrapper span').contains(3);
  cy.wait('@nextStep').get('#next').click();

  // Step 4
  cy.get('th.step-wrapper span').contains(4);
  cy.wait('@nextStep').get('#next').click();

  // Step 5
  cy.get('th.step-wrapper span').contains(5);
  cy.get('input[name="admin_password"]').type(
    '{selectall}{backspace}Centreon!2021'
  );
  cy.get('input[name="confirm_password"]').type(
    '{selectall}{backspace}Centreon!2021'
  );
  cy.get('input[name="firstname"]').type('{selectall}{backspace}centreon');
  cy.get('input[name="lastname"]').type('{selectall}{backspace}centreon');
  cy.get('input[name="email"]').type(
    '{selectall}{backspace}centreon@localhost'
  );
  cy.wait('@nextStep').get('#next').click();

  // Step 6
  cy.get('th.step-wrapper span').contains(6);
  cy.get('input[name="root_password"]').type('{selectall}{backspace}centreon');
  cy.get('input[name="db_password"]').type('{selectall}{backspace}centreon');
  cy.get('input[name="db_password_confirm"]').type(
    '{selectall}{backspace}centreon'
  );
  cy.wait('@nextStep').get('#next').click();

  // Step 7
  cy.get('th.step-wrapper span').contains(7);
  cy.wait('@cacheGeneration', { timeout: 60000 })
    .get('tbody#step_contents span:contains("OK")')
    .should('have.length', 7);
  cy.wait('@nextStep').get('#next').click();

  // Step 8
  cy.get('th.step-wrapper span').contains(8);
  cy.wait('@nextStep').get('#next').click();

  // Step 9
  cy.get('th.step-wrapper span').contains(9);
  cy.wait('@nextStep');
  cy.get('#send_statistics').uncheck({ force: true });
  cy.get('#finish').click();

  cy.log(`Version ${version} installed using web wizard`);

  return cy
    .setUserTokenApiV1()
    .applyPollerConfiguration()
    .execInContainer({
      command: [
        'systemctl restart cbd',
        'systemctl restart centengine',
        'systemctl restart gorgoned'
      ],
      name: 'web'
    });
};

const updatePlatformPackages = (): Cypress.Chainable => {
  return cy
    .copyToContainer({
      destination: containerPackageDirectory,
      source: `./${localPackageDirectory}`,
      type: CopyToContainerContentType.Directory
    })
    .getWebVersion()
    .then(({ major_version }) => {
      let installCommands: Array<string> = [];

      if (Cypress.env('WEB_IMAGE_OS').includes('alma')) {
        if (
          [Cypress.env('STABILITY'), Cypress.env('TARGET_STABILITY')].includes(
            'testing'
          )
        ) {
          installCommands = [
            ...installCommands,
            `dnf config-manager --set-disabled 'centreon*unstable*'`
          ];
        } else if (Cypress.env('STABILITY') === 'stable') {
          installCommands = [
            ...installCommands,
            `dnf config-manager --set-disabled 'centreon*unstable*' --set-disabled 'centreon*testing*'`
          ];
        }
      } else {
        if (
          [Cypress.env('STABILITY'), Cypress.env('TARGET_STABILITY')].includes(
            'testing'
          )
        ) {
          installCommands = [
            ...installCommands,
            'rm -f /etc/apt/sources.list.d/centreon*unstable*'
          ];
        } else if (Cypress.env('STABILITY') === 'stable') {
          installCommands = [
            ...installCommands,
            'rm -f /etc/apt/sources.list.d/centreon*{unstable,testing}*'
          ];
        }
      }

      switch (Cypress.env('WEB_IMAGE_OS')) {
        case 'alma8':
          installCommands = [
            ...installCommands,
            `rm -f ${containerPackageDirectory}/centreon{,-central,-mariadb,-mysql}-${major_version}*.rpm`,
            'dnf module reset -y php',
            'dnf module install -y php:8.2',
            'dnf module enable -y php:8.2',
            `dnf install -y ${containerPackageDirectory}/*.rpm`
          ];
          break;
        case 'alma9':
        case 'alma10':
          // The dependencies image already provides the php version required by centreon-web.
          installCommands = [
            ...installCommands,
            `rm -f ${containerPackageDirectory}/centreon{,-central,-mariadb,-mysql}-${major_version}*.rpm`,
            `dnf install -y ${containerPackageDirectory}/*.rpm`
          ];
          break;
        default:
          installCommands = [
            ...installCommands,
            `rm -f ${containerPackageDirectory}/centreon{,-central,-mariadb,-mysql}_${major_version}*.deb`,
            'apt-get update',
            `apt-get install -o Dpkg::Options::="--force-confdef" -o Dpkg::Options::="--force-confold" -y ${containerPackageDirectory}/centreon-*.deb`
          ];
      }

      return cy.execInContainer({
        command: installCommands,
        name: 'web'
      });
    })
    .execInContainer({
      command: [
        'systemctl restart cbd',
        'systemctl restart centengine',
        'systemctl restart gorgoned'
      ],
      name: 'web'
    });
};

const checkPlatformVersion = (platformVersion: string): Cypress.Chainable => {
  // stderr is merged into the output, drop the apt CLI stability warning
  const command = Cypress.env('WEB_IMAGE_OS').includes('alma')
    ? `rpm -qa | grep centreon-web | cut -d '-' -f3 | tr -d '\n'`
    : `apt list --installed centreon-web 2>/dev/null | awk '{ print $2 }' | cut -d '-' -f1 | tr -d '\n'`;

  return cy
    .execInContainer({
      command,
      name: 'web'
    })
    .then(({ output }): Cypress.Chainable<null> | null => {
      const isExpected = platformVersion === output;
      if (isExpected) {
        return null;
      }

      throw new Error(
        `The platform version is not the correct one (expected: ${platformVersion}, actual: ${output}).`
      );
    });
};

const insertResources = (): Cypress.Chainable => {
  const files = [
    'resources/clapi/host1/01-add.json',
    'resources/clapi/service1/01-add.json',
    'resources/clapi/service1/02-set-max-check.json',
    'resources/clapi/service1/03-disable-active-check.json',
    'resources/clapi/service1/04-enable-passive-check.json',
    'resources/clapi/service2/01-add.json',
    'resources/clapi/service2/02-set-max-check.json',
    'resources/clapi/service2/03-disable-active-check.json',
    'resources/clapi/service2/04-enable-passive-check.json',
    'resources/clapi/service3/01-add.json',
    'resources/clapi/service3/02-set-max-check.json',
    'resources/clapi/service3/03-disable-active-check.json',
    'resources/clapi/service3/04-enable-passive-check.json'
  ];

  return cy.wrap(Promise.all(files.map(insertFixture)));
};

const prepareUpdateFileForUpgrade = (): Cypress.Chainable => {
  return cy.getWebVersion().then(({ major_version, minor_version }) => {
    let targetUpdateFile = `/usr/share/centreon/www/install/php/Update-${major_version}.${minor_version}.php`;

    // Check if the version-specific file already exists
    return cy
      .execInContainer({
        command: `ls ${targetUpdateFile} || echo "File not found"`,
        name: 'web'
      })
      .then((fileCheckResult) => {
        let targetMinor = minor_version;
        // If version-specific file already exists, increment minor version for testing purposes (to make sure Update-next.php content is tested)
        if (!fileCheckResult.output.includes('File not found')) {
          cy.log(
            `Version-specific update file already exists in container: ${targetUpdateFile}`
          );
          cy.log('Incrementing minor version to test Update-next.php content');

          targetMinor = (Number.parseInt(minor_version, 10) + 1).toString();
          targetUpdateFile = `/usr/share/centreon/www/install/php/Update-${major_version}.${targetMinor}.php`;
        }
        Cypress.env('upgrade_target_minor_version', targetMinor);

        // If version-specific file does not exist => copy content from Update-next.php
        return cy
          .exec(`ls ../../www/install/php/Update-next.php || echo ""`)
          .then((result) => {
            const updateNextFile = result.stdout.trim();
            if (!updateNextFile) {
              cy.log('Update-next.php file not found');
              return cy.wrap(null);
            }

            // Copy the Update-next.php content to container with proper name
            return cy
              .copyToContainer({
                destination: targetUpdateFile,
                source: updateNextFile,
                type: CopyToContainerContentType.File
              })
              .then(() => {
                // Check if file was copied successfully
                return cy
                  .execInContainer({
                    command: `ls -la ${targetUpdateFile} || echo "File not found after copy"`,
                    name: 'web'
                  })
                  .then((lsResult) => {
                    if (lsResult.output.includes('File not found')) {
                      cy.log(
                        'WARNING: Copy operation did not create the target file'
                      );
                      return cy.wrap(null);
                    }

                    // Change version in the file
                    return cy.execInContainer({
                      command: `sed -i "s/version = '';/version = '${major_version}.${targetMinor}';/g" ${targetUpdateFile}`,
                      name: 'web'
                    });
                  });
              });
          });
      });
  });
};

When('administrator updates packages to current version', () => {
  updatePlatformPackages();
});

When('administrator runs the update procedure', () => {
  prepareUpdateFileForUpgrade().then(() => {
    cy.visit('/');

    cy.wait('@getStep1', { timeout: 60000 }).then(() => {
      cy.get('.btc.bt_info').should('be.visible').click();
    });

    cy.wait('@getStep2').then(() => {
      cy.get('span[style]').each((span) => {
        cy.wrap(span).should('have.text', 'Loaded');
      });
      cy.get('.btc.bt_info').should('be.visible').click();
    });

    cy.wait('@getStep3');
    cy.contains('Release notes');
    // check correct updated version
    const installedVersion = Cypress.env('installed_version');
    cy.log(`installed_version : ${installedVersion}`);

    if (['testing', 'stable'].includes(Cypress.env('STABILITY'))) {
      cy.getWebVersion().then(({ major_version, minor_version }) => {
        const targetMinorVersion =
          Cypress.env('upgrade_target_minor_version') || minor_version;
        cy.contains(
          `upgraded from version ${installedVersion} to ${major_version}.${targetMinorVersion}`
        ).should('be.visible');
      });
    }

    // button is disabled during 3s in order to read documentation
    cy.get('#next', { timeout: 15000 }).should('be.enabled').click();

    cy.wait('@generatingCache')
      .get('span[style]', { timeout: 15000 })
      .each((span) => {
        cy.wrap(span).should('have.text', 'OK');
      });
    cy.get('.btc.bt_info', { timeout: 15000 }).should('be.visible').click();

    cy.wait('@getStep5');
    cy.contains('Congratulations');

    // disable statistics if checkbox is available (only on upgrade to new major version)
    cy.get('body').then((body) => {
      if (body.find('#send_statistics').length) {
        cy.get('#send_statistics').uncheck({ force: true });
      }
    });

    cy.get('.btc.bt_success').should('be.visible').click();
  });
});

Then(
  'monitoring should be up and running after update procedure is complete to current version',
  () => {
    cy.setUserTokenApiV1();

    cy.addTimePeriod({
      name: '24/7'
    })
      .addCheckCommand({
        command: 'echo "failure" && exit 2',
        enableShell: true,
        name: 'check_command'
      })
      .addHost({
        checkCommand: 'check_command',
        name: 'host1'
      })
      .addServiceTemplate({
        name: 'serviceTemplate1'
      })
      .addService({
        checkCommand: 'check_command',
        host: 'host1',
        name: 'service1',
        template: 'serviceTemplate1'
      })
      .applyPollerConfiguration();
    cy.visit('/');
    if (['testing', 'stable'].includes(Cypress.env('STABILITY'))) {
      cy.getWebVersion().then(({ major_version, minor_version }) => {
        const targetMinorVersion =
          Cypress.env('upgrade_target_minor_version') || minor_version;
        cy.contains(`${major_version}.${targetMinorVersion}`).should(
          'be.visible'
        );
      });
    }
    cy.loginByTypeOfUser({
      jsonName: 'admin'
    }).wait('@getLastestUserFilters');

    cy.url().should('include', '/monitoring/resources');

    cy.get('[aria-label="State filter"]').click();
    cy.get('[data-value="all"]').click();

    cy.waitUntil(
      () => {
        cy.get('[aria-label="Refresh"]').click({ force: true });

        return cy.get('#content').then((el) => {
          return el.find(':contains("service1")').length > 0;
        });
      },
      {
        timeout: 20000
      }
    );
  }
);

Then('legacy services grid page should still work', () => {
  cy.visit(PAGES.configuration.servicesGridLegacy).wait('@getTimeZone');

  cy.waitUntil(() => {
    cy.get('iframe#main-content')
      .its('0.contentDocument.body')
      .find('select#typeDisplay2')
      .select('All');

    cy.getIframeBody().find('a#JS_monitoring_refresh').click({ force: true });

    return cy
      .getIframeBody()
      .find('.ListTable tr:not(.ListHeader)')
      .then((el) => {
        return el.find(':contains("host1")').length > 0;
      });
  });
});

Given('a successfully updated platform', () => {
  cy.setUserTokenApiV1();

  cy.loginByTypeOfUser({
    jsonName: 'admin'
  });
});

When('administrator exports Poller configuration', () => {
  cy.addHost({
    checkCommand: 'check_command',
    name: 'host2'
  });

  cy.exportConfig();
  cy.wait('@generateAndReloadPollers').then(() => {
    cy.contains('Configuration exported and reloaded').should('have.length', 1);
  });
});

Then('Poller configuration should be fully generated', () => {
  checkIfConfigurationIsExported({ dateBeforeLogin, hostName: 'host2' });
});

export {
  checkPlatformVersion,
  containerPackageDirectory,
  dateBeforeLogin,
  getCentreonPreviousMajorVersion,
  getCentreonStableMinorVersions,
  getDatabaseClient,
  getWebDependenciesImage,
  insertResources,
  installCentreon,
  localPackageDirectory,
  updatePlatformPackages
};
