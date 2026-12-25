import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Formik } from 'formik';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';

import { hasEditPermissionAtom, isEditingAtom } from '../../../../atoms';
import {
  metricsEndpoint,
  resourcesEndpoint
} from '../../../../Widgets/centreon-widget-equipment/src/api/endpoints';
import {
  hostsResponse,
  metricsResponse,
  otherHost,
  servicesResponse,
  switchHost
} from '../../../../Widgets/centreon-widget-equipment/src/Specs/fixtures';
import { labelSelectHostsFirst } from '../../../../Widgets/centreon-widget-equipment/src/translatedLabels';
import type { WidgetPropertyProps } from '../../../models';
import EquipmentTypes from './EquipmentTypes';

const hosts = [switchHost, otherHost];
const hostGroup = {
  resources: [{ id: 3, name: 'Paris' }],
  resourceType: 'host-group'
};

const property = {
  isInGroup: false,
  isSingleAutocomplete: false,
  label: 'Draw each host as',
  propertyName: 'hostTypes',
  type: 'equipment-types'
} as WidgetPropertyProps;

const initialize = ({
  canEdit = true,
  options = {},
  resources = [hostGroup]
}: {
  canEdit?: boolean;
  options?: object;
  resources?: Array<object>;
} = {}): void => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  interceptRequest(
    Method.GET,
    `**${resourcesEndpoint}`,
    ({ request }) =>
      HttpResponse.json(
        new URL(request.url).searchParams.get('types') === '["host"]'
          ? hostsResponse(hosts)
          : servicesResponse(hosts)
      ),
    'getResources'
  );
  interceptRequest(
    Method.GET,
    `**${metricsEndpoint}`,
    () => HttpResponse.json(metricsResponse(hosts)),
    'getMetrics'
  );

  const store = createStore();
  store.set(hasEditPermissionAtom, canEdit);
  store.set(isEditingAtom, canEdit);

  render(
    <QueryClientProvider
      client={
        new QueryClient({
          defaultOptions: { queries: { gcTime: 0, retry: false } }
        })
      }
    >
      <Provider store={store}>
        <Formik
          initialValues={{
            data: { resources },
            options: {
              equipmentType: 'auto',
              refreshInterval: 'manual',
              ...options
            }
          }}
          onSubmit={() => undefined}
        >
          {({ values }) => (
            <>
              <EquipmentTypes {...property} />
              <output>{JSON.stringify(values.options)}</output>
            </>
          )}
        </Formik>
      </Provider>
    </QueryClientProvider>
  );
};

const findSelect = async (host: string): Promise<HTMLElement> => {
  const row = (await screen.findByText(host)).closest('li') as HTMLElement;

  return within(row).getByRole('combobox');
};

const choose = async (host: string, type: string | RegExp): Promise<void> => {
  await userEvent.click(await findSelect(host));
  await userEvent.click(await screen.findByRole('option', { name: type }));
};

const getHostTypes = (): object =>
  JSON.parse(screen.getByRole('status').textContent ?? '{}').hostTypes;

describe('Equipment types', () => {
  it('tells the type recognized for each host, and saves another one', async () => {
    initialize();

    expect(await findSelect('sw-core-01')).toHaveTextContent(
      'Automatic (Switch)'
    );
    expect(await findSelect('192.168.68.58')).toHaveTextContent(
      'Automatic (Other equipment)'
    );

    await choose('192.168.68.58', 'Payment terminal');

    expect(getHostTypes()).toEqual({ 11: 'paymentTerminal' });
    expect(await findSelect('192.168.68.58')).toHaveTextContent(
      'Payment terminal'
    );
  });

  it('goes back to the automatic type, and keeps the other choices', async () => {
    initialize({ options: { hostTypes: { 1: 'ship', 11: 'plc' } } });

    await choose('sw-core-01', /^Automatic/);

    expect(getHostTypes()).toEqual({ 11: 'plc' });
  });

  it('gives the type chosen for all the hosts as the automatic one', async () => {
    initialize({ options: { equipmentType: 'server' } });

    expect(await findSelect('sw-core-01')).toHaveTextContent(
      'Automatic (Server)'
    );
  });

  it('asks for hosts first', () => {
    initialize({ resources: [] });

    expect(screen.getByText(labelSelectHostsFirst)).toBeVisible();
    expect(screen.queryByRole('combobox')).not.toBeInTheDocument();
  });

  it('cannot be changed without the right to edit', async () => {
    initialize({ canEdit: false });

    expect(await findSelect('sw-core-01')).toHaveAttribute(
      'aria-disabled',
      'true'
    );
  });
});
