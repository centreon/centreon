import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import {
  buildHostCheckQuery,
  buildPollerInstanceQuery,
  buildRemotePollerQuery,
  buildRunningProcessCommand,
  buildServiceCheckQuery,
  durationToSeconds,
  enabledPollersCountQuery,
  getPoller,
  listPollersWithIssue,
  type PollersIssues,
  pollerHostnameCommand,
  pollerListColumns
} from '../common';

interface ListedResource {
  // Age of the last check ("1m 5s"), false when it is 0 s
  last_check: string | false | null;
  monitoring_server_name: string | null;
  name: string;
  parent?: { name: string } | null;
  status: { name: string };
  type: string;
}

interface ListingResponse {
  body?: { result?: Array<ListedResource> };
  headers?: Record<string, string | Array<string>>;
}

interface CheckRow {
  checked: number | string;
  last_check: number | string | null;
  now: number | string;
}

const hostName = 'rbt-poller-host';
const serviceName = 'rbt-poller-service';
const checkCommandName = 'rbt_poller_check';
// Check interval given to the host and its service, in minutes
const checkInterval = 1;
// The registration of the poller (container.d/60-register_central.sh of the
// poller image) and its first export can take several minutes
const pollerRegistrationTimeout = 600_000;
const checkResultTimeout = 300_000;
const maxFreshnessSeconds = 120;
// A newer check of the host comes one check interval after the previous one
const minimalCheckGap = (checkInterval * 60_000) / 2;

let pollerName = '';
let pollerLastAlive = 0;
let pollerLastUpdateText = '';
let hostLastCheck = 0;
// Time of the last check of the host, as listed by Resources status
let listedHostCheckTime = 0;
let listingsBeforeReload = 0;

beforeEach(() => {
  cy.startContainers({ profiles: ['poller'] });

  pollerName = '';
  pollerLastAlive = 0;
  pollerLastUpdateText = '';
  hostLastCheck = 0;
  listedHostCheckTime = 0;
  listingsBeforeReload = 0;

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
    url: `${INTERCEPTORS.api.monitor_resources}?page=*`
  }).as('getResources');
});

afterEach(() => {
  cy.stopContainers();
});

const getPollerInstance = (): Cypress.Chainable =>
  cy
    .requestOnDatabase({
      database: 'centreon_storage',
      query: buildPollerInstanceQuery(pollerName)
    })
    .then(([rows]) => rows[0] ?? null);

const isFresh = (lastTime: number | string | null, now: number | string) =>
  lastTime !== null &&
  Number(lastTime) > 0 &&
  Number(now) - Number(lastTime) < maxFreshnessSeconds;

const waitForRunningPoller = (): void => {
  cy.execInContainer({ command: pollerHostnameCommand, name: 'poller' }).then(
    ({ output }) => {
      pollerName = output.trim();
      expect(pollerName, 'poller hostname').to.not.eq('');
    }
  );

  cy.waitUntil(
    () =>
      cy
        .requestOnDatabase({
          database: 'centreon',
          query: buildRemotePollerQuery(pollerName)
        })
        .then(([rows]) => rows.length === 1),
    {
      errorMsg: 'The poller is not declared on the central',
      interval: 5_000,
      timeout: pollerRegistrationTimeout
    }
  );

  cy.waitUntil(
    () =>
      getPollerInstance().then(
        (instance) =>
          instance !== null &&
          Number(instance.running) === 1 &&
          isFresh(instance.last_alive, instance.now)
      ),
    {
      errorMsg: 'The poller does not report a running status to the central',
      interval: 5_000,
      timeout: pollerRegistrationTimeout
    }
  );
};

const openPollersPage = (): void => {
  cy.visit(PAGES.configuration.pollersLegacy);
  cy.wait('@getTimeZone');
  cy.then(() => {
    cy.waitForElementInIframe('#main-content', `td:contains("${pollerName}")`);
  });
};

const pollerCell = (column: number): Cypress.Chainable =>
  cy
    .getIframeBody()
    .contains('td', pollerName)
    .parent('tr')
    .find('td')
    .eq(column);

const getCheckRow = (query: string): Cypress.Chainable<CheckRow | null> =>
  cy
    .requestOnDatabase({ database: 'centreon_storage', query })
    .then(([rows]) => (rows[0] ?? null) as CheckRow | null);

