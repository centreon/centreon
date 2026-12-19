/**
 * URLs that open the Performance graphs page on given resources and dates: parsed by the page, built by other pages
 * such as the graph tab of Resource Status. Also parses and builds the links to the graphs of one host.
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
 * The range of `start` and `end`; null when either is missing or invalid, or when the API would refuse the range:
 * reversed, before 1970 or longer than maxPeriodDays.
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

/**
 * The host whose graphs a link shows: by its id, or by its name, which the API matches (case, accents and trailing
 * spaces ignored, wildcards literal); isSameName only mirrors that match.
 */
export type HostReference = { id: number } | { name: string };

/** What a link to the graphs of a host asks for. */
export interface HostGraphsLink {
  host: HostReference | null;
  /**
   * Whether a period of the link cannot be used: a range it cannot draw, even beside a period id it knows, or a period
   * id it does not know, without a range to draw instead. The page draws over what remains, or the current period.
   */
  isPeriodIgnored: boolean;
  /** A relative period id of `relativePeriods`; null when the link names none, or one this version does not know. */
  periodId: string | null;
  /** A fixed range, which wins over `periodId`. */
  range: Range | null;
  /** The service whose graph opens in the trends view; null for every graph. */
  serviceName: string | null;
}

const positiveInteger = /^[1-9]\d*$/;

/** The host of a link: by `host_id` when present, even if it is not an id, rather than fall back on `host`. */
const toHostReference = (parameters: URLSearchParams): HostReference | null => {
  const hostId = parameters.get('host_id');
  if (hostId !== null) {
    return positiveInteger.test(hostId) ? { id: Number(hostId) } : null;
  }
  const hostName = parameters.get('host') ?? '';

  return hostName === '' || hostName.includes(';') ? null : { name: hostName };
};

/**
 * Reads `?host_id=<id>` or `?host=<name>`, two parameters since a host may be named with digits only, then `period` or
 * `start` and `end`, and `service`. A name holding ";" is refused: the API would read it as "<host>;<service>".
 */
export const parseHostGraphsLink = (search: string): HostGraphsLink => {
  const parameters = new URLSearchParams(search);
  const periodId = parameters.get('period');
  const range = toRange(parameters);
  const isPeriodKnown = Boolean(findRelativePeriod(periodId));
  const isRangeUnusable =
    (parameters.has('start') || parameters.has('end')) && range === null;
  // a range wins over a period id: one it can draw makes an unknown period id irrelevant
  const isPeriodIdUnusable =
    parameters.has('period') && !isPeriodKnown && range === null;

  return {
    host: toHostReference(parameters),
    isPeriodIgnored: isRangeUnusable || isPeriodIdUnusable,
    periodId: isPeriodKnown ? periodId : null,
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
