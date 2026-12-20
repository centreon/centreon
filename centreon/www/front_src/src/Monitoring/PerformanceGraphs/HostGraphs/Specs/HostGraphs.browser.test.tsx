import { Method } from '@centreon/ui';

import {
  getRequestCalls,
  interceptRequest,
  waitForRequest
} from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { HttpResponse } from 'msw';

import { dataEndpoint, statusHistoryEndpoint } from '../../api/endpoints';
import {
  displayAtom,
  hostGraphsShowThresholdsAtom,
  periodAtom,
  selectedMetricsAtom
} from '../../atoms';
import { defaultDisplay, type GraphDisplay } from '../../Display/models';
import { hostGraphsPath, performanceGraphsPath } from '../../deepLink';
import { maxSelectedMetrics, type PerformanceMetric } from '../../models';
import {
  hostId,
  hostName,
  listedServices,
  manyServices,
  metricIdsOf,
  pagedServices,
  type Service,
  seriesFailureMessage,
  splitServices,
  statusFailureMessage,
  switchServices,
  toPerformanceData,
  toStatusHistory
} from '../../Specs/utils';
import {
  labelBack,
  labelCsvExportCut,
  labelCsvExportFailed,
  labelExportToCsv,
  labelGraphMetricsCut,
  labelGraphMetricsGone,
  labelGraphMetricsLeftOut,
  labelGraphMetricsMayBeCut,
  labelHostGraphs,
  labelHostGraphsTitle,
  labelHostGraphsUnavailable,
  labelHostMetricsCut,
  labelHostNotFound,
  labelHostNotFoundDescription,
  labelLast6Hours,
  labelLast7Days,
  labelLastDay,
  labelLastMonth,
  labelLastWeek,
  labelLinkGraphNotFound,
  labelLinkPeriodIgnored,
  labelMetricsRemoved,
  labelNoHostInLink,
  labelOneColumn,
  labelOpenTrendsOf,
  labelResetZoom,
  labelRetry,
  labelSeveralHostsMatch,
  labelShowThresholds,
  labelStatus,
  labelStatusUnavailable,
  labelTrends,
  labelTwoColumns,
  labelUnreadableAnswer
} from '../../translatedLabels';
import { objectUrlLifetime } from '../downloadFile';
import { maxHostGraphMetrics } from '../models';
import { preloadMargin } from '../useIsInView';
import initialize, {
  homonymHostId,
  loginPageResponse,
  metricsFailureMessage,
  restoreLocation
} from './initialize';

/** Long enough for a few charts to fetch, measure and draw. */
const chartTimeout = { timeout: 10_000 };

const interpolate = (label: string, values: Record<string, unknown>): string =>
  Object.entries(values).reduce(
    (text, [key, value]) => text.replace(`{{${key}}}`, String(value)),
    label
  );

const trendPeriodLabels = [
  labelLast6Hours,
  labelLastDay,
  labelLastWeek,
  labelLastMonth
];

const titleOf = (host: string): string =>
  interpolate(labelHostGraphsTitle, { host });

const trendsTitleOf = (service: string): string =>
  `${labelTrends} · ${hostName} · ${service}`;

/** The title of the page header, which @centreon/ui labels with a fixed name. */
const pageTitle = (): HTMLElement =>
  screen.getByRole('heading', { name: 'page header title' });

const graphCard = (name: string): HTMLElement =>
  screen.getByRole('article', { name });

/** The graph cards, in the order of the page. */
const graphCards = (): Array<HTMLElement> => screen.queryAllByRole('article');

/** The name of the title button of a card, which ends with its service name. */
const openTrendsName = new RegExp(
  `^${labelOpenTrendsOf.replace('{{name}}', '')}`
);

/** The service names the graph cards are titled with, in the order of the page. */
const cardNames = (): Array<string | null> =>
  graphCards().map(
    (card) =>
      within(card).getByRole('button', { name: openTrendsName }).textContent
  );

/** A service with more metrics than a graph draws. */
const crowded: Service = {
  metrics: Array.from(
    { length: maxSelectedMetrics + 4 },
    (_, index) => `m${index}`
  ),
  name: 'Crowded',
  performanceServiceId: 400
};

/** The services of another host named as the host of the tests. */
const homonymServices: Array<Service> = [
  { metrics: ['load'], name: 'Load', performanceServiceId: 901 }
];

/** The overlay LineChart (@centreon/ui) draws over the plot of a chart, which has no role of its own. */
const plotOf = (card: HTMLElement): HTMLElement =>
  within(card).getByTestId('graph-interaction-zone');

/** The metric ids of every series request sent so far. */
const requestedSeries = (): Array<Array<number>> =>
  getRequestCalls('getData').map(({ request }) =>
    request.url.searchParams.getAll('metric_id[]').map(Number)
  );

/** The metric ids of the series requests sent over the given period, as `<start>/<end>`. */
const seriesOver = (period: string): Array<Array<number>> =>
  getRequestCalls('getData')
    .filter(
      ({ request }) =>
        `${request.url.searchParams.get('start')}/${request.url.searchParams.get('end')}` ===
        period
    )
    .map(({ request }) =>
      request.url.searchParams.getAll('metric_id[]').map(Number)
    );

/** The performance service ids of every status history request sent so far. */
const requestedStatuses = (): Array<Array<number>> =>
  getRequestCalls('getStatusHistory').map(({ request }) =>
    request.url.searchParams.getAll('performance_service_id[]').map(Number)
  );

const requestedPages = (): Array<string | null> =>
  getRequestCalls('getHostMetrics').map(({ request }) =>
    request.url.searchParams.get('page')
  );

const requestedHostIds = (): Array<string | null> =>
  getRequestCalls('getHostMetrics').map(({ request }) =>
    request.url.searchParams.get('host_id[in][]')
  );

const searchParameter = (name: string): string | null =>
  new URLSearchParams(window.location.search).get(name);

/** Presses on a chart, moves by some pixels, and releases, as a pointer does. */
const dragOver = async ({
  card,
  from,
  by
}: {
  by: number;
  card: HTMLElement;
  /** Where the press is, as a share of the width of the plot. */
  from: number;
}): Promise<void> => {
  const plot = plotOf(card);
  const { left, top, width } = plot.getBoundingClientRect();
  const at = (x: number): { clientX: number; clientY: number } => ({
    clientX: x,
    clientY: top + 40
  });
  const start = left + width * from;

  await userEvent.pointer([
    { coords: at(start), target: plot },
    { coords: at(start), keys: '[MouseLeft>]', target: plot },
    { coords: at(start + by / 2), target: plot },
    { coords: at(start + by), target: plot },
    { coords: at(start + by), keys: '[/MouseLeft]', target: plot }
  ]);
};

/** A date as the CSV file name writes it: 20261210T080000Z. */
const toFileNameDate = (date: string): string =>
  new Date(date)
    .toISOString()
    .replace(/\.\d{3}Z$/, 'Z')
    .replace(/[-:]/g, '');

/** The values the fixture draws for a metric: (index × metric id) mod 97. */
const fixtureValue = (metricId: number, index: number): number =>
  (index * metricId) % 97;

/** Spies on the downloads the page starts, and gives back the files it saved, by name. */
const spyOnDownloads = (): Array<{
  content: Promise<string>;
  name: string;
}> => {
  const files: Array<{ content: Promise<string>; name: string }> = [];
  const blobs = new Map<string, Blob>();
  rs.spyOn(URL, 'createObjectURL').mockImplementation((blob) => {
    const url = `blob:${blobs.size}`;
    blobs.set(url, blob as Blob);

    return url;
  });
  rs.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);
  rs.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
    this: HTMLAnchorElement
  ) {
    files.push({
      content: (blobs.get(this.href) as Blob).text(),
      name: this.download
    });
  });

  return files;
};

