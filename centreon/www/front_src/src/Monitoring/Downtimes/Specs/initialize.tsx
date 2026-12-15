import { SnackbarProvider } from '@centreon/ui';
import {
  type Acl,
  aclAtom,
  type Downtime as DowntimeDefaults,
  downtimeAtom,
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import {
  createBrowserRouter,
  type DataRouter,
  Route,
  RouterProvider,
  Routes,
  useLocation
} from 'react-router';

import Downtimes from '..';
import {
  downtimeHostGroupsEndpoint,
  downtimeHostsEndpoint,
  downtimePollersEndpoint,
  downtimeServiceGroupsEndpoint,
  downtimeServicesEndpoint,
  downtimesEndpoint,
  getDowntimeEndpoint
} from '../api/endpoints';
import { filtersAtom, selectedColumnIdsAtom } from '../atoms';
import type { Filters } from '../models';
import {
  defaultFilters,
  filtersStorageKey,
  selectedColumnsStorageKey
} from '../utils';
import {
  downtimesResponse,
  emptyDowntimesResponse,
  hostChoicesResponse,
  hostGroupChoicesResponse,
  pollerChoicesResponse,
  resolvedHostResponse,
  resolvedServiceResponse,
  serviceChoicesResponse,
  serviceGroupChoicesResponse
} from './utils';

interface Props {
  // The add refused with this status, answered with `addMessage`.
  addFailsWith?: 403 | 422;
  // What a refused add answers.
  addMessage?: string;
  // The add gets no answer.
  addNetworkFails?: boolean;
  // The user's alias, which the default comment names.
  alias?: string;
  // The downtimes whose cancellation the API refuses, with the status.
  cancelFails?: Record<number, 403 | 409 | 503>;
  // The downtimes out of the user's sight, whose cancellation the API
  // answers 404.
  cancelGone?: Array<number>;
  // The downtimes whose cancellation gets no answer.
  cancelNetworkFails?: Array<number>;
  canScheduleHosts?: boolean;
  canScheduleServices?: boolean;
  // The page in read and write mode.
  canWrite?: boolean;
  // The platform's downtime defaults.
  defaults?: Partial<DowntimeDefaults>;
  isEmpty?: boolean;
  // The listing answers an error.
  listFails?: boolean;
  // What the listing answers, if not the usual downtimes.
  listResponse?: object;
  // The rights arrive after the page shows, as on a full page load.
  permissionsArriveLater?: boolean;
  // The query string the page opens on.
  search?: string;
  // How long an answer stays fresh, as the application's query client keeps
  // it: none by default.
  staleTime?: number;
  // The columns chosen, in the order they were chosen.
  selectedColumns?: Array<string>;
  // The filters a previous visit left.
  storedFilters?: Partial<Filters>;
  // The time zone of the user.
  timezone?: string;
}

// As the application renders its pages (Main/Provider, components/ReactRouter):
// in a data router, through routes given the pathname only, so the page sees
// a router location without the query string.
const PageRoutes = (): JSX.Element => {
  const { pathname } = useLocation();

  return (
    <Routes location={pathname}>
      <Route
        element={
          <div style={{ height: '100vh' }}>
            <Downtimes />
          </div>
        }
        path="*"
      />
    </Routes>
  );
};

// The router of the previous test, which still listens to the history.
let router: DataRouter | null = null;

export const cancelRefusedMessages = {
  403: 'You are not allowed to cancel this downtime',
  409: 'The downtime of the host "web-01" cannot be cancelled: it is already over.',
  503: 'The commands could not be handed to the engines.'
};
export const addRefusedMessage =
  'One or more resources do not exist or are not accessible.';

const initialize = ({
  addFailsWith,
  addMessage = addRefusedMessage,
  addNetworkFails = false,
  alias = 'admin',
  cancelFails = {},
  cancelGone = [],
  cancelNetworkFails = [],
  canScheduleHosts = true,
  canScheduleServices = true,
  canWrite = true,
  defaults,
  isEmpty = false,
  listFails = false,
  listResponse,
  permissionsArriveLater = false,
  search = '',
  selectedColumns,
  staleTime = 0,
  storedFilters,
  timezone
}: Props = {}): RenderResult & {
  grantPermissions: () => void;
  receiveDefaults: (received: Partial<DowntimeDefaults>) => void;
  store: ReturnType<typeof createStore>;
} => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The listing state survives reloads through the storage, and the page is
  // not reloaded between tests.
  localStorage.removeItem(filtersStorageKey);
  localStorage.removeItem(selectedColumnsStorageKey);
  window.history.pushState({}, '', `${window.location.pathname}${search}`);

  const store = createStore();
  const grantPermissions = (): void => {
    store.set(userPermissionsAtom, {
      monitoring_downtime_write: canWrite
    } as UserPermissions);
    store.set(aclAtom, {
      actions: {
        host: { downtime: canScheduleHosts },
        service: { downtime: canScheduleServices }
      }
    } as Acl);
  };

  if (!permissionsArriveLater) {
    grantPermissions();
  }

  if (selectedColumns) {
    store.set(selectedColumnIdsAtom, selectedColumns);
  }
  if (storedFilters) {
    store.set(filtersAtom, { ...defaultFilters, ...storedFilters });
  }
  store.set(userAtom, {
    ...store.get(userAtom),
    alias,
    ...(timezone ? { timezone } : {})
  });
  // A new object, as the application stores the parameters it receives.
  const receiveDefaults = (received: Partial<DowntimeDefaults>): void => {
    store.set(downtimeAtom, { ...store.get(downtimeAtom), ...received });
  };

  if (defaults) {
    receiveDefaults(defaults);
  }

  interceptAPIRequest({
    alias: 'getDowntimes',
    method: Method.GET,
    path: `**${downtimesEndpoint}?**`,
    response: listFails
      ? { code: 500, message: 'Internal error' }
      : isEmpty
        ? emptyDowntimesResponse
        : (listResponse ?? downtimesResponse),
    statusCode: listFails ? 500 : 200
  });

  interceptAPIRequest({
    alias: 'addDowntimes',
    method: Method.POST,
    path: `**${downtimesEndpoint}`,
    response: addFailsWith
      ? { code: addFailsWith, message: addMessage }
      : undefined,
    statusCode: addFailsWith ?? 202
  });

  if (addNetworkFails) {
    interceptRequest(
      Method.POST,
      `**${downtimesEndpoint}`,
      () => Response.error(),
      'addDowntimes'
    );
  }

  [
    ['getHostChoices', downtimeHostsEndpoint, hostChoicesResponse],
    ['getServiceChoices', downtimeServicesEndpoint, serviceChoicesResponse],
    [
      'getHostGroupChoices',
      downtimeHostGroupsEndpoint,
      hostGroupChoicesResponse
    ],
    [
      'getServiceGroupChoices',
      downtimeServiceGroupsEndpoint,
      serviceGroupChoicesResponse
    ],
    ['getPollerChoices', downtimePollersEndpoint, pollerChoicesResponse]
  ].forEach(([alias, endpoint, response]) => {
    interceptAPIRequest({
      alias: alias as string,
      method: Method.GET,
      path: `**${endpoint}?**`,
      response
    });
  });

  // The selectors looked up by exact ids, as deep links do: host 10 and its
  // service 20 are known, host 99 is not (or is out of the user's sight).
  interceptAPIRequest({
    alias: 'resolveHost',
    method: Method.GET,
    path: `**${downtimeHostsEndpoint}?**`,
    query: { name: 'id', value: '10' },
    response: resolvedHostResponse
  });
  interceptAPIRequest({
    alias: 'resolveUnknownHost',
    method: Method.GET,
    path: `**${downtimeHostsEndpoint}?**`,
    query: { name: 'id', value: '99' },
    response: emptyDowntimesResponse
  });
  interceptAPIRequest({
    alias: 'resolveService',
    method: Method.GET,
    path: `**${downtimeServicesEndpoint}?**`,
    query: { name: 'service_id', value: '20' },
    response: resolvedServiceResponse
  });

  [1, 2, 3, 4].forEach((id) => {
    const failure = cancelFails[id];
    const statusCode = failure ?? (cancelGone.includes(id) ? 404 : 202);

    interceptAPIRequest({
      alias: `cancelDowntime${id}`,
      method: Method.DELETE,
      path: `**${getDowntimeEndpoint({ id })}`,
      response: failure
        ? { code: failure, message: cancelRefusedMessages[failure] }
        : cancelGone.includes(id)
          ? { code: 404, message: 'Downtime not found.' }
          : undefined,
      statusCode
    });

    if (cancelNetworkFails.includes(id)) {
      interceptRequest(
        Method.DELETE,
        `**${getDowntimeEndpoint({ id })}`,
        () => Response.error(),
        `cancelDowntime${id}`
      );
    }
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false, staleTime } }
  });

  router?.dispose();
  router = createBrowserRouter([{ Component: PageRoutes, path: '*' }]);

  const renderResult = render(
    <SnackbarProvider>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <RouterProvider router={router} />
        </Provider>
      </QueryClientProvider>
    </SnackbarProvider>
  );

  return { ...renderResult, grantPermissions, receiveDefaults, store };
};

export default initialize;
