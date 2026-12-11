import { insertFixture } from '../../commons';

const waitToExport = 10000;
const waitPollerListToLoad = 3000;
const testHostName = 'test_host';

const insertPollerConfigUserAcl = (): Cypress.Chainable => {
  return cy
    .setUserTokenApiV1()
    .executeCommandsViaClapi(
      'resources/clapi/config-ACL/poller-configuration-acl-user.json'
    );
};

const insertHost = (): Cypress.Chainable => {
  return insertFixture('resources/clapi/host1/01-add.json');
};

const getPoller = (pollerName: string): Cypress.Chainable => {
  const query = `SELECT id FROM nagios_server WHERE name = '${pollerName}'`;

  return cy
    .requestOnDatabase({
      database: 'centreon',
      query
    })
    .then(([rows]) => {
      if (rows.length) {
        return cy.wrap(Number.parseInt(rows[0].id, 10));
      }

      return cy.log('Cannot execute command on database.');
    });
};

const removeFixtures = (): Cypress.Chainable => {
  return cy.setUserTokenApiV1().then(() => {
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'DEL',
        object: 'CONTACT',
        values: 'user1'
      }
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'DEL',
        object: 'HOST',
        values: 'test_host'
      }
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'DEL',
        object: 'ACLGROUP',
        values: 'ACL Group test'
      }
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'DEL',
        object: 'ACLMENU',
        values: 'acl_menu_test'
      }
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'DEL',
        object: 'ACLACTION',
        values: 'acl_action_test'
      }
    });
  });
};

const checkIfMethodIsAppliedToPollers = (method: string): void => {
  cy.log('Checking that if the method is applied to pollers');

  let logToSearch = '';
  switch (method) {
    case 'restarted':
      logToSearch = 'Centreon Engine [0-9]*.[0-9]*.[0-9]* starting ...';
      break;
    default:
      logToSearch = 'Reload configuration finished.';
      break;
  }

  cy.wait(waitToExport);

  cy.execInContainer({
    command: `grep '${logToSearch}' /var/log/centreon-engine/centengine.log | tail -1`,
    name: 'web'
  }).then(({ output }): Cypress.Chainable<null> | null => {
    if (output) {
      return null;
    }

    throw new Error('Method has not been applied to pollers');
  });
};

const clearCentengineLogs = (): Cypress.Chainable => {
  return cy
    .execInContainer({
      command: 'truncate -s 0 /var/log/centreon-engine/centengine.log',
      name: 'web'
    })
    .execInContainer({
      command: 'truncate -s 0 /etc/centreon-engine/hosts.cfg',
      name: 'web'
    });
};

const breakSomePollers = (): Cypress.Chainable => {
  return cy.execInContainer({
    command: 'chmod a-rwx /var/cache/centreon/config/engine/1/',
    name: 'web'
  });
};

const checkIfConfigurationIsNotExported = (): void => {
  cy.execInContainer({
    command: `grep '${testHostName}' /etc/centreon-engine/hosts.cfg | tail -1`,
    name: 'web'
  }).then(({ output }): Cypress.Chainable<null> | null => {
    if (!output) {
      return null;
    }

    throw new Error('The configuration has been exported');
  });
};

const pollerName = 'QA-poller';
const pollerUid = 900000001;
const legacyPollerName = 'QA-legacy-poller';
const legacyPollerUid = 900000002;
const remotePollerName = 'Poller-1';
const remotePollerInstanceId = 900000003;
const duplicatedPollerName = 'Poller-1_1';
const duplicatedPollerInstanceId = 900000004;

const buildInsertPollerQuery = (name: string, uid: number): string =>
  `INSERT INTO nagios_server (name, localhost, ns_activate, ssh_port, uid) VALUES ('${name}', '0', '1', 22, ${uid})`;

const buildInsertRunningInstanceQuery = (
  instanceId: number,
  name: string
): string =>
  `INSERT INTO instances (instance_id, name, running, last_alive, deleted) VALUES (${instanceId}, '${name}', 1, UNIX_TIMESTAMP(), 0)`;

// A poller missing from instances makes the web image restart gorgoned
const registerRunningInstance = (
  instanceId: number,
  name: string
): Cypress.Chainable => {
  return cy.requestOnDatabase({
    database: 'centreon_storage',
    query: buildInsertRunningInstanceQuery(instanceId, name)
  });
};

const buildDeleteInstanceByNameQuery = (name: string): string =>
  `DELETE FROM instances WHERE name = '${name}'`;

const buildDeletePollerByNameQuery = (name: string): string =>
  `DELETE FROM nagios_server WHERE name = '${name}'`;

const isRunningColumnIndex = 4;

const assertPollerIsRunning = (name: string): void => {
  cy.wait(waitPollerListToLoad);

  cy.getIframeBody()
    .contains('td', name)
    .parent('tr')
    .find('td')
    .eq(isRunningColumnIndex)
    .find('.service_ok')
    .should('exist');
};

const brokerLogDirectory = '/var/log/centreon-broker';
const engineLogFile = '/var/log/centreon-engine/centengine.log';

// Error levels of the Broker and Engine logs, and the traces of a crash
const logErrorPattern =
  '\\[(error|critical)\\]|segmentation fault|core dumped|sigsegv|sigabrt';

// "<file> <line count>" for each log file (an unquoted shell word list)
const buildLogLineCountsCommand = (files: string): string =>
  `for file in ${files}; do echo "$file $(wc -l < "$file")"; done`;

const parseLogLineCounts = (output: string): Record<string, number> =>
  Object.fromEntries(
    output
      .split('\n')
      .map((line) => line.trim().split(/\s+/))
      .filter(
        ([file, count]) => file !== undefined && /^\d+$/.test(count ?? '')
      )
      .map(([file, count]) => [file, Number(count)])
  );

// "systemctl stop cbd" stops the central Broker and the RRD Broker together:
// each one logs at error level the loss of its connection to the other
// (tcp_connection.cc logs any socket error but end of file as an error), and
// the failover of the RRD output logs its retries. These lines describe the
// stop itself, not a faulty exit.
const logPeerConnectionLossPattern =
  '\\[tcp\\] \\[error\\]|Failed to send event to stream|cannot connect endpoint';

// Lines of a log file written after its first <lineCount> lines that hold an
// error level or a crash trace, apart from the loss of the peer connections
const buildLogErrorCountCommand = (file: string, lineCount: number): string =>
  `tail -n +${lineCount + 1} '${file}' | grep -Ei '${logErrorPattern}' | grep -Ev '${logPeerConnectionLossPattern}' || true`;

export {
  assertPollerIsRunning,
  breakSomePollers,
  brokerLogDirectory,
  buildDeleteInstanceByNameQuery,
  buildDeletePollerByNameQuery,
  buildInsertPollerQuery,
  buildInsertRunningInstanceQuery,
  buildLogErrorCountCommand,
  buildLogLineCountsCommand,
  checkIfConfigurationIsNotExported,
  checkIfMethodIsAppliedToPollers,
  clearCentengineLogs,
  duplicatedPollerInstanceId,
  duplicatedPollerName,
  engineLogFile,
  getPoller,
  insertHost,
  insertPollerConfigUserAcl,
  legacyPollerName,
  legacyPollerUid,
  parseLogLineCounts,
  pollerName,
  pollerUid,
  registerRunningInstance,
  remotePollerInstanceId,
  remotePollerName,
  removeFixtures,
  testHostName,
  waitPollerListToLoad
};
