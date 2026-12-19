import { Method } from '@centreon/ui';

import { interceptRequest } from '@test-setup/api';
import { HttpResponse } from 'msw';

import { dataEndpoint, statusHistoryEndpoint } from '../api/endpoints';
import type { PerformanceDataMetric } from '../models';

export const hostId = 12;
export const hostName = 'central';

export interface Service {
  /** The metric names the API lists for the service: only those the user may see, hidden ones left out. */
  metrics: Array<string>;
  name: string;
  performanceServiceId: number;
}

/** The services of the host the API lists, in its order: by name. */
export const listedServices: Array<Service> = [
  { metrics: ['user', 'system'], name: 'Cpu', performanceServiceId: 101 },
  { metrics: ['used'], name: 'Disk /', performanceServiceId: 102 },
  { metrics: ['rta', 'pl'], name: 'Ping', performanceServiceId: 103 }
];

/** Twelve services, to check graphs are drawn as they scroll into view. */
export const manyServices: Array<Service> = Array.from(
  { length: 12 },
  (_, index) => ({
    metrics: ['value'],
    name: `Interface ${String(index + 1).padStart(2, '0')}`,
    performanceServiceId: 200 + index
  })
);

/** 150 metrics over 15 services: more than one page of the metrics listing. */
export const pagedServices: Array<Service> = Array.from(
  { length: 15 },
  (_, index) => ({
    metrics: Array.from({ length: 10 }, (_name, metric) => `if${metric}`),
    name: `Port ${String(index + 1).padStart(2, '0')}`,
    performanceServiceId: 300 + index
  })
);

/** 2100 metrics over 21 services of 100: the host lists the first 2000, the first 20 services. */
export const switchServices: Array<Service> = Array.from(
  { length: 21 },
  (_, index) => ({
    metrics: Array.from({ length: 100 }, (_name, metric) => `port${metric}`),
    name: `Switch ${String(index + 1).padStart(2, '0')}`,
    performanceServiceId: 2000 + index * 10
  })
);

/** 2100 metrics over 70 services of 30: the host lists the first 2000, which end within the 67th service. */
export const splitServices: Array<Service> = Array.from(
  { length: 70 },
  (_, index) => ({
    metrics: Array.from({ length: 30 }, (_name, metric) => `m${metric}`),
    name: `Bridge ${String(index + 1).padStart(2, '0')}`,
    performanceServiceId: 1000 + index * 3
  })
);

/**
 * The ids of two services do not overlap while their performance service ids are a tenth of the metrics of the first
 * apart, or more.
 */
const metricId = (service: Service, index: number): number =>
  service.performanceServiceId * 10 + index;

/** The metrics of the services, as /monitoring/performance/metrics lists them (JSON-LD, snake_case). */
export const toMetricMembers = (
  services: Array<Service>,
  host = hostId
): Array<Record<string, unknown>> =>
  services.flatMap((service) =>
    service.metrics.map((name, index) => ({
      '@id': `/api/monitoring/performance/metrics/${metricId(service, index)}`,
      '@type': 'PerformanceMetric',
      host_id: host,
      host_name: hostName,
      id: metricId(service, index),
      name,
      performance_service_id: service.performanceServiceId,
      service_id: service.performanceServiceId + 1000,
      service_name: service.name,
      unit: '%'
    }))
  );

/** The ids of the metrics of a service, as the data endpoint is asked for them. */
export const metricIdsOf = (service: Service): Array<number> =>
  service.metrics.map((_name, index) => metricId(service, index));

const pointCount = 12;

/** Series over the asked period for the asked metrics, as /monitoring/performance/data returns them. */
export const toPerformanceData = ({
  metricIds,
  services,
  start,
  end
}: {
  end: string;
  metricIds: Array<number>;
  services: Array<Service>;
  start: string;
}): Record<string, unknown> => {
  const from = new Date(start).getTime();
  const step = (new Date(end).getTime() - from) / (pointCount - 1);
  const metrics: Array<PerformanceDataMetric> = metricIds.map((id) => {
    const service = services.find((candidate) =>
      metricIdsOf(candidate).includes(id)
    ) as Service;
    const name = service.metrics[metricIdsOf(service).indexOf(id)];

    return {
      data: Array.from({ length: pointCount }, (_, index) => (index * id) % 97),
      ds_data: {
        ds_color_line: '#2B28D7',
        ds_filled: false,
        ds_invert: false,
        ds_stack: false,
        ds_transparency: 80
      },
      host_id: hostId,
      host_name: hostName,
      legend: name,
      metric: name,
      metric_id: id,
      service_id: service.performanceServiceId + 1000,
      service_name: service.name,
      unit: '%',
      // drawn as a dashed line once thresholds are shown
      warning_high_threshold: 80
    };
  });

  return {
    base: 1000,
    metrics,
    step: Math.round(step / 1000),
    times: Array.from({ length: pointCount }, (_, index) =>
      new Date(from + index * step).toISOString()
    )
  };
};

/** One OK hard state over the period for each asked service, as /monitoring/performance/status_history returns it. */
export const toStatusHistory = ({
  serviceIds,
  services,
  start,
  end
}: {
  end: string;
  serviceIds: Array<number>;
  services: Array<Service>;
  start: string;
}): Record<string, unknown> => ({
  services: serviceIds.map((id) => ({
    host_name: hostName,
    performance_service_id: id,
    segments: [{ end, start, status: 'ok' }],
    service_name:
      services.find(({ performanceServiceId }) => performanceServiceId === id)
        ?.name ?? ''
  }))
});

export const seriesFailureMessage =
  'The stored performance data could not be read.';

export const statusFailureMessage = 'The status history could not be read.';

/**
 * Answers the series and the status bars of the given services, as the API does: the metrics in
 * `missingMetricIds` as deleted or no longer granted (a 422 naming them), those in `failingMetricIds` with a 500, and
 * the status bars of `failingServiceIds` with a 500.
 */
export const interceptSeriesAndStatus = ({
  services,
  missingMetricIds = [],
  failingMetricIds = [],
  failingServiceIds = []
}: {
  failingMetricIds?: Array<number>;
  failingServiceIds?: Array<number>;
  missingMetricIds?: Array<number>;
  services: Array<Service>;
}): void => {
  interceptRequest(
    Method.GET,
    `**${dataEndpoint}?**`,
    ({ request }) => {
      const metricIds = request.url.searchParams
        .getAll('metric_id[]')
        .map(Number);
      const missing = metricIds.filter((id) => missingMetricIds.includes(id));
      if (missing.length > 0) {
        return HttpResponse.json(
          {
            code: 422,
            message: `[metric_id] Metrics not found: ${missing.join(', ')}.\n`
          },
          { status: 422 }
        );
      }
      if (metricIds.some((id) => failingMetricIds.includes(id))) {
        return HttpResponse.json(
          { code: 500, message: seriesFailureMessage },
          { status: 500 }
        );
      }

      return HttpResponse.json(
        toPerformanceData({
          end: request.url.searchParams.get('end') ?? '',
          metricIds,
          services,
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
      if (serviceIds.some((id) => failingServiceIds.includes(id))) {
        return HttpResponse.json(
          { code: 500, message: statusFailureMessage },
          { status: 500 }
        );
      }

      return HttpResponse.json(
        toStatusHistory({
          end: request.url.searchParams.get('end') ?? '',
          serviceIds,
          services,
          start: request.url.searchParams.get('start') ?? ''
        })
      );
    },
    'getStatusHistory'
  );
};
