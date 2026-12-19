import { isOnPublicPageAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import { hostGroupHealthEndpoint } from '../api/endpoints';
import Widget from '../index';
import type { PanelOptions } from '../models';
import { healthResponse, selectedHostGroups } from './utils';

interface Props {
  delay?: number;
  isFromPreview?: boolean;
  isOnPublicPage?: boolean;
  panelOptions?: Partial<PanelOptions>;
  resources?: ReturnType<typeof selectedHostGroups>;
  response?: unknown;
  statusCode?: number;
}

const defaultResources = selectedHostGroups([
  { id: 3, name: 'Linux' },
  { id: 5, name: 'Empty' }
]);

const initialize = ({
  delay,
  isFromPreview = false,
  isOnPublicPage = false,
  panelOptions = {},
  resources = defaultResources,
  response = healthResponse(),
  statusCode = 200
}: Props = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(isOnPublicPageAtom, isOnPublicPage);

  interceptAPIRequest({
    alias: 'getHostGroupHealth',
    delay,
    method: Method.GET,
    path: `**${hostGroupHealthEndpoint}`,
    response,
    statusCode
  });

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return render(
    <Router>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <div style={{ height: '600px', width: '800px' }}>
            <Widget
              dashboardId={1}
              globalRefreshInterval={{ interval: null, type: 'manual' }}
              hasDescription={false}
              id="cluster-widget"
              isFromPreview={isFromPreview}
              isInViewport
              panelData={{ resources }}
              panelOptions={{ refreshInterval: 'manual', ...panelOptions }}
              refreshCount={0}
              widgetPrefixQuery="cluster"
            />
          </div>
        </Provider>
      </QueryClientProvider>
    </Router>
  );
};

export default initialize;
