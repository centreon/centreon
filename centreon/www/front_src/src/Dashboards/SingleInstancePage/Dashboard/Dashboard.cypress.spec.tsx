import { Method, SnackbarProvider, TestQueryProvider } from '@centreon/ui';
import {
  additionalResourcesAtom,
  DashboardGlobalRole,
  federatedWidgetsAtom,
  ListingVariant,
  platformVersionsAtom,
  refreshIntervalAtom,
  userAtom
} from '@centreon/ui-context';

import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { equals } from 'ramda';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter } from 'react-router';

import { federatedWidgets } from '../../../../../../cypress/fixtures/Dashboards/Dashboard/ExpandReduce/federatedWidgets';
import { federatedWidgetsProperties } from '../../../../../../cypress/fixtures/Dashboards/Dashboard/ExpandReduce/federatedWidgetsProperties';
import { version } from '../../../../../../cypress/fixtures/Dashboards/Dashboard/ExpandReduce/version';
import { federatedWidgetsPropertiesAtom } from '../../../federatedModules/atoms';
import {
  dashboardSharesEndpoint,
  dashboardsContactsEndpoint,
  dashboardsEndpoint,
  dashboardsFavoriteEndpoint,
  getDashboardEndpoint
} from '../../api/endpoints';
import { DashboardRole } from '../../api/models';
import { FavoriteAction } from '../../models';
import {
  interceptDashboardsFavoriteDelete,
  manageAFavorite
} from '../../testsUtils';
import {
  labelAddAContact,
  labelCreateADashboard,
  labelDashboardAddedToFavorites,
  labelDashboards,
  labelDashboardUpdated,
  labelDelete,
  labelExpand,
  labelReduce,
  labelRemoveFromFavorites,
  labelSharesSaved,
  labelUpdate
} from '../../translatedLabels';
import {
  dashboardAtom,
  isEditingAtom,
  isRedirectionBlockedAtom
} from './atoms';
import Dashboard from './Dashboard';
import { routerParams } from './hooks/useDashboardDetails';
import { saveBlockerHooks } from './hooks/useDashboardSaveBlocker';
import {
  labelAddAWidget,
  labelCancel,
  labelDeleteWidget,
  labelDoYouWantToSaveChanges,
  labelDuplicate,
  labelEditDashboard,
  labelEditWidget,
  labelEnterFullscreen,
  labelGlobalRefreshInterval,
  labelIfYouClickOnDiscard,
  labelInterval,
  labelManualRefreshOnly,
  labelMoreActions,
  labelName,
  labelPleaseContactYourAdministrator,
  labelSave,
  labelTitle,
  labelViewProperties,
  labelWidgetType,
  labelYourDashboardHasBeenSaved,
  labelYourRightsOnlyAllowToView
} from './translatedLabels';
import widgetGenericTextProperties from './Widgets/centreon-widget-generictext/properties.json';
import widgetInputProperties from './Widgets/centreon-widget-input/properties.json';
import { labelViewByHost } from './Widgets/centreon-widget-resourcestable/src/Listing/translatedLabels';
import widgetSingleMetricProperties from './Widgets/centreon-widget-singlemetric/properties.json';
import widgetTextProperties from './Widgets/centreon-widget-text/properties.json';
import widgetWebpageProperties from './Widgets/centreon-widget-webpage/properties.json';
import { internalWidgetComponents } from './Widgets/widgets';

const widgetProperties = [
  widgetTextProperties,
  widgetInputProperties,
  widgetGenericTextProperties,
  widgetSingleMetricProperties,
  widgetWebpageProperties
];

const availableWidgets = widgetProperties.reduce(
  (acc, { moduleName }) => ({ ...acc, [moduleName]: {} }),
  {}
);

const initializeWidgets = (): ReturnType<typeof createStore> => {
  const store = createStore();
  store.set(federatedWidgetsAtom, internalWidgetComponents);
  store.set(federatedWidgetsPropertiesAtom, widgetProperties);
  store.set(platformVersionsAtom, {
    modules: {},
    web: {
      version: '23.04.0'
    },
    widgets: availableWidgets
  });

  return store;
};

interface InitializeAndMountProps {
  canAdministrateDashboard?: boolean;
  canCreateDashboard?: boolean;
  canViewDashboard?: boolean;
  detailsWithData?: boolean;
  globalRole?: DashboardGlobalRole;
  isBlocked?: boolean;
  ownRole?: DashboardRole;
  customDetailsPath?: string;
  store?: ReturnType<typeof createStore>;
}

interface CheckElement {
  isExpanded: boolean;
  content: string;
}

interface TakeSnapshot {
  widgetName: string;
  titleSnapshot: string;
}

interface WaitWidgetData {
  isExpanded: boolean;
  widgetName: string;
}

const editorRoles = {
  canAdministrateDashboard: false,
  canCreateDashboard: true,
  canViewDashboard: true,
  globalRole: DashboardGlobalRole.creator,
  ownRole: DashboardRole.editor
};

const viewerRoles = {
  canAdministrateDashboard: false,
  canCreateDashboard: false,
  canViewDashboard: true,
  globalRole: DashboardGlobalRole.viewer,
  ownRole: DashboardRole.viewer
};

const viewerCreatorRoles = {
  canAdministrateDashboard: false,
  canCreateDashboard: true,
  canViewDashboard: true,
  globalRole: DashboardGlobalRole.creator,
  ownRole: DashboardRole.viewer
};