const waitForGraphsDrawn = async (count: number): Promise<void> => {
  await waitFor(() => {
    expect(screen.getAllByTestId('graph-interaction-zone')).toHaveLength(count);
  }, chartTimeout);
};

/** The scroll position of the element once it has not moved for a while. */
const waitForScrollSettled = async (element: HTMLElement): Promise<number> => {
  let previous = Number.NaN;
  while (element.scrollTop !== previous) {
    previous = element.scrollTop;
    await new Promise((resolve) => {
      window.setTimeout(resolve, 200);
    });
  }

  return previous;
};

/**
 * Resolves once the element is past the preload margin of the container. Observers are called back in the order they
 * were created: the card's, created before, has been told by then.
 */
const waitForOutOfView = (element: Element, root: Element): Promise<void> =>
  new Promise((resolve) => {
    const observer = new IntersectionObserver(
      (entries) => {
        if (!entries[entries.length - 1].isIntersecting) {
          observer.disconnect();
          resolve();
        }
      },
      { root, rootMargin: preloadMargin }
    );
    observer.observe(element);
  });

/** The element the graphs scroll in. */
const scrollContainerOf = (element: HTMLElement): HTMLElement => {
  let current = element.parentElement;
  while (current && getComputedStyle(current).overflowY !== 'auto') {
    current = current.parentElement;
  }

  return current as HTMLElement;
};

