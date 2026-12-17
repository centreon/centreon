import { TestQueryProvider } from '@centreon/ui';
import {
  federatedModulesAtom,
  platformFeaturesAtom
} from '@centreon/ui-context';

import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import type { ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter, Route, Routes } from 'react-router';

import type { FederatedModule } from '../../../federatedModules/models';
import navigationAtom from '../../../Navigation/navigationAtoms';
import { dashboardsEndpoint } from '../../api/endpoints';
import { labelCreateADashboard, labelPlaylists } from '../../translatedLabels';
import { DashboardsQuickAccessMenu } from '../DashboardLibrary/DashboardsQuickAccess/DashboardsQuickAccessMenu';
import PlaylistsButton from './PlaylistsButton';
import {
  playlistsLicenseEndpoint,
  playlistsRoute
} from './usePlaylistsNavigation';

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
  allowedPage?: string;
  isLicenseValid?: boolean;
  modules?: Array<FederatedModule>;
}

const initialize = ({
  component,
  featureFlags = {},
  allowedPage = '/home/dashboards',
  isLicenseValid = true,
  modules = [playlistsModule()]
}: InitializeProps): void => {
  interceptAPIRequest({
    alias: 'getLicense',
    method: Method.GET,
    path: playlistsLicenseEndpoint,
    response: { success: isLicenseValid }
  });

  const store = createStore();

  store.set(federatedModulesAtom, modules);
  store.set(platformFeaturesAtom, {
    featureFlags,
    isCloudPlatform: false
  });
  store.set(navigationAtom, {
    result: [{ is_react: true, label: 'Page', url: allowedPage }],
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

describe('Dashboards library playlists button', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('opens the playlists when the playlists page is available', async () => {
    initialize({ component: <PlaylistsButton /> });

    const button = await screen.findByRole('button', { name: labelPlaylists });

    // The licence of the extension serving the page is checked.
    expect(
      getRequestCalls('getLicense')[0].request.url.searchParams.get(
        'productName'
      )
    ).toBe('epp');

    // Framed like the dashboard header buttons.
    expect(button.getBoundingClientRect().height).toBe(32);
    expect(getComputedStyle(button).borderTopColor).toBe('rgb(227, 227, 227)');

    await userEvent.click(button);

    expect(await screen.findByText('Playlists page')).toBeVisible();
  });

  it('is hidden when no installed module serves the playlists page', () => {
    initialize({ component: <PlaylistsButton />, modules: [] });

    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
    expect(getRequestCalls('getLicense')).toHaveLength(0);
  });

  it('is hidden when the licence of the playlists extension is not valid', async () => {
    initialize({ component: <PlaylistsButton />, isLicenseValid: false });

    await waitForRequest('@getLicense');

    // The response applied, the button would have shown by now.
    await new Promise((resolve) => setTimeout(resolve, 100));

    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
  });

  it('is hidden when the feature flag of the playlists page is off', () => {
    initialize({
      component: <PlaylistsButton />,
      featureFlags: { playlists: false },
      modules: [playlistsModule('playlists')]
    });

    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
  });

  it('is displayed when the feature flag of the playlists page is on', async () => {
    initialize({
      component: <PlaylistsButton />,
      featureFlags: { playlists: true },
      modules: [playlistsModule('playlists')]
    });

    expect(
      await screen.findByRole('button', { name: labelPlaylists })
    ).toBeVisible();
  });

  it('is hidden when only a page whose path starts the same is allowed', () => {
    initialize({
      allowedPage: '/home/dashboard',
      component: <PlaylistsButton />
    });

    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
  });

  it('is hidden when the user is not allowed to see the playlists page', () => {
    initialize({
      allowedPage: '/monitoring/resources',
      component: <PlaylistsButton />
    });

    expect(
      screen.queryByRole('button', { name: labelPlaylists })
    ).not.toBeInTheDocument();
  });
});

describe('Dashboards quick access', () => {
  beforeEach(() => {
    expect.hasAssertions();
    interceptAPIRequest({
      alias: 'getDashboards',
      method: Method.GET,
      path: `${dashboardsEndpoint}?**`,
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