const viewerAdministratorRoles = {
  canAdministrateDashboard: true,
  canCreateDashboard: true,
  canViewDashboard: true,
  globalRole: DashboardGlobalRole.administrator,
  ownRole: DashboardRole.viewer
};

const interceptDetailsDashboard = ({
  path,
  own_role = DashboardRole.editor
}) => {
  cy.fixture(path).then((dashboardDetails) => {
    cy.interceptAPIRequest({
      alias: 'getDashboardDetails',
      method: Method.GET,
      path: getDashboardEndpoint('1'),
      response: { ...dashboardDetails, own_role }
    });
  });
};

const checkElement = ({ isExpanded, content }: CheckElement) => {
  if (!isExpanded) {
    cy.contains(content, { timeout: 120000 });
    return;
  }

  cy.findByRole('dialog').as('modal');

  cy.get('@modal').contains(content, { timeout: 120000 });
};

const takeSnapshot = ({ widgetName, titleSnapshot }: TakeSnapshot) => {
  if (equals(widgetName, 'centreon-widget-webpage')) {
    return;
  }
  cy.makeSnapshot(titleSnapshot);
};

const waitWidgetData = ({ widgetName, isExpanded }: WaitWidgetData) => {
  const suffix = 'centreon-widget-';
  const fixturePath = `Dashboards/Dashboard/ExpandReduce/${widgetName.replace(suffix, '')}`;

  if (equals(widgetName, 'centreon-widget-webpage')) {
    return;
  }

  if (equals(widgetName, 'centreon-widget-statuschart')) {
    cy.waitForRequest(`@${widgetName}Services`);
    cy.waitForRequest(`@${widgetName}Hosts`);

    cy.fixture(`${fixturePath}Services`).then((data) => {
      checkElement({ content: data.total, isExpanded });
    });

    cy.fixture(`${fixturePath}Hosts`).then((data) => {
      checkElement({ content: data.total, isExpanded });
    });

    return;
  }

  if (equals(widgetName, 'centreon-widget-graph')) {
    cy.waitForRequest(`@${widgetName}`);
    cy.fixture(fixturePath).then(({ metrics }) => {
      checkElement({ content: metrics[0].metric, isExpanded });
    });
    return;
  }

  if (equals(widgetName, 'centreon-widget-topbottom')) {
    cy.waitForRequest(`@${widgetName}`);
    cy.fixture(fixturePath).then(({ resources }) => {
      checkElement({
        content: `${resources[0].parent_name}_${resources[0].name}`,
        isExpanded
      });
    });
    return;
  }

  cy.waitForRequest(`@${widgetName}`);

  cy.fixture(fixturePath).then(({ result }) => {
    checkElement({ content: result[0].name, isExpanded });
  });
};

const initializeAndMount = ({
  ownRole = DashboardRole.editor,
  globalRole = DashboardGlobalRole.administrator,
  canCreateDashboard = true,
  canViewDashboard = true,
  canAdministrateDashboard = true,
  isBlocked = false,
  detailsWithData = false,
  customDetailsPath,
  store = initializeWidgets()
}: InitializeAndMountProps): {
  blockNavigation;
  proceedNavigation;
  store: ReturnType<typeof createStore>;
} => {
  cy.cssDisableMotion();

  store.set(userAtom, {
    alias: 'admin',
    dashboard: {
      createDashboards: canCreateDashboard,
      globalUserRole: globalRole,
      manageAllDashboards: canAdministrateDashboard,
      viewDashboards: canViewDashboard
    },
    isExportButtonEnabled: true,
    locale: 'en',
    name: 'admin',
    timezone: 'Europe/Paris',
    use_deprecated_pages: false,
    user_interface_density: ListingVariant.compact
  });
  store.set(refreshIntervalAtom, 15);
  store.set(additionalResourcesAtom, [
    {
      baseEndpoint: '/ba',
      label: 'BA',
      resourceType: 'business-activity'
    }
  ]);
  store.set(isEditingAtom, false);

  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  cy.viewport('macbook-13');

  interceptDetailsDashboard({
    own_role: ownRole,
    path:
      customDetailsPath ??
      `Dashboards/Dashboard/${detailsWithData ? 'detailsWithData' : 'details'}.json`
  });

  cy.interceptAPIRequest({
    alias: 'updateDashboard',
    method: Method.POST,
    path: getDashboardEndpoint('1'),
    response: {
      id: 1
    },
    statusCode: 201
  });

  cy.fixture('Dashboards/dashboards.json').then((dashboards) => {
    cy.interceptAPIRequest({
      alias: 'getDashboards',
      method: Method.GET,
      path: `${dashboardsEndpoint}?**`,
      response: dashboards
    });
  });

  cy.fixture('Dashboards/contacts.json').then((response) => {
    cy.interceptAPIRequest({
      alias: 'getContacts',
      method: Method.GET,
      path: `./api/latest${dashboardsContactsEndpoint}?**`,
      response
    });
  });

  cy.interceptAPIRequest({
    alias: 'putShares',
    method: Method.PUT,
    path: `./api/latest${dashboardSharesEndpoint(1)}`,
    statusCode: 204
  });

  cy.interceptAPIRequest({
    alias: 'addFavorite',
    method: Method.POST,
    path: `./api/latest${dashboardsFavoriteEndpoint}`
  });

  const proceedNavigation = cy.stub();
  const blockNavigation = cy.stub();

  cy.stub(routerParams, 'useParams').returns({ dashboardId: '1' });
  cy.stub(saveBlockerHooks, 'useBlocker').returns({
    proceed: proceedNavigation,
    reset: blockNavigation,
    state: isBlocked ? 'blocked' : 'unblocked'
  });

  cy.stub(window, 'IntersectionObserver').callsFake((callback) => ({
    disconnect: () => null,
    observe: (el) => callback([{ isIntersecting: true, target: el }]),
    unobserve: () => null
  }));

  cy.mount({
    Component: (
      <div style={{ height: '90vh' }}>
        <TestQueryProvider>
          <BrowserRouter>
            <SnackbarProvider>
              <Provider store={store}>
                <Dashboard />
              </Provider>
            </SnackbarProvider>
          </BrowserRouter>
        </TestQueryProvider>
      </div>
    )
  });

  return {
    blockNavigation,
    proceedNavigation,
    store
  };
};

