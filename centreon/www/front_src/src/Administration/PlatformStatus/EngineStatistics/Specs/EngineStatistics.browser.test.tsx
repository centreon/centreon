import { waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import routeMap from '../../../../reactRoutes/routeMap';
import { labelRefresh, labelRetry } from '../../translatedLabels';
import {
  labelAverageHostLatency,
  labelAverageServiceLatency,
  labelHostCheckLatency,
  labelHostStatuses,
  labelHostsCheckedIn5Minutes,
  labelLast7Days,
  labelNoMeasure,
  labelNoMeasureOverPeriod,
  labelPeriodLimits,
  labelPollerNotFound,
  labelServicesCheckedIn5Minutes,
  labelStatisticsLoadFailed
} from '../translatedLabels';
import initialize, { interceptCentral } from './initialize';
import { centralStatistics } from './statistics';

const getFigure = async (label: string): Promise<string | null | undefined> =>
  (await screen.findByText(label, { selector: 'dt' })).nextElementSibling
    ?.textContent;

const getPeriod = (url: URL): { end: number; start: number } => ({
  end: new Date(url.searchParams.get('end') as string).getTime(),
  start: new Date(url.searchParams.get('start') as string).getTime()
});

const day = 24 * 3600 * 1000;

describe('Administration > Platform Status > Engine Statistics: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('shows the last day of this server, and sums up its last measures', async () => {
    initialize();

    const { request } = await waitForRequest('getCentral');
    const { end, start } = getPeriod(request.url);
    expect(end - start).toBe(day);

    expect(await getFigure(labelAverageHostLatency)).toBe('0.25 s');
    expect(await getFigure(labelAverageServiceLatency)).toBe('1.5 s');
    expect(await getFigure(labelHostsCheckedIn5Minutes)).toBe('1,234');
    expect(await getFigure(labelServicesCheckedIn5Minutes)).toBe('56');
  });

  it('shows a chart for each thing measured, with its metrics', async () => {
    initialize();

    expect(await screen.findAllByRole('heading', { level: 2 })).toHaveLength(9);
    const statuses = within(
      screen.getByRole('region', { name: labelHostStatuses })
    );
    expect(await statuses.findByText('Unreachable')).toBeVisible();
    expect(statuses.getByText('Down')).toBeVisible();
  });

  it('loads the period picked, and moves it up to now when it refreshes', async () => {
    initialize();
    await waitForRequest('getCentral');
    await screen.findByRole('region', { name: labelHostCheckLatency });

    await userEvent.click(screen.getByRole('button', { name: labelLast7Days }));

    const { request: first } = await waitForRequest('getCentral');
    const { end, start } = getPeriod(first.url);
    expect(Math.round((end - start) / day)).toBe(7);

    await new Promise((resolve) => setTimeout(resolve, 1100));
    await userEvent.click(screen.getByRole('button', { name: labelRefresh }));

    const { request: second } = await waitForRequest('getCentral');
    expect(getPeriod(second.url).end).toBeGreaterThan(end);
  });

  it('explains the limits of a period it does not load', async () => {
    initialize();
    await waitForRequest('getCentral');

    const [start] = await screen.findAllByPlaceholderText(/YYYY/);
    await userEvent.click(start);
    // a click selects the month: the year is two fields further
    await userEvent.keyboard('{ArrowRight}{ArrowRight}2003');

    expect(await screen.findByText(labelPeriodLimits)).toBeVisible();
  });

  it('tells that nothing was measured', async () => {
    initialize({ central: { ...centralStatistics, charts: [], times: [] } });

    expect(await screen.findByText(labelNoMeasure)).toBeVisible();
  });

  it('tells that nothing was measured over the period', async () => {
    initialize({
      central: {
        ...centralStatistics,
        charts: [
          {
            metrics: [{ name: 'up', values: [null, null] }],
            name: 'host_statuses'
          }
        ],
        times: centralStatistics.times.slice(0, 2)
      }
    });

    expect(await screen.findByText(labelNoMeasureOverPeriod)).toBeVisible();
  });

  it('gives no figure for what was not measured', async () => {
    initialize({
      central: {
        ...centralStatistics,
        charts: centralStatistics.charts.slice(0, 1)
      }
    });

    expect(await getFigure(labelAverageHostLatency)).toBe('0.25 s');
    expect(await getFigure(labelAverageServiceLatency)).toBe('-');
    expect(await getFigure(labelServicesCheckedIn5Minutes)).toBe('-');
  });

  it('tells that the poller is not found', async () => {
    initialize({ centralStatus: 404 });

    expect(await screen.findByText(labelPollerNotFound)).toBeVisible();
  });

  it('loads the statistics again after a failure', async () => {
    initialize({ centralStatus: 500 });
    expect(await screen.findByText(labelStatisticsLoadFailed)).toBeVisible();

    interceptCentral(centralStatistics);
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));

    await waitFor(() =>
      expect(
        screen.getByRole('region', { name: labelHostCheckLatency })
      ).toBeVisible()
    );
  });

  it('leads to the same poller on the other pages', async () => {
    initialize();

    const links = within(
      await screen.findByRole('navigation', { name: 'See also' })
    ).getAllByRole('link');

    expect(links.map((link) => link.getAttribute('href'))).toEqual(
      expect.arrayContaining([
        `${routeMap.pollerPerformance}?poller=1`,
        `${routeMap.brokerStatistics}?poller=1`
      ])
    );
    expect(links).toHaveLength(4);
  });
});
