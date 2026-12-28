import { SnackbarProvider } from '@centreon/ui';
import { defaultLimitPerPageAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import {
  getRequestCalls,
  interceptAPIRequest,
  Method,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { act, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { atom, createStore, Provider, useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import { ResourceType } from '../models';
import ConfigurationBase from '.';
import {
  columns,
  filtersConfiguration,
  filtersInitialValues,
  getEndpoints,
  getListingResponse,
  groups,
  inputs,
  resourceDecoderListDecoder
} from './Specs/utils';

const listings = {
  [ResourceType.Host]: 'host',
  [ResourceType.HostGroup]: 'host_group'
} as const;

type Listings = keyof typeof listings;

// `null` while another page is open.
const typeAtom = atom<Listings | null>(ResourceType.Host);
const filtersAtom = atom<object>(filtersInitialValues);
const selectedColumnIdsAtom = atom<Array<string>>(['name', 'alias', 'actions']);
const isWelcomePageDisplayedAtom = atom(false);

const actions = { delete: () => true, edit: true, viewDetails: true };
const apis = Object.fromEntries(
  Object.entries(listings).map(([type, resource]) => [
    type,
    {
      adapter: (data: unknown) => data,
      decoders: { getAll: resourceDecoderListDecoder },
      endpoints: getEndpoints(resource)
    }
  ])
);
const defaultSelectedColumnIds = ['name', 'alias', 'actions'];

// None of the optional parts: no nested rows, no toolbar action, no panel.
const Listing = (): ReactElement => {
  const type = useAtomValue(typeAtom);

  if (!type) {
    return <div />;
  }

  return (
    <ConfigurationBase
      key={type}
      {...({
        actions,
        api: apis[type],
        columns,
        columnsAtomKey: 'columns',
        defaultSelectedColumnIds,
        filtersAtom,
        filtersAtomKey: 'filters',
        filtersConfiguration,
        filtersInitialValues,
        form: {
          defaultValues: { alias: '', coordinates: '', name: '' },
          groups,
          inputs
        },
        isWelcomePageDisplayedAtom,
        labels: {
          title: type,
          welcomePage: { actions: { create: 'Add' }, title: 'Welcome' }
        },
        resourceType: type,
        selectedColumnIdsAtom
      } as unknown as Parameters<typeof ConfigurationBase>[0])}
    />
  );
};

const initialize = (): ((type: Listings | null) => void) => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  window.history.pushState({}, '', window.location.pathname);
  window.localStorage.clear();

  Object.values(listings).forEach((resource) => {
    interceptAPIRequest({
      alias: `getAll_${resource}`,
      method: Method.GET,
      path: `**${getEndpoints(resource).getAll}?**`,
      response: {
        ...getListingResponse(resource),
        meta: { limit: 10, page: 1, total: 30 }
      }
    });
  });

  const store = createStore();

  store.set(defaultLimitPerPageAtom, 10);

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div className="h-screen">
              <Listing />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );

  return (type) => act(() => store.set(typeAtom, type));
};

const getLastPage = (resource: string): string | null | undefined =>
  getRequestCalls(`getAll_${resource}`)
    .at(-1)
    ?.request.url.searchParams.get('page');

describe('Configuration base', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays a plain listing without the optional parts', async () => {
    initialize();

    await waitForRequest('@getAll_host');

    expect(await screen.findByText('host 0')).toBeVisible();
    expect(screen.getByTestId('add-resource')).toBeVisible();
    expect(screen.queryByTestId('Expand 0')).not.toBeInTheDocument();
    expect(
      screen.queryByTestId('display-installation-command-modal')
    ).not.toBeInTheDocument();
  });

  it('opens each listing on its first page', async () => {
    const showListing = initialize();

    await screen.findByText('host 0');
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() => expect(getLastPage('host')).toBe('2'));

    showListing(ResourceType.HostGroup);
    await screen.findByText('host_group 0');

    expect(getLastPage('host_group')).toBe('1');
  });

  it('keeps the page of a listing left for a page without listing', async () => {
    const showListing = initialize();

    await screen.findByText('host 0');
    await userEvent.click(screen.getByRole('button', { name: 'Next page' }));
    await waitFor(() => expect(getLastPage('host')).toBe('2'));

    showListing(null);
    await waitFor(() => expect(screen.queryByText('host 0')).toBeNull());
    showListing(ResourceType.Host);
    await screen.findByText('host 0');

    expect(getLastPage('host')).toBe('2');
  });
});
