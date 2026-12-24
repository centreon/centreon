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

// Real poller of the "poller" compose profile

// The poller registers itself under its container hostname
const pollerHostnameCommand = 'hostname';

// Columns of the legacy pollers listing (listServers.ihtml)
const pollerListColumns = {
  isRunning: 4,
  lastUpdate: 8,
  pid: 6,
  version: 9
};

const buildRemotePollerQuery = (name: string): string =>
  `SELECT id FROM nagios_server WHERE name = '${name}' AND localhost = '0' AND ns_activate = '1'`;

const buildPollerInstanceQuery = (name: string): string =>
  `SELECT running, pid, version, last_alive, UNIX_TIMESTAMP() AS now FROM instances WHERE name = '${name}' AND deleted = 0`;

const enabledPollersCountQuery =
  "SELECT COUNT(*) AS count FROM nagios_server WHERE ns_activate = '1'";

// Fails (grep exit code 1) when no process command line matches the pattern;
// write the pattern as "[c]entengine" so that it does not match itself
const buildRunningProcessCommand = (pattern: string): string =>
  `for process in /proc/[0-9]*; do tr '\\0' ' ' < "$process/cmdline" 2>/dev/null; echo; done | grep -E '${pattern}'`;

const buildHostCheckQuery = (hostName: string): string =>
  `SELECT h.checked, h.last_check, UNIX_TIMESTAMP() AS now FROM hosts h WHERE h.name = '${hostName}' AND h.enabled = 1`;

const buildServiceCheckQuery = (
  hostName: string,
  serviceName: string
): string =>
  `SELECT s.checked, s.last_check, UNIX_TIMESTAMP() AS now FROM services s INNER JOIN hosts h ON h.host_id = s.host_id WHERE h.name = '${hostName}' AND s.description = '${serviceName}' AND s.enabled = 1`;

// The resources listing gives the last check as an age built by
// CentreonDuration::toString ("1m 5s", "45s"; false when 0 s)
const durationUnitsInSeconds: Record<string, number> = {
  d: 86400,
  h: 3600,
  M: 2629743,
  m: 60,
  s: 1,
  w: 604800,
  y: 31556926
};

const durationToSeconds = (duration: string | false | null): number | null => {
  if (duration === null) {
    return null;
  }

  if (duration === false || duration === '') {
    return 0;
  }

  return [...duration.matchAll(/(\d+)([yMwdhms])/g)].reduce(
    (total, [, count, unit]) =>
      total + Number(count) * durationUnitsInSeconds[unit],
    0
  );
};

interface PollerIssueLevel {
  poller?: Array<{ name: string }>;
}

interface PollersIssues {
  issues: Record<string, Record<string, PollerIssueLevel | number>> | [];
  total: number;
}

// Names of the pollers the top counter lists under an issue (latency, stability, database)
const listPollersWithIssue = (
  { issues }: PollersIssues,
  issue: string
): Array<string> => {
  if (Array.isArray(issues) || !issues[issue]) {
    return [];
  }

  return Object.values(issues[issue]).flatMap((level) =>
    typeof level === 'number'
      ? []
      : (level.poller ?? []).map(({ name }) => name)
  );
};

export {
  assertPollerIsRunning,
  breakSomePollers,
  buildDeleteInstanceByNameQuery,
  buildDeletePollerByNameQuery,
  buildHostCheckQuery,
  buildInsertPollerQuery,
  buildInsertRunningInstanceQuery,
  buildPollerInstanceQuery,
  buildRemotePollerQuery,
  buildRunningProcessCommand,
  buildServiceCheckQuery,
  checkIfConfigurationIsNotExported,
  checkIfMethodIsAppliedToPollers,
  clearCentengineLogs,
  duplicatedPollerInstanceId,
  duplicatedPollerName,
  durationToSeconds,
  enabledPollersCountQuery,
  getPoller,
  insertHost,
  insertPollerConfigUserAcl,
  legacyPollerName,
  legacyPollerUid,
  listPollersWithIssue,
  type PollersIssues,
  pollerHostnameCommand,
  pollerListColumns,
  pollerName,
  pollerUid,
  registerRunningInstance,
  remotePollerInstanceId,
  remotePollerName,
  removeFixtures,
  testHostName,
  waitPollerListToLoad
};
