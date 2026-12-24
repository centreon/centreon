import { rs } from '@rstest/core';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@test-setup/render';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { equals } from 'ramda';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter } from 'react-router';

import {
  dashboardAtom,
  hasEditPermissionAtom,
  isEditingAtom
} from '../../atoms';
import type { Panel } from '../../models';
import {
  labelDuplicate,
  labelEditWidget,
  labelMoreActions,
  labelRefresh,
  labelViewProperties
} from '../../translatedLabels';
import PanelMoreActionsButton from './PanelMoreActionsButton';

const labelSeeMoreOnResourcesStatus = 'See more on the Resources Status page';
const linkToResourceStatus = '/monitoring/resources?filter=host';
const url = 'https://docs.centreon.com/';
const path = '/widgets/graph';
const widgetQueryKey = [`${path}_a`, 'metrics'];

interface InitializeProps {
  basename?: string;
  canEdit?: boolean;
  changeViewMode?: () => void;
  link?: string;
  name?: string;
  queryState?: 'none' | 'fetched' | 'fetching';
  setRefreshCount?: (id: string) => void;
}

const initialize = ({
  basename,
  canEdit = false,
  changeViewMode,
  link,
  name = 'centreon-widget-graph',
  queryState = 'fetched',
  setRefreshCount
}: InitializeProps): ReturnType<typeof createStore> => {
  const store = createStore();
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: Infinity, retry: false } }
  });

  if (equals(queryState, 'fetched')) {
    queryClient.setQueryData(widgetQueryKey, {});
  }

  if (equals(queryState, 'fetching')) {
    queryClient.prefetchQuery({
      queryFn: () => new Promise(() => undefined),
      queryKey: widgetQueryKey
    });
  }

  store.set(hasEditPermissionAtom, canEdit);
  store.set(dashboardAtom, {
    layout: [
      {
        h: 3,
        i: 'a',
        name,
        options: { name: 'Widget', url },
        panelConfiguration: { path: '/widgets/graph' },
        w: 6,
        x: 0,
        y: 0
      } as unknown as Panel
    ]
  });

  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter
        basename={basename}
        initialEntries={[`${basename ?? ''}/home/dashboards/library/1`]}
      >
        <Provider store={store}>
          <PanelMoreActionsButton
            changeViewMode={changeViewMode}
            id="a"
            linkToResourceStatus={link}
            name={name}
            path={path}
            setRefreshCount={setRefreshCount}
          />
        </Provider>
      </MemoryRouter>
    </QueryClientProvider>
  );

  return store;
};

const openMenu = async (): Promise<void> => {
  await userEvent.click(screen.getByLabelText(labelMoreActions));
};

const menuItemNames = (): Array<string> =>
  screen.getAllByRole('menuitem').map(({ textContent }) => textContent ?? '');

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

describe('Widget more actions', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('refreshes the widget from the Refresh entry, first in the menu', async () => {
    const setRefreshCount = rs.fn();
    initialize({ setRefreshCount });

    await openMenu();

    expect(menuItemNames()).toEqual([labelRefresh, labelViewProperties]);

    await userEvent.click(screen.getByRole('menuitem', { name: labelRefresh }));

    expect(setRefreshCount).toHaveBeenCalledWith('a');
    await waitFor(() =>
      expect(screen.queryByRole('menuitem')).not.toBeInTheDocument()
    );
  });

  it('does not offer Refresh for a widget that fetches nothing', async () => {
    initialize({
      name: 'centreon-widget-generictext',
      queryState: 'none',
      setRefreshCount: rs.fn()
    });

    await openMenu();

    expect(menuItemNames()).toEqual([labelViewProperties]);
  });

  it('disables Refresh while the widget is fetching', async () => {
    initialize({ queryState: 'fetching', setRefreshCount: rs.fn() });

    await openMenu();

    const refresh = screen.getByRole('menuitem', { name: labelRefresh });

    expect(refresh).toHaveAttribute('aria-disabled', 'true');
    expect(getComputedStyle(refresh).pointerEvents).toBe('none');
  });

  it('lists the Refresh entry before the edition entries when the user can edit', async () => {
    initialize({ canEdit: true, setRefreshCount: rs.fn() });

    await openMenu();

    expect(menuItemNames().slice(0, 3)).toEqual([
      labelRefresh,
      labelEditWidget,
      labelDuplicate
    ]);
  });

  it('keeps the dashboard out of edition when a viewer opens the widget properties', async () => {
    const store = initialize({ setRefreshCount: rs.fn() });

    await openMenu();
    await userEvent.click(
      screen.getByRole('menuitem', { name: labelViewProperties })
    );

    await waitFor(() =>
      expect(screen.queryByRole('menuitem')).not.toBeInTheDocument()
    );
    expect(store.get(isEditingAtom)).toBe(false);
  });

  it('opens Resources Status in a new tab from the menu when the widget has a link', async () => {
    const open = rs.spyOn(window, 'open').mockImplementation(() => null);
    const changeViewMode = rs.fn();
    initialize({ changeViewMode, link: linkToResourceStatus });

    await openMenu();
    await userEvent.click(
      screen.getByRole('menuitem', { name: labelSeeMoreOnResourcesStatus })
    );

    expect(changeViewMode).toHaveBeenCalled();
    expect(open).toHaveBeenCalledWith(
      linkToResourceStatus,
      '_blank',
      'noopener,noreferrer'
    );
  });

  it('opens Resources Status under the base path of the app', async () => {
    const open = rs.spyOn(window, 'open').mockImplementation(() => null);
    initialize({ basename: '/centreon', link: linkToResourceStatus });

    await openMenu();
    await userEvent.click(
      screen.getByRole('menuitem', { name: labelSeeMoreOnResourcesStatus })
    );

    expect(open).toHaveBeenCalledWith(
      `/centreon${linkToResourceStatus}`,
      '_blank',
      'noopener,noreferrer'
    );
  });

  [
    'https://example.com/',
    'mailto:admin@example.com',
    '//example.com/',
    '/\\example.com/'
  ].forEach((link) => {
    it(`does not offer a link outside the app: ${link}`, async () => {
      const open = rs.spyOn(window, 'open').mockImplementation(() => null);
      initialize({ link });

      await openMenu();

      expect(
        screen.queryByRole('menuitem', {
          name: labelSeeMoreOnResourcesStatus
        })
      ).not.toBeInTheDocument();
      expect(open).not.toHaveBeenCalled();
    });
  });

  it('does not offer Resources Status when the widget has no link', async () => {
    initialize({});

    await openMenu();

    expect(
      screen.queryByRole('menuitem', { name: labelSeeMoreOnResourcesStatus })
    ).not.toBeInTheDocument();
  });

  it('reloads the page of a web page widget from the Refresh entry', async () => {
    const setRefreshCount = rs.fn();
    const store = initialize({
      name: 'centreon-widget-webpage',
      queryState: 'none',
      setRefreshCount
    });
    const urls: Array<string> = [];
    store.sub(dashboardAtom, () => {
      urls.push(store.get(dashboardAtom).layout[0].options?.url as string);
    });

    await openMenu();
    await userEvent.click(screen.getByRole('menuitem', { name: labelRefresh }));

    // The iframe source changes, then gets back to the page.
    await waitFor(() => expect(urls).toEqual([`${url} `, url]));
    expect(setRefreshCount).not.toHaveBeenCalled();
  });
});
