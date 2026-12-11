/**
 * Decoders of every response the page reads. They are strict on purpose: an unexpected value fails the request,
 * shown as an error, rather than being drawn wrong. Fields the API omits because they are null (API Platform skips
 * null values) are decoded with `nullable`, never by loosening the type of the field.
 */
import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import {
  aggregations,
  type ChartType,
  type CurveShape,
  chartTypes,
  curveShapes,
  fixedIntervals,
  type GraphDisplay,
  type SamplingAggregation,
  type SamplingInterval,
  type SeriesDisplay,
  type SeriesType,
  seriesTypes
} from '../Display/models';
import type {
  PerformanceData,
  PerformanceDataMetric,
  PerformanceDataSource,
  PerformanceHost,
  PerformanceMetric,
  PerformanceService,
  SavedGraph,
  ServiceStatusHistory,
  ServiceStatusName,
  StatusSegment
} from '../models';

const hostDecoder = JsonDecoder.object<PerformanceHost>(
  {
    id: JsonDecoder.number,
    name: JsonDecoder.string
  },
  'PerformanceHost'
);

const serviceDecoder = JsonDecoder.object<PerformanceService>(
  {
    hostId: JsonDecoder.number,
    hostName: JsonDecoder.string,
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    serviceId: JsonDecoder.number
  },
  'PerformanceService',
  { hostId: 'host_id', hostName: 'host_name', serviceId: 'service_id' }
);

const metricDecoder = JsonDecoder.object<PerformanceMetric>(
  {
    hostId: JsonDecoder.number,
    hostName: JsonDecoder.string,
    id: JsonDecoder.number,
    name: JsonDecoder.string,
    performanceServiceId: JsonDecoder.number,
    serviceId: JsonDecoder.number,
    serviceName: JsonDecoder.string,
    unit: JsonDecoder.string
  },
  'PerformanceMetric',
  {
    hostId: 'host_id',
    hostName: 'host_name',
    performanceServiceId: 'performance_service_id',
    serviceId: 'service_id',
    serviceName: 'service_name'
  }
);

// The picker lists are JSON-LD collections of API Platform, read into the usual ListingModel.
export const hostsDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: hostDecoder,
  entityDecoderName: 'PerformanceHost',
  listingDecoderName: 'PerformanceHosts'
});

export const servicesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceDecoder,
  entityDecoderName: 'PerformanceService',
  listingDecoderName: 'PerformanceServices'
});

export const metricsDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: metricDecoder,
  entityDecoderName: 'PerformanceMetric',
  listingDecoderName: 'PerformanceMetrics'
});

/** Exactly one of the given strings: an unknown enum value fails rather than falling back silently. */
const oneOf = <T extends string>(
  values: ReadonlyArray<T>,
  name: string
): JsonDecoder.Decoder<T> =>
  JsonDecoder.oneOf<T>(
    values.map((value) => JsonDecoder.isExactly(value)),
    name
  );

const seriesDisplayDecoder = JsonDecoder.object<SeriesDisplay>(
  {
    curve: oneOf<CurveShape>(curveShapes, 'curve'),
    metricId: JsonDecoder.number,
    type: oneOf<SeriesType>(seriesTypes, 'type')
  },
  'SeriesDisplay',
  { metricId: 'metric_id' }
);

/** How a saved graph is drawn; snake_case keys of the API mapped to the camelCase of GraphDisplay. */
export const displayDecoder = JsonDecoder.object<GraphDisplay>(
  {
    aggregation: oneOf<SamplingAggregation>(aggregations, 'aggregation'),
    barInterval: oneOf<SamplingInterval>(
      ['auto', ...fixedIntervals],
      'bar interval'
    ),
    curve: oneOf<CurveShape>(curveShapes, 'curve'),
    interval: oneOf<SamplingInterval>(['auto', ...fixedIntervals], 'interval'),
    series: JsonDecoder.array(seriesDisplayDecoder, 'series'),
    showThresholds: JsonDecoder.boolean,
    type: oneOf<ChartType>(chartTypes, 'type')
  },
  'GraphDisplay',
  { barInterval: 'bar_interval', showThresholds: 'show_thresholds' }
);

const customPeriodDecoder = JsonDecoder.object<{ end: string; start: string }>(
  { end: JsonDecoder.string, start: JsonDecoder.string },
  'CustomPeriod'
);

/** A value the API may send as null or, more often, leave out because it is null. */
const nullable = <T>(
  decoder: JsonDecoder.Decoder<T>
): JsonDecoder.Decoder<T | null | undefined> =>
  JsonDecoder.optional(JsonDecoder.nullable(decoder));

interface SavedGraphResponse {
  customPeriod?: { end: string; start: string } | null;
  display?: GraphDisplay | null;
  id: number;
  metricIds: Array<number>;
  name: string;
  timePeriod?: string | null;
}

/**
 * A saved graph, its `time_period` or `custom_period` folded into the single `period` union of SavedGraph. A value
 * that is present but malformed fails, rather than being dropped.
 */