const initializeDashboardWithWebpageWidgets = ({
  ownRole = DashboardRole.editor,
  globalRole = DashboardGlobalRole.administrator,
  canCreateDashboard = true,
  canViewDashboard = true,
  canAdministrateDashboard = true
}: InitializeAndMountProps): void => {
  const store = initializeWidgets();

  store.set(userAtom, {
    alias: 'admin',
    dashboard: {
      createDashboards: canCreateDashboard,
      globalUserRole: globalRole,
      manageAllDashboards: canAdministrateDashboard,
      viewDashboards: canViewDashboard
    },
    isExportButtonEnabled: true,
    locale: 'en',
    name: 'admin',
    timezone: 'Europe/Paris',
    use_deprecated_pages: false,
    user_interface_density: ListingVariant.compact
  });
  store.set(refreshIntervalAtom, 15);
  store.set(additionalResourcesAtom, [
    {
      baseEndpoint: '/ba',
      label: 'BA',
      resourceType: 'business-activity'
    }
  ]);

  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  cy.viewport('macbook-13');

  cy.fixture('Dashboards/Dashboard/detailsWithWebPageWidget.json').then(
    (dashboardDetails) => {
      cy.interceptAPIRequest({
        alias: 'getDashboardDetails',
        method: Method.GET,
        path: getDashboardEndpoint('1'),
        response: {
          ...dashboardDetails,
          own_role: ownRole
        }
      });
    }
  );

  cy.fixture('Dashboards/dashboards.json').then((dashboards) => {
    cy.interceptAPIRequest({
      alias: 'getDashboards',
      method: Method.GET,
      path: `${dashboardsEndpoint}?**`,
      response: dashboards
    });
  });

  cy.fixture('Dashboards/contacts.json').then((response) => {
    cy.interceptAPIRequest({
      alias: 'getContacts',
      method: Method.GET,
      path: `./api/latest${dashboardsContactsEndpoint}?**`,
      response
    });
  });

  const proceedNavigation = cy.stub();
  const blockNavigation = cy.stub();

  cy.stub(routerParams, 'useParams').returns({ dashboardId: '1' });
  cy.stub(saveBlockerHooks, 'useBlocker').returns({
    proceed: proceedNavigation,
    reset: blockNavigation,
    state: 'unblocked'
  });

  cy.mount({
    Component: (
      <TestQueryProvider>
        <BrowserRouter>
          <SnackbarProvider>
            <Provider store={store}>
              <Dashboard />
            </Provider>
          </SnackbarProvider>
        </BrowserRouter>
      </TestQueryProvider>
    )
  });
};

const runFavoriteManagementFromDetails = ({ action, customDetailsPath }) => {
  initializeAndMount({ customDetailsPath });

  cy.waitForRequest('@getDashboardDetails');

  const path = equals(action, FavoriteAction.delete)
    ? 'Dashboards/Dashboard/details.json'
    : 'Dashboards/favorites/details.json';

  const aliasRequestAction = equals(FavoriteAction.add, action)
    ? '@addFavorite'
    : '@removeFavorite';

  interceptDetailsDashboard({ path });

  cy.findByRole('button', { name: 'FavoriteIconButton' }).as('favoriteIcon');
  manageAFavorite({
    action,
    buttonAlias: '@favoriteIcon',
    requestsToWait: [aliasRequestAction, '@getDashboardDetails']
  });
};

