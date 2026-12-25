import { isOnPublicPageAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse, type JsonBodyType } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import type { Resource } from '../../../models';
import { metricsEndpoint, resourcesEndpoint } from '../api/endpoints';
import Widget from '../index';
import type { PanelOptions } from '../models';
import {
  type HostFixture,
  hostsResponse,
  metricsResponse,
  servicesResponse
} from './fixtures';

interface Props {
  equipmentType?: PanelOptions['equipmentType'];
  hostTypes?: PanelOptions['hostTypes'];
  hosts?: Array<HostFixture>;
  isFromPreview?: boolean;
  isOnPublicPage?: boolean;
  resources?: Array<Resource>;
  statusCode?: number;
  total?: number;
}

export interface Requests {
  hosts: Array<URL>;
  metrics: Array<URL>;
  services: Array<URL>;
}

const hostGroups: Array<Resource> = [
  { resources: [{ id: 3, name: 'Paris' }], resourceType: 'host-group' }
];

const initialize = ({
  equipmentType,
  hostTypes,
  hosts = [],
  isFromPreview,
  isOnPublicPage = false,
  resources = hostGroups,
  statusCode = 200,
  total
}: Props): RenderResult & { requests: Requests } => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const requests: Requests = { hosts: [], metrics: [], services: [] };
  const respond = (body: unknown): HttpResponse =>
    HttpResponse.json(
      (statusCode === 200
        ? body
        : { code: statusCode, message: 'Boom' }) as JsonBodyType,
      { status: statusCode }
    );

  interceptRequest(
    Method.GET,
    `**${resourcesEndpoint}`,
    ({ request }) => {
      const url = new URL(request.url);

      if (url.searchParams.get('types') === '["host"]') {
        requests.hosts.push(url);

        return respond(hostsResponse(hosts, total));
      }
      requests.services.push(url);

      return respond(servicesResponse(hosts));
    },
    'getResources'
  );
  interceptRequest(
    Method.GET,
    `**${metricsEndpoint}`,
    ({ request }) => {
      requests.metrics.push(new URL(request.url));

      return respond(metricsResponse(hosts));
    },
    'getMetrics'
  );

  const store = createStore();
  store.set(isOnPublicPageAtom, isOnPublicPage);

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  const result = render(
    <Router>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <div style={{ height: '900px', width: '1100px' }}>
            <Widget
              dashboardId={1}
              globalRefreshInterval={{ interval: null, type: 'manual' }}
              hasDescription={false}
              id="equipment-widget"
              isFromPreview={isFromPreview}
              isInViewport
              panelData={{ resources }}
              panelOptions={{
                equipmentType,
                hostTypes,
                refreshInterval: 'manual'
              }}
              refreshCount={0}
              widgetPrefixQuery="equipment"
            />
          </div>
        </Provider>
      </QueryClientProvider>
    </Router>
  );

  return { ...result, requests };
};

export default initialize;
