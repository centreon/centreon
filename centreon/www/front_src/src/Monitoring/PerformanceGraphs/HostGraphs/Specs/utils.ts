import type { PerformanceDataMetric } from '../../models';

export const hostId = 12;
export const hostName = 'central';

interface Service {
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

/** A host with many services, to check graphs are drawn as they scroll into view. */
export const manyServices: Array<Service> = Array.from(
  { length: 12 },
  (_, index) => ({
    metrics: ['value'],
    name: `Interface ${String(index + 1).padStart(2, '0')}`,
    performanceServiceId: 200 + index
  })
);

const metricId = (service: Service, index: number): number =>
  service.performanceServiceId * 10 + index;

/** The metrics of the services, as /monitoring/performance/metrics lists them (JSON-LD, snake_case). */
export const toMetricMembers = (
  services: Array<Service>
): Array<Record<string, unknown>> =>
  services.flatMap((service) =>
    service.metrics.map((name, index) => ({
      '@id': `/api/monitoring/performance/metrics/${metricId(service, index)}`,
      '@type': 'PerformanceMetric',
      host_id: hostId,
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
    const service = services.find(
      ({ performanceServiceId }) => performanceServiceId === Math.floor(id / 10)
    ) as Service;
    const name = service.metrics[id % 10];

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
      unit: '%'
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