const waitForCheckResult = (query: string, label: string): void => {
  cy.waitUntil(
    () =>
      getCheckRow(query).then(
        (row) => row !== null && Number(row.checked) === 1
      ),
    {
      errorMsg: `${label} has not been checked`,
      interval: 5_000,
      timeout: checkResultTimeout
    }
  );
};

const findListed = (
  resources: Array<ListedResource>
): { host?: ListedResource; service?: ListedResource } => ({
  host: resources.find(
    ({ name, type }) => type === 'host' && name === hostName
  ),
  service: resources.find(
    ({ name, parent, type }) =>
      type === 'service' && name === serviceName && parent?.name === hostName
  )
});

type ListedPredicate = (
  host: ListedResource,
  service: ListedResource
) => boolean;

const listedResources = (response?: ListingResponse): Array<ListedResource> =>
  response?.body?.result ?? [];

// The listing gives the age of the last check: the time of the check is the
// date of the response minus that age
const listedHostLastCheckTime = (response?: ListingResponse): number | null => {
  const { host } = findListed(listedResources(response));
  const age = host ? durationToSeconds(host.last_check) : null;
  const responseTime = Date.parse(String(response?.headers?.date ?? ''));

  if (age === null || Number.isNaN(responseTime)) {
    return null;
  }

  return responseTime - age * 1_000;
};

// Next listing response holding the host and its service as expected; the
// listing refreshes itself, so older responses are skipped
const waitForListedResources = (
  predicate: ListedPredicate,
  description: string,
  attempt = 0
): Cypress.Chainable<ListingResponse> =>
  cy.wait('@getResources', { requestTimeout: 60_000 }).then(({ response }) => {
    const { host, service } = findListed(listedResources(response));

    if (host && service && predicate(host, service)) {
      return cy.wrap(response as ListingResponse);
    }

    if (attempt >= 20) {
      throw new Error(
        `No listing of ${hostName} and ${serviceName} ${description}`
      );
    }

    return waitForListedResources(predicate, description, attempt + 1);
  });

const isListed: ListedPredicate = () => true;

Given('an administrator is logged in a Centreon server', () => {
  cy.loginByTypeOfUser({ jsonName: 'admin', loginViaApi: false });
});

Given(
  'a poller is declared, exported and its Engine and Gorgone are running',
  () => {
    waitForRunningPoller();

    // A failing generation, test or reload makes the CLAPI call fail
    cy.then(() => cy.applyPollerConfiguration(pollerName));

    cy.execInContainer({
      command: buildRunningProcessCommand('[c]entengine'),
      name: 'poller'
    });
    cy.execInContainer({
      command: buildRunningProcessCommand('[g]orgoned'),
      name: 'poller'
    });

    waitForRunningPoller();
  }
);

Given('a poller is running and reports its status to the central', () => {
  waitForRunningPoller();
});

When('the user opens the pollers configuration page', () => {
  openPollersPage();
});

Then('the poller is displayed as running with a PID and a version', () => {
  getPollerInstance().then((instance) => {
    expect(instance, `instance of ${pollerName}`).to.not.eq(null);

    pollerCell(pollerListColumns.isRunning)
      .find('.service_ok')
      .should('contain', 'Yes');
    pollerCell(pollerListColumns.pid)
      .invoke('text')
      .then((text) => {
        expect(text.trim(), 'PID').to.match(/^\d+$/);
        expect(Number(text.trim()), 'PID').to.be.greaterThan(0);
      });
    pollerCell(pollerListColumns.version)
      .invoke('text')
      .then((text) => {
        expect(text.trim(), 'version').to.match(/\d+\.\d+/);
        expect(text.trim(), 'version').to.contain(String(instance.version));
      });
  });
});

Then('its last update is less than {int} minutes old', (minutes: number) => {
  expect(minutes * 60, 'freshness limit').to.eq(maxFreshnessSeconds);

  getPollerInstance().then((instance) => {
    expect(
      isFresh(instance.last_alive, instance.now),
      `last_alive ${instance.last_alive} (now ${instance.now})`
    ).to.eq(true);

    pollerLastAlive = Number(instance.last_alive);
  });

  pollerCell(pollerListColumns.lastUpdate)
    .invoke('text')
    .then((text) => {
      expect(text.trim(), 'last update').to.not.be.oneOf(['', '-']);

      pollerLastUpdateText = text.trim();
    });
});

