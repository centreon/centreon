import { Method, TestQueryProvider } from '@centreon/ui';
import { isOnPublicPageAtom } from '@centreon/ui-context';

import {
  getRequestCalls,
  interceptAPIRequest,
  waitForRequest
} from '@test-setup/api';
import { render } from '@test-setup/render';
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';

import type { Data, FormTimePeriod } from '../../models';
import { labelPreviewRemainsEmpty } from '../../translatedLabels';
import { getPublicWidgetEndpoint } from '../../utils';
import { getMetricsEndpoint, metricHistoryEndpoint } from './api/endpoints';
import SingleMetric from './index';
import type {
  FormThreshold,
  SingleMetricGraphType,
  ValueFormat
} from './models';
import { labelMetricHistory } from './translatedLabels';

const panelData = {
  metrics: [
    {
      id: 1,
      name: 'Ping_1',
      serviceId: 1,
      serviceName: 'Service_1',
      unit: '%'
    }
  ],
  resources: [
    { resources: [{ id: 1, name: 'Host_1' }], resourceType: 'host' },
    { resources: [{ id: 1, name: 'Service_1' }], resourceType: 'service' }
  ]
} as unknown as Data;

const emptyPanelData = {
  metrics: [],
  resources: [
    { resources: [], resourceType: 'host' },
    { resources: [], resourceType: 'service' }
  ]
} as unknown as Data;

const currentValue = {
  metrics: [
    {
      critical_high_threshold: 90,
      critical_low_threshold: 85,
      current_value: 34,
      metric_id: 1,
      name: 'Ping_1',
      unit: '%',
      warning_high_threshold: 70,
      warning_low_threshold: 65
    }
  ]
};

const historyMetric = {
  average_value: 27.25,
  critical_high_threshold: 90,
  critical_low_threshold: 85,
  data: [10, 40, null, 25, 34],
  ds_data: { ds_color_line: '#666666' },
  host_name: 'Host_1',
  legend: 'Ping_1',
  maximum_value: 40,
  metric: 'Ping_1',
  metric_id: 1,
  minimum_value: 10,
  service_name: 'Service_1',
  unit: '%',
  warning_high_threshold: 70,
  warning_low_threshold: 65
};

// The service name also matches a service of another host: its metric must
// not be drawn.
const history = {
  base: 1000,
  metrics: [
    historyMetric,
    {
      ...historyMetric,
      data: [95, 95, 95, 95, 95],
      host_name: 'Host_2',
      metric_id: 2
    }
  ],
  times: [
    '2020-02-19T00:00:00Z',
    '2020-02-19T00:05:00Z',
    '2020-02-19T00:10:00Z',
    '2020-02-19T00:15:00Z',
    '2020-02-19T00:20:00Z'
  ]
};

const emptyHistory = { base: 1000, metrics: [], times: [] };

const defaultThreshold: FormThreshold = {
  criticalType: 'default',
  customCritical: 0,
  customWarning: 0,
  enabled: true,
  warningType: 'default'
};

const disabledThreshold: FormThreshold = {
  ...defaultThreshold,
  enabled: false
};

const warningThreshold: FormThreshold = {
  ...defaultThreshold,
  customWarning: 20,
  warningType: 'custom'
};

const criticalThreshold: FormThreshold = {
  criticalType: 'custom',
  customCritical: 20,
  customWarning: 10,
  enabled: true,
  warningType: 'custom'
};

interface InitializeProps {
  baseColor?: string;
  data?: Data;
  displayType?: SingleMetricGraphType;
  historyResponse?: object;
  isPublic?: boolean;
  size?: { height: number; width: number };
  threshold?: FormThreshold;
  timeperiod?: FormTimePeriod;
  valueFormat?: ValueFormat;
}

