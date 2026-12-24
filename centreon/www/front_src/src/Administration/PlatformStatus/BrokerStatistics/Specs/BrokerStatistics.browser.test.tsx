import { getRequestCalls } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import routeMap from '../../../../reactRoutes/routeMap';
import {
  labelNoPoller,
  labelPoller,
  labelPollersLoadFailed,
  labelRefresh,
  labelRetry
} from '../../translatedLabels';
import {
  labelAllEventTypes,
  labelBrokerCollectionDisabled,
  labelBrokerNotCollected,
  labelBrokerNotPublished,
  labelBrokerNotRenewed,
  labelBrokerOutdated,
  labelBrokersRunning,
  labelBrokerUnreadable,
  labelCollectionDisabled,
  labelConnected,
  labelConnectionsDown,
  labelDisconnected,
  labelEventsInQueue,
  labelEventsPerSecond,
  labelFailover,
  labelLastConnectionSuccess,
  labelNoBroker,
  labelNoConnection,
  labelNoEventType,
  labelOnePeerRetention,
  labelOutput,
  labelPeers,
  labelPollerNotFound,
  labelQueueFile,
  labelReadFilters,
  labelRefreshFailed,
  labelStatisticsLoadFailed,
  labelUnacknowledgedEvents,
  labelWriteFilters
} from '../translatedLabels';
import initialize, { interceptCentral, interceptPollers } from './initialize';
import {
  centralStatistics,
  masterBroker,
  pollerId,
  pollerStatistics
} from './statistics';

const getBroker = async (name: string): Promise<HTMLElement> =>
  screen.findByRole('region', { name });

const getRow = async (name: string): Promise<HTMLElement> =>
  (await screen.findByRole('rowheader', { name: new RegExp(`${name}( |$)`) }))
    .parentElement as HTMLElement;

const getFigure = async (label: string): Promise<string | null | undefined> =>
  (await screen.findByText(label, { selector: 'dt' })).nextElementSibling
    ?.textContent;

const getDetail = (label: string): string | null | undefined =>
  screen.getByText(label, { selector: 'dt' }).nextElementSibling?.textContent;

