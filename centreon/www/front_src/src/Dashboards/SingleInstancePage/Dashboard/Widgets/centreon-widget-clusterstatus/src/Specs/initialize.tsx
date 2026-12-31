import { isOnPublicPageAtom } from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { act, type RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { type ReactElement, useState } from 'react';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import { hostGroupHealthEndpoint } from '../api/endpoints';
import Widget from '../index';
import type { PanelOptions } from '../models';
import { healthResponse, selectedHostGroups } from './utils';

interface WidgetSetup {
  isFromPreview?: boolean;
  panelOptions?: Partial<PanelOptions>;
  refreshCount?: number;
  resources?: ReturnType<typeof selectedHostGroups>;
  // The space the dashboard gives the widget, in px.
  size?: { height: number; width: number };
}

interface Props extends WidgetSetup {
  delay?: number;
  isOnPublicPage?: boolean;
  playlistHash?: string;
  // Whether to answer the requests: false when the test intercepts them.
  isMocked?: boolean;
  response?: unknown;
  statusCode?: number;
}

interface InitializeResult extends RenderResult {
  // Renders the widget again with other props, as the dashboard does.
  update: (setup: WidgetSetup) => void;
}

const defaultResources = selectedHostGroups([
  { id: 3, name: 'Linux' },
  { id: 5, name: 'Empty' }
]);

const initialize = ({
  delay,
  isFromPreview = false,
  isOnPublicPage = false,
  isMocked = true,
  panelOptions = {},
  playlistHash,
  refreshCount = 0,
  resources = defaultResources,
  response = healthResponse(),
  size,
  statusCode = 200
}: Props = {}): InitializeResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();
  store.set(isOnPublicPageAtom, isOnPublicPage);

  if (isMocked) {
    interceptAPIRequest({
      alias: 'getHostGroupHealth',
      delay,
      method: Method.GET,
      path: `**${hostGroupHealthEndpoint}`,
      response,
      statusCode
    });
  }

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  const widget = (setup: WidgetSetup): ReactElement => (
    <Router>
      <QueryClientProvider client={queryClient}>
        <Provider store={store}>
          <div
            data-testid="widget-frame"
            style={{
              height: `${setup.size?.height ?? 600}px`,
              width: `${setup.size?.width ?? 800}px`
            }}
          >
            <Widget
              dashboardId={1}
              globalRefreshInterval={{ interval: null, type: 'manual' }}
              hasDescription={false}
              id="cluster-widget"
              isFromPreview={setup.isFromPreview}
              isInViewport
              panelData={{ resources: setup.resources ?? defaultResources }}
              panelOptions={{
                refreshInterval: 'manual',
                ...setup.panelOptions
              }}
              playlistHash={playlistHash}
              refreshCount={setup.refreshCount ?? 0}
              widgetPrefixQuery="cluster"
            />
          </div>
        </Provider>
      </QueryClientProvider>
    </Router>
  );

  const initial = {
    isFromPreview,
    panelOptions,
    refreshCount,
    resources,
    size
  };
  let setSetup: (setup: WidgetSetup) => void = () => undefined;

  // Holds the props, so that an update renders the same tree again.
  const Harness = (): ReactElement => {
    const [setup, setState] = useState<WidgetSetup>(initial);
    setSetup = setState;

    return widget(setup);
  };

  const result = render(<Harness />);

  return {
    ...result,
    update: (setup: WidgetSetup): void => {
      act(() => {
        setSetup({ ...initial, ...setup });
      });
    }
  };
};

export default initialize;
