/**
 * URLs that open the Performance graphs page on given resources and dates: parsed by the page, built by other pages
 * such as the graph tab of Resource Status.
 */
import routeMap from '../../reactRoutes/routeMap';
import { maxPeriodDays } from './models';
import { findRelativePeriod, type Period, type Range } from './period';

/** The route of the page, also used to check that the user may open it before linking to it. */
export const performanceGraphsPath = routeMap.performanceGraphs;

/** The route of every graph of one host, under the page: the same menu right opens it. */
export const hostGraphsPath = routeMap.performanceGraphsHost;

/** A host, every service of it, or one service of it. */
export interface ResourceName {
  hostName: string;
  serviceName?: string;
}

/** What a link asks the page to draw. */
export interface DeepLink {
  /** A fixed range to draw, if the link names a valid one. */
  period: Range | null;
  resources: Array<ResourceName>;
}

/** Kept in sync with MetricCatalogCriteria::MAX_RESOURCE_NAMES: the most resource names the API filters on. */
export const maxLinkedResources = 50;

/** An ISO 8601 date, or a Unix timestamp in seconds as old main.php links pass it; null if unreadable. */
const toDate = (value: string | null): Date | null => {
  if (!value) {
    return null;
  }
  const date = /^\d+$/.test(value)
    ? new Date(Number(value) * 1000)
    : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

/**
 * Reads one "host" or "host;service" of an old main.php svc_id. Only the first ";" separates, since a service name may
 * itself hold one.
 */
const fromSvcId = (value: string): ResourceName | null => {
  const separator = value.indexOf(';');
  if (separator === -1) {
    return value === '' ? null : { hostName: value };
  }
  const hostName = value.slice(0, separator);
  const serviceName = value.slice(separator + 1);

  return hostName === '' || serviceName === ''
    ? null
    : { hostName, serviceName };
};

/**
 * The range of `start` and `end`, or null when the API would refuse it: reversed, before 1970 or longer than
 * maxPeriodDays.
 */
const toRange = (parameters: URLSearchParams): Range | null => {
  const start = toDate(parameters.get('start'));
  const end = toDate(parameters.get('end'));
  const isValid =
    start &&
    end &&
    start.getTime() >= 0 &&
    end > start &&
    end.getTime() - start.getTime() <= maxPeriodDays * 86_400_000;

  return isValid ? { end, start } : null;
};

const isSame = (first: ResourceName, second: ResourceName): boolean =>
  first.hostName === second.hostName &&
  first.serviceName === second.serviceName;

/**
 * Reads what a link asks the page to draw. Two formats are accepted, and may be mixed:
 * - canonical, as getPerformanceGraphsUrl builds it: host=<host>&service=<service> draws that service on each host
 *   named, host=<host> alone every service of the host (repeat host for several hosts); start and end are ISO 8601;
 * - legacy, from links to the former PHP page (main.php?p=204 or 20401), which LegacyRoute redirects here with their
 *   parameters: svc_id=<host>[;<service>], several separated by commas, start and end as Unix timestamps in seconds;
 *   mode is ignored.
 *
 * Duplicates are dropped and at most maxLinkedResources names are kept. A range the API would refuse (reversed, before
 * 1970 or longer than maxPeriodDays) is ignored, so the link still draws its resources over the default period.
 */
export const parseDeepLink = (search: string): DeepLink => {
  const parameters = new URLSearchParams(search);

  const hosts = parameters.getAll('host').filter((host) => host !== '');
  const service = parameters.get('service');
  const fromNames: Array<ResourceName> = hosts.map((hostName) =>
    service ? { hostName, serviceName: service } : { hostName }
  );

  const fromLegacy = parameters
    .getAll('svc_id')
    .flatMap((value) => value.split(','))
    .map((value) => fromSvcId(value.trim()))
    .filter((resource): resource is ResourceName => resource !== null);

  const resources = [...fromNames, ...fromLegacy]
    .filter(
      (resource, index, all) =>
        all.findIndex((other) => isSame(other, resource)) === index
    )
    .slice(0, maxLinkedResources);

  return { period: toRange(parameters), resources };
};

/** The canonical link to this page drawing one service over a range, as the graph tab of Resource Status opens it. */
export const getPerformanceGraphsUrl = ({
  hostName,
  serviceName,
  start,
  end
}: Required<ResourceName> & { end: Date; start: Date }): string =>
  `${performanceGraphsPath}?${new URLSearchParams({
    end: end.toISOString(),
    host: hostName,
    service: serviceName,
    start: start.toISOString()
  }).toString()}`;

/** A resource as the `resource` filter of the metrics endpoint takes it: "<host>" or "<host>;<service>". */
export const toResourceFilter = ({
  hostName,
  serviceName
}: ResourceName): string =>
  serviceName ? `${hostName};${serviceName}` : hostName;

/**
 * Compares names as the database collation does, ignoring case, accents and trailing spaces, so that a resource the
 * API matched is not taken for another because a link spelled it differently.
 */
export const isSameName = (first: string, second: string): boolean =>
  first.trimEnd().localeCompare(second.trimEnd(), undefined, {
    sensitivity: 'base'
  }) === 0;

/** The host whose graphs a link shows: by its id, or by its exact name. */
export type HostReference = { id: number } | { name: string };

/** What a link to the graphs of a host asks for. */
export interface HostGraphsLink {
  host: HostReference | null;
  /** Whether the link names a period or a range, none of which can be drawn: the current period is kept instead. */
  isPeriodIgnored: boolean;
  /** A relative period id of `relativePeriods`; null when the link names none, or one this version does not know. */
  periodId: string | null;
  /** A fixed range, which wins over `periodId`. */
  range: Range | null;
  /** The service whose graph opens in the trends view; null for every graph. */
  serviceName: string | null;
}

const positiveInteger = /^[1-9]\d*$/;

/**
 * Reads a link to the graphs of a host:
 * `<hostGraphsPath>?host_id=<id>` or `?host=<name>`, then optionally `&period=<relative period id>` or
 * `&start=<date>&end=<date>` (ISO 8601 or Unix seconds, a range winning over a period), and `&service=<name>` to open
 * the trends of that service's graph.
 *
 * The host is named by two parameters rather than one guessed from its shape, since a host may be named with digits
 * only: `host_id` is an id, `host` a name, compared as the database compares names (case, accents and trailing spaces
 * aside), so that several hosts may answer to one name. When both are given, a valid `host_id` wins; one that is not
 * a positive integer is ignored. A name holding ";" is refused, since the API reads it as "<host>;<service>". Neither
 * tells whether the host exists or may be seen: the API answers that.
 */
export const parseHostGraphsLink = (search: string): HostGraphsLink => {
  const parameters = new URLSearchParams(search);
  const hostId = parameters.get('host_id') ?? '';
  const hostName = parameters.get('host') ?? '';
  const periodId = parameters.get('period');
  const range = toRange(parameters);
  const hasPeriod =
    parameters.has('period') ||
    parameters.has('start') ||
    parameters.has('end');
  const isPeriodUsed = range !== null || Boolean(findRelativePeriod(periodId));

  return {
    host: positiveInteger.test(hostId)
      ? { id: Number(hostId) }
      : hostName === '' || hostName.includes(';')
        ? null
        : { name: hostName },
    isPeriodIgnored: hasPeriod && !isPeriodUsed,
    periodId: findRelativePeriod(periodId) ? periodId : null,
    range,
    serviceName: parameters.get('service') || null
  };
};

/**
 * The link to the graphs of a host, as parseHostGraphsLink reads it: over a period of the page if given (a relative
 * one by its id, so that it is resolved again when opened; a fixed range by its dates), on the trends of one service
 * if named.
 */
export const buildHostGraphsUrl = ({
  host,
  period,
  serviceName
}: {
  host: HostReference;
  period?: Period | null;
  serviceName?: string | null;
}): string => {
  const parameters = new URLSearchParams(
    'id' in host ? { host_id: String(host.id) } : { host: host.name }
  );
  if (period?.id) {
    parameters.set('period', period.id);
  } else if (period) {
    parameters.set('start', period.start);
    parameters.set('end', period.end);
  }
  if (serviceName) {
    parameters.set('service', serviceName);
  }

  return `${hostGraphsPath}?${parameters.toString()}`;
};
