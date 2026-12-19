import { getRequestCalls } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { periodAtom, selectedMetricsAtom } from '../atoms';
import {
  labelAnalyzeTrends,
  labelBack,
  labelChartType,
  labelLast6Hours,
  labelLastDay,
  labelLastMonth,
  labelLastWeek,
  labelMetricsRemoved,
  labelShowThresholds,
  labelStatus,
  labelTrends
} from '../translatedLabels';
import initialize, { restoreLocation } from './initialize';
import {
  hostName,
  interceptSeriesAndStatus,
  listedServices,
  metricIdsOf
} from './utils';

/** Long enough for a few charts to fetch, measure and draw. */
const chartTimeout = { timeout: 10_000 };

const trendPeriodLabels = [
  labelLast6Hours,
  labelLastDay,
  labelLastWeek,
  labelLastMonth
];

/** The metric ids of every series request sent so far. */
const requestedSeries = (): Array<Array<number>> =>
  getRequestCalls('getData').map(({ request }) =>
    request.url.searchParams.getAll('metric_id[]').map(Number)
  );

/** The overlay LineChart (@centreon/ui) draws over the plot of a chart, which has no role of its own. */
const plots = (): Array<HTMLElement> =>
  screen.queryAllByTestId('graph-interaction-zone');

const waitForChartsDrawn = async (count: number): Promise<void> => {
  await waitFor(() => {
    expect(plots()).toHaveLength(count);
  }, chartTimeout);
};

/** Presses on a plot, moves over a fifth of it, and releases, as a pointer dragging does. */
const dragOver = async (plot: HTMLElement): Promise<void> => {
  const { left, top, width } = plot.getBoundingClientRect();
  const at = (share: number): { clientX: number; clientY: number } => ({
    clientX: left + width * share,
    clientY: top + 40
  });

  await userEvent.pointer([
    { coords: at(0.2), target: plot },
    { coords: at(0.2), keys: '[MouseLeft>]', target: plot },
    { coords: at(0.3), target: plot },
    { coords: at(0.4), target: plot },
    { coords: at(0.4), keys: '[/MouseLeft]', target: plot }
  ]);
};

const linkTo = (service: string): string =>
  `?host=${hostName}&service=${encodeURIComponent(service)}`;

