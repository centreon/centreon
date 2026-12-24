import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  labelBrokerNotCollected,
  labelCollectionDisabled,
  labelConnectionsDown,
  labelEventsInQueue,
  labelPollerNotFound,
  labelRefreshFailed
} from '../../BrokerStatistics/translatedLabels';
import {
  labelHostCheckLatency,
  labelLast7Days
} from '../../EngineStatistics/translatedLabels';
import {
  labelNoPoller,
  labelRefresh,
  labelRetry
} from '../../translatedLabels';
import {
  labelAllPollers,
  labelDataFlow,
  labelHighestServiceLatency,
  labelNoLink,
  labelPerformanceLoadFailed,
  labelPollers,
  labelPollersRunning,
  labelStopped
} from '../translatedLabels';
import initialize, { interceptPerformance } from './initialize';
import { performance } from './performance';

const getFigure = async (label: string): Promise<string | null | undefined> =>
  (await screen.findByText(label, { selector: 'dt' })).nextElementSibling
    ?.textContent;

const getRows = (table: HTMLElement): Array<Array<string | null>> =>
  within(table)
    .getAllByRole('row')
    .slice(1)
    .map((row) => Array.from(row.children, ({ textContent }) => textContent));

const getMap = (): Promise<HTMLElement> =>
  screen.findByRole('region', { name: labelDataFlow });