describe('Administration > Platform Status > Broker Statistics: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('opens on this server, whatever its rank among the pollers', async () => {
    initialize();

    expect(await getBroker('central-broker-master')).toBeVisible();
    expect(screen.getByLabelText(labelPoller)).toHaveValue('Central');
  });

  it('sums up the brokers of the poller, their peers included', async () => {
    initialize();

    expect(await getFigure(labelBrokersRunning)).toBe('1 out of 2');
    expect(await getFigure(labelConnectionsDown)).toBe('1 out of 5');
    // a column has the same name
    expect(await getFigure(labelEventsInQueue)).toBe('1,234');
    expect(await getFigure(labelEventsPerSecond)).toBe('9.43');
  });

  it('shows the connections of a broker, and one for each peer', async () => {
    initialize();

    const broker = within(await getBroker('central-broker-master'));
    expect(broker.getByText('Version 26.10.1')).toBeVisible();
    expect(broker.getByText('Updated on 10/05/2026 12:00:05 PM')).toBeVisible();
    expect(broker.getByText('unified_sql')).toBeVisible();
    expect(broker.getByText("l'tls (not loaded)")).toBeVisible();

    const sql = within(await getRow('central-broker-master-sql'));
    expect(sql.getByText(labelOutput)).toBeVisible();
    expect(sql.getByText(labelConnected)).toBeVisible();
    expect(sql.getByText('5.8')).toBeVisible();
    expect(sql.getByText('1,200')).toBeVisible();
    expect(sql.getByText('10/05/2026 12:00:00 PM')).toBeVisible();

    expect(await getRow('central-broker-master-input-1')).toBeVisible();
    expect(
      within(await getRow('central-broker-master-input-365')).getByText('3.63')
    ).toBeVisible();
    expect(
      within(await getRow('central-broker-master-rrd')).getByText(
        labelDisconnected
      )
    ).toBeVisible();
  });

  it('opens and closes the details of a connection', async () => {
    initialize();
    const name = 'central-broker-master-rrd';

    await userEvent.click(
      await screen.findByRole('button', { name: `Show the details of ${name}` })
    );

    expect(getDetail(labelLastConnectionSuccess)).toBe('-');
    expect(getDetail(labelQueueFile)).toBe(
      '/var/lib/centreon-broker/master.queue.rrd'
    );
    expect(getDetail(labelFailover)).toBe(labelConnected);
    expect(getDetail(labelReadFilters)).toBe(labelAllEventTypes);
    expect(getDetail(labelWriteFilters)).toBe(labelNoEventType);

    await userEvent.click(
      screen.getByRole('button', { name: `Hide the details of ${name}` })
    );

    expect(screen.queryByText(labelQueueFile)).toBeNull();
  });

  it('tells who joined a connection that listens', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Show the details of central-broker-master-input'
      })
    );

    expect(getDetail(labelPeers)).toBe('127.0.0.1:38734, 192.0.2.11:53341');
    expect(getDetail(labelOnePeerRetention)).toBe('No');

    await userEvent.click(
      screen.getByRole('button', {
        name: 'Hide the details of central-broker-master-input'
      })
    );
    await userEvent.click(
      screen.getByRole('button', {
        name: 'Show the details of central-broker-master-input-365'
      })
    );

    expect(getDetail(labelUnacknowledgedEvents)).toBe('36');
    expect(getDetail(labelQueueFile)).toBe('Yes');
    expect(screen.queryByText(labelPeers)).toBeNull();
  });

  it('tells which broker does not answer, without hiding the others', async () => {
    initialize();

    expect(
      within(await getBroker('central-rrd-master')).getByText(
        labelBrokerNotPublished
      )
    ).toBeVisible();
    expect(await getRow('central-broker-master-sql')).toBeVisible();
  });

  it('shows the poller picked, and keeps it in the URL', async () => {
    initialize();
    await getBroker('central-broker-master');

    await userEvent.click(screen.getByLabelText(labelPoller));
    await userEvent.click(await screen.findByText('Paris'));

    expect(
      within(await getBroker('poller-module')).getByText(
        labelBrokerCollectionDisabled
      )
    ).toBeVisible();
    expect(screen.getByText(labelCollectionDisabled)).toBeVisible();
    expect(screen.queryByText('central-broker-master')).toBeNull();
    expect(window.location.search).toBe('?poller=2');
  });

  it('does not show a poller under the name of another while it loads', async () => {
    initialize({ pollerDelay: 500 });
    await getBroker('central-broker-master');

    await userEvent.click(screen.getByLabelText(labelPoller));
    await userEvent.click(await screen.findByText('Paris'));

    await waitFor(() =>
      expect(
        screen.queryByRole('region', { name: 'central-broker-master' })
      ).toBeNull()
    );
    expect(screen.queryByRole('region', { name: 'poller-module' })).toBeNull();
    expect(await getBroker('poller-module')).toBeVisible();
  });

  it('looks for a poller by its name', async () => {
    initialize();
    await getBroker('central-broker-master');

    const input = screen.getByRole('combobox');
    await userEvent.click(input);
    await screen.findByText('Paris');
    await userEvent.clear(input);
    await userEvent.type(input, 'Par');

    await waitFor(
      () =>
        expect(
          getRequestCalls('getPollers')
            .at(-1)
            ?.request.url.searchParams.get('name[lk]')
        ).toBe('Par'),
      { timeout: 4000 }
    );
  });

  it('opens on the poller of the URL', async () => {
    initialize({ query: '?poller=2' });

    expect(await getBroker('poller-module')).toBeVisible();
    expect(screen.getByLabelText(labelPoller)).toHaveValue('Paris');
  });

  it.each(['?poller=%7B', '?poller=abc', '?poller=-1'])(
    'opens on this server when the URL names no poller: %s',
    async (query) => {
      initialize({ query });

      expect(await getBroker('central-broker-master')).toBeVisible();
    }
  );

  it('tells that the statistics of a poller are on their way', async () => {
    initialize({
      central: {
        ...pollerStatistics,
        is_collection_enabled: true,
        poller_id: 1
      }
    });

    expect(await screen.findByText(labelBrokerNotCollected)).toBeVisible();
    expect(screen.queryByText(labelCollectionDisabled)).toBeNull();
  });

  it('tells that the statistics are old, and counts nothing from them', async () => {
    initialize({
      central: {
        ...centralStatistics,
        brokers: [{ ...masterBroker, is_outdated: true }]
      }
    });

    expect(await screen.findByText(labelBrokerOutdated)).toBeVisible();
    expect(await getRow('central-broker-master-sql')).toBeVisible();
    expect(await getFigure(labelBrokersRunning)).toBe('0 out of 1');
    expect(await getFigure(labelConnectionsDown)).toBe('0 out of 0');
  });

  it('does not blame a poller for old statistics nothing renews', async () => {
    initialize({
      central: {
        ...centralStatistics,
        brokers: [{ ...masterBroker, is_outdated: true }],
        is_collection_enabled: false,
        is_local: false
      }
    });

    expect(await screen.findByText(labelBrokerNotRenewed)).toBeVisible();
    expect(screen.queryByText(labelBrokerOutdated)).toBeNull();
    expect(screen.getByText(labelCollectionDisabled)).toBeVisible();
  });

  it('tells what it cannot read', async () => {
    initialize({
      central: {
        ...centralStatistics,
        brokers: [
          {
            endpoints: [],
            failure: 'unreadable',
            is_outdated: false,
            modules: [],
            name: 'broken'
          },
          { ...masterBroker, endpoints: [], modules: [] }
        ]
      }
    });

    expect(await screen.findByText(labelBrokerUnreadable)).toBeVisible();
    expect(screen.getByText(labelNoConnection)).toBeVisible();
  });

  it('tells that no broker publishes its statistics', async () => {
    initialize({ central: { ...centralStatistics, brokers: [] } });

    expect(await screen.findByText(labelNoBroker)).toBeVisible();
    expect(screen.queryByText(labelBrokersRunning)).toBeNull();
  });

  it('tells that the poller is not found', async () => {
    initialize({ centralStatus: 404, query: '?poller=1' });

    expect(await screen.findByText(labelPollerNotFound)).toBeVisible();
  });

  it('tells that there is no poller to show', async () => {
    initialize({ pollers: [] });

    expect(await screen.findByText(labelNoPoller)).toBeVisible();
  });

  it('loads the statistics again after a failure', async () => {
    initialize({ centralStatus: 500 });
    expect(await screen.findByText(labelStatisticsLoadFailed)).toBeVisible();

    interceptCentral(centralStatistics);
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));

    expect(await getBroker('central-broker-master')).toBeVisible();
  });

  it('keeps the last statistics when a refresh fails', async () => {
    initialize();
    await getBroker('central-broker-master');

    interceptCentral({}, 500);
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    expect(await screen.findByText(labelRefreshFailed)).toBeVisible();
    expect(await getBroker('central-broker-master')).toBeVisible();

    interceptCentral(centralStatistics);
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    await waitFor(() =>
      expect(screen.queryByText(labelRefreshFailed)).toBeNull()
    );
  });

  it('opens on the first poller when this server is out of the access rights', async () => {
    initialize({
      pollers: [{ id: pollerId, is_local: false, name: 'Paris' }]
    });

    expect(await getBroker('poller-module')).toBeVisible();
    expect(screen.getByLabelText(labelPoller)).toHaveValue('Paris');
  });

  it('loads the pollers again after a failure', async () => {
    initialize({ pollersStatus: 500 });
    expect(await screen.findByText(labelPollersLoadFailed)).toBeVisible();

    interceptPollers();
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));

    expect(await getBroker('central-broker-master')).toBeVisible();
  });

  it('refreshes on demand, and keeps the details open', async () => {
    initialize();
    await userEvent.click(
      await screen.findByRole('button', {
        name: 'Show the details of central-broker-master-rrd'
      })
    );

    interceptCentral({
      ...centralStatistics,
      brokers: [{ ...masterBroker, version: '26.10.2' }]
    });
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    expect(await screen.findByText('Version 26.10.2')).toBeVisible();
    expect(screen.getByText(labelQueueFile)).toBeVisible();
  });

  it('refreshes by itself', async () => {
    initialize({ refreshInterval: 1 });
    await getBroker('central-broker-master');

    interceptCentral({
      ...centralStatistics,
      brokers: [{ ...masterBroker, version: '26.10.2' }]
    });

    await waitFor(
      () => expect(screen.getByText('Version 26.10.2')).toBeVisible(),
      { timeout: 4000 }
    );
    // every second, not without a pause
    expect(getRequestCalls('getCentral').length).toBeLessThan(6);
  });

  it('leads to the same poller on the other pages', async () => {
    initialize();

    const links = within(
      await screen.findByRole('navigation', { name: 'See also' })
    ).getAllByRole('link');

    expect(links.map((link) => link.getAttribute('href'))).toEqual(
      expect.arrayContaining([
        `${routeMap.pollerPerformance}?poller=1&tab=brokers`,
        `${routeMap.engineStatistics}?poller=1`
      ])
    );
    expect(links).toHaveLength(4);
  });
});
