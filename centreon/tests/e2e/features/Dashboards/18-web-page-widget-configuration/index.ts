import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import dashboards from '../../../fixtures/dashboards/creation/dashboards.json';
import webPageWidget from '../../../fixtures/dashboards/creation/widgets/dashboardWithWebPageWidget.json';
import dashboardAdministratorUser from '../../../fixtures/users/user-dashboard-administrator.json';

const validUrl = 'https://docs.centreon.com/fr/';
// The .invalid top-level domain never resolves, and its request is stubbed in
// beforeEach, so the invalid URL scenario does no DNS lookup.
const invalidUrl = 'http://web-page-widget.e2e.invalid/';
const webPageIframe = 'iframe[data-testid="Webpage Display"]';

// Checks that the iframe points to the configured URL and that its page has
// loaded, without depending on the content of the external page. The iframe is
// re-queried on every retry so a re-render cannot leave a detached element.
const checkWebPageIsLoaded = (index = 0): void => {
  cy.get(webPageIframe)
    .eq(index)
    .should('be.visible')
    .and('have.attr', 'src', validUrl);
  cy.get(webPageIframe)
    .eq(index)
    .should(($iframe) => {
      const body = $iframe[0].contentDocument?.body;

      expect(body, 'iframe body').to.exist;
      expect(body?.childElementCount, 'iframe body children').to.be.greaterThan(
        0
      );
    });
};

// The widget form can re-render its URL field just after it opens, which
// drops an edit made on the previous field: retry on the current one.
const replaceUrl = (url: string, attemptsLeft = 3): void => {
  cy.getByLabel({ label: 'URL' }).clear();
  cy.getByLabel({ label: 'URL' }).type(url);
  cy.getByLabel({ label: 'URL' })
    .invoke('val')
    .then((value) => {
      if (value !== url && attemptsLeft > 1) {
        replaceUrl(url, attemptsLeft - 1);
      }
    });
};

before(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: /\/centreon\/api\/latest\/monitoring\/resources.*$/
  }).as('resourceRequest');
  cy.startContainers();
  cy.enableDashboardFeature();
  cy.executeCommandsViaClapi(
    'resources/clapi/config-ACL/dashboard-metrics-graph.json'
  );
  cy.applyAcl();
});

beforeEach(() => {
  cy.intercept({
    method: 'GET',
    url: INTERCEPTORS.api.navigation_list
  }).as('getNavigationList');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.dashboard_configuration}**`
  }).as('listAllDashboards');
  cy.intercept({
    method: 'PATCH',
    url: `${INTERCEPTORS.api.dashboard_configuration}/*`
  }).as('updateDashboard');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.dashboard_configuration}/*`
  }).as('getDashboard');
  cy.intercept({
    method: 'GET',
    url: /\/api\/latest\/monitoring\/dashboard\/metrics\/performances\/data\?.*$/
  }).as('performanceData');
  cy.intercept({
    method: 'GET',
    url: /\/centreon\/api\/latest\/monitoring\/resources.*$/
  }).as('resourceRequest');
  cy.intercept(
    { method: 'GET', url: invalidUrl },
    { forceNetworkError: true }
  ).as('getInvalidWebPage');
  cy.loginByTypeOfUser({
    jsonName: dashboardAdministratorUser.login,
    loginViaApi: false
  });
});

afterEach(() => {
  cy.requestOnDatabase({
    database: 'centreon',
    query: 'DELETE FROM dashboard'
  });
});

after(() => {
  cy.stopContainers();
});

Given(
  "a dashboard in the dashboard administrator user's dashboard library",
  () => {
    cy.insertDashboard({ ...dashboards.default });
    cy.visitDashboard(dashboards.default.name);
  }
);

When(
  'the dashboard administrator user selects the option to add a new widget',
  () => {
    cy.get('*[class^="react-grid-layout"]').children().should('have.length', 0);
    cy.getByTestId({ testId: 'edit_dashboard' }).click();
    cy.contains('div[class*="-addWidgetPanel"] h5', 'Add a widget').click();
  }
);

When(
  'the dashboard administrator user selects the widget type "web page"',
  () => {
    cy.getByTestId({ testId: 'Widget type' }).click();
    cy.contains('Web page').click();
  }
);

Then('configuration properties for the web page widget are displayed', () => {
  cy.getByLabel({ label: 'Title' }).should('be.visible');
  cy.getByLabel({ label: 'RichTextEditor' }).should('be.visible');
  cy.getByLabel({ label: 'URL' }).should('be.visible');
});

When('the dashboard administrator adds a valid URL', () => {
  cy.getByLabel({ label: 'URL' }).type(validUrl);
  checkWebPageIsLoaded();
});

When('the user saves the web page widget', () => {
  cy.getByTestId({ testId: 'confirm' }).click({ force: true });
});

Then("the web page widget is added in the dashboard's layout", () => {
  checkWebPageIsLoaded();
});

Given('a dashboard having a configured web page widget', () => {
  cy.insertDashboardWithWidget(
    dashboards.default,
    webPageWidget,
    'centreon-widget-webpage',
    '/widgets/webpage'
  );

  cy.editDashboard(dashboards.default.name);
});

When('the dashboard administrator user duplicates the web page widget', () => {
  cy.editDashboard(dashboards.default.name);
  cy.getByTestId({ testId: 'More actions' }).click();
  cy.getByTestId({ testId: 'Duplicate' }).click({ force: true });
});

Then('a second web page widget is displayed on the dashboard', () => {
  cy.get(webPageIframe).should('have.length', 2);
  checkWebPageIsLoaded(1);
});

Given('a dashboard featuring two web page widgets', () => {
  cy.insertDashboardWithDoubleWidget(
    dashboards.default,
    webPageWidget,
    webPageWidget,
    'centreon-widget-webpage',
    '/widgets/webpage'
  );
  cy.editDashboard(dashboards.default.name);
});

When('the dashboard administrator user deletes one of the widgets', () => {
  cy.getByTestId({ testId: 'More actions' }).eq(1).click();
  cy.getByTestId({ testId: 'Delete widget' }).click();
  cy.getByTestId({ testId: 'confirm' }).click();
});

Then('only the contents of the other widget are displayed', () => {
  cy.get('iframe').eq(1).should('not.exist');
});

When('the dashboard administrator attempts to add an invalid URL', () => {
  cy.editWidget(1);
  replaceUrl(invalidUrl);
  cy.getByLabel({ label: 'URL' }).should('have.value', invalidUrl);
  cy.getByTestId({ testId: 'confirm' }).should('be.enabled').click();
  cy.get('.MuiAlert-message').should('not.exist');
});

// The widget does not validate the URL: it saves it as is and only points its
// iframe to it. What the iframe then shows is up to the browser, so not checked.
Then('the web page widget points to the invalid URL without any error', () => {
  cy.get('.MuiAlert-message').should('not.exist');
  cy.get(`iframe[data-testid="Webpage Display"][src="${invalidUrl}"]`).should(
    'have.length',
    1
  );
});