const initialize = ({
  baseColor,
  data = panelData,
  displayType = 'sparkline',
  historyResponse = history,
  isPublic = false,
  size = { height: 400, width: 600 },
  threshold = defaultThreshold,
  timeperiod,
  valueFormat = 'human'
}: InitializeProps = {}): void => {
  i18next.use(initReactI18next).init({
    lng: 'en',
    resources: {}
  });

  const store = createStore();
  store.set(isOnPublicPageAtom, isPublic);

  interceptAPIRequest({
    alias: 'getCurrentValue',
    method: Method.GET,
    path: getMetricsEndpoint({
      hostId: 1,
      metricName: 'Ping_1',
      serviceId: 1
    }),
    response: currentValue
  });

  interceptAPIRequest({
    alias: 'getPublicWidget',
    method: Method.GET,
    path: `./api/latest${getPublicWidgetEndpoint({
      dashboardId: 1,
      playlistHash: 'hash',
      widgetId: '1'
    })}`,
    response: currentValue
  });

  interceptAPIRequest({
    alias: 'getHistory',
    method: Method.GET,
    path: metricHistoryEndpoint,
    response: historyResponse
  });

  render(
    <TestQueryProvider>
      <Provider store={store}>
        <div style={size}>
          <SingleMetric
            dashboardId={1}
            globalRefreshInterval={{ interval: null, type: 'global' }}
            hasDescription={false}
            id="1"
            isFromPreview={false}
            isInViewport
            panelData={data}
            panelOptions={{
              displayType,
              refreshInterval: 'default',
              threshold: { ...threshold, baseColor },
              timeperiod,
              valueFormat
            }}
            playlistHash="hash"
            refreshCount={0}
            widgetPrefixQuery="widget"
          />
        </div>
      </Provider>
    </TestQueryProvider>
  );
};

const findChart = (): Promise<HTMLElement> =>
  screen.findByRole('img', { name: labelMetricHistory });

// The area first, then the line drawn over it.
const getAreaAndLine = (
  chart: HTMLElement
): { area: SVGPathElement; line: SVGPathElement } => {
  const [area, line] = Array.from(chart.querySelectorAll('path'));

  return { area, line };
};

const expectChartColor = async (color: RegExp): Promise<void> => {
  const { area, line } = getAreaAndLine(await findChart());

  expect(area.getAttribute('fill')).toMatch(color);
  expect(line.getAttribute('stroke')).toMatch(color);
};

const hoursBetween = (url: URL): number =>
  (new Date(url.searchParams.get('end') as string).valueOf() -
    new Date(url.searchParams.get('start') as string).valueOf()) /
  (60 * 60 * 1000);

