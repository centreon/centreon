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

let hostsCounter: HostsTopCounter | null = null;
let servicesCounter: ServicesTopCounter | null = null;

const getCounter = (
  resource: string
): HostsTopCounter | ServicesTopCounter | null =>
  resource === 'hosts' ? hostsCounter : servicesCounter;

const getBubbles = (resource: string) =>
  resource === 'hosts'
    ? getHostsTopCounterBubbles(hostsCounter as HostsTopCounter)
    : getServicesTopCounterBubbles(servicesCounter as ServicesTopCounter);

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
    cy.wrap(null).should(() => {
      const counter = getCounter(resource);
      const unhandled =
        resource === 'hosts'
          ? (counter as HostsTopCounter).down.unhandled
          : (counter as ServicesTopCounter).critical.unhandled;

      expect(Number(unhandled)).to.be.at.least(1);
    });

    getBubbles(resource).forEach(({ ariaLabel }, index) => {
      cy.get(`a[aria-label="${ariaLabel}"]`)
        .children()
        .first()
        .trigger('mouseover');
      cy.get('[role="tooltip"]').should(($tooltip) => {
        // The counter refreshes periodically: compare with its latest value
        expect($tooltip.text()).to.eq(getBubbles(resource)[index].tooltip);
      });
      cy.get(`a[aria-label="${ariaLabel}"]`)
        .children()
        .first()
        .trigger('mouseout');
      cy.get('[role="tooltip"]').should('not.exist');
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
  'the listing shows as many resources as the unhandled {word} {word}',
  (status: string, resource: string) => {
    cy.get<Array<Interception>>('@getResources.all').should((interceptions) => {
      const lastListing = interceptions[interceptions.length - 1];
      const searchedUrl = decodeURIComponent(lastListing.request.url);
      const resourceTypes =
        resource === 'hosts' ? '["host"]' : '["service","metaservice"]';

      expect(searchedUrl).to.include(`types=${resourceTypes}`);
      expect(searchedUrl).to.include(`statuses=["${status.toUpperCase()}"]`);
      expect(searchedUrl).to.include('states=["unhandled_problems"]');
      expect(lastListing.response?.body.meta.total).to.eq(
        Number(getCounter(resource)?.[status].unhandled)
      );
    });
  }
);
