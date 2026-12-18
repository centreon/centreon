import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

const link = 'https://www.google.com/';
const services = {
  serviceCritical: {
    host: 'host3',
    name: 'service3',
    template: 'SNMP-Linux-Load-Average'
  },
  serviceOk: { host: 'host2', name: 'service_test_ok', template: 'Ping-LAN' },
  serviceWarning: {
    host: 'host2',
    name: 'service2',
    template: 'SNMP-Linux-Memory'
  }
};

const visitStatusDetailPage = () => {
  cy.visit(PAGES.monitoring.statusDetailsServicesLegacy);
  cy.wait('@getTimeZone');
};

before(() => {
  cy.startContainers();
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.pages.time_zone
  }).as('getTimeZone');
});

after(() => {
  cy.stopContainers();
});

Given('a user is logged in a Centreon server', () => {
  cy.loginByTypeOfUser({
    jsonName: 'admin',
    loginViaApi: false
  });
});

Given('a configured passive host', () => {
  // A retry reuses the containers: create the host only once
  cy.requestOnDatabase({
    database: 'centreon',
    query: `SELECT host_id FROM host WHERE host_name = '${services.serviceOk.host}'`
  }).then(([rows]) => {
    if (rows.length === 0) {
      cy.addHost({
        hostGroup: 'Linux-Servers',
        name: services.serviceOk.host,
        template: 'generic-host'
      }).applyPollerConfiguration();
    }
  });
  cy.setPassiveResource('/centreon/api/latest/configuration/hosts/15');
});

Given('a configured passive service linked to the host', () => {
  // A retry reuses the containers: create the service only once
  cy.requestOnDatabase({
    database: 'centreon',
    query: `SELECT service_id FROM service WHERE service_description = '${services.serviceOk.name}'`
  }).then(([rows]) => {
    if (rows.length === 0) {
      cy.addService({
        activeCheckEnabled: false,
        host: services.serviceOk.host,
        maxCheckAttempts: 1,
        name: services.serviceOk.name,
        template: services.serviceOk.template
      }).applyPollerConfiguration();
    }
  });
  cy.setPassiveResource('/centreon/api/latest/configuration/services/31');
});

When('the user goes to "Administration > Parameters > My Account"', () => {
  cy.visit(PAGES.configuration.accountParametersLegacy);
  cy.wait('@getTimeZone');
});

When('the user check the option "Use deprecated pages"', () => {
  // Wait for the 'Name' field to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'input[name="contact_name"]');
  // Check the option 'Use deprecated pages'
  cy.getIframeBody()
    .find('div.md-checkbox.md-checkbox-inline')
    .eq(0)
    .find('input[type="checkbox"]')
    .check({ force: true });
});

When('the user clicks on "Save"', () => {
  // Click on the first 'Save' button
  cy.getIframeBody().find('input[name="submitC"]').eq(0).click();
  cy.waitForElementInIframe('#main-content', 'input[name="change"]');
});

Then(
  'the user can access to the page "Monitoring > Status Details > Services"',
  () => {
    visitStatusDetailPage();
    cy.waitForElementInIframe('#main-content', 'input[name="host_search"]');
    // Chose the 'All' option as Service Status filter
    cy.getIframeBody().find('select#statusService').select('All');
  }
);

When('the user submits result for the configured service', () => {
  // Wait for the 'service_test_ok' to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'a:contains("service_test_ok")');
  // Click on the 'service_test_ok' passive service
  cy.getIframeBody().contains('a', 'service_test_ok').click();
  cy.wait('@getTimeZone');
  // Wait for the option 'Submit result for this service' to be visible in the DOM
  cy.waitForElementInIframe(
    '#main-content',
    'a:contains("Submit result for this service")'
  );
  // Click on the 'Submit result for this service' option
  cy.getIframeBody().contains('a', 'Submit result for this service').click();
  cy.wait('@getTimeZone');
});

When('the user puts a link as "Check output"', () => {
  // Wait for the 'Check output' to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'input[name="output"]');
  // Type a value in the 'Check output' input
  cy.getIframeBody().find('input[name="output"]').type(link);
});

When('the user save the modifications', () => {
  cy.getIframeBody().find('input[name="submit"]').click();
  cy.wait('@getTimeZone');
});