describe('Single metric widget: text with graph', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the current value over the graph of the metric', async () => {
    initialize();

    const value = await screen.findByText('34%');

    expect(value).toBeVisible();
    expect(value).toHaveStyle({ color: 'rgb(0, 0, 0)', fontWeight: '700' });
    expect(await findChart()).toBeVisible();

    const { area, line } = getAreaAndLine(await findChart());
    expect(area.getAttribute('d')).toBeTruthy();
    expect(line.getAttribute('d')).toBeTruthy();
  });

  it('requests the history of the selected metric only', async () => {
    initialize();

    const { request } = await waitForRequest('@getHistory');

    expect(request.url.searchParams.getAll('metric_names[]')).toEqual([
      'Ping_1'
    ]);
  });

  it('draws the metric of the selected host only', async () => {
    initialize();

    expect(await screen.findByText('40%')).toBeVisible();
    expect(screen.queryByText('100%')).not.toBeInTheDocument();
  });

  it('writes the minimum and the maximum of the graph', async () => {
    initialize();

    expect(await screen.findByText('40%')).toBeVisible();
    expect(screen.getByText('0%')).toBeVisible();
  });

  it('hides the minimum and the maximum of the graph in a small tile', async () => {
    initialize({ size: { height: 80, width: 200 } });

    expect(await findChart()).toBeVisible();
    expect(screen.getByText('34%')).toBeVisible();
    expect(screen.queryByText('40%')).not.toBeInTheDocument();
    expect(screen.queryByText('0%')).not.toBeInTheDocument();
  });

  it('colours the graph as a success when the value is below the thresholds', async () => {
    initialize();

    await expectChartColor(/^#88b922$/i);
  });

  it('colours the graph as a warning when the warning threshold is customized', async () => {
    initialize({ threshold: warningThreshold });

    await expectChartColor(/^#fd9b27$/i);
  });

  it('colours the graph as critical when the critical threshold is customized', async () => {
    initialize({ threshold: criticalThreshold });

    await expectChartColor(/^#ff4a4a$/i);
  });

  it('colours the graph with the primary colour when thresholds are disabled', async () => {
    initialize({ threshold: disabledThreshold });

    await expectChartColor(/^#131d5a$/i);
  });

  it('colours the graph with the base colour when thresholds are disabled', async () => {
    initialize({ baseColor: '#1588d1', threshold: disabledThreshold });

    await expectChartColor(/^#1588d1$/i);
  });

  it('displays the value as raw when the raw format is selected', async () => {
    initialize({ valueFormat: 'raw' });

    expect(await screen.findByText('34%')).toBeVisible();
    expect(await screen.findByText('40%')).toBeVisible();
  });

  it('displays the date and the value of the hovered point', async () => {
    initialize();

    const chart = await findChart();
    const { left, top, width, height } = chart.getBoundingClientRect();

    fireEvent.mouseMove(chart, {
      clientX: left + width / 4,
      clientY: top + height / 2
    });

    const tooltip = await screen.findByRole('tooltip');

    expect(within(tooltip).getByText('40%')).toBeVisible();
    expect(within(tooltip).getByText(/19\/2020/)).toBeVisible();

    fireEvent.mouseLeave(chart);

    await waitFor(() => {
      expect(screen.queryByRole('tooltip')).not.toBeInTheDocument();
    });
  });

  it('reads the last hour by default', async () => {
    initialize();

    const { request } = await waitForRequest('@getHistory');

    expect(hoursBetween(request.url)).toBeCloseTo(1, 3);
  });

  it('reads the selected time period', async () => {
    initialize({ timeperiod: { end: null, start: null, timePeriodType: 24 } });

    const { request } = await waitForRequest('@getHistory');

    expect(hoursBetween(request.url)).toBeCloseTo(24, 3);
  });

  it('reads a customized time period', async () => {
    initialize({
      timeperiod: {
        end: '2020-02-19T06:00:00.000Z',
        start: '2020-02-19T00:00:00.000Z',
        timePeriodType: -1
      }
    });

    const { request } = await waitForRequest('@getHistory');

    expect(request.url.searchParams.get('start')).toBe(
      '2020-02-19T00:00:00.000Z'
    );
    expect(request.url.searchParams.get('end')).toBe(
      '2020-02-19T06:00:00.000Z'
    );
  });

  it('displays the value alone when the metric has no recent value', async () => {
    initialize({ historyResponse: emptyHistory });

    await waitForRequest('@getHistory');

    expect(await screen.findByText('34%')).toBeVisible();
    expect(
      screen.queryByRole('img', { name: labelMetricHistory })
    ).not.toBeInTheDocument();
    expect(screen.queryByText('0%')).not.toBeInTheDocument();
  });

  it('displays a message when the widget has no metric', async () => {
    initialize({ data: emptyPanelData });

    expect(await screen.findByText(labelPreviewRemainsEmpty)).toBeVisible();
    expect(getRequestCalls('@getHistory')).toHaveLength(0);
  });

  it('displays the value without the graph on a public page', async () => {
    initialize({ isPublic: true });

    await waitForRequest('@getPublicWidget');

    expect(await screen.findByText('34%')).toBeVisible();
    expect(
      screen.queryByRole('img', { name: labelMetricHistory })
    ).not.toBeInTheDocument();
    expect(getRequestCalls('@getHistory')).toHaveLength(0);
  });
});

describe('Single metric widget: other displays', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it.each(['text', 'gauge', 'bar'] as Array<SingleMetricGraphType>)(
    'displays the %s display without reading the history of the metric',
    async (displayType) => {
      initialize({ displayType });

      await waitForRequest('@getCurrentValue');

      expect((await screen.findAllByText('34%'))[0]).toBeVisible();
      expect(
        screen.queryByRole('img', { name: labelMetricHistory })
      ).not.toBeInTheDocument();
      expect(getRequestCalls('@getHistory')).toHaveLength(0);
    }
  );

  it('colours the text display as before', async () => {
    initialize({ displayType: 'text' });

    expect(await screen.findByText('34%')).toHaveStyle({
      color: 'rgb(136, 185, 34)'
    });
    expect(await screen.findByText('Warning: 65% - 70%')).toBeVisible();
    expect(await screen.findByText('Critical: 85% - 90%')).toBeVisible();
  });
});
