import { JsonDecoder } from 'ts.data.json';

import {
  type ChartName,
  chartNames,
  type EngineChart,
  type EngineMetric,
  type EngineStatistics,
  type MetricName,
  metricNames
} from '../models';

const metricDecoder = JsonDecoder.object<EngineMetric>(
  {
    name: JsonDecoder.oneOf<MetricName>(
      metricNames.map((name) => JsonDecoder.isExactly(name)),
      'Metric name'
    ),
    values: JsonDecoder.array(
      JsonDecoder.nullable(JsonDecoder.number),
      'Values'
    )
  },
  'Engine metric'
);

const chartDecoder = JsonDecoder.object<EngineChart>(
  {
    metrics: JsonDecoder.array(metricDecoder, 'Metrics'),
    name: JsonDecoder.oneOf<ChartName>(
      chartNames.map((name) => JsonDecoder.isExactly(name)),
      'Chart name'
    )
  },
  'Engine chart'
);

export const engineStatisticsDecoder = JsonDecoder.object<EngineStatistics>(
  {
    charts: JsonDecoder.array(chartDecoder, 'Charts'),
    pollerId: JsonDecoder.number,
    pollerName: JsonDecoder.string,
    times: JsonDecoder.array(JsonDecoder.string, 'Times')
  },
  'Engine statistics',
  { pollerId: 'poller_id', pollerName: 'poller_name' }
);