Then('the status of the service is changed', () => {
  // Wait until 4 services have the status 'OK'
  cy.waitUntil(
    () => {
      return cy
        .getByLabel({ label: 'OK status services', tag: 'a' })
        .invoke('text')
        .then((text) => {
          if (text !== '4') {
            cy.exportConfig();
          }
          return text === '4';
        });
    },
    { interval: 10000, timeout: 700000 }
  );
  cy.visit('/');
  visitStatusDetailPage();
  // Wait for the 'service_test_ok' to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'a:contains("service_test_ok")');
  // Click on the 'service_test_ok' passive service
  cy.getIframeBody().contains('a', 'service_test_ok').click();
  cy.wait('@getTimeZone');
  // Wait for the status to be 'OK' in the DOM
  cy.waitForElementInIframe('#main-content', 'span[class="badge service_ok"]');
  // Check that the 'Service Status' of the passive service is OK
  cy.getIframeBody().find('span[class="badge service_ok"]').should('exist');
});

When('the user clicks on the link in the "status information"', () => {
  // Wait for the 'Status information' to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'a[class="linkified"]');
});

Then('a new tab is open to the link', () => {
  cy.url().then((url) => {
    // The comments page is a React page: its link is in the page, not in a legacy iframe.
    const linkElement = url.includes('/monitoring/comments')
      ? cy.contains('a', link)
      : cy.getIframeBody().find('a.linkified');

    linkElement.then(($link) => {
      const linkUrl = $link.prop('href');
      // Check that the href includes the already setted link
      expect(linkUrl).to.include(link);
      // Visit the link
      cy.visit(linkUrl);
      // Check that tab is opened
      cy.url().should('include', linkUrl);
    });
  });
});

When('the user visits "Monitoring > Status Details > Services"', () => {
  visitStatusDetailPage();
});

When('the user adds a comment to a configured passive service', () => {
  cy.waitForElementInIframe('#main-content', 'input[name="host_search"]');
  // Chose the 'All' option as Service Status filter
  cy.getIframeBody().find('select#statusService').select('All');
  // Wait for the 'service_test_ok' to be visible in the DOM
  cy.waitForElementInIframe('#main-content', 'a:contains("service_test_ok")');
  // Click on the 'service_test_ok' passive service
  cy.getIframeBody().contains('a', 'service_test_ok').click();
  cy.wait('@getTimeZone');
  // Wait for the option 'Add a comment for this service' to be visible in the DOM
  cy.waitForElementInIframe(
    '#main-content',
    'a:contains("Add a comment for this service")'
  );
  // The option opens the comments page with the add form on the service. It
  // targets the top window, which Cypress cannot navigate from the legacy
  // iframe: its address is followed instead.
  cy.getIframeBody()
    .contains('a', 'Add a comment for this service')
    .invoke('attr', 'href')
    .then((href) => {
      expect(href).to.include('monitoring/comments?mode=add');
      expect(href).to.match(/host_id=\d+&service_id=\d+/);
      cy.visit(`/centreon/${String(href).replace(/^\.\//, '')}`);
    });
  cy.url().should('include', '/centreon/monitoring/comments');
  cy.get('textarea[data-testid="Comment"]').should('be.visible').type(link);
  cy.get('[data-testid="submit-comment"]').click();
});

Then(
  'the comment is displayed on "Monitoring > Downtimes > Comments" listing page',
  () => {
    cy.url().should('include', '/centreon/monitoring/comments');
    // The add form shows the service too: it must be closed before the listing is read
    cy.contains('Add a comment').should('not.exist');
    // The engine applies the comment asynchronously: reload until it is listed
    cy.waitUntil(
      () =>
        cy.get('body').then(($body) => {
          const isListed = $body
            .find('table, [role="table"]')
            .text()
            .includes(services.serviceOk.name);
          if (!isListed) {
            cy.reload();
          }

          return isListed;
        }),
      { interval: 5000, timeout: 50000 }
    );
  }
);

When('the user clicks on the link', () => {
  // The URL in the comment text is rendered as an anchor to it
  cy.contains('a', link).should('have.attr', 'href', link);
});

When(
  'the user visits the services status page in a browser without native XSLT',
  () => {
    // Visit the iframe content directly: onBeforeLoad does not reach the legacy iframe.
    // Open it on the 'All' filter, as the default 'Unhandled Problems' one hides an OK service.
    cy.visit(`${PAGES.monitoring.statusDetailsServicesLegacyFrame}&o=svc`, {
      onBeforeLoad: (win) => {
        // Simulate a browser that removed XSLT, like recent Chrome versions
        Reflect.deleteProperty(win, 'XSLTProcessor');
      }
    });
  }
);

Then('the XSLT compatibility module is loaded', () => {
  // Check the window flag rather than the request: a retry serves the script from cache.
  cy.window().its('xsltPolyfillInstalled').should('equal', true);
});

Then('the configured passive service is listed', () => {
  cy.contains('a', services.serviceOk.name).should('exist');
});
