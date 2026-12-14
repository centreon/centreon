import { TestQueryProvider } from '@centreon/ui';

import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import { createStore, Provider } from 'jotai';
import { MemoryRouter } from 'react-router';

import { dashboardAtom } from '../atoms';
import type { Panel } from '../models';
import PanelsLayout from './Layout';

const panels = [
  {
    data: {},
    h: 3,
    i: '1',
    name: 'centreon-widget-text',
    options: { name: 'Widget' },
    panelConfiguration: { path: '/widgets/text' },
    w: 6,
    x: 0,
    y: 0
  }
] as unknown as Array<Panel>;

describe('Dashboard panels on a public page', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays no widget actions box when there is no action', async () => {
    const store = createStore();
    store.set(dashboardAtom, { layout: panels });

    render(
      <TestQueryProvider>
        <Provider store={store}>
          <MemoryRouter>
            <PanelsLayout
              canEdit={false}
              dashboardId={1}
              displayMoreActions={false}
              isStatic
              panels={panels}
            />
          </MemoryRouter>
        </Provider>
      </TestQueryProvider>
    );

    expect(await screen.findByText('Widget')).toBeInTheDocument();
    expect(
      document.querySelector('.cf-widget-overlay-actions')
    ).not.toBeInTheDocument();
  });
});
