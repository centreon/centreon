import { Method, SnackbarProvider, TestQueryProvider } from '@centreon/ui';
import {
  type Acl,
  aclAtom,
  isOnPublicPageAtom,
  type PlatformVersions,
  platformVersionsAtom
} from '@centreon/ui-context';

import { interceptAPIRequest } from '@test-setup/api';
import { render } from '@test-setup/render';
import { act, type RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { atom, createStore, Provider, useAtomValue } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter } from 'react-router';

import {
  countResourcesEndpoint,
  resourcesEndpoint,
  viewByHostEndpoint
} from '../api/endpoints';
import Widget from '../index';
import type { PanelOptions } from '../models';
import {
  emptyListingResponse,
  getListingResponse,
  panelData,
  panelOptions
} from './utils';

// Lets a test enter or leave the edit mode of the dashboard once the widget is
// rendered, as the dashboard does.
const isEditingDashboardAtom = atom(false);

const WidgetInDashboard = (
  props: Omit<Parameters<typeof Widget>[0], 'isEditingDashboard'>
): JSX.Element => {
  const isEditingDashboard = useAtomValue(isEditingDashboardAtom);

  return <Widget {...props} isEditingDashboard={isEditingDashboard} />;
};

interface Props {
  // The number of resources the count endpoint answers.
  count?: number;
  isEditingDashboard?: boolean;
  isFromPreview?: boolean;
  options?: Partial<PanelOptions>;
  playlistHash?: string;
}

const initialize = ({
  count = 25,
  isEditingDashboard = false,
  isFromPreview = false,
  options = {},
  playlistHash
}: Props = {}): RenderResult & {
  setIsEditingDashboard: (isEditing: boolean) => void;
} => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  const store = createStore();

  store.set(isEditingDashboardAtom, isEditingDashboard);
  store.set(isOnPublicPageAtom, false);
  store.set(aclAtom, { actions: { host: {}, service: {} } } as Acl);
  store.set(platformVersionsAtom, {
    modules: {},
    web: { fix: '0', major: '26', minor: '10', version: '26.10.0' },
    widgets: {}
  } as unknown as PlatformVersions);

  interceptAPIRequest({
    alias: 'getResources',
    method: Method.GET,
    path: `./api/latest${resourcesEndpoint}`,
    response: getListingResponse()
  });

  interceptAPIRequest({
    alias: 'getResourcesByHost',
    method: Method.GET,
    path: `./api/latest${viewByHostEndpoint}`,
    response: emptyListingResponse
  });

  interceptAPIRequest({
    alias: 'getResourcesCount',
    method: Method.GET,
    path: `./api/latest${countResourcesEndpoint}`,
    response: { count, is_approximate: false }
  });

  const renderResult = render(
    <BrowserRouter>
      <TestQueryProvider>
        <SnackbarProvider>
          <Provider store={store}>
            <div style={{ height: '100vh', width: '100%' }}>
              <WidgetInDashboard
                dashboardId={1}
                globalRefreshInterval={{ interval: 30, type: 'manual' }}
                hasDescription={false}
                id="1"
                isFromPreview={isFromPreview}
                isInViewport
                panelData={panelData}
                panelOptions={{ ...panelOptions, ...options }}
                playlistHash={playlistHash}
                refreshCount={0}
                widgetPrefixQuery="widget"
              />
            </div>
          </Provider>
        </SnackbarProvider>
      </TestQueryProvider>
    </BrowserRouter>
  );

  return {
    ...renderResult,
    setIsEditingDashboard: (isEditing: boolean): void => {
      act(() => {
        store.set(isEditingDashboardAtom, isEditing);
      });
    }
  };
};

export default initialize;
