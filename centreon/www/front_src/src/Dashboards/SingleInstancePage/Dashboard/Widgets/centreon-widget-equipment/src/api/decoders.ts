import { buildListingDecoder, SeverityCode } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  Host,
  Metric,
  Service,
  ServiceMetrics,
  Severity
} from '../models';

const severities: Record<number, Severity> = {
  [SeverityCode.High]: 'critical',
  [SeverityCode.Medium]: 'warning',
  [SeverityCode.Low]: 'unknown',
  [SeverityCode.Pending]: 'pending',
  [SeverityCode.OK]: 'ok'
};

const statusDecoder = JsonDecoder.object(
  { severity_code: JsonDecoder.number },
  'Status'
).map(({ severity_code }): Severity => severities[severity_code] ?? 'unknown');

const commonDecoders = {
  id: JsonDecoder.number,
  information: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
  isAcknowledged: JsonDecoder.optional(JsonDecoder.boolean),
  isInDowntime: JsonDecoder.optional(JsonDecoder.boolean),
  name: JsonDecoder.string,
  status: statusDecoder
};

const commonKeys = {
  isAcknowledged: 'is_acknowledged',
  isInDowntime: 'is_in_downtime'
};

const hostDecoder = JsonDecoder.object<Host>(
  {
    ...commonDecoders,
    alias: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.string)),
    iconName: JsonDecoder.optional(
      JsonDecoder.nullable(
        JsonDecoder.object({ name: JsonDecoder.string }, 'Icon')
      ).map((icon) => icon?.name ?? '')
    )
  },
  'Host',
  { ...commonKeys, iconName: 'icon' }
);

const serviceDecoder = JsonDecoder.object<Service>(
  {
    ...commonDecoders,
    hostId: JsonDecoder.optional(
      JsonDecoder.object({ id: JsonDecoder.number }, 'Parent').map(
        ({ id }) => id
      )
    )
  },
  'Service',
  { ...commonKeys, hostId: 'parent' }
);

const nullableNumber = JsonDecoder.nullable(JsonDecoder.number);

const metricDecoder = JsonDecoder.object<Metric>(
  {
    criticalHighThreshold: nullableNumber,
    currentValue: nullableNumber,
    max: nullableNumber,
    name: JsonDecoder.string,
    unit: JsonDecoder.nullable(JsonDecoder.string),
    warningHighThreshold: nullableNumber
  },
  'Metric',
  {
    criticalHighThreshold: 'critical_high_threshold',
    currentValue: 'current_value',
    warningHighThreshold: 'warning_high_threshold'
  }
);

const serviceMetricsDecoder = JsonDecoder.object<ServiceMetrics>(
  {
    id: JsonDecoder.number,
    metrics: JsonDecoder.array(metricDecoder, 'Metrics')
  },
  'ServiceMetrics'
);

export const hostsDecoder = buildListingDecoder({
  entityDecoder: hostDecoder,
  entityDecoderName: 'Host',
  listingDecoderName: 'Hosts'
});

export const servicesDecoder = buildListingDecoder({
  entityDecoder: serviceDecoder,
  entityDecoderName: 'Service',
  listingDecoderName: 'Services'
});

export const metricsDecoder = buildListingDecoder({
  entityDecoder: serviceMetricsDecoder,
  entityDecoderName: 'ServiceMetrics',
  listingDecoderName: 'ServicesMetrics'
});
