import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  ColorMode,
  Curve,
  CurveService,
  FormValues,
  LegendValues,
  ServiceOption
} from '../models';

// API Platform leaves unset values out of its responses.
const optionalString = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
).map((value) => value ?? null);

// The host or the service may have been deleted since: named by its id then.
const curveServiceDecoder = JsonDecoder.object<{
  hostId: number;
  hostName: string | null;
  serviceId: number;
  serviceName: string | null;
}>(
  {
    hostId: JsonDecoder.number,
    hostName: optionalString,
    serviceId: JsonDecoder.number,
    serviceName: optionalString
  },
  'Curve service',
  {
    hostId: 'host_id',
    hostName: 'host_name',
    serviceId: 'service_id',
    serviceName: 'service_name'
  }
).map(
  ({ hostId, hostName, serviceId, serviceName }): CurveService => ({
    hostId,
    hostName: hostName ?? `#${hostId}`,
    serviceId,
    serviceName: serviceName ?? `#${serviceId}`
  })
);

const legendValuesDecoder = JsonDecoder.object<LegendValues>(
  {
    average: JsonDecoder.boolean,
    maximum: JsonDecoder.boolean,
    minimum: JsonDecoder.boolean
  },
  'Legend values'
);

const curveDecoder = JsonDecoder.object<Curve>(
  {
    areaColor: optionalString,
    colorMode: JsonDecoder.oneOf<ColorMode>(
      [JsonDecoder.isExactly('manual'), JsonDecoder.isExactly('random')],
      'Colour mode'
    ),
    comment: optionalString,
    id: JsonDecoder.number,
    isDefault: JsonDecoder.boolean,
    isFilled: JsonDecoder.boolean,
    isInverted: JsonDecoder.boolean,
    isStacked: JsonDecoder.boolean,
    legend: optionalString,
    legendValues: legendValuesDecoder,
    lineColor: optionalString,
    metricName: JsonDecoder.string,
    name: JsonDecoder.string,
    order: JsonDecoder.optional(JsonDecoder.nullable(JsonDecoder.number)).map(
      (value) => value ?? null
    ),
    roundMinMax: JsonDecoder.boolean,
    service: JsonDecoder.optional(
      JsonDecoder.nullable(curveServiceDecoder)
    ).map((value) => value ?? null),
    transparency: JsonDecoder.number
  },
  'Curve',
  {
    areaColor: 'area_color',
    colorMode: 'color_mode',
    isDefault: 'is_default',
    isFilled: 'is_filled',
    isInverted: 'is_inverted',
    isStacked: 'is_stacked',
    legendValues: 'legend_values',
    lineColor: 'line_color',
    metricName: 'metric_name',
    roundMinMax: 'round_min_max'
  }
);

export const toServiceOption = (service: CurveService): ServiceOption => ({
  ...service,
  id: `${service.hostId}_${service.serviceId}`,
  name: `${service.hostName} / ${service.serviceName}`
});

export const curvesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: curveDecoder,
  entityDecoderName: 'Curve',
  listingDecoderName: 'Curves list'
});

// The detail, as the form edits it.
export const curveFormDecoder = curveDecoder.map(
  (curve): FormValues & { id: number } => ({
    areaColor: curve.areaColor ?? '',
    colorMode: curve.colorMode,
    comment: curve.comment ?? '',
    id: curve.id,
    isDefault: curve.isDefault,
    isFilled: curve.isFilled,
    isInverted: curve.isInverted,
    isStacked: curve.isStacked,
    legend: curve.legend ?? '',
    lineColor: curve.lineColor ?? '',
    metricName: curve.metricName,
    name: curve.name,
    order: curve.order ?? '',
    roundMinMax: curve.roundMinMax,
    scope: curve.service ? 'service' : 'all',
    service: curve.service ? toServiceOption(curve.service) : null,
    showAverage: curve.legendValues.average,
    showMaximum: curve.legendValues.maximum,
    showMinimum: curve.legendValues.minimum,
    transparency: curve.transparency,
    wasDefault: curve.isDefault
  })
);

// A service the form offers, named after its host.
const serviceChoiceDecoder = JsonDecoder.object<{
  host: { id: number; name: string };
  id: number;
  name: string;
}>(
  {
    host: JsonDecoder.object(
      { id: JsonDecoder.number, name: JsonDecoder.string },
      'Host'
    ),
    id: JsonDecoder.number,
    name: JsonDecoder.string
  },
  'Service choice'
).map(
  ({ host, id, name }): ServiceOption => ({
    hostId: host.id,
    hostName: host.name,
    id: `${host.id}_${id}`,
    name,
    serviceId: id,
    serviceName: name.startsWith(`${host.name} / `)
      ? name.slice(host.name.length + 3)
      : name
  })
);

export const serviceOptionsDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: serviceChoiceDecoder,
  entityDecoderName: 'Service',
  listingDecoderName: 'Services'
});

const metricNameDecoder = JsonDecoder.object<{ name: string }>(
  { name: JsonDecoder.string },
  'Metric name'
).map(({ name }) => name);

export const metricNamesDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: metricNameDecoder,
  entityDecoderName: 'Metric name',
  listingDecoderName: 'Metric names'
});
