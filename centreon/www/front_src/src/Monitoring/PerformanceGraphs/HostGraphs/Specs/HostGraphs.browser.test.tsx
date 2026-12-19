import { getRequestCalls, waitForRequest } from '@test-setup/api';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { periodAtom } from '../../atoms';
import {
  labelBack,
  labelExportToPdf,
  labelHostGraphs,
  labelHostGraphsTitle,
  labelHostGraphsUnavailable,
  labelHostNotFound,
  labelHostNotFoundDescription,
  labelLast6Hours,
  labelLastDay,
  labelLastMonth,
  labelNoHostInLink,
  labelOneColumn,
  labelOpenTrendsOf,
  labelPreparingExport,
  labelResetZoom,
  labelRetry,
  labelStatus,
  labelTrends,
  labelTwoColumns
} from '../../translatedLabels';
import { printRootAttribute } from '../models';
import initialize, {
  metricsFailureMessage,
  restoreLocation
} from './initialize';
import {
  hostId,
  hostName,
  listedServices,
  manyServices,
  metricIdsOf
} from './utils';

const titleOf = (host: string): string =>
  labelHostGraphsTitle.replace('{{host}}', host);

/** The title of the page header, which @centreon/ui labels with a fixed name. */
const pageTitle = (): HTMLElement =>
  screen.getByRole('heading', { name: 'page header title' });

const openTrendsLabel = (name: string): string =>
  labelOpenTrendsOf.replace('{{name}}', name);

const graphCard = (name: string): HTMLElement =>
  screen.getByRole('article', { name });

/** The graph cards, in the order of the page. */
const graphCards = (): Array<HTMLElement> => screen.queryAllByRole('article');

/** The metric ids of every series request sent so far. */
const requestedSeries = (): Array<Array<number>> =>
  getRequestCalls('getData').map(({ request }) =>
    request.url.searchParams.getAll('metric_id[]').map(Number)
  );

/** The metric ids of the series requests sent over the given period, as `<start>/<end>`. */
const zoomedSeries = (period: string): Array<Array<number>> =>
  getRequestCalls('getData')
    .filter(
      ({ request }) =>
        `${request.url.searchParams.get('start')}/${request.url.searchParams.get('end')}` ===
        period
    )
    .map(({ request }) =>
      request.url.searchParams.getAll('metric_id[]').map(Number)
    );

/** Drags over the chart of a graph, from and to a share of its width, as a user zooms. */
const dragOver = (card: HTMLElement, from: number, to: number): void => {
  const zone = within(card).getByTestId('graph-interaction-zone');
  const { left, top, width } = zone.getBoundingClientRect();
  const at = (share: number): { clientX: number; clientY: number } => ({
    clientX: left + width * share,
    clientY: top + 40
  });

  fireEvent.mouseMove(zone, at(from));
  fireEvent.mouseDown(zone, at(from));
  fireEvent.mouseMove(zone, at((from + to) / 2));
  fireEvent.mouseMove(zone, at(to));
  fireEvent.mouseUp(zone, at(to));
};

/** Every rule of a style sheet, those nested in layers and other grouping rules included. */
const flattenRules = (rules: CSSRuleList): Array<CSSRule> =>
  [...rules].flatMap((rule) =>
    rule instanceof CSSLayerBlockRule ? flattenRules(rule.cssRules) : [rule]
  );

