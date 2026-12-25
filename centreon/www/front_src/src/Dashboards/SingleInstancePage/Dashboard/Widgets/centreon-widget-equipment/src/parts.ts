import {
  compareConditions,
  getCondition,
  getMetricSeverity,
  getWorstCondition,
  isProblem
} from './condition';
import type {
  Condition,
  Metric,
  MonitoredService,
  Part,
  Parts,
  Severity,
  VmCounts
} from './models';

const portService = /^(interfaces?|traffic|nic|ports?|network)\b/i;
const diskService =
  /^(disks?|storages?|partitions?|filesystems?|datastore-usage)\b/i;
// They tell how a disk works, not how full it is.
const notDiskSpace = /\b(io|iops|latency|inodes?)\b/i;
const memberService =
  /^(backends?|members?|pools?|real-?servers?|virtual-?servers?|breakers?|circuits?|panels?|strings?)\b/i;
const containerService = /^(docker|containers?|pods?|kubernetes|k8s)\b/i;

// "eth0#interface.traffic.in.bitspersecond" and the older "traffic_in_eth0".
const getInstance = ({ name }: Metric): string | undefined => {
  if (name.includes('#')) {
    return name.slice(0, name.lastIndexOf('#')) || undefined;
  }

  return name.match(
    /^(?:traffic_(?:in|out)|used|cpu|memory_used)_(?!prct$|total)(.+)$/i
  )?.[1];
};

export const getUsage = ({
  currentValue,
  max,
  unit
}: Metric): number | undefined => {
  if (currentValue === null) {
    return undefined;
  }
  if (unit === '%') {
    return Math.min(Math.max(currentValue, 0), 100);
  }

  return max
    ? Math.min(Math.max((currentValue / max) * 100, 0), 100)
    : undefined;
};

const escapeRegex = (text: string): string =>
  text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const outputSeverities: Record<string, Severity> = {
  CRITICAL: 'critical',
  UNKNOWN: 'unknown',
  WARNING: 'warning'
};

// "CRITICAL: Interface 'Gi0/18' Status : down - WARNING: Interface 'Gi0/2' ..."
// An element takes the state written before it, the one of the service if none.
const getOutputSeverity = (
  instance: string,
  { information, status }: MonitoredService
): Severity | undefined => {
  const found = new RegExp(
    `(^|[^\\w/.-])${escapeRegex(instance)}(?![\\w/-]|\\.\\w)`
  ).exec(information ?? '');

  if (!found) {
    return undefined;
  }

  const [lastSeverity] =
    (information ?? '')
      .slice(0, found.index)
      .match(/\b(CRITICAL|WARNING|UNKNOWN)(?=:)/g)
      ?.slice(-1) ?? [];

  return lastSeverity ? outputSeverities[lastSeverity] : status;
};

// A service that watches several elements says which one is at fault with a
// threshold crossed or in its output. Nothing is coloured on a guess.
const getInstanceCondition = ({
  instance,
  metrics,
  service
}: {
  instance: string;
  metrics: Array<Metric>;
  service: MonitoredService;
}): Condition => {
  if (!isProblem(service.status)) {
    return getCondition(service);
  }

  const status = getWorstCondition([
    getOutputSeverity(instance, service) ?? 'ok',
    ...metrics.map(getMetricSeverity)
  ]) as Severity;

  // A threshold may be crossed without the service being that severe.
  return getCondition({
    ...service,
    status:
      compareConditions(status, service.status) < 0 ? service.status : status
  });
};

const groupByInstance = (
  metrics: Array<Metric>
): Map<string, Array<Metric>> => {
  const groups = new Map<string, Array<Metric>>();

  for (const metric of metrics) {
    const instance = getInstance(metric);
    if (instance) {
      groups.set(instance, [...(groups.get(instance) ?? []), metric]);
    }
  }

  return groups;
};

// The state of one metric, and the element it is about if the service watches
// several of them.
export const describeMetric = (
  metric: Metric,
  service: MonitoredService
): { condition: Condition; instance?: string } => {
  const instances = groupByInstance(service.metrics);
  const instance = getInstance(metric);

  return instance && instances.size > 1
    ? {
        condition: getInstanceCondition({
          instance,
          metrics: instances.get(instance) ?? [],
          service
        }),
        instance
      }
    : { condition: getCondition(service) };
};

const getMax = (values: Array<number | undefined>): number | undefined => {
  const known = values.filter((value) => value !== undefined);

  return known.length > 0 ? Math.max(...known) : undefined;
};

const getServiceParts = ({
  prefix,
  service,
  usageMetric
}: {
  prefix: RegExp;
  service: MonitoredService;
  usageMetric: RegExp;
}): Array<Part> => {
  const getPartUsage = (metrics: Array<Metric>): number | undefined =>
    getMax(metrics.filter(({ name }) => usageMetric.test(name)).map(getUsage));

  const instances = groupByInstance(service.metrics);

  if (instances.size > 1) {
    return [...instances].map(([instance, metrics]) => ({
      condition: getInstanceCondition({ instance, metrics, service }),
      label: instance,
      usage: getPartUsage(metrics)
    }));
  }

  const [onlyInstance] = instances.keys();

  return [
    {
      condition: getCondition(service),
      label: onlyInstance ?? (service.name.replace(prefix, '') || service.name),
      usage: getPartUsage(service.metrics)
    }
  ];
};

