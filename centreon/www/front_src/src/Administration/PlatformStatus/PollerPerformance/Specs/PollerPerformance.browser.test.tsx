import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import routeMap from '../../../../reactRoutes/routeMap';
import {
  labelBrokerNotCollected,
  labelCollectionDisabled,
  labelConnectionsDown,
  labelEventsInQueue,
  labelPollerNotFound,
  labelRefreshFailed
} from '../../BrokerStatistics/translatedLabels';
import {
  labelCommandBuffer,
  labelHostCheckLatency,
  labelLast7Days
} from '../../EngineStatistics/translatedLabels';
import {
  labelNoPoller,
  labelPollerConfiguration,
  labelRefresh,
  labelResourcesStatus,
  labelRetry,
  labelSeeAlso
} from '../../translatedLabels';
import {
  labelAllPollers,
  labelDataFlow,
  labelEngineActivity,
  labelExchanges,
  labelHighestServiceLatency,
  labelNoLink,
  labelOpenFullView,
  labelPerformanceLoadFailed,
  labelPollers,
  labelPollersRunning,
  labelReceivesFrom,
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

const getPanel = (name: string): Promise<HTMLElement> =>
  screen.findByRole('complementary', { name });

const getLinks = (
  container: HTMLElement
): Array<[string | null, string | null]> =>
  within(within(container).getByRole('navigation', { name: labelSeeAlso }))
    .getAllByRole('link')
    .map((link) => [link.textContent, link.getAttribute('href')]);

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

  it('shows the graphs of the poller picked on the map beside it, and closes them', async () => {
    initialize();
    const engine = within(await getMap()).getByRole('button', {
      name: 'Show the performance of Paris (poller-module)'
    });

    await userEvent.click(engine);

    const panel = await getPanel('Paris');
    expect(panel).toHaveFocus();
    expect(window.location.search).toBe('?poller=2');
    expect(
      await within(panel).findByRole('region', { name: labelHostCheckLatency })
    ).toBeVisible();
    // down to the last one, as in the full view
    expect(
      within(panel).getByRole('region', { name: labelCommandBuffer })
    ).toBeInTheDocument();
    // nothing it does not show is loaded
    expect(getRequestCalls('getBroker')).toHaveLength(0);
    // the map stays there, on this poller
    expect(engine).toHaveAttribute('aria-current', 'true');
    expect(engine.getBoundingClientRect().right).toBeLessThanOrEqual(
      panel.getBoundingClientRect().left
    );

    await userEvent.keyboard('{Escape}');

    await waitFor(() => expect(panel).not.toBeInTheDocument());
    expect(window.location.search).toBe('');
    expect(engine).toHaveFocus();
  });

  it('shows the brokers of the poller whose broker is picked, and goes to the pollers it exchanges with', async () => {
    initialize();

    await userEvent.click(
      within(await getMap()).getByRole('button', {
        name: 'Show the performance of Central (central-broker-master)'
      })
    );

    const panel = await getPanel('Central');
    expect(window.location.search).toBe('?poller=1&tab=brokers');
    const exchanges = within(panel).getByRole('region', {
      name: labelExchanges
    });
    // those with a problem first
    expect(getRows(within(exchanges).getByRole('table'))).toEqual([
      [labelReceivesFrom, 'Mobile', 'Disconnected', '0', '1,200'],
      [labelReceivesFrom, 'Paris', 'Connected', '12.25', '0']
    ]);

    await userEvent.click(
      within(exchanges).getByRole('button', { name: 'Paris' })
    );

    const paris = await getPanel('Paris');
    expect(window.location.search).toBe('?poller=2&tab=brokers');
    expect(
      await within(paris).findByRole('region', { name: 'poller-module' })
    ).toBeVisible();
    expect(getRequestCalls('getEngine')).toHaveLength(0);

    await userEvent.click(
      within(paris).getByRole('tab', { name: labelEngineActivity })
    );

    expect(
      await within(paris).findByRole('region', { name: labelHostCheckLatency })
    ).toBeVisible();
  });

  it('follows the poller picked on the map while the panel is open', async () => {
    initialize();
    const map = await getMap();
    const pick = (name: string): Promise<void> =>
      userEvent.click(
        within(map).getByRole('button', {
          name: `Show the performance of ${name}`
        })
      );

    await pick('Paris (poller-module)');
    await getPanel('Paris');
    await pick('Central (central-rrd-master)');

    const panel = await getPanel('Central');
    expect(panel).toHaveFocus();
    const broker = within(map).getByRole('button', {
      name: 'Show the performance of Central (central-rrd-master)'
    });
    // what was picked stays in view, though the panel takes its place
    expect(broker.getBoundingClientRect().right).toBeLessThanOrEqual(
      panel.getBoundingClientRect().left
    );

    // a poller picked in the panel is not what opened it
    await userEvent.click(within(panel).getByRole('button', { name: 'Paris' }));
    await getPanel('Paris');
    await userEvent.keyboard('{Escape}');

    await waitFor(() => expect(screen.queryByRole('complementary')).toBeNull());
    expect(broker).toHaveFocus();
  });

  it('opens the full view of the poller, with all its graphs and brokers, and goes back', async () => {
    initialize({ query: '?poller=2' });
    await getPanel('Paris');

    await userEvent.click(
      screen.getByRole('button', { name: labelOpenFullView })
    );

    expect(window.location.search).toBe('?poller=2&view=full');
    expect(await screen.findByRole('heading', { name: 'Paris' })).toBeVisible();
    expect(screen.queryByRole('complementary')).toBeNull();
    expect(
      await screen.findByRole('region', { name: labelCommandBuffer })
    ).toBeVisible();
    expect(
      await screen.findByRole('region', { name: 'poller-module' })
    ).toBeVisible();
    expect(
      screen.getByRole('heading', { name: 'Paris' }).closest('[tabindex]')
    ).toHaveFocus();
    // its part of the map only
    const map = await getMap();
    expect(
      getRows(within(map).getByRole('table')).map(([source, target]) => [
        source,
        target
      ])
    ).toEqual([['poller-module', 'central-broker-master']]);

    await userEvent.click(
      within(map).getByRole('button', {
        name: 'Show the performance of Central (central-broker-master)'
      })
    );
    expect(window.location.search).toBe('?poller=1&view=full');

    act(() => window.history.go(-2));
    const panel = await getPanel('Paris');
    await waitFor(() => expect(panel).toHaveFocus());
    act(() => window.history.forward());
    await waitFor(() => expect(screen.queryByRole('complementary')).toBeNull());

    await userEvent.click(
      screen.getByRole('button', { name: labelAllPollers })
    );
    expect(
      await screen.findByRole('region', { name: labelPollers })
    ).toBeVisible();
    expect(window.location.search).toBe('');
    // the button that had the focus is gone
    expect(document.activeElement).not.toBe(document.body);
  });

  it('comes back to the whole platform when its menu entry is used', async () => {
    initialize({ query: '?poller=2&view=full' });
    await screen.findByRole('heading', { name: 'Paris' });

    await userEvent.click(screen.getByRole('link', { name: 'menu' }));

    expect(
      await screen.findByRole('region', { name: labelPollers })
    ).toBeVisible();
  });

  it('adds nothing to go back to when the poller open is picked again', async () => {
    initialize();
    const engine = within(await getMap()).getByRole('button', {
      name: 'Show the performance of Paris (poller-module)'
    });
    await userEvent.click(engine);
    await getPanel('Paris');
    await userEvent.click(engine);

    act(() => window.history.back());

    await waitFor(() => expect(screen.queryByRole('complementary')).toBeNull());
  });

  it('leads to the same poller on the other pages', async () => {
    initialize({ query: '?poller=2' });

    expect(getLinks(await getPanel('Paris'))).toEqual([
      ['Engine Statistics', `${routeMap.engineStatistics}?poller=2`],
      ['Broker Statistics', `${routeMap.brokerStatistics}?poller=2`],
      [labelResourcesStatus, expect.stringContaining(routeMap.resources)],
      [labelPollerConfiguration, '/main.php?p=60901&o=w&server_id=2']
    ]);
    const resources = screen.getByRole('link', { name: labelResourcesStatus });
    const { searchParams } = new URL((resources as HTMLAnchorElement).href);
    expect(
      JSON.parse(searchParams.get('filter') ?? '').criterias
    ).toContainEqual({
      name: 'monitoring_servers',
      value: [{ id: 2, name: 'Paris' }]
    });
  });

  it('leads to no page the user has no access to', async () => {
    initialize({
      allowedPages: [routeMap.pollerPerformance, routeMap.engineStatistics],
      query: '?poller=2'
    });

    expect(getLinks(await getPanel('Paris')).map(([name]) => name)).toEqual([
      'Engine Statistics'
    ]);
  });

  it('does not lead to a configuration the user cannot open', async () => {
    initialize({ canEditPollers: false, query: '?poller=2' });

    expect(getLinks(await getPanel('Paris')).map(([name]) => name)).toEqual([
      'Engine Statistics',
      'Broker Statistics',
      labelResourcesStatus
    ]);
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
    initialize({ query: '?poller=2&view=full' });
    await screen.findByRole('region', { name: labelHostCheckLatency });
    await screen.findByRole('region', { name: 'poller-module' });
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
