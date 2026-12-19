import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import {
  displayAtom,
  hostGraphsShowThresholdsAtom,
  periodAtom
} from '../../atoms';
import { defaultDisplay } from '../../Display/models';
import { performanceGraphsPath } from '../../deepLink';
import { maxSelectedMetrics } from '../../models';
import {
  hostId,
  hostName,
  listedServices,
  manyServices,
  metricIdsOf,
  pagedServices,
  type Service
} from '../../Specs/utils';
import {
  labelBack,
  labelCancel,
  labelExportToPdf,
  labelGraphMetricsCut,
  labelGraphMetricsLeftOut,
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
  labelLinkGraphNotFound,
  labelLinkPeriodIgnored,
  labelNoHostInLink,
  labelOneColumn,
  labelOpenTrendsOf,
  labelPrintedAsShown,
  labelResetZoom,
  labelRetry,
  labelSeveralHostsMatch,
  labelShowThresholds,
  labelStatus,
  labelTrends,
  labelTwoColumns
} from '../../translatedLabels';
import { maxHostGraphMetrics, printRootAttribute } from '../models';
import initialize, {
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

const waitForGraphsDrawn = async (count: number): Promise<void> => {
  await waitFor(() => {
    expect(screen.getAllByTestId('graph-interaction-zone')).toHaveLength(count);
  }, chartTimeout);
};

/** The element the graphs scroll in. */
const scrollContainerOf = (element: HTMLElement): HTMLElement => {
  let current = element.parentElement;
  while (current && getComputedStyle(current).overflowY !== 'auto') {
    current = current.parentElement;
  }

  return current as HTMLElement;
};

/** Every rule of a style sheet, those nested in layers included. */
const flattenRules = (rules: CSSRuleList): Array<CSSRule> =>
  [...rules].flatMap((rule) =>
    rule instanceof CSSLayerBlockRule ? flattenRules(rule.cssRules) : [rule]
  );

const pause = (ms: number): Promise<void> =>
  new Promise((resolve) => {
    setTimeout(resolve, ms);
  });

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
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      expect(
        graphCards().map(
          (card) =>
            within(card).getByRole('button', {
              name: /^Analyze the trends of/
            }).textContent
        )
      ).toEqual(listedServices.map(({ name }) => name));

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
      initialize({
        homonymServices: [
          { metrics: ['load'], name: 'Load', performanceServiceId: 901 }
        ],
        search: `?host=${hostName}`
      });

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
      expect(Number(requestedPages().at(-1))).toBe(maxHostGraphMetrics / 100);
    });

    it('says when a service has more metrics than a graph draws', async () => {
      const crowded: Service = {
        metrics: Array.from(
          { length: maxSelectedMetrics + 4 },
          (_, index) => `m${index}`
        ),
        name: 'Crowded',
        performanceServiceId: 400
      };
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
      // the cards in view, and those within the preload margin (400px) below it
      const nearView = graphCards().filter(
        (card) =>
          card.getBoundingClientRect().top <
          container.getBoundingClientRect().bottom + 400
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
      // settled: the cards further down are still waiting
      await pause(500);
      const last = manyServices[manyServices.length - 1];
      expect(requestedSeries()).not.toContainEqual(metricIdsOf(last));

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
      await waitFor(() => {
        expect(
          requestedSeries().filter(
            (ids) => ids.join() === metricIdsOf(listedServices[2]).join()
          ).length
        ).toBeGreaterThanOrEqual(5);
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

      await userEvent.click(within(card).getByText('system'));
      await userEvent.click(statusBar);
      await pause(300);

      expect(screen.queryByText(trendsTitleOf('Cpu'))).toBeNull();
      expect(searchParameter('service')).toBeNull();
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
      // the graphs in view redraw at once, the others when scrolled to: all over the zoomed period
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

    it('says when the period of the link cannot be drawn', async () => {
      initialize({ search: `?host_id=${hostId}&period=last_decade` });

      expect(
        await screen.findByText(labelLinkPeriodIgnored)
      ).toBeInTheDocument();
    });

    it('follows the browser between the links of two hosts', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });

      window.history.pushState(
        {},
        '',
        `${window.location.pathname}?host_id=13`
      );
      window.dispatchEvent(new PopStateEvent('popstate'));

      await waitFor(() => {
        expect(requestedHostIds()).toContain('13');
      });

      window.history.back();

      await waitFor(() => {
        expect(requestedHostIds().at(-1)).toBe(String(hostId));
      });
    });

    it('leaves a history entry of another page to the router', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      const explorerUrl = `${performanceGraphsPath}?host=${hostName}`;

      window.history.pushState({}, '', explorerUrl);
      window.dispatchEvent(new PopStateEvent('popstate'));
      await pause(300);

      expect(screen.queryByText(labelNoHostInLink)).toBeNull();
      expect(graphCards()).toHaveLength(listedServices.length);
      expect(`${window.location.pathname}${window.location.search}`).toBe(
        explorerUrl
      );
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

  describe('Export', () => {
    it('draws every graph, then prints them', async () => {
      const print = rs
        .spyOn(window, 'print')
        .mockImplementation(() => undefined);
      initialize({ search: `?host_id=${hostId}`, services: manyServices });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });

      await userEvent.click(
        screen.getByRole('button', { name: labelExportToPdf })
      );

      expect(await screen.findByRole('dialog')).toBeVisible();
      await waitFor(
        () => {
          expect(print).toHaveBeenCalledTimes(1);
        },
        { timeout: 15_000 }
      );
      // every graph was drawn before printing, the ones out of view included
      manyServices.forEach((service) => {
        expect(requestedSeries()).toContainEqual(metricIdsOf(service));
      });
      expect(screen.getAllByTestId('graph-interaction-zone')).toHaveLength(
        manyServices.length
      );

      window.dispatchEvent(new Event('afterprint'));

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
    });

    it('can be cancelled before printing, and is not started twice', async () => {
      const print = rs
        .spyOn(window, 'print')
        .mockImplementation(() => undefined);
      initialize({
        search: `?host_id=${hostId}`,
        seriesDelay: 1500,
        services: manyServices
      });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });

      await userEvent.click(
        screen.getByRole('button', { name: labelExportToPdf })
      );
      const dialog = await screen.findByRole('dialog');
      // behind the dialog, which hides the page from assistive technologies
      expect(
        screen.getByRole('button', { hidden: true, name: labelExportToPdf })
      ).toBeDisabled();

      await userEvent.click(
        within(dialog).getByRole('button', { name: labelCancel })
      );

      await waitFor(() => {
        expect(screen.queryByRole('dialog')).toBeNull();
      });
      await pause(4000);
      expect(print).not.toHaveBeenCalled();
    });

    it('prints even when a graph could not be drawn', async () => {
      const print = rs
        .spyOn(window, 'print')
        .mockImplementation(() => undefined);
      initialize({
        failingMetricIds: metricIdsOf(listedServices[1]),
        search: `?host_id=${hostId}`
      });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });

      await userEvent.click(
        screen.getByRole('button', { name: labelExportToPdf })
      );

      await waitFor(() => {
        expect(print).toHaveBeenCalledTimes(1);
      }, chartTimeout);
    });

    it('prints the graphs with their host and period, and none of the page around them', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });

      const printRules = [...document.styleSheets]
        .flatMap((sheet) => flattenRules(sheet.cssRules))
        .filter(
          (rule): rule is CSSMediaRule =>
            rule instanceof CSSMediaRule &&
            rule.media.mediaText === 'print' &&
            rule.cssText.includes(printRootAttribute)
        )
        .flatMap((rule) => [...rule.cssRules])
        .filter((rule): rule is CSSStyleRule => rule instanceof CSSStyleRule);
      const isHidden = (element: Element): boolean =>
        printRules.some(
          (rule) =>
            rule.style.getPropertyValue('display') === 'none' &&
            element.matches(rule.selectorText)
        );

      expect(printRules.length).toBeGreaterThan(0);
      // the toolbar, the page header and its buttons are left out
      expect(
        isHidden(screen.getByRole('button', { name: labelExportToPdf }))
      ).toBe(true);
      expect(isHidden(pageTitle())).toBe(true);
      // the graphs, and the header only printing shows, are kept
      graphCards().forEach((card) => {
        expect(isHidden(card)).toBe(false);
      });
      const printHeader = screen.getByRole('heading', {
        hidden: true,
        level: 1,
        name: titleOf(hostName)
      });
      expect(isHidden(printHeader)).toBe(false);
      expect(printHeader).not.toBeVisible();
      // printed from the browser rather than exported, it says that only the graphs drawn are in it
      expect(screen.getByText(labelPrintedAsShown)).not.toBeVisible();
    });
  });
});