const initializeMultiWidgetDashboard = (): {
  store: ReturnType<typeof createStore>;
} => {
  const store = createStore();
  store.set(federatedWidgetsAtom, federatedWidgets);
  store.set(federatedWidgetsPropertiesAtom, federatedWidgetsProperties);
  store.set(platformVersionsAtom, version);

  cy.fixture('Dashboards/Dashboard/ExpandReduce/graph.json').then((data) => {
    cy.interceptAPIRequest({
      alias: 'centreon-widget-graph',
      method: Method.GET,
      path: './api/latest/monitoring/dashboard/metrics/performances/data?**',
      response: data
    });
  });

  cy.fixture('Dashboards/Dashboard/ExpandReduce/topbottom.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-topbottom',
        method: Method.GET,
        path: './api/latest/monitoring/dashboard/metrics/top?**',
        response: data
      });
    }
  );

  cy.fixture('Dashboards/Dashboard/ExpandReduce/resourcestable.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-resourcestable',
        method: Method.GET,
        path: './api/latest/monitoring/resources?**',
        response: data
      });
    }
  );

  cy.fixture('Dashboards/Dashboard/ExpandReduce/statuschartServices.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-statuschartServices',
        method: Method.GET,
        path: './api/latest/monitoring/services/status?**',
        response: data
      });
    }
  );

  cy.fixture('Dashboards/Dashboard/ExpandReduce/statuschartHosts.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-statuschartHosts',
        method: Method.GET,
        path: './api/latest/monitoring/hosts/status?**',
        response: data
      });
    }
  );

  cy.fixture('Dashboards/Dashboard/ExpandReduce/statusgrid.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-statusgrid',
        method: Method.GET,
        path: './api/latest/monitoring/resources?**',
        response: data
      });
    }
  );

  cy.fixture('Dashboards/Dashboard/ExpandReduce/groupmonitoring.json').then(
    (data) => {
      cy.interceptAPIRequest({
        alias: 'centreon-widget-groupmonitoring',
        method: Method.GET,
        path: './api/latest/monitoring/hostgroups?**',
        response: data
      });
    }
  );

  cy.viewport(1280, 590);

  initializeAndMount({
    ...editorRoles,
    customDetailsPath: 'Dashboards/Dashboard/ExpandReduce/details.json',
    store
  });

  cy.waitForRequest('@getDashboardDetails');

  return { store };
};

// A test ending in edition mode leaves `edit=true` in the URL: the next test,
// or a retry, would start in edition mode.
beforeEach(() => {
  const url = new URL(window.location.href);
  url.searchParams.delete('edit');
  window.history.replaceState(window.history.state, '', url);
});

