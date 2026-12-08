import type { ComponentColumnProps } from '@centreon/ui';

import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';

import {
  openTicketContextAtom,
  resourcesToOpenTicketAtom
} from '../../../atom';
import {
  labelOpenTicketForHost,
  labelOpenTicketForService
} from '../../translatedLabels';
import OpenTicket from './OpenTicket';

const hostRow = { id: 14, parent: null, type: 'host' };
const serviceRow = { id: 24, parent: { id: 14 }, type: 'service' };

const renderOpenTicket = (
  row: ComponentColumnProps['row']
): ReturnType<typeof createStore> => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  const store = createStore();

  store.set(openTicketContextAtom, {
    ...store.get(openTicketContextAtom),
    enableHostTicketCreation: true,
    enableServiceTicketCreation: true
  });

  render(
    <Provider store={store}>
      <OpenTicket isHovered={false} isSelected={false} row={row} />
    </Provider>
  );

  return store;
};

describe('Open ticket buttons: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('opens a host ticket on the host itself for a host row', async () => {
    const store = renderOpenTicket(hostRow);

    await userEvent.click(await screen.findByLabelText(labelOpenTicketForHost));

    expect(store.get(resourcesToOpenTicketAtom)).toEqual([{ hostID: 14 }]);
  });

  it('does not offer a service ticket for a host row', async () => {
    renderOpenTicket(hostRow);

    await screen.findByLabelText(labelOpenTicketForHost);

    expect(
      screen.queryByLabelText(labelOpenTicketForService)
    ).not.toBeInTheDocument();
  });

  it('opens a service ticket on the service and its host for a service row', async () => {
    const store = renderOpenTicket(serviceRow);

    await userEvent.click(
      await screen.findByLabelText(labelOpenTicketForService)
    );

    expect(store.get(resourcesToOpenTicketAtom)).toEqual([
      { hostID: 14, serviceID: 24 }
    ]);
  });

  it('opens a host ticket on the parent host for a service row', async () => {
    const store = renderOpenTicket(serviceRow);

    await userEvent.click(await screen.findByLabelText(labelOpenTicketForHost));

    expect(store.get(resourcesToOpenTicketAtom)).toEqual([{ hostID: 14 }]);
  });
});