describe('Host graphs', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  afterEach(() => {
    restoreLocation();
  });

  describe('Listing', () => {
    it('draws one graph per service the API lists, each with its status bar, in its order', async () => {
      initialize({ search: `?host_id=${hostId}` });

      const { request } = await waitForRequest('@getHostMetrics');
      expect(request.url.searchParams.getAll('host_id[in][]')).toEqual([
        String(hostId)
      ]);

      await waitFor(() => {
        expect(pageTitle()).toHaveTextContent(titleOf(hostName));
      });
      await waitFor(() => {
        expect(cardNames()).toEqual(listedServices.map(({ name }) => name));
      });

      await waitForGraphsDrawn(listedServices.length);
      // each graph draws the metrics of its own service
      await waitFor(() => {
        expect(requestedSeries()).toEqual(
          expect.arrayContaining(listedServices.map(metricIdsOf))
        );
      });
      listedServices.forEach(({ name }) => {
        expect(
          within(graphCard(name)).getByRole('region', { name: labelStatus })
        ).toBeInTheDocument();
      });
    });

    it('finds a host by its name', async () => {
      initialize({ search: `?host=${hostName}` });

      const { request } = await waitForRequest('@getHostMetrics');
      expect(request.url.searchParams.getAll('resource[in][]')).toEqual([
        hostName
      ]);
      expect(request.url.searchParams.has('host_id[in][]')).toBe(false);
      await waitFor(() => {
        expect(pageTitle()).toHaveTextContent(titleOf(hostName));
      });
    });

    it('asks for the host id when several hosts the user may see answer to the name', async () => {
      initialize({ homonymServices, search: `?host=${hostName}` });

      expect(
        await screen.findByText(labelSeveralHostsMatch)
      ).toBeInTheDocument();
      expect(pageTitle()).toHaveTextContent(labelHostGraphs);
      expect(graphCards()).toHaveLength(0);
    });

    it('lists every page of the metrics of the host, and only those', async () => {
      initialize({ search: `?host_id=${hostId}`, services: pagedServices });

      await waitFor(() => {
        expect(graphCards()).toHaveLength(pagedServices.length);
      });
      expect(requestedPages()).toEqual(['1', '2']);
    });

    it('says when the host has more metrics than are listed', async () => {
      initialize({
        search: `?host_id=${hostId}`,
        services: pagedServices,
        totalItems: 2500
      });

      expect(
        await screen.findByText(
          interpolate(labelHostMetricsCut, {
            count: maxHostGraphMetrics,
            total: 2500
          }),
          {},
          chartTimeout
        )
      ).toBeInTheDocument();
      // the third page comes back empty: the listing stops there rather than asking up to maxHostGraphMetrics
      expect(requestedPages()).toEqual(['1', '2', '3']);
      expect(graphCards()).toHaveLength(pagedServices.length);
    });

    it('lists at most maxHostGraphMetrics metrics of a host', async () => {
      initialize({ search: `?host_id=${hostId}`, services: switchServices });

      // 20 services of 100 metrics
      await waitFor(() => {
        expect(cardNames()).toEqual(
          switchServices.slice(0, 20).map(({ name }) => name)
        );
      }, chartTimeout);
      expect(requestedPages()).toEqual(
        Array.from({ length: 20 }, (_, index) => String(index + 1))
      );
      expect(
        screen.getByText(
          interpolate(labelHostMetricsCut, {
            count: maxHostGraphMetrics,
            total: 2100
          })
        )
      ).toBeVisible();
    });

    it('lists every metric of the host when the API holds fewer in a page than asked for', async () => {
      initialize({
        pageSize: 40,
        search: `?host_id=${hostId}`,
        services: pagedServices
      });

      await waitFor(() => {
        expect(cardNames()).toEqual(pagedServices.map(({ name }) => name));
      });
      expect(requestedPages()).toEqual(['1', '2', '3', '4']);
    });

    it('says when a service has more metrics than a graph draws', async () => {
      initialize({ search: `?host_id=${hostId}`, services: [crowded] });

      expect(
        await screen.findByText(
          interpolate(labelGraphMetricsCut, {
            count: maxSelectedMetrics,
            total: maxSelectedMetrics + 4
          })
        )
      ).toBeInTheDocument();
    });

    it('says on the graph of the service the cut of the host may split that it may lack metrics', async () => {
      initialize({ search: `?host_id=${hostId}`, services: splitServices });

      // 66 services of 30 metrics, then the first 20 of the 67th
      await waitFor(() => {
        expect(cardNames()).toEqual(
          splitServices.slice(0, 67).map(({ name }) => name)
        );
      }, chartTimeout);
      const notice = interpolate(labelGraphMetricsMayBeCut, { count: 20 });
      expect(
        within(graphCard(splitServices[66].name)).getByText(notice)
      ).toBeInTheDocument();
      expect(screen.getAllByText(notice)).toHaveLength(1);
    });

    it('draws the graphs as they come near the visible area', async () => {
      initialize({ search: `?host_id=${hostId}`, services: manyServices });

      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });
      const container = scrollContainerOf(graphCards()[0]);
      const serviceOf = (card: HTMLElement): Service =>
        manyServices.find(({ name }) =>
          card.textContent?.startsWith(name)
        ) as Service;
      // the cards in view, and those within the preload margin below it
      const nearView = graphCards().filter(
        (card) =>
          card.getBoundingClientRect().top <
          container.getBoundingClientRect().bottom + parseInt(preloadMargin, 10)
      );
      const belowView = graphCards().filter(
        (card) =>
          card.getBoundingClientRect().top >
          container.getBoundingClientRect().bottom
      );
      const preloaded = nearView.filter((card) => belowView.includes(card));
      expect(preloaded.length).toBeGreaterThan(0);

      await waitFor(() => {
        expect(requestedSeries()).toEqual(
          expect.arrayContaining(
            nearView.map((card) => metricIdsOf(serviceOf(card)))
          )
        );
      }, chartTimeout);
      // settled: the cards near the view have their status bars, while the last card has asked for nothing yet
      await waitFor(() => {
        nearView.forEach((card) => {
          expect(
            within(
              within(card).getByRole('region', { name: labelStatus })
            ).getByText(serviceOf(card).name)
          ).toBeInTheDocument();
        });
      }, chartTimeout);
      const last = manyServices[manyServices.length - 1];
      expect(requestedSeries()).not.toContainEqual(metricIdsOf(last));
      expect(requestedStatuses()).not.toContainEqual([
        last.performanceServiceId
      ]);

      graphCards()[manyServices.length - 1].scrollIntoView();

      await waitFor(() => {
        expect(requestedSeries()).toContainEqual(metricIdsOf(last));
      }, chartTimeout);
    });

    it('leaves out a metric no longer available and draws the others', async () => {
      const [user, system] = metricIdsOf(listedServices[0]);
      initialize({ missingMetricIds: [system], search: `?host_id=${hostId}` });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      expect(
        await within(card).findByText(
          labelGraphMetricsLeftOut,
          {},
          chartTimeout
        )
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(requestedSeries()).toContainEqual([user]);
      });
      await waitFor(() => {
        expect(plotOf(graphCard('Cpu'))).toBeVisible();
      }, chartTimeout);
    });

    it('leaves the selection of the explorer alone when a graph or its trends leave a metric out', async () => {
      const cpu = listedServices[0];
      const [user, system] = metricIdsOf(cpu);
      const { store } = initialize({
        missingMetricIds: [system],
        search: `?host_id=${hostId}`
      });
      // what the explorer had selected, the metric left out here included
      const selection: Array<PerformanceMetric> = [user, system].map(
        (id, index) => ({
          hostId,
          hostName,
          id,
          name: cpu.metrics[index],
          performanceServiceId: cpu.performanceServiceId,
          serviceId: cpu.performanceServiceId + 1000,
          serviceName: cpu.name,
          unit: '%'
        })
      );
      store.set(selectedMetricsAtom, selection);

      const card = await screen.findByRole('article', { name: cpu.name });
      await within(card).findByText(labelGraphMetricsLeftOut, {}, chartTimeout);
      await userEvent.click(
        within(card).getByRole('button', {
          name: interpolate(labelOpenTrendsOf, { name: cpu.name })
        })
      );
      await screen.findByRole('heading', { name: trendsTitleOf(cpu.name) });
      // the graph and each trends period first ask for both metrics, are refused, then ask for the other one alone
      const requestsOf = (ids: Array<number>): number =>
        requestedSeries().filter((asked) => asked.join() === ids.join()).length;
      await waitFor(() => {
        expect(requestsOf([user, system])).toBeGreaterThanOrEqual(
          1 + trendPeriodLabels.length
        );
      }, chartTimeout);
      await waitFor(() => {
        expect(requestsOf([user])).toBeGreaterThanOrEqual(
          trendPeriodLabels.length
        );
      }, chartTimeout);

      expect(store.get(selectedMetricsAtom)).toBe(selection);
      expect(screen.queryByText(labelMetricsRemoved)).toBeNull();
    });

    it('says when no metric of a graph is left, without asking for an empty series', async () => {
      initialize({
        missingMetricIds: metricIdsOf(listedServices[0]),
        search: `?host_id=${hostId}`
      });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      expect(
        await within(card).findByText(labelGraphMetricsGone, {}, chartTimeout)
      ).toBeVisible();
      expect(within(card).queryByText(labelGraphMetricsLeftOut)).toBeNull();
      await waitForGraphsDrawn(listedServices.length - 1);
      expect(requestedSeries()).not.toContainEqual([]);
    });

    it('says in its card why a graph could not be drawn, draws the others, and shows no snackbar', async () => {
      initialize({
        failingMetricIds: metricIdsOf(listedServices[1]),
        search: `?host_id=${hostId}`
      });

      const card = await screen.findByRole('article', { name: 'Disk /' });
      expect(
        await within(card).findByText(seriesFailureMessage, {}, chartTimeout)
      ).toBeVisible();
      await waitForGraphsDrawn(listedServices.length - 1);
      expect(plotOf(graphCard('Cpu'))).toBeVisible();
      expect(plotOf(graphCard('Ping'))).toBeVisible();
      expect(screen.getAllByText(seriesFailureMessage)).toHaveLength(1);
    });

    it('says in place why a status bar could not be loaded, and shows no snackbar', async () => {
      initialize({
        failingServiceIds: [listedServices[1].performanceServiceId],
        search: `?host_id=${hostId}`
      });

      const card = await screen.findByRole('article', { name: 'Disk /' });
      const statusBar = await within(card).findByRole(
        'region',
        { name: labelStatus },
        chartTimeout
      );
      expect(
        await within(statusBar).findByText(
          interpolate(labelStatusUnavailable, { reason: statusFailureMessage }),
          {},
          chartTimeout
        )
      ).toBeVisible();
      await waitForGraphsDrawn(listedServices.length);
      expect(
        screen.getAllByText(statusFailureMessage, { exact: false })
      ).toHaveLength(1);
    });

    it.each([
      [
        'an expired session',
        'Invalid session',
        () =>
          HttpResponse.json(
            { code: 401, message: 'Invalid session' },
            { status: 401 }
          )
      ],
      // not an answer of the API: its message is not meant for the user
      ['a network failure', labelUnreadableAnswer, () => HttpResponse.error()]
    ])(
      'says in place of each chart and status bar that %s stopped them, and shows no snackbar',
      async (_case, message, respond) => {
        initialize({ search: `?host_id=${hostId}` });
        interceptRequest(
          Method.GET,
          `**${dataEndpoint}?**`,
          respond,
          'getData'
        );
        interceptRequest(
          Method.GET,
          `**${statusHistoryEndpoint}?**`,
          respond,
          'getStatusHistory'
        );

        await waitFor(() => {
          listedServices.forEach(({ name }) => {
            expect(within(graphCard(name)).getByText(message)).toBeVisible();
            expect(
              within(graphCard(name)).getByText(
                interpolate(labelStatusUnavailable, { reason: message })
              )
            ).toBeVisible();
          });
        }, chartTimeout);
        // two per card, none in a snackbar
        expect(screen.getAllByText(message, { exact: false })).toHaveLength(
          2 * listedServices.length
        );
      }
    );
  });

  describe('Retry', () => {
    it('draws a graph and its status bar again on retry once they were refused', async () => {
      const disk = listedServices[1];
      const rateLimitMessage = 'Too many requests';
      const tooMany = (): Response =>
        HttpResponse.json(
          { code: 429, message: rateLimitMessage },
          { status: 429 }
        );
      // the requests of Disk are refused until the test retries them
      let isRefusing = true;
      initialize({ search: `?host_id=${hostId}` });
      interceptRequest(
        Method.GET,
        `**${dataEndpoint}?**`,
        ({ request }) => {
          const metricIds = request.url.searchParams
            .getAll('metric_id[]')
            .map(Number);
          if (isRefusing && metricIds.join() === metricIdsOf(disk).join()) {
            return tooMany();
          }

          return HttpResponse.json(
            toPerformanceData({
              end: request.url.searchParams.get('end') ?? '',
              metricIds,
              services: listedServices,
              start: request.url.searchParams.get('start') ?? ''
            })
          );
        },
        'getData'
      );
      interceptRequest(
        Method.GET,
        `**${statusHistoryEndpoint}?**`,
        ({ request }) => {
          const serviceIds = request.url.searchParams
            .getAll('performance_service_id[]')
            .map(Number);
          if (isRefusing && serviceIds.includes(disk.performanceServiceId)) {
            return tooMany();
          }

          return HttpResponse.json(
            toStatusHistory({
              end: request.url.searchParams.get('end') ?? '',
              serviceIds,
              services: listedServices,
              start: request.url.searchParams.get('start') ?? ''
            })
          );
        },
        'getStatusHistory'
      );

      const card = await screen.findByRole('article', { name: disk.name });
      const chartError = await within(card).findByRole(
        'alert',
        {},
        chartTimeout
      );
      expect(chartError).toHaveTextContent(rateLimitMessage);
      const statusBar = within(card).getByRole('region', { name: labelStatus });
      expect(
        await within(statusBar).findByText(
          interpolate(labelStatusUnavailable, { reason: rateLimitMessage }),
          {},
          chartTimeout
        )
      ).toBeVisible();

      isRefusing = false;
      await userEvent.click(
        within(chartError).getByRole('button', { name: labelRetry })
      );
      await userEvent.click(
        within(statusBar).getByRole('button', { name: labelRetry })
      );

      await waitFor(() => {
        expect(plotOf(graphCard(disk.name))).toBeVisible();
      }, chartTimeout);
      await waitFor(() => {
        expect(within(statusBar).getByText(disk.name)).toBeInTheDocument();
      }, chartTimeout);
      expect(screen.queryByText(rateLimitMessage, { exact: false })).toBeNull();
    });
  });

  describe('Unreadable answers', () => {
    it('says in place of a chart that its answer could not be read, logs that answer, and shows no snackbar', async () => {
      const log = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);
      initialize({ search: `?host_id=${hostId}` });
      const disk = metricIdsOf(listedServices[1]).join();
      // the series of Disk get the login page of a proxy, the others their data
      interceptRequest(
        Method.GET,
        `**${dataEndpoint}?**`,
        ({ request }) => {
          const metricIds = request.url.searchParams
            .getAll('metric_id[]')
            .map(Number);

          return metricIds.join() === disk
            ? loginPageResponse()
            : HttpResponse.json(
                toPerformanceData({
                  end: request.url.searchParams.get('end') ?? '',
                  metricIds,
                  services: listedServices,
                  start: request.url.searchParams.get('start') ?? ''
                })
              );
        },
        'getData'
      );

      const card = await screen.findByRole('article', { name: 'Disk /' });
      expect(
        await within(card).findByText(labelUnreadableAnswer, {}, chartTimeout)
      ).toBeVisible();
      await waitFor(() => {
        expect(log).toHaveBeenCalledWith(
          expect.stringContaining('Sign in to continue')
        );
      });
      await waitForGraphsDrawn(listedServices.length - 1);
      expect(screen.getAllByText(labelUnreadableAnswer)).toHaveLength(1);
      expect(screen.queryByText(/Sign in/)).toBeNull();
    });

    it('says that the graphs could not be listed when the listing cannot be read, logs it, and shows no snackbar', async () => {
      const log = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);
      initialize({ loginPages: [1], search: `?host_id=${hostId}` });

      expect(
        await screen.findByText(labelHostGraphsUnavailable)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(log).toHaveBeenCalledWith(
          expect.stringContaining('Sign in to continue')
        );
      });
      expect(screen.getAllByText(labelUnreadableAnswer)).toHaveLength(1);
      expect(screen.queryByText(/Sign in/)).toBeNull();
    });
  });

  describe('Empty states', () => {
    it.each([
      ['an id', '?host_id=99', /99/],
      ['a name', '?host=hidden-host', /hidden-host/]
    ])(
      'says alike that there is nothing to show for a host the user may not see or that does not exist, by %s',
      async (_by, search, echoed) => {
        initialize({ search, services: [] });

        expect(await screen.findByText(labelHostNotFound)).toBeInTheDocument();
        expect(screen.getByText(labelHostNotFoundDescription)).toBeVisible();
        // nothing of the link is echoed back
        expect(pageTitle()).toHaveTextContent(labelHostGraphs);
        expect(screen.queryByText(echoed)).toBeNull();
        expect(graphCards()).toHaveLength(0);
      }
    );

    it.each([
      ['an id that is not one', '?host_id=abc'],
      ['an id that is not one beside a name', `?host_id=abc&host=${hostName}`],
      ['a name holding a service', `?host=${hostName};Cpu`]
    ])(
      'says that the link names no host, for %s, without asking the API',
      async (_case, search) => {
        initialize({ search });

        expect(await screen.findByText(labelNoHostInLink)).toBeInTheDocument();
        expect(getRequestCalls('getHostMetrics')).toHaveLength(0);
      }
    );

    it('says why the graphs could not be listed, and lists them on retry', async () => {
      initialize({ failingPages: [1], search: `?host_id=${hostId}` });

      expect(
        await screen.findByText(labelHostGraphsUnavailable)
      ).toBeInTheDocument();
      expect(screen.getByText(metricsFailureMessage)).toBeInTheDocument();

      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      expect(screen.queryByText(labelHostGraphsUnavailable)).toBeNull();
    });

    it('completes the list on retry when a later page failed', async () => {
      initialize({
        failingPages: [2],
        search: `?host_id=${hostId}`,
        services: pagedServices
      });

      expect(
        await screen.findByText(labelHostGraphsUnavailable)
      ).toBeInTheDocument();

      await userEvent.click(screen.getByRole('button', { name: labelRetry }));

      await waitFor(() => {
        expect(graphCards()).toHaveLength(pagedServices.length);
      });
      // the first page is kept: only the failed one is asked for again
      expect(requestedPages()).toEqual(['1', '2', '2']);
    });
  });

  describe('Trends', () => {
    it('opens the trends of a graph from its title, and comes back with Back', async () => {
      initialize({ search: `?host_id=${hostId}` });
      const title = await screen.findByRole('button', {
        name: interpolate(labelOpenTrendsOf, { name: 'Ping' })
      });
      const lengthBefore = window.history.length;

      await userEvent.click(title);

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Ping') })
      ).toBeInTheDocument();
      expect(
        screen.getByRole('region', { name: labelLast6Hours })
      ).toBeVisible();
      expect(
        screen.getByRole('region', { name: labelLastMonth })
      ).toBeVisible();
      expect(searchParameter('service')).toBe('Ping');
      // an entry of its own, for the browser's Back
      expect(window.history.length).toBe(lengthBefore + 1);
      // each period of the trends asks for the series of the graph
      await waitFor(() => {
        expect(
          new Set(
            getRequestCalls('getData')
              .filter(
                ({ request }) =>
                  request.url.searchParams.getAll('metric_id[]').join() ===
                  metricIdsOf(listedServices[2]).join()
              )
              .map(({ request }) => request.url.searchParams.get('start'))
          ).size
        ).toBeGreaterThanOrEqual(trendPeriodLabels.length);
      });

      await userEvent.click(screen.getByRole('button', { name: labelBack }));

      await waitFor(() => {
        expect(graphCard('Ping')).toBeVisible();
      });
      expect(searchParameter('service')).toBeNull();
    });

    it('opens the trends from the keyboard, and the browser Back returns to every graph', async () => {
      initialize({ search: `?host_id=${hostId}` });

      const title = await screen.findByRole('button', {
        name: interpolate(labelOpenTrendsOf, { name: 'Cpu' })
      });
      title.focus();
      await userEvent.keyboard('{Enter}');

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Cpu') })
      ).toBeInTheDocument();

      window.history.back();

      await waitFor(() => {
        expect(graphCard('Cpu')).toBeVisible();
      });
      expect(screen.queryByText(trendsTitleOf('Cpu'))).toBeNull();
    });

    it('comes back from the trends of a graph further down scrolled where it was, without asking for the graphs again', async () => {
      const { store } = initialize({
        search: `?host_id=${hostId}`,
        services: manyServices
      });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });
      const container = scrollContainerOf(graphCards()[0]);
      const lower = manyServices[8];
      const lowerCard = graphCard(lower.name);

      lowerCard.scrollIntoView();

      await waitFor(() => {
        expect(
          within(
            within(lowerCard).getByRole('region', { name: labelStatus })
          ).getByText(lower.name)
        ).toBeInTheDocument();
      }, chartTimeout);
      // the graphs around grow as their status bars come, and the browser keeps the view in place: wait for it to stop
      const scrollTop = await waitForScrollSettled(container);
      expect(scrollTop).toBeGreaterThan(0);
      // the requests of the page, apart from those of the trends, which are over other periods
      const period = store.get(periodAtom);
      const pageRequests = (): number =>
        [
          ...getRequestCalls('getData'),
          ...getRequestCalls('getStatusHistory')
        ].filter(
          ({ request }) =>
            request.url.searchParams.get('start') === period?.start
        ).length;

      await userEvent.click(
        within(lowerCard).getByRole('button', {
          name: interpolate(labelOpenTrendsOf, { name: lower.name })
        })
      );
      await screen.findByRole('heading', { name: trendsTitleOf(lower.name) });
      const requestsBefore = pageRequests();
      await userEvent.click(screen.getByRole('button', { name: labelBack }));

      await waitFor(() => {
        expect(lowerCard).toBeVisible();
      });
      // restored on Back, and kept once the scroll settles
      expect(container.scrollTop).toBe(scrollTop);
      expect(await waitForScrollSettled(container)).toBe(scrollTop);

      // a new period: once the graph in view asks for it, any graph drawing again over the period before has asked
      await userEvent.click(
        screen.getByRole('button', { name: labelLast7Days })
      );
      await waitFor(() => {
        expect(
          getRequestCalls('getData').some(
            ({ request }) =>
              request.url.searchParams.get('start') !== period?.start &&
              request.url.searchParams.getAll('metric_id[]').join() ===
                metricIdsOf(lower).join()
          )
        ).toBe(true);
      }, chartTimeout);
      expect(pageRequests()).toBe(requestsBefore);
    });

    it('opens the trends of a graph from a click on its chart, a slip of the pointer included', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      const period = store.get(periodAtom);

      await dragOver({ by: 2, card: graphCard('Disk /'), from: 0.4 });

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Disk /') })
      ).toBeInTheDocument();
      // a slip within the click tolerance does not zoom
      expect(store.get(periodAtom)).toBe(period);
    });

    it('does not open the trends from the legend or the status bar of a graph', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      const card = graphCard('Cpu');
      const statusBar = within(card)
        .getByRole('region', { name: labelStatus })
        // the bar Timeline (@centreon/ui) draws has no role
        .querySelector('svg') as SVGElement;

      const lengthBefore = window.history.length;

      await userEvent.click(within(card).getByText('system'));
      await userEvent.click(statusBar);
      expect(searchParameter('service')).toBeNull();
      // the title opens the trends, in a single new history entry: the clicks before opened nothing
      await userEvent.click(
        screen.getByRole('button', {
          name: interpolate(labelOpenTrendsOf, { name: 'Cpu' })
        })
      );

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Cpu') })
      ).toBeInTheDocument();
      expect(window.history.length).toBe(lengthBefore + 1);
    });

    it('does not open the trends from the axes of a graph, nor from the error shown in place of one', async () => {
      initialize({
        failingMetricIds: metricIdsOf(listedServices[1]),
        search: `?host_id=${hostId}`
      });
      const disk = await screen.findByRole('article', { name: 'Disk /' });
      await within(disk).findByText(seriesFailureMessage, {}, chartTimeout);
      await waitForGraphsDrawn(listedServices.length - 1);
      // the icon of the alert, and the time axis visx draws: svg, with no role
      const errorIcon = disk.querySelector('.MuiAlert-icon svg') as SVGElement;
      const axisTick = graphCard('Cpu').querySelector(
        '.visx-axis-bottom text'
      ) as SVGElement;

      await userEvent.click(errorIcon);
      await userEvent.click(within(disk).getByText(seriesFailureMessage));
      await userEvent.click(axisTick);

      expect(searchParameter('service')).toBeNull();
      expect(screen.queryByRole('heading', { name: /^Trends/ })).toBeNull();
    });

    it('opens the trends from a click at the edge of a plot, where no time shift zone takes it', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      const period = store.get(periodAtom);
      const plot = plotOf(graphCard('Ping'));
      const { left, top } = plot.getBoundingClientRect();
      const edge = { clientX: left + 2, clientY: top + 40 };

      await userEvent.pointer([
        { coords: edge, target: plot },
        { coords: edge, keys: '[MouseLeft]', target: plot }
      ]);

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Ping') })
      ).toBeInTheDocument();
      expect(store.get(periodAtom)).toBe(period);
    });

    it('neither zooms nor styles the curves from a trends chart', async () => {
      const { store } = initialize({
        search: `?host_id=${hostId}&service=Cpu`
      });
      const trendPeriod = await screen.findByRole(
        'region',
        { name: labelLast6Hours },
        chartTimeout
      );
      await waitFor(() => {
        expect(plotOf(trendPeriod)).toBeVisible();
      }, chartTimeout);
      const period = store.get(periodAtom);

      await dragOver({ by: 200, card: trendPeriod, from: 0.2 });
      await userEvent.pointer({
        keys: '[MouseRight]',
        target: within(trendPeriod).getByText('user')
      });

      expect(store.get(periodAtom)).toBe(period);
      expect(screen.queryByRole('menu')).toBeNull();
      expect(store.get(displayAtom)).toEqual(defaultDisplay);
      expect(
        screen.getByRole('heading', { name: trendsTitleOf('Cpu') })
      ).toBeVisible();
    });

    it('opens on the trends of the graph the link names, and Back stays on the host', async () => {
      initialize({ search: `?host=${hostName}&service=cpu` });

      expect(
        await screen.findByRole('heading', { name: trendsTitleOf('Cpu') })
      ).toBeInTheDocument();
      await waitForGraphsDrawn(4);
      const lengthBefore = window.history.length;

      await userEvent.click(screen.getByRole('button', { name: labelBack }));

      await waitFor(() => {
        expect(graphCard('Cpu')).toBeVisible();
      });
      // the trends entry is replaced, rather than leaving the page for the one before
      expect(window.location.pathname).toContain('/graphs/host');
      expect(window.history.length).toBe(lengthBefore);
      expect(searchParameter('service')).toBeNull();
    });

    it('shows every graph when the link names a service that is not among them', async () => {
      initialize({ search: `?host_id=${hostId}&service=Nope` });

      expect(
        await screen.findByText(labelLinkGraphNotFound)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      expect(screen.queryByRole('heading', { name: /^Trends/ })).toBeNull();
      await waitFor(() => {
        expect(searchParameter('service')).toBeNull();
      });
    });

    it.each([
      [
        'more metrics than a graph draws',
        [crowded],
        crowded.name,
        interpolate(labelGraphMetricsCut, {
          count: maxSelectedMetrics,
          total: maxSelectedMetrics + 4
        })
      ],
      [
        'metrics past the cut of the host',
        splitServices,
        splitServices[66].name,
        interpolate(labelGraphMetricsMayBeCut, { count: 20 })
      ]
    ])(
      'says in the trends of a service with %s that some are left out',
      async (_case, services, name, notice) => {
        initialize({
          search: `?host_id=${hostId}&service=${encodeURIComponent(name)}`,
          services
        });

        expect(
          await screen.findByRole(
            'heading',
            { name: trendsTitleOf(name) },
            chartTimeout
          )
        ).toBeVisible();
        // the card says it too, hidden under the trends view
        expect(
          screen
            .getAllByText(notice)
            .filter((element) => element.checkVisibility())
        ).toHaveLength(1);
      }
    );

    it('draws the trends of a graph without a metric no longer available, and says so', async () => {
      const [user, system] = metricIdsOf(listedServices[0]);
      initialize({
        missingMetricIds: [system],
        search: `?host_id=${hostId}&service=Cpu`
      });

      expect(
        await screen.findByText(labelGraphMetricsLeftOut, {}, chartTimeout)
      ).toBeVisible();
      // LineChart draws a chart once it is in view: each one is scrolled to
      for (const name of trendPeriodLabels) {
        const trendPeriod = screen.getByRole('region', { name });
        trendPeriod.scrollIntoView();
        await waitFor(() => {
          expect(within(trendPeriod).getByText('user')).toBeVisible();
        }, chartTimeout);
        expect(within(trendPeriod).queryByText('system')).toBeNull();
      }
      const starts = getRequestCalls('getData')
        .filter(
          ({ request }) =>
            request.url.searchParams.getAll('metric_id[]').join() ===
            String(user)
        )
        .map(({ request }) => request.url.searchParams.get('start'));
      expect(new Set(starts).size).toBe(trendPeriodLabels.length);
      expect(screen.queryByText(labelGraphMetricsGone)).toBeNull();
    });

    it('says when no metric of a graph is left to draw its trends', async () => {
      initialize({
        missingMetricIds: metricIdsOf(listedServices[0]),
        search: `?host_id=${hostId}&service=Cpu`
      });

      expect(
        await screen.findByText(labelGraphMetricsGone, {}, chartTimeout)
      ).toBeVisible();
      expect(
        screen.getByRole('heading', { name: trendsTitleOf('Cpu') })
      ).toBeVisible();
      expect(
        screen.queryByRole('region', { name: labelLast6Hours })
      ).toBeNull();
      expect(requestedSeries()).not.toContainEqual([]);
    });
  });

  describe('Zoom', () => {
    it('zooms every graph at once, and resets them all to the period before', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      expect(store.get(periodAtom)?.id).toBe('last_24_h');
      const lengthBefore = window.history.length;

      await dragOver({ by: 200, card: graphCard('Cpu'), from: 0.2 });

      await waitFor(() => {
        expect(store.get(periodAtom)?.id).toBeNull();
      });
      // a drag zooms, and does not open the trends view
      expect(screen.queryByText(trendsTitleOf('Cpu'))).toBeNull();
      const zoomed = store.get(periodAtom);
      const zoomedPeriod = `${zoomed?.start}/${zoomed?.end}`;
      // scrolled to, every graph redraws over the zoomed period ("Zoom further down" covers one left out of view)
      graphCard('Ping').scrollIntoView();
      await waitFor(() => {
        expect(seriesOver(zoomedPeriod)).toEqual(
          expect.arrayContaining(listedServices.map(metricIdsOf))
        );
      }, chartTimeout);
      // the URL follows, in place
      expect(searchParameter('start')).toBe(zoomed?.start);
      expect(window.history.length).toBe(lengthBefore);
      expect(
        screen.getByRole('button', { name: labelLastDay })
      ).toHaveAttribute('aria-pressed', 'false');

      await userEvent.click(
        screen.getByRole('button', { name: labelResetZoom })
      );

      await waitFor(() => {
        expect(store.get(periodAtom)?.id).toBe('last_24_h');
      });
      expect(
        screen.getByRole('button', { name: labelLastDay })
      ).toHaveAttribute('aria-pressed', 'true');
      expect(screen.queryByRole('button', { name: labelResetZoom })).toBeNull();
      expect(window.history.length).toBe(lengthBefore);
    });
  });

  describe('Zoom further down', () => {
    it('redraws a graph out of view over the zoomed period only once it is scrolled to', async () => {
      const { store } = initialize({
        search: `?host_id=${hostId}`,
        services: manyServices
      });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });
      const container = scrollContainerOf(graphCards()[0]);
      const [first] = manyServices;
      const last = manyServices[manyServices.length - 1];
      const period = store.get(periodAtom);
      // the last graph is drawn over the period of the page, then scrolled out of view
      graphCard(last.name).scrollIntoView();
      await waitFor(() => {
        expect(seriesOver(`${period?.start}/${period?.end}`)).toContainEqual(
          metricIdsOf(last)
        );
      }, chartTimeout);
      container.scrollTop = 0;
      await waitFor(() => {
        expect(plotOf(graphCard(first.name))).toBeVisible();
      }, chartTimeout);
      await waitForOutOfView(graphCard(last.name), container);

      await dragOver({ by: 200, card: graphCard(first.name), from: 0.2 });

      await waitFor(() => {
        expect(store.get(periodAtom)?.id).toBeNull();
      });
      const zoomed = store.get(periodAtom);
      const zoomedPeriod = `${zoomed?.start}/${zoomed?.end}`;
      await waitFor(() => {
        expect(seriesOver(zoomedPeriod)).toContainEqual(metricIdsOf(first));
      }, chartTimeout);
      expect(seriesOver(zoomedPeriod)).not.toContainEqual(metricIdsOf(last));

      graphCard(last.name).scrollIntoView();

      await waitFor(() => {
        expect(seriesOver(zoomedPeriod)).toContainEqual(metricIdsOf(last));
      }, chartTimeout);
    });
  });

  describe('Link', () => {
    it('keeps the period in the link, in place', async () => {
      initialize({ search: `?host_id=${hostId}` });

      await waitFor(() => {
        expect(searchParameter('period')).toBe('last_24_h');
      });
      // the period buttons come with the graphs
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      const lengthBefore = window.history.length;

      await userEvent.click(
        screen.getByRole('button', { name: labelLast7Days })
      );

      await waitFor(() => {
        expect(searchParameter('period')).toBe('last_7_days');
      });
      expect(window.history.length).toBe(lengthBefore);
    });

    it('opens on the period of the link', async () => {
      initialize({ search: `?host_id=${hostId}&period=last_7_days` });

      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: labelLast7Days })
        ).toHaveAttribute('aria-pressed', 'true');
      });
      expect(screen.queryByText(labelLinkPeriodIgnored)).toBeNull();
    });

    it('warns about a range of the link it cannot draw, and draws over the period of the link', async () => {
      initialize({
        search: `?host_id=${hostId}&period=last_7_days&start=garbage`
      });

      expect(
        await screen.findByText(labelLinkPeriodIgnored)
      ).toBeInTheDocument();
      await waitFor(() => {
        expect(
          screen.getByRole('button', { name: labelLast7Days })
        ).toHaveAttribute('aria-pressed', 'true');
      });
    });

    it('draws the graphs over the range of the link', async () => {
      const start = '2026-12-10T00:00:00.000Z';
      const end = '2026-12-10T11:00:00.000Z';
      initialize({ search: `?host_id=${hostId}&start=${start}&end=${end}` });

      await waitForGraphsDrawn(listedServices.length);
      await waitFor(() => {
        expect(seriesOver(`${start}/${end}`)).toEqual(
          expect.arrayContaining(listedServices.map(metricIdsOf))
        );
      });
      expect(requestedSeries()).toHaveLength(
        seriesOver(`${start}/${end}`).length
      );
      expect(searchParameter('start')).toBe(start);
      expect(searchParameter('end')).toBe(end);
      expect(screen.queryByText(labelLinkPeriodIgnored)).toBeNull();
    });

    it('says when the period of the link cannot be drawn', async () => {
      initialize({ search: `?host_id=${hostId}&period=last_decade` });

      expect(
        await screen.findByText(labelLinkPeriodIgnored)
      ).toBeInTheDocument();
    });

    it('follows the browser between the links of two hosts', async () => {
      initialize({ homonymServices, search: `?host_id=${hostId}` });
      const listedNames = listedServices.map(({ name }) => name);
      await waitFor(() => {
        expect(cardNames()).toEqual(listedNames);
      });

      window.history.pushState(
        {},
        '',
        `${window.location.pathname}?host_id=${homonymHostId}`
      );
      window.dispatchEvent(new PopStateEvent('popstate'));

      await waitFor(() => {
        expect(cardNames()).toEqual(['Load']);
      });
      expect(requestedHostIds()).toContain(String(homonymHostId));

      window.history.back();

      await waitFor(() => {
        expect(cardNames()).toEqual(listedNames);
      });
      expect(requestedHostIds().at(-1)).toBe(String(hostId));
      await waitForGraphsDrawn(listedServices.length);
    });

    it('shows only the graphs of the host switched to while the other one was listed', async () => {
      let release: () => void = () => undefined;
      const released = new Promise<void>((resolve) => {
        release = resolve;
      });
      const { queryClient } = initialize({
        // the second page of the first host waits for the test
        beforeListing: ({ hostIds, page }) =>
          hostIds.includes(hostId) && page === 2 ? released : undefined,
        homonymServices,
        search: `?host_id=${hostId}`,
        services: pagedServices
      });
      await waitFor(() => {
        expect(requestedPages()).toEqual(['1', '2']);
      });

      window.history.pushState(
        {},
        '',
        `${window.location.pathname}?host_id=${homonymHostId}`
      );
      window.dispatchEvent(new PopStateEvent('popstate'));
      await waitFor(() => {
        expect(cardNames()).toEqual(['Load']);
      });
      release();

      // the page of the first host has answered
      await waitFor(() => {
        expect(queryClient.isFetching()).toBe(0);
      }, chartTimeout);
      expect(cardNames()).toEqual(['Load']);
      expect(pageTitle()).toHaveTextContent(titleOf(hostName));
    });

    it('leaves a history entry of another page to the router', async () => {
      initialize({ homonymServices, search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      const explorerUrl = `${performanceGraphsPath}?host=${hostName}`;

      window.history.pushState({}, '', explorerUrl);
      window.dispatchEvent(new PopStateEvent('popstate'));
      // a task apart, so that React renders this popstate on its own rather than batched with the next one
      await new Promise((resolve) => {
        window.setTimeout(resolve);
      });
      // then back on this page for another host, which shows once every popstate before has been rendered
      window.history.pushState(
        {},
        '',
        `${hostGraphsPath}?host_id=${homonymHostId}`
      );
      window.dispatchEvent(new PopStateEvent('popstate'));
      await waitFor(() => {
        expect(cardNames()).toEqual(['Load']);
      });
      await waitForGraphsDrawn(1);

      // the explorer's link was not read as a host to show, and its entry was not overwritten
      expect(
        getRequestCalls('getHostMetrics').filter(({ request }) =>
          request.url.searchParams.has('resource[in][]')
        )
      ).toHaveLength(0);
      window.history.back();
      await waitFor(() => {
        expect(`${window.location.pathname}${window.location.search}`).toBe(
          explorerUrl
        );
      });
    });
  });

  describe('Display', () => {
    it('lays the graphs out two by two, or on one column', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      const [first, second] = graphCards();

      expect(first.getBoundingClientRect().top).toBe(
        second.getBoundingClientRect().top
      );
      expect(first.getBoundingClientRect().left).toBeLessThan(
        second.getBoundingClientRect().left
      );
      expect(
        screen.getByRole('button', { name: labelTwoColumns })
      ).toHaveAttribute('aria-pressed', 'true');

      await userEvent.click(
        screen.getByRole('button', { name: labelOneColumn })
      );

      await waitFor(() => {
        expect(first.getBoundingClientRect().top).toBeLessThan(
          second.getBoundingClientRect().top
        );
      });
    });

    it('shows thresholds on the graphs and their trends, without touching the display of the explorer', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      // the threshold lines LineChart (@centreon/ui) draws have no role
      expect(screen.queryAllByTestId('warning-line-80')).toHaveLength(0);

      await userEvent.click(screen.getByLabelText(labelShowThresholds));

      // a chart draws thresholds when it has a single metric, as in the explorer: Disk here
      await waitFor(() => {
        expect(
          within(graphCard('Disk /')).getAllByTestId('warning-line-80').length
        ).toBeGreaterThan(0);
      });
      expect(store.get(hostGraphsShowThresholdsAtom)).toBe(true);
      expect(store.get(displayAtom)).toEqual(defaultDisplay);

      await userEvent.click(
        screen.getByRole('button', {
          name: interpolate(labelOpenTrendsOf, { name: 'Disk /' })
        })
      );
      // LineChart draws a chart once it is in view: each one is scrolled to
      for (const name of [labelLast6Hours, labelLastMonth]) {
        const trendPeriod = screen.getByRole('region', { name });
        trendPeriod.scrollIntoView();
        await waitFor(() => {
          expect(
            within(trendPeriod).getAllByTestId('warning-line-80').length
          ).toBeGreaterThan(0);
        }, chartTimeout);
      }
      expect(store.get(displayAtom)).toEqual(defaultDisplay);
    });

    it('draws the graphs as stored, whatever the display of the explorer', async () => {
      const explorerDisplay: GraphDisplay = {
        ...defaultDisplay,
        aggregation: 'max',
        interval: '1h',
        type: 'bar'
      };
      const { store } = initialize({
        display: explorerDisplay,
        search: `?host_id=${hostId}`
      });

      await waitForGraphsDrawn(listedServices.length);

      // each graph asks for all its metrics at once, with no sampling: bars would be asked for apart, and sampled
      expect(requestedSeries()).toEqual(
        expect.arrayContaining(listedServices.map(metricIdsOf))
      );
      requestedSeries().forEach((ids) => {
        expect(listedServices.map(metricIdsOf)).toContainEqual(ids);
      });
      getRequestCalls('getData').forEach(({ request }) => {
        expect(request.url.searchParams.has('interval')).toBe(false);
      });
      expect(store.get(displayAtom)).toBe(explorerDisplay);
    });

    it('does not style the curves of a graph from its legend', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);

      await userEvent.pointer({
        keys: '[MouseRight]',
        target: within(graphCard('Cpu')).getByText('user')
      });

      expect(screen.queryByRole('menu')).toBeNull();
      expect(store.get(displayAtom)).toEqual(defaultDisplay);
    });

    it('draws the tooltip of the graph hovered only', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      const plot = plotOf(graphCard('Cpu'));
      const { left, top, width } = plot.getBoundingClientRect();

      await userEvent.pointer({
        coords: { clientX: left + width / 2, clientY: top + 40 },
        target: plot
      });

      // the rows of the tooltip LineChart draws are only found by their metric
      await waitFor(() => {
        expect(document.querySelector('[data-metric="user"]')).not.toBeNull();
      });
      expect(document.querySelector('[data-metric="used"]')).toBeNull();
      expect(document.querySelector('[data-metric="rta"]')).toBeNull();
    });
  });

  describe('CSV export', () => {
    const range = 'start=2026-12-10T00:00:00.000Z&end=2026-12-10T11:00:00.000Z';

    const exportButtonOf = (card: HTMLElement): HTMLElement =>
      within(card).getByRole('button', { name: labelExportToCsv });

    it('downloads the series a graph draws, over its period', async () => {
      const createObjectURL = rs
        .spyOn(URL, 'createObjectURL')
        .mockReturnValue('blob:cpu');
      const revokeObjectURL = rs
        .spyOn(URL, 'revokeObjectURL')
        .mockImplementation(() => undefined);
      const downloads: Array<{ download: string; href: string }> = [];
      rs.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(
        function (this: HTMLAnchorElement) {
          downloads.push({ download: this.download, href: this.href });
        }
      );
      initialize({ search: `?host_id=${hostId}&${range}` });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);
      // clicked straight on the element: userEvent waits on timers between its steps
      rs.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
      try {
        exportButtonOf(card).click();
        // released long after the click, for the browsers that read the URL late
        expect(objectUrlLifetime).toBe(60_000);
        rs.advanceTimersByTime(objectUrlLifetime - 1);
        expect(revokeObjectURL).not.toHaveBeenCalled();
        rs.advanceTimersByTime(1);
        expect(revokeObjectURL).toHaveBeenCalledWith('blob:cpu');
      } finally {
        rs.useRealTimers();
      }

      expect(downloads).toEqual([
        {
          download: 'central_Cpu_20261210T000000Z_20261210T110000Z.csv',
          href: 'blob:cpu'
        }
      ]);
      const [blob] = createObjectURL.mock.calls[0] as [Blob];
      expect(blob.type).toBe('text/csv;charset=utf-8');
      // a UTF-8 byte order mark first, which Blob.text() reads past
      expect([...new Uint8Array(await blob.arrayBuffer()).slice(0, 3)]).toEqual(
        [0xef, 0xbb, 0xbf]
      );
      // the fixture's values: (index × metric id) mod 97, over one point an hour
      expect(await blob.text()).toBe(
        [
          'Time;user (%);system (%)',
          '2026-12-10T00:00:00.000Z;0;0',
          '2026-12-10T01:00:00.000Z;40;41',
          '2026-12-10T02:00:00.000Z;80;82',
          '2026-12-10T03:00:00.000Z;23;26',
          '2026-12-10T04:00:00.000Z;63;67',
          '2026-12-10T05:00:00.000Z;6;11',
          '2026-12-10T06:00:00.000Z;46;52',
          '2026-12-10T07:00:00.000Z;86;93',
          '2026-12-10T08:00:00.000Z;29;37',
          '2026-12-10T09:00:00.000Z;69;78',
          '2026-12-10T10:00:00.000Z;12;22',
          '2026-12-10T11:00:00.000Z;52;63',
          ''
        ].join('\r\n')
      );
    });

    it('says when the export fails, and logs why', async () => {
      const failure = new Error('Blob URLs are not allowed');
      rs.spyOn(URL, 'createObjectURL').mockImplementation(() => {
        throw failure;
      });
      const log = rs
        .spyOn(console, 'error')
        .mockImplementation(() => undefined);
      initialize({ search: `?host_id=${hostId}&${range}` });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);
      await userEvent.click(exportButtonOf(card));

      expect(await screen.findByText(labelCsvExportFailed)).toBeVisible();
      expect(log).toHaveBeenCalledWith(failure);
    });

    it('exports only the metrics a graph still draws', async () => {
      const files = spyOnDownloads();
      const [user, system] = metricIdsOf(listedServices[0]);
      initialize({
        missingMetricIds: [system],
        search: `?host_id=${hostId}&${range}`
      });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      await within(card).findByText(labelGraphMetricsLeftOut, {}, chartTimeout);
      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);
      await userEvent.click(exportButtonOf(card));

      expect((await files[0].content).split('\r\n')).toEqual([
        'Time;user (%)',
        ...Array.from(
          { length: 12 },
          (_, index) =>
            `${new Date(Date.UTC(2026, 11, 10, index)).toISOString()};${fixtureValue(user, index)}`
        ),
        ''
      ]);
    });

    it('exports a zoomed graph over the zoomed period, and names the file after it', async () => {
      const files = spyOnDownloads();
      const { store } = initialize({ search: `?host_id=${hostId}&${range}` });
      await waitForGraphsDrawn(listedServices.length);
      const before = store.get(periodAtom);

      await dragOver({ by: 200, card: graphCard('Cpu'), from: 0.2 });

      await waitFor(() => {
        expect(store.get(periodAtom)).not.toBe(before);
      });
      const zoomed = store.get(periodAtom);
      const start = zoomed?.start as string;
      const end = zoomed?.end as string;
      await waitFor(() => {
        expect(seriesOver(`${start}/${end}`)).toContainEqual(
          metricIdsOf(listedServices[0])
        );
      }, chartTimeout);
      await waitFor(() => {
        expect(exportButtonOf(graphCard('Cpu'))).toBeEnabled();
      }, chartTimeout);
      await userEvent.click(exportButtonOf(graphCard('Cpu')));

      expect(files.map(({ name }) => name)).toEqual([
        `central_Cpu_${toFileNameDate(start)}_${toFileNameDate(end)}.csv`
      ]);
      expect(toFileNameDate(start)).not.toBe('20261210T000000Z');
      const [header, ...rows] = (await files[0].content)
        .split('\r\n')
        .filter((line) => line !== '');
      expect(header).toBe('Time;user (%);system (%)');
      expect(rows.length).toBeGreaterThan(0);
      rows.forEach((row) => {
        const time = Date.parse(row.split(';')[0]);
        expect(time).toBeGreaterThanOrEqual(Date.parse(start));
        expect(time).toBeLessThanOrEqual(Date.parse(end));
      });
    });

    it('writes the times in UTC, whatever the time zone of the user', async () => {
      const files = spyOnDownloads();
      initialize({
        search: `?host_id=${hostId}&${range}`,
        timezone: 'Asia/Tokyo'
      });

      const card = await screen.findByRole('article', { name: 'Cpu' });
      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);
      await userEvent.click(exportButtonOf(card));

      expect(files.map(({ name }) => name)).toEqual([
        'central_Cpu_20261210T000000Z_20261210T110000Z.csv'
      ]);
      const rows = (await files[0].content).split('\r\n');
      expect(rows[1]).toBe('2026-12-10T00:00:00.000Z;0;0');
      expect(rows[12]).toBe('2026-12-10T11:00:00.000Z;52;63');
    });

    it('cannot export a graph while its series load', async () => {
      const cpu = metricIdsOf(listedServices[0]);
      let answer: () => void = () => undefined;
      const answered = new Promise<void>((resolve) => {
        answer = resolve;
      });
      initialize({ search: `?host_id=${hostId}&${range}` });
      // the series of Cpu answer once the test says so, the others at once
      interceptRequest(
        Method.GET,
        `**${dataEndpoint}?**`,
        async ({ request }) => {
          const metricIds = request.url.searchParams
            .getAll('metric_id[]')
            .map(Number);
          if (metricIds.join() === cpu.join()) {
            await answered;
          }

          return HttpResponse.json(
            toPerformanceData({
              end: request.url.searchParams.get('end') ?? '',
              metricIds,
              services: listedServices,
              start: request.url.searchParams.get('start') ?? ''
            })
          );
        },
        'getSeries'
      );

      const card = await screen.findByRole('article', { name: 'Cpu' });
      await waitFor(() => {
        expect(
          getRequestCalls('getSeries').some(
            ({ request }) =>
              request.url.searchParams.getAll('metric_id[]').join() ===
              cpu.join()
          )
        ).toBe(true);
      }, chartTimeout);
      // the other graphs are drawn and exportable meanwhile
      await waitFor(() => {
        expect(exportButtonOf(graphCard('Ping'))).toBeEnabled();
      }, chartTimeout);
      expect(exportButtonOf(card)).toBeDisabled();

      answer();

      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);
    });

    it('warns that the export of a graph leaving metrics out holds only those drawn', async () => {
      const files = spyOnDownloads();
      initialize({
        search: `?host_id=${hostId}&${range}`,
        services: splitServices
      });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(67);
      }, chartTimeout);
      const card = graphCard(splitServices[66].name);
      card.scrollIntoView();
      await waitFor(() => {
        expect(exportButtonOf(card)).toBeEnabled();
      }, chartTimeout);

      await userEvent.click(exportButtonOf(card));

      expect(await screen.findByText(labelCsvExportCut)).toBeVisible();
      expect(files).toHaveLength(1);
    });

    it('gives the export button of each graph an id of its own', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });

      const ids = listedServices.map(
        ({ name }) => exportButtonOf(graphCard(name)).id
      );
      expect(new Set(ids).size).toBe(listedServices.length);
      ids.forEach((id) => {
        expect(document.querySelectorAll(`[id="${id}"]`)).toHaveLength(1);
      });
      listedServices.forEach(({ name, performanceServiceId }) => {
        expect(
          within(graphCard(name)).getByTestId(
            `export-csv-${performanceServiceId}`
          )
        ).toBe(exportButtonOf(graphCard(name)));
      });
    });

    it('cannot export a graph that could not be drawn', async () => {
      initialize({
        failingMetricIds: metricIdsOf(listedServices[1]),
        search: `?host_id=${hostId}`
      });

      const disk = await screen.findByRole('article', { name: 'Disk /' });
      expect(
        await within(disk).findByText(seriesFailureMessage, {}, chartTimeout)
      ).toBeVisible();
      expect(exportButtonOf(disk)).toBeDisabled();
      await waitFor(() => {
        expect(exportButtonOf(graphCard('Cpu'))).toBeEnabled();
      }, chartTimeout);
    });
  });
});
