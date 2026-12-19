import { Method, SnackbarProvider } from '@centreon/ui';
import { type User, userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter } from 'react-router';

import { metricsEndpoint } from '../../api/endpoints';
import { displayAtom } from '../../atoms';
import type { GraphDisplay } from '../../Display/models';
import { hostGraphsPath, isSameName } from '../../deepLink';
import {
  interceptSeriesAndStatus,
  listedServices,
  type Service,
  toMetricMembers
} from '../../Specs/utils';
import HostGraphsPage from '..';

interface Props {
  /** Awaited before a page of the metrics listing is answered, to hold it. */
  beforeListing?: (request: {
    hostIds: Array<number>;
    page: number;
  }) => Promise<void> | undefined;
  /** The display of the explorer, which the host graphs do not follow. */
  display?: GraphDisplay;
  /** The services of another host answering to the same name, as the database compares names. */
  homonymServices?: Array<Service>;
  /** Pages of the metrics listing that answer a 500 the first time they are asked for. */
  failingPages?: Array<number>;
  failingMetricIds?: Array<number>;
  failingServiceIds?: Array<number>;
  /** Pages of the metrics listing answered with loginPage and a 200, as a proxy asking to log in would. */
  loginPages?: Array<number>;
  missingMetricIds?: Array<number>;
  /** The most metrics the API puts in a page, whatever the page asks for. */
  pageSize?: number;
  /** The query string of the link the page is opened with. */
  search: string;
  /** The services the API lists for the host; none for a host the user may not see. */
  services?: Array<Service>;
  /** The time zone of the user, UTC by default. */
  timezone?: string;
  /** A total past the metrics listed, as for a host with more metrics than the page lists. */
  totalItems?: number;
}

export const metricsFailureMessage = 'The metric catalog could not be read';

/** The page a proxy may answer an API request with, when its session expired. */
export const loginPage =
  '<!DOCTYPE html><html><body><form>Sign in to continue</form></body></html>';

/** loginPage as a proxy answers it: a 200, which useFetchQuery fails to decode. */
export const loginPageResponse = (): Response =>
  new HttpResponse(loginPage, {
    headers: { 'Content-Type': 'text/html' },
    status: 200
  });

/** The id of the host of `homonymServices`, named as the host of the tests. */
export const homonymHostId = 13;

/** Where the tests run: the page moves the URL, it is put back after each test. */
const runnerPath = window.location.pathname;

export const restoreLocation = (): void => {
  window.history.replaceState({}, '', runnerPath);
};

const initialize = ({
  beforeListing,
  display,
  homonymServices = [],
  failingPages = [],
  failingMetricIds,
  failingServiceIds,
  loginPages = [],
  missingMetricIds,
  pageSize = 100,
  search,
  services = listedServices,
  timezone = 'UTC',
  totalItems
}: Props): RenderResult & {
  queryClient: QueryClient;
  store: ReturnType<typeof createStore>;
} => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });
  // the page is opened on its own route, as the router serves it
  window.history.replaceState({}, '', `${hostGraphsPath}${search}`);

  const store = createStore();
  store.set(userAtom, {
    alias: 'admin',
    locale: 'en',
    name: 'admin',
    timezone
  } as unknown as User);
  if (display) {
    store.set(displayAtom, display);
  }

  const pagesLeftToFail = new Set(failingPages);
  interceptRequest(
    Method.GET,
    `**${metricsEndpoint}?**`,
    async ({ request }) => {
      const { searchParams } = request.url;
      const page = Number(searchParams.get('page'));
      const hostIds = searchParams.getAll('host_id[in][]').map(Number);
      await beforeListing?.({ hostIds, page });
      if (loginPages.includes(page)) {
        return loginPageResponse();
      }
      if (pagesLeftToFail.has(page)) {
        pagesLeftToFail.delete(page);

        return HttpResponse.json(
          { code: 500, message: metricsFailureMessage },
          { status: 500 }
        );
      }
      const names = searchParams.getAll('resource[in][]');
      // filtered as the API filters on the host: by its id, or by its name
      const members = [
        ...toMetricMembers(services),
        ...toMetricMembers(homonymServices, homonymHostId)
      ].filter(
        ({ host_id, host_name }) =>
          (hostIds.length === 0 || hostIds.includes(host_id as number)) &&
          (names.length === 0 ||
            names.some((name) => isSameName(name, host_name as string)))
      );

      return HttpResponse.json({
        member: members.slice((page - 1) * pageSize, page * pageSize),
        totalItems: totalItems ?? members.length
      });
    },
    'getHostMetrics'
  );
  interceptSeriesAndStatus({
    failingMetricIds,
    failingServiceIds,
    missingMetricIds,
    services: [...services, ...homonymServices]
  });

  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return {
    ...render(
      <Provider store={store}>
        <QueryClientProvider client={queryClient}>
          <SnackbarProvider>
            <BrowserRouter>
              <div className="h-screen">
                <HostGraphsPage />
              </div>
            </BrowserRouter>
          </SnackbarProvider>
        </QueryClientProvider>
      </Provider>
    ),
    queryClient,
    store
  };
};

export default initialize;
