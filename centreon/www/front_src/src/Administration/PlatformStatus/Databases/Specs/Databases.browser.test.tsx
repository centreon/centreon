import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelRefresh, labelRetry } from '../../translatedLabels';
import {
  labelAllCleaned,
  labelBiggestTables,
  labelBusiestServerConnections,
  labelCleaningLate,
  labelConfigurationServer,
  labelConnectionsUsed,
  labelDatabaseServer,
  labelDatabasesLoadFailed,
  labelDaysHeld,
  labelExpectedSize,
  labelHistory,
  labelLastPartition,
  labelLate,
  labelNeverCleaned,
  labelNewDataPerDay,
  labelNotPartitioned,
  labelOldestDay,
  labelOpenRetentionSettings,
  labelRefreshFailed,
  labelShowDays,
  labelStopped,
  labelStorage,
  labelTodayInProgress,
  labelTotalSize,
  labelUnused,
  labelUpcoming
} from '../translatedLabels';
import { buildPartitions, healthyDatabases, healthyTables } from './databases';
import initialize, { interceptDatabases } from './initialize';

const getFigure = async (label: string): Promise<string | null | undefined> =>
  (await screen.findAllByText(label, { selector: 'dt' }))[0].nextElementSibling
    ?.textContent;

const withTable = (change: object): object => ({
  ...healthyDatabases,
  partitioned_tables: [
    healthyTables[0],
    { ...healthyTables[1], ...change },
    ...healthyTables.slice(2)
  ]
});

