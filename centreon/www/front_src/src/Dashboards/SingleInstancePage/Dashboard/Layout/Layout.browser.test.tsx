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

import { federatedWidgetsPropertiesAtom } from '../../../../federatedModules/atoms';
import { widgetFormInitialDataAtom } from '../AddEditWidget/atoms';
import {
  dashboardAtom,
  hasEditPermissionAtom,
  isEditingAtom,
  widgetToDeleteAtom
} from '../atoms';
import type { Panel } from '../models';
import {
  labelDeleteWidget,
  labelDuplicate,
  labelEditWidget,
  labelMoreActions,
  labelRefresh,
  labelViewProperties
} from '../translatedLabels';
import PanelsLayout from './Layout';

const labelExpand = 'Expand';
const labelReduce = 'Reduce';
const labelSeeMoreOnResourcesStatus = 'See more on the Resources Status page';
const title = 'Widget';
const url = 'https://docs.centreon.com/';
const path = '/widgets/text';

interface InitializeProps {
  basename?: string;
  canEdit?: boolean;
  hasResources?: boolean;
  isEditing?: boolean;
  isPublic?: boolean;
  name?: string;
  queryState?: 'none' | 'fetched' | 'fetching';
  widgetTitle?: string;
}

const initialize = ({
  basename = '',
  canEdit = false,
  hasResources = false,
  isEditing = false,
  isPublic = false,
  name = 'centreon-widget-text',
  queryState = 'fetched',
  widgetTitle = title
}: InitializeProps = {}) => {
  const panels = [
    {
      data: hasResources
        ? {
            resources: [
              { resources: [{ id: 1, name: 'Host' }], resourceType: 'host' }
            ]
          }
        : {},
      h: 3,
      i: '1',
      name,
      options: { name: widgetTitle, url },
      panelConfiguration: { path },
      w: 6,
      x: 0,
      y: 0
    }
  ] as unknown as Array<Panel>;

  const store = createStore();
  store.set(dashboardAtom, { layout: panels });
  store.set(hasEditPermissionAtom, canEdit);
  store.set(isEditingAtom, isEditing);
  store.set(federatedWidgetsPropertiesAtom, [
    { canExpand: true, moduleName: name, options: {}, title: name }
  ] as never);

  const queryClient = new QueryClient();
  const queryKey = [`${path}_1`, 'data'];

  if (equals(queryState, 'fetched')) {
    queryClient.setQueryData(queryKey, {});
  }

  if (equals(queryState, 'fetching')) {
    queryClient.prefetchQuery({
      queryFn: () => new Promise(() => undefined),
      queryKey
    });
  }

  const setRefreshCount = rs.fn();

  render(
    <QueryClientProvider client={queryClient}>
      <Provider store={store}>
        <MemoryRouter
          basename={basename}
          initialEntries={[`${basename}/home/dashboards/library/1`]}
        >
          <PanelsLayout
            canEdit={canEdit}
            dashboardId={1}
            displayMoreActions={!isPublic}
            isEditing={isEditing}
            isStatic={!isEditing}
            panels={panels}
            setRefreshCount={isPublic ? undefined : setRefreshCount}
          />
        </MemoryRouter>
      </Provider>
    </QueryClientProvider>
  );

  return { setRefreshCount, store };
};

beforeAll(() => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
});

describe('Dashboard panels on a public page', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('only offers to expand the widget', async () => {
    initialize({ hasResources: true, isPublic: true });

    expect(await screen.findByLabelText(labelExpand)).toBeInTheDocument();
    expect(screen.getAllByRole('button')).toHaveLength(1);
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });

  it('displays no time since the last refresh', async () => {
    initialize({ isPublic: true });

    expect(await screen.findByText(title)).toBeInTheDocument();
    expect(screen.queryByText('0s')).not.toBeInTheDocument();
  });
});