const byLabel = (a: Part, b: Part): number =>
  a.label.localeCompare(b.label, undefined, { numeric: true });

const combine = (a: Part, b: Part): Part => ({
  condition: getWorstCondition([a.condition, b.condition]),
  label: a.label,
  usage: getMax([a.usage, b.usage])
});

// Two services may watch the same port: its traffic and its errors.
const mergeParts = (parts: Array<Part>): Array<Part> => {
  const merged = new Map<string, Part>();

  for (const part of parts) {
    const known = merged.get(part.label);
    merged.set(part.label, known ? combine(known, part) : part);
  }

  return [...merged.values()].sort(byLabel);
};

const getGauge = (
  services: Array<MonitoredService>,
  serviceName: RegExp,
  metricName: RegExp
): Part | undefined => {
  for (const service of services) {
    if (serviceName.test(service.name)) {
      const metric = service.metrics.find(
        (candidate) =>
          metricName.test(candidate.name) && getUsage(candidate) !== undefined
      );

      if (metric) {
        return {
          condition: getCondition(service),
          label: service.name,
          usage: getUsage(metric)
        };
      }
    }
  }

  return undefined;
};

const findValue = (
  services: Array<MonitoredService>,
  test: (metric: Metric) => boolean
): Metric | undefined =>
  services
    .flatMap(({ metrics }) => metrics)
    .find((metric) => metric.currentValue !== null && test(metric));

const getVmCounts = (
  services: Array<MonitoredService>
): VmCounts | undefined => {
  const metrics = services.find(({ metrics: candidates }) =>
    candidates.some(({ name }) => name === 'poweredon')
  )?.metrics;

  if (!metrics) {
    return undefined;
  }

  const getCount = (searched: string): number =>
    metrics.find(({ name }) => name === searched)?.currentValue ?? 0;

  return {
    off: getCount('poweredoff') + getCount('suspended'),
    on: getCount('poweredon')
  };
};

// More than the drawing can show, and than one can count.
const maxContainers = 500;

const getContainers = (services: Array<MonitoredService>): Array<Part> => {
  const watching = services.filter(({ name }) => containerService.test(name));
  const metrics = watching.flatMap((service) => service.metrics);
  const running = metrics.find(({ name }) => name === 'containers_running');

  if (running?.currentValue) {
    return Array.from(
      { length: Math.min(running.currentValue, maxContainers) },
      (_, index) => ({ condition: 'ok', label: String(index + 1) })
    );
  }

  return mergeParts(
    watching
      .filter((service) => groupByInstance(service.metrics).size > 0)
      .flatMap((service) =>
        getServiceParts({
          prefix: containerService,
          service,
          usageMetric: /cpu/i
        })
      )
  );
};

export const getParts = (services: Array<MonitoredService>): Parts => {
  const signal = findValue(
    services,
    ({ name, unit }) => unit === 'dBm' || /signal|rssi/i.test(name)
  );

  return {
    clients:
      findValue(services, ({ name }) =>
        /(clients?|stations?)([._]|$)/i.test(name)
      )?.currentValue ?? undefined,
    containers: getContainers(services),
    cpu: getGauge(
      services,
      /cpu/i,
      /^(total_cpu_avg|cpu[._]total|cpu\.utilization\.percentage|cpu|total)$/i
    ),
    disks: mergeParts(
      services
        .filter(
          ({ name }) => diskService.test(name) && !notDiskSpace.test(name)
        )
        .flatMap((service) =>
          getServiceParts({
            prefix: /^[a-z]+(?:-usage)?[-_ ]*/i,
            service,
            usageMetric: /us(ed|age)/i
          })
        )
    ),
    members: mergeParts(
      services
        .filter(({ name }) => memberService.test(name))
        .flatMap((service) =>
          getServiceParts({
            prefix: /^[a-z]+(?:-?servers?)?(?:-status)?[-_ ]*/i,
            service,
            usageMetric: /./
          })
        )
    ),
    memory: getGauge(
      services,
      /mem/i,
      /^(used|memory\.usage\.\w+|mem.*used.*)$/i
    ),
    ports: mergeParts(
      services
        .filter(({ name }) => portService.test(name))
        .flatMap((service) =>
          getServiceParts({
            prefix: /^[a-z]+(?:-traffic|-status)?[-_ ]*/i,
            service,
            usageMetric: /^(?!host_|vswitch_).*traffic/i
          })
        )
    ),
    sessions:
      findValue(services, ({ name }) => /sessions?([._]|$)/i.test(name))
        ?.currentValue ?? undefined,
    signal: signal
      ? { unit: signal.unit ?? '', value: signal.currentValue as number }
      : undefined,
    vms: getVmCounts(services)
  };
};

// Too many to draw them all: the ones at fault are kept.
export const keepWorst = (parts: Array<Part>, count: number): Array<Part> =>
  parts.length <= count
    ? parts
    : [
        ...parts.filter(({ condition }) => condition !== 'ok'),
        ...parts.filter(({ condition }) => condition === 'ok')
      ].slice(0, count);