describe('Administration > Platform Status > Poller Performance: ', () => {
  it('sums the platform up', async () => {
    initialize();

    expect(await getFigure(labelPollersRunning)).toBe('2 out of 3');
    // the link whose state is not known does not count
    expect(await getFigure(labelConnectionsDown)).toBe('2 out of 7');
    expect(await getFigure(labelEventsInQueue)).toBe('1,240');
    expect(await getFigure(labelHighestServiceLatency)).toBe('1.5 s');
  });

  it('tells where the data goes, and the state of each link', async () => {
    initialize();

    const map = await getMap();
    const table = within(map).getByRole('table', { name: labelDataFlow });
    const rows = getRows(table);

    expect(rows).toHaveLength(8);
    expect(rows[1]).toEqual([
      'poller-module',
      'central-broker-master',
      'Connected',
      '12.25',
      '0',
      'Yes'
    ]);
    expect(rows[2]).toEqual([
      `mobile-module${labelBrokerNotCollected}`,
      'central-broker-master',
      'Disconnected',
      '0',
      '1,200',
      'No'
    ]);
    expect(rows[7]).toEqual([
      'central-rrd-master',
      '203.0.113.9:5669',
      'Unknown',
      '-',
      '-',
      'No'
    ]);
    expect(
      [...map.querySelectorAll<SVGGElement>('[data-health]')].map(
        ({ dataset }) => dataset.health
      )
    ).toEqual([
      'established',
      'established',
      'down',
      'established',
      'established',
      'waiting',
      'established',
      'unknown'
    ]);
    // the data moves on the links it goes through
    expect(map.querySelectorAll('animate')).toHaveLength(5);
  });

  it('lists the pollers, those with a problem first', async () => {
    initialize();

    const pollers = await screen.findByRole('region', { name: labelPollers });

    expect(getRows(within(pollers).getByRole('table'))).toEqual([
      [
        'Central26.10.1This server',
        'Running',
        '10/05/2026 12:00:00 PM',
        '0.12 s',
        '0.25 s',
        '1 out of 5',
        '40'
      ],
      [
        'Mobile26.04.2',
        'Stopped',
        '09/28/2026 5:12:00 AM',
        '-',
        '-',
        '1 out of 1',
        '1,200'
      ],
      [
        'Paris26.10.1',
        'Running',
        '10/05/2026 12:00:02 PM',
        '0.4 s',
        '1.5 s',
        '0 out of 1',
        '0'
      ]
    ]);
  });

  it('shows the detail of the poller picked on the map, and goes back', async () => {
    initialize();

    await userEvent.click(
      within(await getMap()).getByRole('button', {
        name: 'Show the performance of Paris (poller-module)'
      })
    );

    expect(await screen.findByRole('heading', { name: 'Paris' })).toBeVisible();
    expect(window.location.search).toBe('?poller=2');
    expect(
      await screen.findByRole('region', { name: labelHostCheckLatency })
    ).toBeVisible();
    expect(
      await screen.findByRole('region', { name: 'poller-module' })
    ).toBeVisible();
    // its part of the map only
    expect(
      getRows(within(await getMap()).getByRole('table')).map(
        ([source, target]) => [source, target]
      )
    ).toEqual([['poller-module', 'central-broker-master']]);

    await userEvent.click(
      screen.getByRole('button', { name: labelAllPollers })
    );

    expect(
      await screen.findByRole('region', { name: labelPollers })
    ).toBeVisible();
    expect(window.location.search).toBe('');
  });

  it('opens the detail of the poller of the URL, over the period picked', async () => {
    initialize({ query: '?poller=2' });
    await waitForRequest('getEngine');

    await userEvent.click(
      await screen.findByRole('button', { name: labelLast7Days })
    );

    const { request } = await waitForRequest('getEngine');
    const { searchParams } = new URL(request.url);
    const day = 24 * 3600 * 1000;
    expect(
      Math.round(
        (Date.parse(searchParams.get('end') ?? '') -
          Date.parse(searchParams.get('start') ?? '')) /
          day
      )
    ).toBe(7);
  });

  it('refreshes all that it shows', async () => {
    initialize({ query: '?poller=2' });
    await screen.findByRole('region', { name: labelHostCheckLatency });
    const refresh = screen.getByRole('button', { name: labelRefresh });
    await waitFor(() => expect(refresh).toBeEnabled());
    const countOf = (alias: string): number => getRequestCalls(alias).length;
    const before = ['getPerformance', 'getBroker'].map(countOf);

    await userEvent.click(refresh);

    await waitFor(() =>
      expect(['getPerformance', 'getBroker'].map(countOf)).toEqual(
        before.map((count) => count + 1)
      )
    );
  });

  it('tells that the poller of the URL is not found', async () => {
    initialize({ query: '?poller=99' });

    expect(await screen.findByText(labelPollerNotFound)).toBeVisible();
  });

  it('tells that a poller is stopped, and why the state of its links is not known', async () => {
    initialize();

    const mobile = within(await getMap()).getByRole('button', {
      name: 'Show the performance of Mobile (mobile-module)'
    });
    expect(mobile).toHaveAccessibleDescription(
      new RegExp(`${labelStopped}.*${labelBrokerNotCollected}`)
    );

    act(() => mobile.focus());

    expect(await screen.findByRole('tooltip')).toHaveTextContent(
      labelBrokerNotCollected
    );
  });

  it('tells that the statistics of the pollers are not collected', async () => {
    initialize({ response: { ...performance, is_collection_enabled: false } });

    expect(await screen.findByText(labelCollectionDisabled)).toBeVisible();
  });

  it('gives no figure when no state is known', async () => {
    initialize({
      response: {
        ...performance,
        links: [performance.links[7]],
        pollers: [performance.pollers[2]]
      }
    });

    expect(await getFigure(labelConnectionsDown)).toBe('-');
    expect(await getFigure(labelEventsInQueue)).toBe('-');
    expect(await getFigure(labelHighestServiceLatency)).toBe('-');
  });

  it('tells that no broker sends data', async () => {
    initialize({ response: { ...performance, links: [], nodes: [] } });

    expect(await screen.findByText(labelNoLink)).toBeVisible();
  });

  it('tells that there is no poller to see', async () => {
    initialize({
      response: { ...performance, links: [], nodes: [], pollers: [] }
    });

    expect(await screen.findByText(labelNoPoller)).toBeVisible();
  });

  it('loads again after a failure, and keeps what it has when a refresh fails', async () => {
    initialize({ statusCode: 500 });
    expect(await screen.findByText(labelPerformanceLoadFailed)).toBeVisible();

    interceptPerformance(performance);
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));
    await getMap();

    interceptPerformance({}, 500);
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    expect(await screen.findByText(labelRefreshFailed)).toBeVisible();
    expect(await getMap()).toBeVisible();
  });
});