describe('Performance graphs', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  afterEach(() => {
    restoreLocation();
  });

  it('draws the metrics picked, with the status bar of their service', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('checkbox', { name: new RegExp(`^${hostName}`) })
    );
    await userEvent.click(
      await screen.findByRole('checkbox', { name: /^Cpu/ })
    );
    await userEvent.click(
      await screen.findByRole('checkbox', { name: /^user/ })
    );

    await waitFor(() => {
      expect(requestedSeries()).toContainEqual([
        metricIdsOf(listedServices[0])[0]
      ]);
    });
    await waitForChartsDrawn(1);
    expect(screen.getByRole('region', { name: labelStatus })).toBeVisible();
  });

  it('styles a curve from a right-click in the legend', async () => {
    initialize({ search: linkTo('Cpu') });
    await waitForChartsDrawn(1);

    await userEvent.pointer({
      keys: '[MouseRight]',
      target: screen.getByText('user')
    });

    const menu = await screen.findByRole('menu');
    expect(within(menu).getByText(labelChartType)).toBeVisible();
  });

  it('compares the selection over four periods, each with its status bar, and comes back', async () => {
    initialize({ search: linkTo('Disk /') });
    await waitForChartsDrawn(1);

    await userEvent.click(
      screen.getByRole('button', { name: labelAnalyzeTrends })
    );

    await waitForChartsDrawn(4);
    trendPeriodLabels.forEach((name) => {
      const period = screen.getByRole('region', { name });
      expect(
        within(period).getByRole('region', { name: labelStatus })
      ).toBeInTheDocument();
    });
    // the threshold lines LineChart (@centreon/ui) draws have no role
    expect(screen.queryAllByTestId('warning-line-80')).toHaveLength(0);

    await userEvent.click(screen.getByLabelText(labelShowThresholds));

    // LineChart draws a chart once it is in view: each one is scrolled to
    for (const name of trendPeriodLabels) {
      const period = screen.getByRole('region', { name });
      period.scrollIntoView();
      await waitFor(() => {
        expect(
          within(period).getAllByTestId('warning-line-80').length
        ).toBeGreaterThan(0);
      }, chartTimeout);
    }

    await userEvent.click(screen.getByRole('button', { name: labelBack }));

    await waitForChartsDrawn(1);
    expect(
      screen.getByRole('button', { name: labelAnalyzeTrends })
    ).toBeVisible();
  });

  it('styles a curve of the trends from a right-click in its legend, and does not zoom from a trends chart', async () => {
    const { store } = initialize({ search: linkTo('Cpu') });
    await waitForChartsDrawn(1);
    await userEvent.click(
      screen.getByRole('button', { name: labelAnalyzeTrends })
    );
    const trendPeriod = await screen.findByRole('region', {
      name: labelLast6Hours
    });
    await waitFor(() => {
      expect(
        within(trendPeriod).getByTestId('graph-interaction-zone')
      ).toBeVisible();
    }, chartTimeout);
    const period = store.get(periodAtom);

    await dragOver(within(trendPeriod).getByTestId('graph-interaction-zone'));

    expect(store.get(periodAtom)).toBe(period);

    await userEvent.pointer({
      keys: '[MouseRight]',
      target: within(trendPeriod).getByText('user')
    });

    const menu = await screen.findByRole('menu');
    expect(within(menu).getByText(labelChartType)).toBeVisible();
  });

  it('deselects a metric no longer available and says so', async () => {
    const [user, system] = metricIdsOf(listedServices[0]);
    const { store } = initialize({
      missingMetricIds: [system],
      search: linkTo('Cpu')
    });

    expect(await screen.findByText(labelMetricsRemoved)).toBeInTheDocument();
    await waitFor(() => {
      expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([
        user
      ]);
    });
    await waitFor(() => {
      expect(requestedSeries()).toContainEqual([user]);
    });
  });

  it('deselects a metric no longer available from the trends once, and says so once', async () => {
    const [user, system] = metricIdsOf(listedServices[0]);
    const { store } = initialize({
      maxSnackbars: trendPeriodLabels.length,
      search: linkTo('Cpu')
    });
    await waitForChartsDrawn(1);
    // from now on, the API no longer serves system: each period of the trends is refused
    interceptSeriesAndStatus({
      missingMetricIds: [system],
      services: listedServices
    });

    await userEvent.click(
      screen.getByRole('button', { name: labelAnalyzeTrends })
    );

    await waitFor(() => {
      expect(store.get(selectedMetricsAtom).map(({ id }) => id)).toEqual([
        user
      ]);
    });
    // the four periods are drawn again without it
    await waitFor(() => {
      expect(
        requestedSeries().filter((ids) => ids.join() === String(user)).length
      ).toBeGreaterThanOrEqual(trendPeriodLabels.length);
    }, chartTimeout);
    expect(screen.getAllByText(labelMetricsRemoved)).toHaveLength(1);
    expect(
      screen.getByRole('heading', { name: new RegExp(`^${labelTrends}`) })
    ).toBeVisible();
  });

  it('zooms into the range dragged over the chart', async () => {
    const { store } = initialize({ search: linkTo('Cpu') });
    await waitForChartsDrawn(1);
    const [plot] = plots();
    const { left, top, width } = plot.getBoundingClientRect();
    const at = (share: number): { clientX: number; clientY: number } => ({
      clientX: left + width * share,
      clientY: top + 40
    });

    await userEvent.pointer([
      { coords: at(0.2), target: plot },
      { coords: at(0.2), keys: '[MouseLeft>]', target: plot },
      { coords: at(0.35), target: plot },
      { coords: at(0.5), target: plot },
      { coords: at(0.5), keys: '[/MouseLeft]', target: plot }
    ]);

    await waitFor(() => {
      expect(store.get(periodAtom)?.id).toBeNull();
    });
    const zoomed = store.get(periodAtom);
    await waitFor(() => {
      expect(
        getRequestCalls('getData').some(
          ({ request }) =>
            request.url.searchParams.get('start') === zoomed?.start
        )
      ).toBe(true);
    });
  });

  it('labels the time axis in the time zone of the user', async () => {
    // 00:00 to 06:00 UTC is 09:00 to 15:00 in Tokyo
    initialize({
      search: `${linkTo('Cpu')}&start=2026-12-10T00:00:00.000Z&end=2026-12-10T06:00:00.000Z`,
      timezone: 'Asia/Tokyo'
    });
    await waitForChartsDrawn(1);

    // the ticks are svg text with no role: read through the bottom axis visx draws
    const ticks = (): Array<string> =>
      [
        ...(plots()[0]
          .closest('svg')
          ?.querySelectorAll('.visx-axis-bottom text') ?? [])
      ].map((tick) => tick.textContent ?? '');
    await waitFor(() => {
      expect(ticks()).toContain('12:00 PM');
    });
    expect(ticks()).not.toContain('3:00 AM');
  });
});