describe('Administration > Platform Status > Databases: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('sums up the size of the databases, and where it goes', async () => {
    initialize();

    // (200 + 10 + 2 + 4 MB, and 10 times 16 kB) with their indexes
    expect(await getFigure(labelTotalSize)).toBe('324 MB');
    // the last days of each table, with their indexes
    expect(await getFigure(labelNewDataPerDay)).toBe('31.6 MB');
    expect(await getFigure(labelExpectedSize)).toBe('11.3 GB');
    expect(await getFigure(labelConnectionsUsed)).toBe('22 out of 151');

    const storage = within(screen.getByRole('region', { name: labelStorage }));
    expect(storage.getByText('300 MB')).toBeVisible();
    expect(storage.getByText('92.5%')).toBeVisible();
    const server = within(
      screen.getByRole('region', { name: labelDatabaseServer })
    );
    expect(server.getByText('MariaDB 11.8.10')).toBeVisible();
  });

  it('tells next to the history that every table is fine', async () => {
    initialize();

    const history = within(
      await screen.findByRole('region', { name: labelHistory })
    );
    expect(history.getByText(labelAllCleaned)).toBeVisible();
    expect(screen.queryByRole('alert')).not.toBeInTheDocument();
  });

  it.each([
    {
      change: { partitions: [], state: 'not_partitioned' },
      kind: 'is not split by day',
      label: labelNotPartitioned
    },
    {
      change: { state: 'late' },
      kind: 'misses days to come',
      label: labelLate
    },
    {
      change: { state: 'stopped' },
      kind: 'has no partition left',
      label: labelStopped
    },
    {
      change: { is_cleaning_late: true },
      kind: 'holds days older than its retention',
      label: labelCleaningLate
    },
    {
      change: { retention_in_days: null },
      kind: 'is never cleaned',
      label: labelNeverCleaned
    }
  ])('warns when a table $kind', async ({ change, label }) => {
    initialize({ databases: withTable(change) });

    const [alert] = await screen.findAllByRole('alert');
    expect(within(alert).getByText(label)).toBeVisible();
    expect(within(alert).getByText('logs')).toBeVisible();
    expect(screen.queryByText(labelAllCleaned)).not.toBeInTheDocument();
    // the one to look at is the one shown
    expect(screen.getByRole('button', { name: /Event logs/ })).toHaveAttribute(
      'aria-pressed',
      'true'
    );
  });

  it('leads to the retention settings when a table is never cleaned', async () => {
    initialize({ databases: withTable({ retention_in_days: null }) });

    expect(
      await screen.findByRole('link', { name: labelOpenRetentionSettings })
    ).toHaveAttribute('href', '/main.php?p=50118&o=storage');
    // it grows without limit
    expect(await getFigure(labelExpectedSize)).toBe('-');
  });

  it('leads nowhere when the retention settings are out of reach', async () => {
    initialize({
      canOpenParameters: false,
      databases: withTable({ retention_in_days: null })
    });

    expect(await screen.findByText(labelNeverCleaned)).toBeVisible();
    expect(screen.queryByRole('link')).not.toBeInTheDocument();
  });

  it('averages the last seven days that are over', async () => {
    const megabyte = 1024 * 1024;
    initialize({
      databases: {
        ...healthyDatabases,
        partitioned_tables: [
          {
            ...healthyTables[0],
            partitions: buildPartitions({
              size: 0,
              // today, the seven days before, then one that is too old
              sizes: [1, 2, 4, 6, 8, 10, 12, 14, 900].map(
                (size) => size * megabyte
              )
            })
          }
        ]
      }
    });

    // 8 MB a day, with their indexes
    expect(await getFigure(labelNewDataPerDay)).toBe('12 MB');
  });

  it('does not tell what comes in when a table cannot tell it', async () => {
    initialize({
      databases: withTable({ partitions: [], state: 'not_partitioned' })
    });

    expect(await getFigure(labelNewDataPerDay)).toBe('-');
    expect(await getFigure(labelExpectedSize)).toBe('-');
  });

  it('tells each problem once, the worst first, above the figures', async () => {
    initialize({
      databases: {
        ...healthyDatabases,
        partitioned_tables: [
          { ...healthyTables[0], is_cleaning_late: true },
          { ...healthyTables[1], is_cleaning_late: true },
          { ...healthyTables[2], state: 'stopped' },
          healthyTables[3]
        ]
      }
    });

    const alerts = await screen.findAllByRole('alert');
    expect(alerts).toHaveLength(2);
    expect(within(alerts[0]).getByText(labelStopped)).toBeVisible();
    expect(alerts[0]).toHaveClass('MuiAlert-colorError');
    expect(within(alerts[1]).getByText('data_bin')).toBeVisible();
    expect(within(alerts[1]).getByText('logs')).toBeVisible();
    expect(alerts[1]).toHaveClass('MuiAlert-colorWarning');
    expect(
      alerts[1].compareDocumentPosition(
        screen.getByText(labelTotalSize, { selector: 'dt' })
      )
    ).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
  });

  it('shows both servers when the databases are apart', async () => {
    const [server] = healthyDatabases.servers;
    initialize({
      databases: {
        ...healthyDatabases,
        servers: [
          { ...server, roles: ['monitoring'] },
          { ...server, connection_count: 140, roles: ['configuration'] }
        ]
      }
    });

    expect(
      await screen.findByRole('region', { name: labelDatabaseServer })
    ).toBeVisible();
    const configuration = within(
      screen.getByRole('region', { name: labelConfigurationServer })
    );
    expect(configuration.getByText('140 out of 151')).toBeVisible();
    expect(await getFigure(labelBusiestServerConnections)).toBe(
      '140 out of 151'
    );
  });

  it('shows the days of the table picked', async () => {
    initialize();

    expect(await getFigure(labelDaysHeld)).toBe('10 days');
    await userEvent.click(screen.getByRole('button', { name: /Event logs/ }));
    const chart = screen.getByRole('img', { name: /of logs/ });

    // ten days held, today last, then ten days ready
    const { width } = chart.getBoundingClientRect();
    await userEvent.pointer({
      coords: {
        clientX: chart.getBoundingClientRect().left + (width * 9.5) / 20,
        clientY: chart.getBoundingClientRect().top + 50
      },
      target: chart
    });

    const details = within(screen.getByRole('tooltip'));
    expect(details.getByText(labelTodayInProgress)).toBeVisible();
    expect(details.getByText('1.5 MB')).toBeVisible();
    expect(details.getByText('270K')).toBeVisible();
  });

  it('leaves out the empty days before the first data', async () => {
    const [first, second, ...others] = buildPartitions({
      size: 2 * 1024 * 1024
    });
    initialize({
      databases: {
        ...healthyDatabases,
        partitioned_tables: [
          {
            ...healthyTables[0],
            // a new platform, which has had data since yesterday
            partitions: [
              ...[first, second, ...others.slice(0, 6)].map((partition) => ({
                ...partition,
                data_size: 16384,
                index_size: 0,
                row_count: 0
              })),
              ...others.slice(6)
            ]
          }
        ]
      }
    });

    expect(await getFigure(labelDaysHeld)).toBe('2 days');
    expect(await getFigure(labelNewDataPerDay)).toBe('3 MB');
    const yesterday = new Date(Date.now() - 24 * 3600 * 1000);
    expect(await getFigure(labelOldestDay)).toBe(
      yesterday.toLocaleDateString('en-US', {
        day: '2-digit',
        month: '2-digit',
        timeZone: 'UTC',
        year: 'numeric'
      })
    );
  });

  it('dates the availability from the day it is about', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('button', { name: /Host availability/ })
    );
    await userEvent.click(screen.getByRole('button', { name: labelShowDays }));

    const history = within(screen.getByRole('region', { name: labelHistory }));
    // the one of today is written tonight, in the partition of tomorrow
    const [today] = history.getAllByRole('row', {
      name: new RegExp(labelTodayInProgress)
    });
    expect(within(today).getAllByRole('cell')[0]).toHaveTextContent(/^0$/);
    expect(await getFigure(labelDaysHeld)).toBe('10 days');
  });

  it('gives the same days in a table', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('button', { name: labelShowDays })
    );

    const history = within(screen.getByRole('region', { name: labelHistory }));
    expect(history.getAllByRole('row')).toHaveLength(21);
    expect(history.getAllByText('270,000')).toHaveLength(10);
    expect(history.getAllByText(labelTodayInProgress)).toHaveLength(1);
    expect(history.getAllByText(labelUpcoming)).toHaveLength(10);
  });

  it('shows what piles up out of the days', async () => {
    initialize({
      databases: withTable({
        partitions: buildPartitions({
          aheadDays: 0,
          restRows: 5000,
          size: 1024
        }),
        state: 'stopped'
      })
    });

    await userEvent.click(
      await screen.findByRole('button', { name: labelShowDays })
    );

    const history = within(screen.getByRole('region', { name: labelHistory }));
    const [, newest] = history.getAllByRole('row');
    expect(within(newest).getByText(labelLastPartition)).toBeVisible();
    expect(within(newest).getByText('5,000')).toBeVisible();
  });

  it('lists the biggest tables, then all of them', async () => {
    initialize();

    const tables = within(
      await screen.findByRole('region', { name: labelBiggestTables })
    );
    expect(tables.getByText(labelUnused)).toBeVisible();
    expect(
      tables.getAllByRole('rowheader').map(({ textContent }) => textContent)
    ).toEqual(expect.arrayContaining(['data_bin', 'logs', 'host']));
    expect(tables.getAllByRole('rowheader')).toHaveLength(10);

    await userEvent.click(
      tables.getByRole('button', { name: /Show all the tables/ })
    );
    expect(tables.getAllByRole('rowheader')).toHaveLength(14);
  });

  it('reads the databases again when asked', async () => {
    initialize();
    await waitForRequest('getDatabases');
    await screen.findByText(labelAllCleaned);

    interceptDatabases(withTable({ state: 'late' }));
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    expect(await screen.findByText(labelLate)).toBeVisible();
  });

  it('keeps the figures, and tells it, when a refresh fails', async () => {
    initialize();
    await screen.findByText(labelAllCleaned);

    interceptDatabases({}, 500);
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    expect(await screen.findByText(labelRefreshFailed)).toBeVisible();
    expect(await getFigure(labelTotalSize)).toBe('324 MB');
    expect(await getFigure(labelDaysHeld)).toBe('10 days');
  });

  it('offers to load the databases again after a failure', async () => {
    initialize({ statusCode: 500 });
    expect(await screen.findByText(labelDatabasesLoadFailed)).toBeVisible();

    interceptDatabases(healthyDatabases);
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));

    expect(await screen.findByText(labelAllCleaned)).toBeVisible();
  });
});
