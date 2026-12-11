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

/** A value the API leaves out when null. */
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

/** A saved graph as the API returns it: a value that is there but malformed fails, rather than being dropped. */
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
    // the API never sends both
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
