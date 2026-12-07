import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import type { Interception } from 'cypress/types/net-stubbing';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import {
  checkHostsAreMonitored,
  checkServicesAreMonitored
} from '../../../commons';
import {
  getHostsTopCounterBubbles,
  getServicesTopCounterBubbles,
  type HostsTopCounter,
  type ServicesTopCounter
} from '../common';

const downHost = 'host_top_counter_down';
const upHost = 'host_top_counter_up';
const criticalService = 'service_top_counter_critical';

interface ListedResource {
  name: string;
}

let hostsCounter: HostsTopCounter | null = null;
let servicesCounter: ServicesTopCounter | null = null;

// Unhandled count of the seeded status: down hosts or critical services
const getSeededUnhandled = (resource: string): number | null => {
  const unhandled =
    resource === 'hosts'
      ? hostsCounter?.down.unhandled
      : servicesCounter?.critical.unhandled;

  return unhandled === undefined ? null : Number(unhandled);
};

const getBubbles = (resource: string) => {
  if (resource === 'hosts') {
    return hostsCounter ? getHostsTopCounterBubbles(hostsCounter) : [];
  }

  return servicesCounter ? getServicesTopCounterBubbles(servicesCounter) : [];
};

const getBubbleLabel = (status: string, resource: string): string =>
  `${status.charAt(0).toUpperCase()}${status.slice(1)} status ${resource}`;

before(() => {
  cy.startContainers();
  cy.addHost({
    activeCheckEnabled: false,
    hostGroup: 'Linux-Servers',
    name: downHost,
    template: 'generic-host'
  });
  cy.addHost({
    activeCheckEnabled: false,
    hostGroup: 'Linux-Servers',
    name: upHost,
    template: 'generic-host'
  })
    .addService({
      activeCheckEnabled: false,
      host: upHost,
      maxCheckAttempts: 1,
      name: criticalService,
      template: 'Ping-LAN'
    })
    .applyPollerConfiguration();
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept(
    {
      method: 'GET',
      url: `${INTERCEPTORS.api.centreon_topcounter}&action=hosts_status`
    },
    (request) => {
      request.continue((response) => {
        hostsCounter = response.body;
      });
    }
  ).as('getHostsTopCounter');
  cy.intercept(
    {
      method: 'GET',
      url: `${INTERCEPTORS.api.centreon_topcounter}&action=servicesStatus`
    },
    (request) => {
      request.continue((response) => {
        servicesCounter = response.body;
      });
    }
  ).as('getServicesTopCounter');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.monitor_resources}?page=*`
  }).as('getResources');
});

after(() => {
  cy.stopContainers();
});

Given('an admin user is logged in a Centreon server', () => {
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: false
  });
});

Given(
  'a host in down status and a service in critical status are monitored',
  () => {
    checkHostsAreMonitored([{ name: downHost }, { name: upHost }]);
    checkServicesAreMonitored([{ name: criticalService }]);
    cy.submitResults([
      { host: downHost, output: 'host is down', status: 'down' },
      { host: upHost, output: 'host is up', status: 'up' },
      {
        host: upHost,
        output: 'service is critical',
        service: criticalService,
        status: 'critical'
      }
    ]);
    checkHostsAreMonitored([
      { name: downHost, status: 'down' },
      { name: upHost, status: 'up' }
    ]);
    checkServicesAreMonitored([{ name: criticalService, status: 'critical' }]);
  }
);

When('the user opens the Resources Status page', () => {
  cy.visit(PAGES.monitoring.resourcesStatus);
  cy.wait(['@getHostsTopCounter', '@getServicesTopCounter']);
});

Then(
  'each status bubble of the {word} top counter names its status and counts in a tooltip',
  (resource: string) => {
    cy.wrap(null)
      .should(() => {
        expect(
          getSeededUnhandled(resource),
          `unhandled problems in the ${resource} top counter`
        ).to.be.at.least(1);
      })
      .then(() => {
        getBubbles(resource).forEach(({ ariaLabel }, index) => {
          cy.get(`a[aria-label="${ariaLabel}"]`)
            .children()
            .first()
            .trigger('mouseover');
          cy.get('[role="tooltip"]').should(($tooltip) => {
            // The counter refreshes periodically: compare with its latest value
            expect($tooltip.text()).to.eq(getBubbles(resource)[index]?.tooltip);
          });
          cy.get(`a[aria-label="${ariaLabel}"]`)
            .children()
            .first()
            .trigger('mouseout');
          cy.get('[role="tooltip"]').should('not.exist');
        });
      });
  }
);

When(
  'the user clicks on the {word} status bubble of the {word} top counter',
  (status: string, resource: string) => {
    cy.get(`a[aria-label="${getBubbleLabel(status, resource)}"]`).click();
  }
);

Then(
  'the listing shows the unhandled {word} {word}',
  (status: string, resource: string) => {
    cy.get<Array<Interception>>('@getResources.all').should((interceptions) => {
      const lastListing = interceptions[interceptions.length - 1];
      const params = new URL(lastListing.request.url).searchParams;
      const getListParam = (name: string): Array<string> =>
        JSON.parse(params.get(name) ?? '[]');
      const listedNames = (
        (lastListing.response?.body.result ?? []) as Array<ListedResource>
      ).map(({ name }) => name);

      // anomaly-detection adds its own type when the module is installed
      expect(getListParam('types')).to.include.members(
        resource === 'hosts' ? ['host'] : ['service', 'metaservice']
      );
      expect(getListParam('statuses')).to.deep.eq([status.toUpperCase()]);
      expect(getListParam('states')).to.deep.eq(['unhandled_problems']);
      expect(listedNames).to.include(
        resource === 'hosts' ? downHost : criticalService
      );
    });
  }
);
