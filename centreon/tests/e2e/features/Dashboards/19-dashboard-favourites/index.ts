import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';

import dashboards from '../../../fixtures/dashboards/creation/dashboards.json';
import dashboardAdministratorUser from '../../../fixtures/users/user-dashboard-administrator.json';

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
  cy.intercept({
    method: 'POST',
    url: `${INTERCEPTORS.api.dashboard_configuration}/favorites`
  }).as('addFavorites');
  cy.intercept({
    method: 'DELETE',
    url: `${INTERCEPTORS.api.dashboard_configuration}/*/favorites`
  }).as('deleteFavorites');
  cy.intercept({
    method: 'GET',
    url: `${INTERCEPTORS.api.dashboard_configuration}/favorites?page=1&limit=30*`
  }).as('getFavorites');
  cy.loginByTypeOfUser({
    jsonName: dashboardAdministratorUser.login,
    loginViaApi: false
  });
});

after(() => {
  cy.stopContainers();
});

Given('a dashboard having a configured web page widget', () => {
  cy.insertDashboard({ ...dashboards.default });
  cy.visitDashboards();
});

When('the dashboard administrator clicks on the favourite icon', () => {
  cy.getByTestId({ testId: 'FavoriteIconButton' }).click();
  cy.wait('@addFavorites');
  cy.getByLabel({
    label: 'Show only dashboards added to favorites',
    tag: 'button'
  }).click();

  cy.wait('@getFavorites').then((interception) => {
    expect(interception.response?.statusCode).to.eq(200);

    const responseBody = interception.response?.body;

    expect(responseBody.result).to.be.an('array');
    expect(responseBody.result).to.have.length.greaterThan(0);

    const dashboard = responseBody.result.find(
      (item) => item.name === 'dashboard default'
    );
    expect(dashboard).to.exist;
    expect(dashboard.name).to.eq('dashboard default');
    expect(dashboard.created_by.name).to.eq('user-dashboard-administrator');
  });
});

Then('the dashboard is added to the favourites list', () => {
  cy.contains(dashboards.default.name).should('be.visible');
});

Given('a dashboard having another configured web page widget', () => {
  cy.insertDashboard({ ...dashboards.fromDashboardCreatorUser });
  cy.visitDashboards();
});

When(
  'the dashboard administrator clicks on the favourite icon of the first dashboard in the favourites list',
  () => {
    cy.getByTestId({ testId: 'FavoriteIconButton' }).eq(0).click();
    cy.wait('@deleteFavorites');
    cy.getByLabel({
      label: 'Show only dashboards added to favorites',
      tag: 'button'
    }).click();

    cy.wait('@getFavorites').then((interception) => {
      expect(interception.response?.statusCode).to.eq(200);

      const responseBody = interception.response?.body;

      expect(responseBody.result).to.be.an('array').that.is.empty;
      expect(responseBody.meta).to.have.property('page', 1);
      expect(responseBody.meta).to.have.property('limit', 30);
      expect(responseBody.meta).to.have.property('total', 0);
    });
  }
);

Then('the dashboard should be removed from the favourites list', () => {
  cy.contains(dashboards.default.name).should('not.exist');
});
