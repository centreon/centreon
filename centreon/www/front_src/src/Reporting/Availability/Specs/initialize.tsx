import { SnackbarProvider } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { type ReactElement, useMemo } from 'react';
import { initReactI18next } from 'react-i18next';
import {
  createBrowserRouter,
  Route,
  RouterProvider,
  Routes,
  useLocation
} from 'react-router';

import navigationAtom from '../../../Navigation/navigationAtoms';
import routeMap from '../../../reactRoutes/routeMap';
import HostGroupsPage from '../HostGroups';
import HostsPage from '../Hosts';
import ServiceGroupsPage from '../ServiceGroups';
import ServicesPage from '../Services';
import {
  days,
  hostGroupHosts,
  hostGroupId,
  hostGroupReport,
  hostId,
  hostReport,
  hostServices,
  pickerOptions,
  serviceGroupId,
  serviceGroupReport,
  serviceGroupServices,
  serviceId,
  serviceReport
} from './utils';

export type PageName = 'hosts' | 'services' | 'hostGroups' | 'serviceGroups';

const pages: Record<PageName, () => ReactElement> = {
  hostGroups: HostGroupsPage,
  hosts: HostsPage,
  serviceGroups: ServiceGroupsPage,
  services: ServicesPage
};

const routes: Record<PageName, string> = {
  hostGroups: routeMap.availabilityHostGroups,
  hosts: routeMap.availabilityHosts,
  serviceGroups: routeMap.availabilityServiceGroups,
  services: routeMap.availabilityServices
};

export interface InitializeProps {
  page: PageName;
  // the query of the URL the page opens at
  query?: string;
  // how the report answers: found, not found, or a failure
  reportStatus?: 200 | 404 | 500;
  // how the days and the members of the report answer
  partsStatus?: 200 | 500;
  // when the period of the host report ends
  periodEnd?: string;
  // the pages of Reporting > Availability the menu holds for the user
  allowedPages?: Array<PageName>;
  // the time zone the reports name
  platformTimezone?: string;
}

// The API's own words.
export const notFoundMessage = 'Host not found';

const report = (path: string, response: object, statusCode: number): void => {
  interceptAPIRequest({
    alias: 'getReport',
    method: Method.GET,
    path,
    response:
      statusCode === 200 ? response : { code: 0, message: notFoundMessage },
    statusCode
  });
};

const initialize = ({
  allowedPages = ['hosts', 'services', 'hostGroups', 'serviceGroups'],
  page,
  partsStatus = 200,
  periodEnd = hostReport.period.end,
  platformTimezone = 'UTC',
  query = '',
  reportStatus = 200
}: InitializeProps): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(userAtom, {
    ...store.get(userAtom),
    locale: 'en_US',
    timezone: 'Europe/Paris'
  });
  store.set(navigationAtom, {
    result: [
      {
        children: allowedPages.map((name) => ({
          is_react: true,
          label: name,
          url: routes[name]
        })),
        label: 'Reporting'
      }
    ],
    status: true
  });

  const base = '**/api/reporting/availability';
  const period = {
    ...hostReport.period,
    end: periodEnd,
    timezone: platformTimezone
  };
  report(`${base}/hosts/${hostId}`, { ...hostReport, period }, reportStatus);
  report(
    `${base}/hosts/${hostId}/services/${serviceId}`,
    serviceReport,
    reportStatus
  );
  report(`${base}/host_groups/${hostGroupId}`, hostGroupReport, reportStatus);
  report(
    `${base}/service_groups/${serviceGroupId}`,
    serviceGroupReport,
    reportStatus
  );

  const parts = [
    ['getHostServices', `${base}/hosts/${hostId}/services`, hostServices],
    [
      'getHostGroupHosts',
      `${base}/host_groups/${hostGroupId}/hosts`,
      hostGroupHosts
    ],
    [
      'getServiceGroupServices',
      `${base}/service_groups/${serviceGroupId}/services`,
      serviceGroupServices
    ],
    ['getDays', `${base}/hosts/${hostId}/days`, days],
    ['getDays', `${base}/hosts/${hostId}/services/${serviceId}/days`, days],
    ['getDays', `${base}/host_groups/${hostGroupId}/days`, days],
    ['getDays', `${base}/service_groups/${serviceGroupId}/days`, days]
  ];
  const pickers = [
    [
      'getHostPicker',
      `${base}/hosts`,
      pickerOptions([
        [hostId, 'web-01'],
        [15, 'web-02']
      ])
    ],
    [
      'getHostGroupPicker',
      `${base}/host_groups`,
      pickerOptions([[hostGroupId, 'hg-web']])
    ],
    [
      'getServiceGroupPicker',
      `${base}/service_groups`,
      pickerOptions([[serviceGroupId, 'sg-main']])
    ]
  ];
  [...parts, ...pickers].forEach(([alias, path, response], index) => {
    interceptAPIRequest({
      alias: alias as string,
      method: Method.GET,
      path: path as string,
      response,
      statusCode: index < parts.length ? partsStatus : 200
    });
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });
  const Page = pages[page];

  // As the app's router mounts a page: on the path alone, memoized on it, so
  // the page sees neither the search of the URL nor its changes.
  const AppPages = (): ReactElement => {
    const { pathname } = useLocation();

    return useMemo(
      () => (
        <Routes location={pathname}>
          <Route element={<Page />} path={routes[page]} />
        </Routes>
      ),
      [pathname]
    );
  };

  window.history.replaceState(null, '', `${routes[page]}${query}`);
  const router = createBrowserRouter([{ element: <AppPages />, path: '*' }]);

  return render(
    <SnackbarProvider>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <div className="h-screen">
            <RouterProvider router={router} />
          </div>
        </Provider>
      </QueryClientProvider>
    </SnackbarProvider>
  );
};

export default initialize;