const savedGraphDecoder = JsonDecoder.object<SavedGraphResponse>(
  {
    customPeriod: nullable(customPeriodDecoder),
    display: nullable(displayDecoder),
    id: JsonDecoder.number,
    metricIds: JsonDecoder.array(JsonDecoder.number, 'metric ids'),
    name: JsonDecoder.string,
    timePeriod: nullable(JsonDecoder.string)
  },
  'PerformanceSavedGraph',
  {
    customPeriod: 'custom_period',
    metricIds: 'metric_ids',
    timePeriod: 'time_period'
  }
).map(
  ({ customPeriod, display, timePeriod, ...graph }): SavedGraph => ({
    ...graph,
    display: display ?? null,
    // the API stores one or the other, never both
    period: timePeriod
      ? { id: timePeriod, kind: 'relative' }
      : customPeriod
        ? { ...customPeriod, kind: 'range' }
        : null
  })
);

export { savedGraphDecoder };

/** Not paginated: a user keeps at most SavedGraph::MAX_PER_OWNER (200) graphs. */
export const savedGraphsDecoder = JsonDecoder.object<{
  member: Array<SavedGraph>;
}>(
  { member: JsonDecoder.array(savedGraphDecoder, 'saved graphs') },
  'PerformanceSavedGraphs'
);

const statusNames: Array<ServiceStatusName> = [
  'ok',
  'warning',
  'critical',
  'unknown'
];

/** The hard state of a service over a span of time; any other status name fails. */
const statusSegmentDecoder = JsonDecoder.object<StatusSegment>(
  {
    end: JsonDecoder.string,
    start: JsonDecoder.string,
    status: JsonDecoder.oneOf<ServiceStatusName>(
      statusNames.map((name) => JsonDecoder.isExactly(name)),
      'status'
    )
  },
  'StatusSegment'
);

/** The status bars under the chart, one entry per service, from /monitoring/performance/status_history. */
export const statusHistoryDecoder = JsonDecoder.object<{
  services: Array<ServiceStatusHistory>;
}>(
  {
    services: JsonDecoder.array(
      JsonDecoder.object<ServiceStatusHistory>(
        {
          hostName: JsonDecoder.string,
          performanceServiceId: JsonDecoder.number,
          segments: JsonDecoder.array(statusSegmentDecoder, 'segments'),
          serviceName: JsonDecoder.string
        },
        'ServiceStatusHistory',
        {
          hostName: 'host_name',
          performanceServiceId: 'performance_service_id',
          serviceName: 'service_name'
        }
      ),
      'services'
    )
  },
  'PerformanceStatusHistory'
);

const optionalNumber = nullable(JsonDecoder.number);
const optionalString = nullable(JsonDecoder.string);

/** The curve template of a metric; the field names stay snake_case, as the LineChart expects them. */
const dataSourceDecoder = JsonDecoder.object<PerformanceDataSource>(
  {
    ds_color_area: optionalString,
    ds_color_line: optionalString,
    ds_filled: JsonDecoder.boolean,
    ds_invert: JsonDecoder.boolean,
    ds_legend: optionalString,
    ds_order: optionalNumber,
    ds_stack: JsonDecoder.boolean,
    ds_transparency: JsonDecoder.number
  },
  'PerformanceDataSource'
);

const dataMetricDecoder = JsonDecoder.object<PerformanceDataMetric>(
  {
    average_value: optionalNumber,
    critical_high_threshold: optionalNumber,
    critical_low_threshold: optionalNumber,
    // a gap in the data is an explicit null, kept so that every series stays aligned on `times`
    data: JsonDecoder.array(JsonDecoder.nullable(JsonDecoder.number), 'values'),
    ds_data: dataSourceDecoder,
    host_id: JsonDecoder.number,
    host_name: JsonDecoder.string,
    last_value: optionalNumber,
    legend: JsonDecoder.string,
    maximum_value: optionalNumber,
    metric: JsonDecoder.string,
    metric_id: JsonDecoder.number,
    minimum_value: optionalNumber,
    service_id: JsonDecoder.number,
    service_name: JsonDecoder.string,
    unit: JsonDecoder.string,
    warning_high_threshold: optionalNumber,
    warning_low_threshold: optionalNumber
  },
  'PerformanceDataMetric'
);

/** The series of a chart, as /monitoring/performance/data returns them; the fields that are null are left out. */
export const performanceDataDecoder = JsonDecoder.object<PerformanceData>(
  {
    base: JsonDecoder.oneOf<1000 | 1024>(
      [JsonDecoder.isExactly(1000), JsonDecoder.isExactly(1024)],
      'base'
    ),
    metrics: JsonDecoder.array(dataMetricDecoder, 'metrics'),
    step: optionalNumber,
    times: JsonDecoder.array(JsonDecoder.string, 'times')
  },
  'PerformanceData'
);

/**
 * The dashboards the user may see, as the legacy /api/latest/configuration/dashboards lists them: `own_role` tells
 * which ones the user may edit.
 */
export const dashboardsDecoder = JsonDecoder.object<{
  result: Array<{ id: number; name: string; own_role: string }>;
}>(
  {
    result: JsonDecoder.array(
      JsonDecoder.object<{ id: number; name: string; own_role: string }>(
        {
          id: JsonDecoder.number,
          name: JsonDecoder.string,
          own_role: JsonDecoder.string
        },
        'Dashboard'
      ),
      'dashboards'
    )
  },
  'Dashboards'
);

/** A dashboard just created: only its id is read, to open it. */
export const createdDashboardDecoder = JsonDecoder.object<{ id: number }>(
  { id: JsonDecoder.number },
  'CreatedDashboard'
);