describe('Dashboard panels while viewing', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the time since the last refresh of the widget data', async () => {
    initialize();

    expect(await screen.findByText('0s')).toBeVisible();
  });

  it('has no menu, even for a user who can edit', async () => {
    initialize({ canEdit: true });

    expect(await screen.findByLabelText(labelExpand)).toBeInTheDocument();
    expect(screen.queryByLabelText(labelMoreActions)).not.toBeInTheDocument();
  });

  it('opens the widget properties for a viewer, without entering edition', async () => {
    const { store } = initialize();

    await userEvent.click(await screen.findByLabelText(labelViewProperties));

    expect(store.get(widgetFormInitialDataAtom)?.id).toBe('1');
    expect(store.get(isEditingAtom)).toBe(false);
  });

  it('leaves the widget properties to the edition for a user who can edit', async () => {
    initialize({ canEdit: true });

    expect(await screen.findByLabelText(labelRefresh)).toBeInTheDocument();
    expect(
      screen.queryByLabelText(labelViewProperties)
    ).not.toBeInTheDocument();
  });

  it('refreshes the widget', async () => {
    const { setRefreshCount } = initialize();

    await userEvent.click(await screen.findByLabelText(labelRefresh));

    expect(setRefreshCount).toHaveBeenCalledWith('1');
  });

  it('offers no refresh for a widget that fetches nothing', async () => {
    initialize({ queryState: 'none' });

    expect(await screen.findByLabelText(labelExpand)).toBeInTheDocument();
    expect(screen.queryByLabelText(labelRefresh)).not.toBeInTheDocument();
  });

  it('disables the refresh while the widget is fetching', async () => {
    initialize({ queryState: 'fetching' });

    expect(await screen.findByLabelText(labelRefresh)).toBeDisabled();
  });

  it('reloads the page of a web page widget', async () => {
    const { setRefreshCount, store } = initialize({
      name: 'centreon-widget-webpage',
      queryState: 'none'
    });
    const urls: Array<string> = [];
    store.sub(dashboardAtom, () => {
      urls.push(store.get(dashboardAtom).layout[0].options?.url as string);
    });

    await userEvent.click(await screen.findByLabelText(labelRefresh));

    // The iframe source changes, then gets back to the page.
    await waitFor(() => expect(urls).toEqual([`${url} `, url]));
    expect(setRefreshCount).not.toHaveBeenCalled();
  });

  it('opens Resources Status from the title, under the base path of the app', async () => {
    initialize({ basename: '/centreon', hasResources: true });

    const link = await screen.findByRole('link', { name: title });

    expect(link.getAttribute('href')).toMatch(
      /^\/centreon\/monitoring\/resources\?/
    );
    expect(link).toHaveAttribute('target', '_blank');
  });

  it('opens Resources Status from an icon when the widget has no title', async () => {
    initialize({ hasResources: true, widgetTitle: '' });

    const link = await screen.findByRole('link', {
      name: labelSeeMoreOnResourcesStatus
    });

    expect(link.getAttribute('href')).toMatch(/^\/monitoring\/resources\?/);
  });

  it('expands, then reduces the widget', async () => {
    initialize();

    await userEvent.click(await screen.findByLabelText(labelExpand));
    await userEvent.click(await screen.findByLabelText(labelReduce));

    expect(await screen.findByLabelText(labelExpand)).toBeInTheDocument();
  });
});

describe('Dashboard panels while editing', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('only has the edition actions', async () => {
    initialize({ canEdit: true, hasResources: true, isEditing: true });

    await userEvent.click(await screen.findByLabelText(labelMoreActions));

    expect(
      screen.getAllByRole('menuitem').map(({ textContent }) => textContent)
    ).toEqual([labelEditWidget, labelDuplicate, labelDeleteWidget]);
    expect(screen.queryByLabelText(labelRefresh)).not.toBeInTheDocument();
    expect(screen.queryByLabelText(labelExpand)).not.toBeInTheDocument();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
    expect(screen.queryByText('0s')).not.toBeInTheDocument();
  });

  it('edits, duplicates and deletes the widget from its menu', async () => {
    const { store } = initialize({ canEdit: true, isEditing: true });
    const choose = async (name: string): Promise<void> => {
      await userEvent.click(await screen.findByLabelText(labelMoreActions));
      await userEvent.click(screen.getByRole('menuitem', { name }));
      await waitFor(() =>
        expect(screen.queryByRole('menuitem')).not.toBeInTheDocument()
      );
    };

    await choose(labelEditWidget);
    expect(store.get(widgetFormInitialDataAtom)?.id).toBe('1');

    await choose(labelDeleteWidget);
    expect(store.get(widgetToDeleteAtom)).toEqual({ id: '1', name: title });

    await choose(labelDuplicate);
    expect(store.get(dashboardAtom).layout).toHaveLength(2);
  });
});