describe('Dashboard', () => {
  describe('Header', () => {
    it('opens the quick access to the other dashboards from the start of the header', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByTestId('quickaccess').as('quickAccess').should('be.visible');
      cy.findByLabelText('page header title').then(([title]) => {
        cy.get('@quickAccess').then(([quickAccess]) => {
          expect(quickAccess.getBoundingClientRect().right).to.be.lessThan(
            title.getBoundingClientRect().left
          );
        });
      });

      cy.get('@quickAccess').click();

      cy.findByTestId('quickaccess-elements')
        .contains('My Dashboard 2')
        .should('be.visible');
      cy.findByRole('button', { name: labelDashboards }).should('be.visible');
      cy.findByRole('button', { name: labelCreateADashboard }).should(
        'be.visible'
      );
    });

    it('has header buttons of the same height', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByTestId('share').then(([share]) => {
        const { height } = share.getBoundingClientRect();

        cy.findByTestId('quickaccess').then(([quickAccess]) => {
          expect(quickAccess.getBoundingClientRect().height).to.equal(height);
        });
        cy.findByLabelText('FavoriteIconButton')
          .parentsUntil('[data-testid="header-actions"]')
          .last()
          .then(([favorite]) => {
            expect(favorite.getBoundingClientRect().height).to.equal(height);
          });
      });
    });

    it('offers fullscreen, but neither sharing nor settings, to a viewer', () => {
      initializeAndMount(viewerRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEnterFullscreen).should('be.visible');
      cy.findByTestId('share').should('not.exist');
      cy.findByTestId('dashboard-settings').should('not.exist');
    });

    it('saves the name changed in the header along with the widgets', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByLabelText(labelSave).should('be.disabled');

      cy.findByTestId('dashboard-name-edit').click();
      cy.findByLabelText(labelName).type('{selectall}Renamed{enter}');
      cy.findByLabelText(labelSave).click();

      cy.waitForRequest('@updateDashboard').then(({ request }) => {
        const formData = new URLSearchParams(request.body);

        expect(formData.get('name')).to.equal('Renamed');
        expect(formData.has('description')).to.equal(false);
      });
    });

    it('forgets the name changed in the header when the edition is cancelled', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByTestId('dashboard-name-edit').click();
      cy.findByLabelText(labelName).type('{selectall}Renamed{enter}');
      cy.findByLabelText(labelCancel).click();

      cy.findByLabelText('page header title').should(
        'have.text',
        'My Dashboard'
      );
    });
  });

  describe('Roles', () => {
    it('has access to the dashboard edition features when the user has the editor role', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.contains(labelEditDashboard).should('be.visible');

      cy.contains('Widget text').should('be.visible');
      cy.contains('Generic text').should('be.visible');
    });

    it('does not have access to the dashboard edition features when the user has the viewer role and the global viewer role', () => {
      initializeAndMount(viewerRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.contains(labelEditDashboard).should('not.exist');
    });

    it('does not have access to the dashboard edition features when the user has the viewer role and the global creator role', () => {
      initializeAndMount(viewerCreatorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.contains(labelEditDashboard).should('not.exist');
    });

    it('has access to the dashboard edition features when the user has the viewer role and the global administrator role', () => {
      initializeAndMount(viewerAdministratorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.contains(labelEditDashboard).should('be.visible');
    });
  });

  describe('Expand-Reduce', () => {
    beforeEach(() => {
      initializeMultiWidgetDashboard();
    });
    it('expands-reduces the widget when the corresponding button is clicked', () => {
      federatedWidgets.forEach((widget) => {
        const widgetName = widget.moduleName;

        cy.findByLabelText(widgetName)
          .parentsUntil('[data-can-move="false"]')
          .last()
          .as('header')
          .scrollIntoView();
        waitWidgetData({ isExpanded: false, widgetName });
        cy.get('@header').findByLabelText(labelMoreActions).click();

        takeSnapshot({
          titleSnapshot: `${widgetName} with expand option`,
          widgetName: widgetName
        });

        cy.findByRole('menuitem', { name: labelExpand }).click();
        cy.findByRole('dialog').as('modal');
        cy.get('@modal').should('be.visible');

        waitWidgetData({ isExpanded: true, widgetName });
        takeSnapshot({
          titleSnapshot: `${widgetName} in mode expanded`,
          widgetName: widgetName
        });

        cy.get('@modal').findByLabelText(labelReduce).click();
        waitWidgetData({ isExpanded: false, widgetName });
      });
    });
  });

  describe('Widget interactions in view mode', () => {
    it('keeps the dashboard in view mode when a widget selector is used', () => {
      const { store } = initializeMultiWidgetDashboard();

      cy.findByLabelText(labelViewByHost).click();

      cy.contains(labelEditDashboard).should('be.visible');
      cy.findByLabelText(labelSave).should('not.exist');
      cy.url().should('not.include', 'edit=true');

      cy.wrap(null).then(() => {
        expect(store.get(isEditingAtom)).to.equal(false);

        const resourcesTablePanel = store
          .get(dashboardAtom)
          .layout.find(({ name }) =>
            equals(name, 'centreon-widget-resourcestable')
          );

        expect(resourcesTablePanel?.options?.displayType).to.equal('host');
      });

      cy.makeSnapshot();
    });

    it('discards widget interactions made in view mode when the edition mode is activated', () => {
      const { store } = initializeMultiWidgetDashboard();

      cy.findByLabelText(labelViewByHost).click();

      cy.findByLabelText(labelEditDashboard).click();

      cy.wrap(null).then(() => {
        expect(store.get(isEditingAtom)).to.equal(true);

        const resourcesTablePanel = store
          .get(dashboardAtom)
          .layout.find(({ name }) =>
            equals(name, 'centreon-widget-resourcestable')
          );

        expect(resourcesTablePanel?.options?.displayType).to.equal(undefined);
      });

      cy.findByLabelText(labelCancel).click();

      cy.contains(labelEditDashboard).should('be.visible');
    });
  });

  describe('Add widget', () => {
    it('adds a widget when a widget type is selected and the submission button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByLabelText(labelAddAWidget).click();

      cy.findByLabelText(labelWidgetType).click();
      cy.contains('Generic input (example)').click();

      cy.findByLabelText(labelTitle).type('Generic input');
      cy.findAllByLabelText('Generic text')
        .eq(1)
        .type('Text for the new widget');

      cy.findAllByLabelText(labelSave).eq(1).click();

      cy.contains('Text for the new widget').should('be.visible');

      cy.findAllByLabelText(labelSave).eq(0).click();
    });

    it('adds a widget according to its custom default size when a widget type is selected and the submission button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByLabelText(labelAddAWidget).click();

      cy.findByLabelText(labelWidgetType).click();

      cy.contains('Generic input (example)').click();

      cy.findByLabelText(labelTitle).type('Generic input');
      cy.findAllByLabelText('Generic text')
        .eq(1)
        .type('Text for the new widget');

      cy.findAllByLabelText(labelSave).eq(1).click();

      cy.get('.react-grid-item')
        .eq(3)
        .should('have.css', 'transform', 'matrix(1, 0, 0, 1, 12, 240)');
      cy.get('.react-grid-item').eq(3).should('have.css', 'width', '598px');

      cy.get('.react-grid-item').eq(3).should('have.css', 'height', '444px');
      cy.findAllByLabelText(labelSave).eq(0).click();
    });
  });

  describe('Edit widget', () => {
    it('edits a widget when the corresponding button is clicked and the widget type is changed the edit button is clicked', () => {
      const { store } = initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.contains(labelEditWidget).click();

      cy.findByLabelText(labelTitle).type(' updated', { force: true });
      cy.get('[data-testid="RichTextEditor"]').eq(1).type('Description');

      cy.url().should('include', 'edit=true');

      cy.findAllByLabelText(labelSave).eq(1).click();

      cy.contains(labelEditWidget).should('not.exist');
      cy.contains('Widget text updated')
        .should('be.visible')
        .then(() => {
          const dashboard = store.get(dashboardAtom);

          assert.equal(dashboard.layout.length, 3);
          assert.equal(
            dashboard.layout[0].options?.description?.content,
            '{"root":{"children":[{"children":[{"detail":0,"format":0,"mode":"normal","style":"","text":"Description","type":"text","version":1}],"direction":"ltr","format":"","indent":0,"type":"paragraph","version":1,"textFormat":0,"textStyle":""}],"direction":"ltr","format":"","indent":0,"type":"root","version":1}}'
          );
          assert.equal(dashboard.layout[0].name, 'centreon-widget-text');
        });

      cy.makeSnapshot();

      cy.findAllByLabelText(labelSave).eq(0).click();
    });

    it('resizes the widget to its minimum size when the handle is dragged', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();

      cy.get('[data-can-move="true"]')
        .eq(0)
        .parent()
        .should('have.css', 'height')
        .and('equal', '216px');

      cy.get('[class*="react-resizable-handle-se"]')
        .eq(0)
        .realMouseDown()
        .realMouseMove(-70, -70)
        .realMouseMove(-70, -70)
        .realMouseUp();

      cy.get('[data-can-move="true"]')
        .eq(0)
        .parent()
        .should('have.css', 'height');

      cy.findAllByLabelText(labelSave).eq(0).click();
    });
  });

  describe('Duplicate', () => {
    it('duplicates the widget when the corresponding button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.findByLabelText(labelDuplicate).click();

      cy.findAllByText('Widget text').should('have.length', 2);
      cy.get('body').click();
      cy.findAllByLabelText(labelSave).eq(0).click();
    });
  });

  describe('Delete widget', () => {
    it('deletes a widget when the corresponding button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.contains(labelDeleteWidget).click();

      cy.contains('The Widget text widget will be permanently deleted.').should(
        'be.visible'
      );

      cy.findByLabelText(labelDelete).click();

      cy.contains(labelAddAWidget).should('be.visible');

      cy.makeSnapshot();

      cy.findByTestId('save_dashboard').click({ force: true });
    });

    it('does not display the name of the widget when the corresponding button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findAllByLabelText(labelMoreActions).eq(2).click();
      cy.contains(labelDeleteWidget).click();

      cy.contains('The widget will be permanently deleted.').should(
        'be.visible'
      );

      cy.makeSnapshot();

      cy.findByTestId('cancel').click();
      cy.contains('The widget will be permanently deleted.').should(
        'not.exist'
      );
      cy.get('body').click();
      cy.findByTestId('cancel_dashboard').click();
    });
  });

  describe('Dashboard global properties', () => {
    it('displays the dashboard global properties form when the corresponding button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByTestId('dashboard-settings').click();

      cy.contains(labelGlobalRefreshInterval).should('be.visible');
      cy.contains(labelManualRefreshOnly).should('be.visible');

      cy.findByLabelText(labelInterval).should('have.value', '15');

      cy.makeSnapshot();
    });

    it('edits the dashboards when the refresh type and refresh are updated and the save button is clicked', () => {
      initializeAndMount(editorRoles);

      cy.waitForRequest('@getDashboardDetails');

      cy.findByLabelText(labelEditDashboard).click();
      cy.findByTestId('dashboard-settings').click();

      cy.contains(labelGlobalRefreshInterval).should('be.visible');
      cy.contains(labelManualRefreshOnly).should('be.visible');

      cy.findByLabelText(labelInterval).type('15');
      cy.contains(labelManualRefreshOnly).click();
      cy.findByLabelText(labelUpdate).click();

      cy.waitForRequest('@updateDashboard').then(({ request }) => {
        expect(request.body).to.deep.equal({
          description: 'my description',
          name: 'My Dashboard',
          'refresh[interval]': '1515',
          'refresh[type]': 'manual'
        });
      });

      cy.contains(labelDashboardUpdated).should('be.visible');

      cy.makeSnapshot();
    });
  });

  it('displays the title and the description in the panel', () => {
    initializeAndMount(editorRoles);

    cy.waitForRequest('@getDashboardDetails');

    cy.contains('Generic text').should('be.visible');
    cy.contains('Description').should('be.visible');
  });

  it('cancels the dashboard edition when the cancel button is clicked and the dashboard is edited', () => {
    initializeAndMount(editorRoles);

    cy.waitForRequest('@getDashboardDetails');

    cy.contains(labelEditDashboard).click();

    cy.findAllByLabelText(labelMoreActions).eq(0).trigger('click');
    cy.contains(labelDeleteWidget).click();
    cy.findByLabelText(labelDelete).click();

    cy.findByLabelText(labelCancel).click();

    cy.contains('Widget text').should('be.visible');
    cy.contains('Generic text').should('be.visible');
  });

  it('sends a shares update request when the shares are update and the corresponding button is clicked', () => {
    initializeAndMount(editorRoles);

    cy.findAllByTestId('share').eq(0).click();

    cy.findByLabelText(labelAddAContact).click();

    cy.waitForRequest('@getContacts');

    cy.contains(/^User$/)
      .parent()
      .click();

    cy.findByTestId('add').click();

    cy.contains(labelSave).click();

    cy.waitForRequest('@putShares');

    cy.contains(labelSharesSaved).should('be.visible');

    cy.makeSnapshot();
  });

  it('saves an empty dashbord when widgets are removed and the save button is clicked', () => {
    initializeAndMount(editorRoles);

    cy.findAllByLabelText(labelMoreActions).eq(0).click();
    cy.contains(labelDeleteWidget).click();
    cy.findByLabelText(labelDelete).click();
    cy.findAllByLabelText(labelMoreActions).eq(0).click();
    cy.contains(labelDeleteWidget).click();
    cy.findByLabelText(labelDelete).click();
    cy.findByLabelText(labelMoreActions).click();
    cy.contains(labelDeleteWidget).click();
    cy.findByLabelText(labelDelete).click();
    cy.findByLabelText(labelSave).click();

    cy.waitForRequest('@updateDashboard').then(({ request }) => {
      expect(request.body['panels[]']).equal('');
      expect(request.body['thumbnail[directory]']).equal('dashboards');
      expect(request.body['thumbnail[name]']).equal('dashboard-1.png');
    });

    cy.contains(labelYourDashboardHasBeenSaved).should('be.visible');

    cy.makeSnapshot();
  });

  describe('Route blocking', () => {
    it('saves changes when a dashboard is being edited, a dashboard is updated, the user goes to another page and the corresponding button is clicked', () => {
      const { store } = initializeAndMount({
        ...editorRoles
      });

      cy.contains(labelEditDashboard).click();

      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.findByLabelText(labelDuplicate).click();

      cy.then(() => {
        store.set(isRedirectionBlockedAtom, true);
      });

      cy.contains(labelDoYouWantToSaveChanges).should('be.visible');
      cy.contains(labelIfYouClickOnDiscard).should('be.visible');

      cy.findByTestId('confirm').click();

      cy.waitForRequest('@updateDashboard').then(({ request }) => {
        const formData = new URLSearchParams(request.body);

        const formDataObj = {};
        formData.forEach((value, key) => {
          formDataObj[key] = value;
        });

        expect(formDataObj).to.include({
          'thumbnail[directory]': 'dashboards',
          'thumbnail[name]': 'dashboard-1.png'
        });
      });

      cy.makeSnapshot();
    });

    it('does not save changes when a dashboard is being edited, a dashboard is updated, the user goes to another page and the corresponding button is clicked', () => {
      const { store, proceedNavigation } = initializeAndMount({
        ...editorRoles
      });

      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.findByLabelText(labelDuplicate).click();

      cy.then(() => {
        store.set(isRedirectionBlockedAtom, true);
      });

      cy.findByTestId('cancel')
        .click()
        .then(() => {
          expect(proceedNavigation).to.have.been.calledWith();
        });

      cy.makeSnapshot();
    });

    it('blocks the redirection when a dashboard is being edited, a dashboard is updated, the user goes to another page and the close button is clicked', () => {
      const { store, blockNavigation } = initializeAndMount({
        ...editorRoles
      });

      cy.findAllByLabelText(labelMoreActions).eq(0).click();
      cy.findByLabelText(labelDuplicate).click();

      cy.then(() => {
        store.set(isRedirectionBlockedAtom, true);
      });

      cy.findByLabelText('close')
        .click()
        .then(() => {
          expect(blockNavigation).to.have.been.calledWith();
        });
    });
  });

  describe('Dataset', () => {
    it('displays header link to Resources Status when the widget has resources compatible with Resource Status', () => {
      initializeAndMount({
        ...editorRoles,
        detailsWithData: true
      });

      cy.findAllByTestId('See more on the Resources Status page')
        .eq(0)
        .should(
          'have.attr',
          'href',
          '/monitoring/resources?filter=%7B%22criterias%22%3A%5B%7B%22name%22%3A%22resource_types%22%2C%22value%22%3A%5B%5D%7D%2C%7B%22name%22%3A%22statuses%22%2C%22value%22%3A%5B%5D%7D%2C%7B%22name%22%3A%22states%22%2C%22value%22%3A%5B%5D%7D%2C%7B%22name%22%3A%22parent_name%22%2C%22value%22%3A%5B%7B%22id%22%3A%22%5C%5CbMy%20host%5C%5Cb%22%2C%22name%22%3A%22My%20host%22%7D%5D%7D%2C%7B%22name%22%3A%22search%22%2C%22value%22%3A%22%22%7D%5D%7D&fromTopCounter=true'
        );
    });

    it('displays header link to Resources Status when the widget has resources compatible with Resource Status and the widget is single metric', () => {
      initializeAndMount({
        ...editorRoles,
        detailsWithData: true
      });

      cy.findAllByTestId('See more on the Resources Status page')
        .eq(2)
        .should(
          'have.attr',
          'href',
          '/monitoring/resources?details=%7B%22id%22%3Anull%2C%22resourcesDetailsEndpoint%22%3A%22%2Fapi%2Flatest%2Fmonitoring%2Fresources%2Fhosts%2Fundefined%2Fservices%2Fundefined%22%2C%22selectedTimePeriodId%22%3A%22last_24_h%22%2C%22tab%22%3A%22graph%22%2C%22tabParameters%22%3A%7B%7D%7D&filter=%7B%22criterias%22%3A%5B%7B%22name%22%3A%22resource_types%22%2C%22value%22%3A%5B%7B%22id%22%3A%22service%22%2C%22name%22%3A%22Service%22%7D%5D%7D%2C%7B%22name%22%3A%22h.name%22%2C%22value%22%3A%5B%7B%22id%22%3A%22%5C%5CbCentreon-Server%5C%5Cb%22%2C%22name%22%3A%22Centreon-Server%22%7D%5D%7D%2C%7B%22name%22%3A%22name%22%2C%22value%22%3A%5B%7B%22id%22%3A%22%5C%5CbPing%5C%5Cb%22%2C%22name%22%3A%22Ping%22%7D%5D%7D%2C%7B%22name%22%3A%22search%22%2C%22value%22%3A%22%22%7D%5D%7D&fromTopCounter=true'
        );
    });

    it('displays header link to Business activity when the widget has only business activities', () => {
      initializeAndMount({
        ...editorRoles,
        detailsWithData: true
      });

      cy.findAllByTestId('See more on the Business Activity page')
        .eq(0)
        .should('have.attr', 'href', '/monitoring/bam/bas/1');
      cy.makeSnapshot();
    });
  });

  describe('Web Page widget', () => {
    beforeEach(() => initializeDashboardWithWebpageWidgets({}));

    it('renders Web Page widgets', () => {
      cy.findAllByTestId('Webpage Display').should('have.length', 2);
    });

    it('renders iframes with correct source URL', () => {
      cy.findAllByTestId('Webpage Display').should('have.length', 2);
      cy.findAllByTestId('Webpage Display')
        .eq(0)
        .should('have.attr', 'src', 'https://docs.centreon.com/fr/');
      cy.findAllByTestId('Webpage Display')
        .eq(1)
        .should('have.attr', 'src', 'https://react.dev/');
    });

    it('displays widget refresh buttons', () => {
      cy.findAllByTestId('Webpage Display').should('have.length', 2);

      cy.findAllByTestId('UpdateIcon').should('have.length', 2);
    });
  });

  describe('Managment favorite dashboards', () => {
    it('add a dashboard to favorites when clicking on the corresponding icon in the details view', () => {
      runFavoriteManagementFromDetails({
        action: FavoriteAction.add,
        customDetailsPath: 'Dashboards/Dashboard/details.json'
      });
      // Only the icon: the toast, tooltip and widgets vary between runs
      cy.get('@favoriteIcon').matchImageSnapshot();
    });

    it('remove a dashboard from favorites when clicking on the corresponding icon in the details view', () => {
      interceptDashboardsFavoriteDelete(1);
      runFavoriteManagementFromDetails({
        action: FavoriteAction.delete,
        customDetailsPath: 'Dashboards/favorites/details.json'
      });
      cy.get('@favoriteIcon').matchImageSnapshot();
    });

    it('disable favorite icon button on click', () => {
      initializeAndMount({
        customDetailsPath: 'Dashboards/Dashboard/details.json'
      });

      cy.waitForRequest('@getDashboardDetails');

      interceptDetailsDashboard({ path: 'Dashboards/favorites/details.json' });

      cy.findByRole('button', { name: 'FavoriteIconButton' }).as(
        'favoriteIcon'
      );
      cy.get('@favoriteIcon').dblclick();
      cy.get('@favoriteIcon').should('be.disabled');

      const labelSuccess = labelDashboardAddedToFavorites;

      const updatedTitle = labelRemoveFromFavorites;

      cy.waitForRequest('@addFavorite');

      cy.waitForRequest('@getDashboardDetails');

      cy.get('@favoriteIcon').should('be.enabled');

      cy.findByText(labelSuccess).should('be.visible');

      cy.get('@favoriteIcon').trigger('mouseover');

      cy.findByText(updatedTitle).should('be.visible');
    });
  });
});