const waitForGraphsDrawn = async (count: number): Promise<void> => {
  await waitFor(() => {
    expect(screen.getAllByTestId('graph-interaction-zone')).toHaveLength(count);
  });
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
      expect(request.url.searchParams.get('page')).toBe('1');

      await waitFor(() => {
        expect(pageTitle()).toHaveTextContent(titleOf(hostName));
      });
      await waitFor(() => {
        expect(
          graphCards().map((card) => card.getAttribute('aria-labelledby'))
        ).toHaveLength(listedServices.length);
      });
      expect(
        graphCards().map(
          (card) =>
            within(card).getByRole('button', { name: /^Analyze the trends of/ })
              .textContent
        )
      ).toEqual(listedServices.map(({ name }) => name));

      await waitForGraphsDrawn(listedServices.length);
      // each graph draws the metrics of its own service only, and only those the API listed
      await waitFor(() => {
        expect(requestedSeries()).toEqual(
          expect.arrayContaining(listedServices.map(metricIdsOf))
        );
      });
      expect(requestedSeries()).toHaveLength(listedServices.length);
      listedServices.forEach(({ name }) => {
        expect(
          within(graphCard(name)).getByRole('region', { name: labelStatus })
        ).toBeInTheDocument();
      });
      // a service the API did not list, such as one whose metrics are all hidden, has no graph
      expect(screen.queryByRole('article', { name: 'Memory' })).toBeNull();
    });

    it('finds a host by its exact name', async () => {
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

    it('draws the graphs as they scroll into view', async () => {
      initialize({ search: `?host_id=${hostId}`, services: manyServices });

      await waitFor(() => {
        expect(graphCards()).toHaveLength(manyServices.length);
      });
      await waitFor(() => {
        expect(requestedSeries().length).toBeGreaterThan(0);
      });
      const drawnFirst = requestedSeries().length;
      expect(drawnFirst).toBeLessThan(manyServices.length);

      graphCards()[manyServices.length - 1].scrollIntoView();

      await waitFor(() => {
        expect(requestedSeries()).toContainEqual(
          metricIdsOf(manyServices[manyServices.length - 1])
        );
      });
    });
  });

  describe('Empty states', () => {
    it.each([
      ['an id', '?host_id=99'],
      ['a name', '?host=hidden-host']
    ])(
      'says alike that there is nothing to show for a host the user may not see or that does not exist, by %s',
      async (_by, search) => {
        initialize({ search, services: [] });

        expect(await screen.findByText(labelHostNotFound)).toBeInTheDocument();
        expect(screen.getByText(labelHostNotFoundDescription)).toBeVisible();
        // nothing of the link is echoed back: the title names no host
        expect(pageTitle()).toHaveTextContent(labelHostGraphs);
        expect(screen.queryByText('hidden-host')).toBeNull();
        expect(graphCards()).toHaveLength(0);
      }
    );

    it('says that the link names no host, without asking the API', async () => {
      initialize({ search: '?host_id=abc' });

      expect(await screen.findByText(labelNoHostInLink)).toBeInTheDocument();
      expect(getRequestCalls('getHostMetrics')).toHaveLength(0);
    });

    it('says why the graphs could not be listed, and lists them on retry', async () => {
      initialize({ metricsFailures: 1, search: `?host_id=${hostId}` });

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
  });

  describe('Trends', () => {
    it('opens the trends of a graph from its title, and comes back with Back', async () => {
      initialize({ search: `?host_id=${hostId}` });

      await userEvent.click(
        await screen.findByRole('button', { name: openTrendsLabel('Ping') })
      );

      expect(
        await screen.findByRole('heading', {
          name: `${labelTrends} · ${hostName} · Ping`
        })
      ).toBeInTheDocument();
      expect(
        screen.getByRole('region', { name: labelLast6Hours })
      ).toBeVisible();
      expect(
        screen.getByRole('region', { name: labelLastMonth })
      ).toBeVisible();
      expect(new URLSearchParams(window.location.search).get('service')).toBe(
        'Ping'
      );
      // the four periods draw the metrics of that graph only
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
      expect(new URLSearchParams(window.location.search).has('service')).toBe(
        false
      );
    });

    it('opens the trends from the keyboard, and the browser Back returns to every graph', async () => {
      initialize({ search: `?host_id=${hostId}` });

      const title = await screen.findByRole('button', {
        name: openTrendsLabel('Cpu')
      });
      title.focus();
      await userEvent.keyboard('{Enter}');

      expect(
        await screen.findByRole('heading', {
          name: `${labelTrends} · ${hostName} · Cpu`
        })
      ).toBeInTheDocument();

      window.history.back();

      await waitFor(() => {
        expect(graphCard('Cpu')).toBeVisible();
      });
      expect(
        screen.queryByText(`${labelTrends} · ${hostName} · Cpu`)
      ).toBeNull();
    });

    it('opens the trends of a graph from a click on its chart', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);

      const zone = within(graphCard('Disk /')).getByTestId(
        'graph-interaction-zone'
      );
      await userEvent.click(zone);

      expect(
        await screen.findByRole('heading', {
          name: `${labelTrends} · ${hostName} · Disk /`
        })
      ).toBeInTheDocument();
    });

    it('opens on the trends of the graph the link names', async () => {
      initialize({ search: `?host=${hostName}&service=cpu` });

      expect(
        await screen.findByRole('heading', {
          name: `${labelTrends} · ${hostName} · Cpu`
        })
      ).toBeInTheDocument();
      // the four periods drawn, so that no request of this test is left to answer in the next one
      await waitForGraphsDrawn(4);
    });
  });

  describe('Zoom', () => {
    it('zooms every graph at once, and resets them all to the period before', async () => {
      const { store } = initialize({ search: `?host_id=${hostId}` });
      await waitForGraphsDrawn(listedServices.length);
      const before = store.get(periodAtom);
      expect(before?.id).toBe('last_24_h');

      dragOver(graphCard('Cpu'), 0.25, 0.5);

      await waitFor(() => {
        expect(store.get(periodAtom)?.id).toBeNull();
      });
      const zoomed = store.get(periodAtom);
      const zoomedPeriod = `${zoomed?.start}/${zoomed?.end}`;
      // the graphs in view redraw at once, the others when scrolled to: all over the zoomed period
      graphCard('Ping').scrollIntoView();
      await waitFor(() => {
        expect(zoomedSeries(zoomedPeriod)).toEqual(
          expect.arrayContaining(listedServices.map(metricIdsOf))
        );
      });
      expect(zoomedSeries(zoomedPeriod)).toHaveLength(listedServices.length);
      expect(new URLSearchParams(window.location.search).get('start')).toBe(
        zoomed?.start
      );
      // the period buttons follow: none of the relative periods is pressed any more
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
    });
  });

  describe('Columns', () => {
    it('lays the graphs out on one column, or two', async () => {
      initialize({ search: `?host_id=${hostId}` });
      await waitFor(() => {
        expect(graphCards()).toHaveLength(listedServices.length);
      });
      const [first, second] = graphCards();

      expect(first.getBoundingClientRect().top).toBeLessThan(
        second.getBoundingClientRect().top
      );
      expect(
        screen.getByRole('button', { name: labelOneColumn })
      ).toHaveAttribute('aria-pressed', 'true');

      await userEvent.click(
        screen.getByRole('button', { name: labelTwoColumns })
      );

      await waitFor(() => {
        expect(first.getBoundingClientRect().top).toBe(
          second.getBoundingClientRect().top
        );
      });
      expect(first.getBoundingClientRect().left).toBeLessThan(
        second.getBoundingClientRect().left
      );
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

      expect(await screen.findByRole('dialog')).toHaveTextContent(
        labelPreparingExport.split(':')[0]
      );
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
    });
  });
});