When('the user opens the pollers tile of the top banner', () => {
  // Only the poller statuses fetched from now on are checked
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.centreon_topcounter}&action=pollersListIssues`
  }).as('getPollersIssues');

  cy.get('header').getByLabel({ label: 'Pollers', tag: 'button' }).click();
  cy.get('[data-testid="poller-menu"]').should('be.visible');
});

Then(
  'the poller is counted as running without latency or stopped Engine',
  () => {
    // The tile refetches the poller statuses at each refresh interval
    cy.wait('@getPollersIssues', { requestTimeout: 60_000 }).then(
      ({ response }) => {
        const body = response?.body as PollersIssues;

        cy.requestOnDatabase({
          database: 'centreon',
          query: enabledPollersCountQuery
        }).then(([rows]) => {
          expect(body.total, 'pollers counted').to.eq(Number(rows[0].count));
        });

        ['latency', 'stability'].forEach((issue) => {
          expect(
            listPollersWithIssue(body, issue),
            `pollers with a ${issue} issue`
          ).to.not.include(pollerName);
        });
      }
    );

    cy.get('[data-testid="poller-menu"]').should('be.visible');
    cy.get('[data-testid="poller-menu"]')
      .contains('Pollers not running')
      .should('not.exist');
    cy.get('[data-testid="poller-menu"]')
      .contains('Latency detected')
      .should('not.exist');
  }
);

When(
  'the user waits {int} minutes and reloads the pollers configuration page',
  (minutes: number) => {
    cy.wait(minutes * 60_000);
    openPollersPage();
  }
);

Then('the last update of the poller has moved forward', () => {
  getPollerInstance().then((instance) => {
    expect(Number(instance.last_alive), 'last_alive').to.be.greaterThan(
      pollerLastAlive
    );
  });

  pollerCell(pollerListColumns.lastUpdate)
    .invoke('text')
    .then((text) => {
      expect(text.trim(), 'last update').to.not.be.oneOf(['', '-']);
      expect(text.trim(), 'last update').to.not.eq(pollerLastUpdateText);
    });
});

When(
  'the user creates a host monitored by the poller with one active service',
  () => {
    cy.addCheckCommand({
      command: 'echo rbt-poller-check-ok',
      name: checkCommandName
    });

    cy.then(() => {
      cy.addHost({
        activeCheckEnabled: true,
        checkCommand: checkCommandName,
        name: hostName,
        poller: pollerName,
        template: 'generic-host'
      });
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'SETPARAM',
        object: 'HOST',
        values: `${hostName};check_interval;${checkInterval}`
      }
    });

    cy.addService({
      activeCheckEnabled: true,
      checkCommand: checkCommandName,
      host: hostName,
      name: serviceName,
      template: 'generic-service'
    });
    cy.executeActionViaClapi({
      bodyContent: {
        action: 'SETPARAM',
        object: 'SERVICE',
        values: `${hostName};${serviceName};normal_check_interval;${checkInterval}`
      }
    });
  }
);

When('the user exports the poller configuration with reload', () => {
  cy.then(() => getPoller(pollerName)).then((pollerId) => {
    cy.visit(`${PAGES.configuration.pollersExportLegacy}&poller=${pollerId}`);
  });
  cy.wait('@getTimeZone');
  cy.waitForElementInIframe('#main-content', 'input[name="submit"]');

  cy.getIframeBody()
    .find('form span[class="selection"]')
    .eq(0)
    .should('contain', pollerName);

  ['gen', 'debug', 'move', 'restart'].forEach((action) => {
    // legacy checkboxes are hidden behind their label
    cy.getIframeBody()
      .find(`form input[name="${action}"]`)
      .eq(0)
      .check({ force: true });
  });
  cy.getIframeBody()
    .find('form select[name="restart_mode"]')
    .eq(0)
    .select('Reload');

  cy.getIframeBody().find('form input[name="submit"]').eq(0).click();

  cy.waitUntil(
    () =>
      cy
        .getIframeBody()
        .find('label#progressPct')
        .then((label) => label.text().trim() === '100%'),
    { errorMsg: 'The export did not end', interval: 1_000, timeout: 120_000 }
  );
});

Then('the export log reports no error', () => {
  cy.getIframeBody()
    .find('#consoleContent')
    .should('contain', 'OK')
    .invoke('text')
    .then((text) => {
      expect(text, 'export steps').to.not.contain('NOK');
    });

  cy.getIframeBody()
    .find('#consoleDetails')
    .invoke('text')
    .then((text) => {
      expect(text, 'Engine configuration test').to.match(
        /Total Errors:\s*0(?!\d)/
      );
    });

  cy.getIframeBody()
    .find('#error_log')
    .should('exist')
    .children()
    .should('have.length', 0);
});

When('the user opens the Resources status page and searches the host', () => {
  cy.visit(PAGES.monitoring.resourcesStatus);
  cy.wait('@getResources');

  cy.get('input[placeholder="Search"]').type(
    `{selectall}{backspace}${hostName}{enter}`
  );
});

Then('the host and its service are no longer in PENDING status', () => {
  waitForCheckResult(buildHostCheckQuery(hostName), hostName);
  waitForCheckResult(
    buildServiceCheckQuery(hostName, serviceName),
    serviceName
  );

  cy.get('[aria-label="Refresh"]').click();

  waitForListedResources(
    (host, service) =>
      host.status.name !== 'PENDING' && service.status.name !== 'PENDING',
    'out of PENDING'
  ).then((response) => {
    const { host, service } = findListed(listedResources(response));

    expect(host?.status.name, `status of ${hostName}`).to.not.eq('PENDING');
    expect(service?.status.name, `status of ${serviceName}`).to.not.eq(
      'PENDING'
    );
  });

  cy.contains(serviceName).should('be.visible');
  cy.contains(hostName).should('be.visible');
  cy.contains(/^Pending$/).should('not.exist');
});

Then('their last check is less than {int} minutes old', (minutes: number) => {
  expect(minutes * 60, 'freshness limit').to.eq(maxFreshnessSeconds);

  [
    { label: hostName, query: buildHostCheckQuery(hostName) },
    {
      label: serviceName,
      query: buildServiceCheckQuery(hostName, serviceName)
    }
  ].forEach(({ label, query }) => {
    getCheckRow(query).then((row) => {
      expect(row, label).to.not.eq(null);
      expect(
        isFresh(row?.last_check ?? null, row?.now ?? 0),
        `last check of ${label} (${row?.last_check}, now ${row?.now})`
      ).to.eq(true);

      if (label === hostName) {
        hostLastCheck = Number(row?.last_check);
      }
    });
  });
});

Then('the monitoring server displayed for the host is the poller', () => {
  cy.get('[aria-label="Refresh"]').click();

  waitForListedResources(isListed, 'listed').then((response) => {
    const { host } = findListed(listedResources(response));
    const checkTime = listedHostLastCheckTime(response);

    expect(host?.monitoring_server_name, 'monitoring server').to.eq(pollerName);
    expect(checkTime, `last check of the host (${host?.last_check})`).to.not.eq(
      null
    );

    listedHostCheckTime = checkTime ?? 0;
  });

  cy.contains(hostName).click();
  // Each line of the Details tab is a Paper whose title is a <p>
  // (Resources/Details/tabs/Details/DetailsCard/index.tsx)
  cy.contains('p', /^Monitoring server$/)
    .closest('.MuiPaper-root')
    .should('contain', pollerName);
});

When('the user waits one check interval and refreshes the page', () => {
  cy.wait(checkInterval * 60_000);

  cy.waitUntil(
    () =>
      getCheckRow(buildHostCheckQuery(hostName)).then(
        (row) => row !== null && Number(row.last_check) > hostLastCheck
      ),
    {
      errorMsg: `${hostName} has not been checked again`,
      interval: 5_000,
      timeout: checkResultTimeout
    }
  );

  cy.get('@getResources.all').then((interceptions) => {
    listingsBeforeReload = (interceptions as unknown as Array<unknown>).length;
  });
  cy.reload();
});

Then('the last check of the host has moved forward', () => {
  let listedAges: Array<string> = [];

  // Every listing response received since the reload is read: the page
  // refreshes itself, and the date of each response dates the age it lists
  cy.waitUntil(
    () =>
      cy.get('@getResources.all').then((interceptions) => {
        const responses = (
          interceptions as unknown as Array<{ response?: ListingResponse }>
        )
          .slice(listingsBeforeReload)
          .map(({ response }) => response);

        listedAges = responses.map((response) =>
          String(findListed(listedResources(response)).host?.last_check)
        );

        return responses.some((response) => {
          const checkTime = listedHostLastCheckTime(response);

          return (
            checkTime !== null &&
            checkTime >= listedHostCheckTime + minimalCheckGap
          );
        });
      }),
    {
      errorMsg: () =>
        `No listing of ${hostName} with a newer last check (listed ages: ${listedAges.slice(-5).join(', ')})`,
      interval: 5_000,
      timeout: checkResultTimeout
    }
  );
});