describe('Dashboard with complex layout', () => {
  it('displays a new widget in the correct position when a widget is added', () => {
    const store = initializeWidgets();

    store.set(userAtom, {
      alias: 'admin',
      dashboard: {
        createDashboards: true,
        globalUserRole: DashboardGlobalRole.administrator,
        manageAllDashboards: true,
        viewDashboards: true
      },
      isExportButtonEnabled: true,
      locale: 'en',
      name: 'admin',
      timezone: 'Europe/Paris',
      use_deprecated_pages: false,
      user_interface_density: ListingVariant.compact
    });

    const proceedNavigation = cy.stub();
    const blockNavigation = cy.stub();

    cy.stub(routerParams, 'useParams').returns({ dashboardId: '1' });
    cy.stub(saveBlockerHooks, 'useBlocker').returns({
      proceed: proceedNavigation,
      reset: blockNavigation,
      state: 'unblocked'
    });

    i18next.use(initReactI18next).init({
      lng: 'en',
      resources: {}
    });

    cy.viewport('macbook-13');

    cy.fixture('Dashboards/Dashboard/complexLayout.json').then(
      (dashboardDetails) => {
        cy.interceptAPIRequest({
          alias: 'getDashboardDetails',
          method: Method.GET,
          path: getDashboardEndpoint('1'),
          response: dashboardDetails
        });
      }
    );

    cy.mount({
      Component: (
        <div style={{ height: '90vh' }}>
          <TestQueryProvider>
            <BrowserRouter>
              <SnackbarProvider>
                <Provider store={store}>
                  <Dashboard />
                </Provider>
              </SnackbarProvider>
            </BrowserRouter>
          </TestQueryProvider>
        </div>
      )
    });

    cy.waitForRequest('@getDashboardDetails');

    cy.findByLabelText(labelEditDashboard).click();
    cy.findByLabelText(labelAddAWidget).click();
    cy.findByLabelText(labelWidgetType).click();
    cy.contains('Allows you to add free text').click();
    cy.findAllByLabelText(labelSave).eq(1).click();

    cy.get('.react-grid-item')
      .eq(3)
      .should('have.css', 'transform', 'matrix(1, 0, 0, 1, 12, 240)');
  });

  describe('View mode', () => {
    it('displays the widget form in editor mode when the user has editor role and the user is not editing the dashboard', () => {
      initializeAndMount(editorRoles);

      cy.findAllByLabelText(labelMoreActions).eq(0).click();

      cy.findByLabelText(labelEditWidget).click();

      cy.findByLabelText(labelWidgetType).should('be.enabled');

      cy.findByLabelText('close').click();

      cy.findByLabelText(labelWidgetType).should('exist');

      cy.makeSnapshot();
    });

    it('displays the widget form in view mode when the user has viewer role', () => {
      initializeAndMount(viewerRoles);

      cy.findAllByLabelText(labelMoreActions).eq(0).click();

      cy.findByLabelText(labelViewProperties).click();

      cy.findByLabelText(labelWidgetType).should('be.disabled');
      cy.findByLabelText(labelCancel).should('not.exist');
      cy.findByLabelText(labelSave).should('not.exist');
      cy.contains(labelYourRightsOnlyAllowToView).should('be.visible');
      cy.contains(labelPleaseContactYourAdministrator).should('be.visible');

      cy.makeSnapshot();

      cy.findByLabelText('close').click();
    });
  });
});
