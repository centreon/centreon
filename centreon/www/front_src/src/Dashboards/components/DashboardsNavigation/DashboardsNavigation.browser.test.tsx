import { TestQueryProvider } from '@centreon/ui';
import {
  federatedModulesAtom,
  platformFeaturesAtom
} from '@centreon/ui-context';

import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter, Route, Routes } from 'react-router';

import type { FederatedModule } from '../../../federatedModules/models';
import navigationAtom from '../../../Navigation/navigationAtoms';
import { dashboardsEndpoint } from '../../api/endpoints';
import {
  labelCreateADashboard,
  labelDashboards,
  labelPlaylists
} from '../../translatedLabels';
import { DashboardsQuickAccessMenu } from '../DashboardLibrary/DashboardsQuickAccess/DashboardsQuickAccessMenu';
import DashboardsTitle from './DashboardsTitle';
import { playlistsRoute } from './usePlaylistsNavigation';

const libraryRoute = '/home/dashboards/library';

const playlistsModule = (featureFlag?: string): FederatedModule => ({
  federatedComponentsConfiguration: [],
  federatedPages: [
    { component: './pages/playlists', featureFlag, route: playlistsRoute }
  ],
  moduleFederationName: 'itEditionExtensions',
  moduleName: 'centreon-it-edition-extensions',
  remoteEntry: 'remoteEntry.js'
});

interface InitializeProps {
  component: ReactElement;
  featureFlags?: Record<string, boolean>;
  isAllowed?: boolean;
  modules?: Array<FederatedModule>;
}

const initialize = ({
  component,
  featureFlags = {},
  isAllowed = true,
  modules = [playlistsModule()]
}: InitializeProps): void => {
  const store = createStore();

  store.set(federatedModulesAtom, modules);
  store.set(platformFeaturesAtom, {
    featureFlags,
    isCloudPlatform: false
  });
  store.set(navigationAtom, {
    result: isAllowed
      ? [{ is_react: true, label: 'Dashboards', url: '/home/dashboards' }]
      : [{ is_react: true, label: 'Resources', url: '/monitoring/resources' }],
    status: true
  });

  render(
    <TestQueryProvider>
      <Provider store={store}>
        <MemoryRouter initialEntries={[libraryRoute]}>
          <Routes>
            <Route element={component} path={libraryRoute} />
            <Route element={<p>Playlists page</p>} path={playlistsRoute} />
          </Routes>
        </MemoryRouter>
      </Provider>
    </TestQueryProvider>
  );
};

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

describe('Dashboards library title', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the dashboards and playlists tabs when the playlists page is available', async () => {
    initialize({ component: <DashboardsTitle /> });

    const tabs = screen.getByRole('tablist', { name: 'page header title' });

    expect(
      within(tabs).getByRole('tab', { name: labelDashboards })
    ).toHaveAttribute('aria-selected', 'true');
    expect(
      within(tabs).getByRole('tab', { name: labelPlaylists })
    ).toHaveAttribute('aria-selected', 'false');

    await userEvent.click(
      within(tabs).getByRole('tab', { name: labelPlaylists })
    );

    expect(await screen.findByText('Playlists page')).toBeVisible();
  });

  it('displays the plain title when no installed module serves the playlists page', () => {
    initialize({ component: <DashboardsTitle />, modules: [] });

    expect(screen.getByLabelText('page header title')).toHaveTextContent(
      /^Dashboards$/
    );
    expect(screen.queryByRole('tab')).not.toBeInTheDocument();
  });

  it('displays the plain title when the feature flag of the playlists page is off', () => {
    initialize({
      component: <DashboardsTitle />,
      featureFlags: { playlists: false },
      modules: [playlistsModule('playlists')]
    });

    expect(screen.queryByRole('tab')).not.toBeInTheDocument();
  });

  it('displays the tabs when the feature flag of the playlists page is on', () => {
    initialize({
      component: <DashboardsTitle />,
      featureFlags: { playlists: true },
      modules: [playlistsModule('playlists')]
    });

    expect(screen.getAllByRole('tab')).toHaveLength(2);
  });

  it('displays the plain title when the user is not allowed to see the playlists page', () => {
    initialize({ component: <DashboardsTitle />, isAllowed: false });

    expect(screen.queryByRole('tab')).not.toBeInTheDocument();
  });
});

describe('Dashboards quick access', () => {
  beforeEach(() => {
    expect.hasAssertions();
    interceptAPIRequest({
      alias: 'getDashboards',
      method: Method.GET,
      path: `**${dashboardsEndpoint}?**`,
      response: {
        meta: { limit: 20, page: 1, search: {}, sort_by: {}, total: 1 },
        result: []
      }
    });
  });

  it('goes to the playlists from the quick access menu when the playlists page is available', async () => {
    initialize({ component: <DashboardsQuickAccessMenu /> });

    await userEvent.click(screen.getByTestId('quickaccess'));
    await userEvent.click(
      await screen.findByRole('button', { name: labelPlaylists })
    );

    expect(await screen.findByText('Playlists page')).toBeVisible();
  });

  it('does not offer the playlists in the quick access menu when the playlists page is not available', async () => {
    initialize({ component: <DashboardsQuickAccessMenu />, modules: [] });

    await userEvent.click(screen.getByTestId('quickaccess'));

    expect(
      await screen.findByRole('button', { name: labelCreateADashboard })
    ).toBeVisible();
    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
  });
});
