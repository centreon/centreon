import {
  TestQueryProvider,
  useFullscreen as useAppFullscreen
} from '@centreon/ui';

import { rs } from '@rstest/core';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter } from 'react-router';

import { dashboardsEndpoint } from '../../../api/endpoints';
import { DashboardsQuickAccessMenu } from '../../../components/DashboardLibrary/DashboardsQuickAccess/DashboardsQuickAccessMenu';
import { dashboardAtom } from '../atoms';
import PanelMoreActionsButton from '../Layout/Panel/PanelMoreActionsButton';
import type { Panel } from '../models';
import { labelMoreActions, labelViewProperties } from '../translatedLabels';
import { useFullscreen } from './useFullscreen';

const labelToggle = 'Toggle fullscreen';
const labelAppToggle = 'Toggle app fullscreen';

// The Fullscreen API is shared by the whole browser and needs a real user
// gesture: it is faked, with the same contract.
let fullscreenElement: Element | null = null;

const changeFullscreenElement = (element: Element | null): Promise<void> => {
  fullscreenElement = element;
  document.dispatchEvent(new Event('fullscreenchange'));

  return Promise.resolve();
};

const fakeFullscreenApi = (): void => {
  fullscreenElement = null;
  rs.spyOn(Document.prototype, 'fullscreenElement', 'get').mockImplementation(
    () => fullscreenElement
  );
  rs.spyOn(Document.prototype, 'fullscreenEnabled', 'get').mockReturnValue(
    true
  );
  rs.spyOn(Element.prototype, 'requestFullscreen').mockImplementation(function (
    this: Element
  ) {
    return changeFullscreenElement(this);
  });
  rs.spyOn(Document.prototype, 'exitFullscreen').mockImplementation(() =>
    changeFullscreenElement(null)
  );
};

// Enters fullscreen as the F key of the app does.
const AppFullscreenButton = (): JSX.Element => {
  const { toggleFullscreen } = useAppFullscreen();

  return (
    <button onClick={() => toggleFullscreen(document.body)} type="button">
      {labelAppToggle}
    </button>
  );
};

const Header = (): JSX.Element => {
  const { isFullscreen, toggleFullscreen } = useFullscreen();

  return (
    <div data-fullscreen={isFullscreen} data-testid="header">
      <button onClick={toggleFullscreen} type="button">
        {labelToggle}
      </button>
      <DashboardsQuickAccessMenu />
      <PanelMoreActionsButton id="a" setRefreshCount={rs.fn()} />
    </div>
  );
};

const initialize = (): { unmount: () => void } => {
  fakeFullscreenApi();
  interceptAPIRequest({
    alias: 'getDashboards',
    method: Method.GET,
    path: `${dashboardsEndpoint}?**`,
    response: {
      meta: { limit: 20, page: 1, total: 1 },
      result: [
        {
          created_at: '2023-12-19T23:31:04+00:00',
          created_by: { id: 2, name: 'Tom' },
          description: null,
          id: 2,
          is_favorite: false,
          name: 'Other dashboard',
          own_role: 'viewer',
          shares: { contact_groups: [], contacts: [] },
          thumbnail: null,
          updated_at: '2023-12-19T23:31:13+00:00',
          updated_by: { id: 2, name: 'Tom' }
        }
      ]
    }
  });

  const store = createStore();
  store.set(dashboardAtom, {
    layout: [
      {
        h: 3,
        i: 'a',
        name: 'centreon-widget-graph',
        options: { name: 'Widget' },
        panelConfiguration: { path: '/widgets/graph' },
        w: 6,
        x: 0,
        y: 0
      } as unknown as Panel
    ]
  });

  return render(
    <TestQueryProvider>
      <Provider store={store}>
        <MemoryRouter>
          <AppFullscreenButton />
          <Header />
        </MemoryRouter>
      </Provider>
    </TestQueryProvider>
  );
};

const expectFullscreen = (isFullscreen: boolean): Promise<void> =>
  waitFor(() =>
    expect(screen.getByTestId('header')).toHaveAttribute(
      'data-fullscreen',
      `${isFullscreen}`
    )
  );

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

describe('Dashboard fullscreen', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  afterEach(() => {
    rs.restoreAllMocks();
  });

  it('puts the whole document in fullscreen, then leaves it', async () => {
    initialize();

    await userEvent.click(screen.getByText(labelToggle));

    await expectFullscreen(true);
    expect(document.fullscreenElement).toBe(document.body);

    await userEvent.click(screen.getByText(labelToggle));

    await expectFullscreen(false);
    expect(document.fullscreenElement).toBeNull();
  });

  it('keeps the menus visible in fullscreen', async () => {
    initialize();

    await userEvent.click(screen.getByText(labelToggle));
    await expectFullscreen(true);

    await userEvent.click(screen.getByTestId('quickaccess'));
    const quickAccess = await screen.findByText('Other dashboard');

    expect(quickAccess).toBeVisible();
    expect(document.fullscreenElement?.contains(quickAccess)).toBe(true);

    await userEvent.keyboard('{Escape}');
    await userEvent.click(screen.getByLabelText(labelMoreActions));
    const viewProperties = await screen.findByRole('menuitem', {
      name: labelViewProperties
    });

    expect(viewProperties).toBeVisible();
    expect(document.fullscreenElement?.contains(viewProperties)).toBe(true);
  });

  it('follows a fullscreen left with the Escape key', async () => {
    initialize();

    await userEvent.click(screen.getByText(labelToggle));
    await expectFullscreen(true);

    await act(() => changeFullscreenElement(null));

    await expectFullscreen(false);
  });

  it('leaves the fullscreen it entered when the dashboard is left', async () => {
    const { unmount } = initialize();

    await userEvent.click(screen.getByText(labelToggle));
    await expectFullscreen(true);

    unmount();

    expect(document.fullscreenElement).toBeNull();
  });

  it('keeps a fullscreen it did not enter when the dashboard is left', async () => {
    const { unmount } = initialize();

    // Entered elsewhere in the app, with the F key for instance.
    await userEvent.click(screen.getByText(labelAppToggle));
    await expectFullscreen(true);

    unmount();

    expect(document.fullscreenElement).toBe(document.body);
  });

  it('keeps a fullscreen entered with the F key after its own was left with Escape', async () => {
    const { unmount } = initialize();

    await userEvent.click(screen.getByText(labelToggle));
    await expectFullscreen(true);
    await act(() => changeFullscreenElement(null));
    await expectFullscreen(false);

    await userEvent.click(screen.getByText(labelAppToggle));
    await expectFullscreen(true);

    unmount();

    expect(document.fullscreenElement).toBe(document.body);
  });
});
