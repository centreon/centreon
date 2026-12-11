import routeMap from '../../reactRoutes/routeMap';
import { maxPeriodDays } from './models';

/** The route of the page, as the menu and links name it. */
export const performanceGraphsPath = routeMap.performanceGraphs;

/** A host, every service of it, or one service of it. */
export interface ResourceName {
  hostName: string;
  serviceName?: string;
}

export interface DeepLink {
  /** A fixed range to draw, if the link names one. */
  period: { end: Date; start: Date } | null;
  resources: Array<ResourceName>;
}

/** The most hosts and services a link may name, as the API takes them. */
export const maxLinkedResources = 50;

/** An ISO 8601 date, or a Unix timestamp in seconds as old main.php links pass it. */
const toDate = (value: string | null): Date | null => {
  if (!value) {
    return null;
  }
  const date = /^\d+$/.test(value)
    ? new Date(Number(value) * 1000)
    : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

/** "host" or "host;service", the svc_id format of old main.php links: a service name may itself hold a ";". */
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

const isSame = (first: ResourceName, second: ResourceName): boolean =>
  first.hostName === second.hostName &&
  first.serviceName === second.serviceName;

/**
 * What a link asks the page to draw:
 * - host=<host>&service=<service>, that service of each host named; host=<host> alone, every service of the host
 *   (repeat host for several hosts);
 * - start and end, ISO 8601 dates.
 *
 * Old main.php?p=204/20401 links are redirected here with their parameters, which are taken too:
 * svc_id=<host>[;<service>], several separated by commas, and start and end as Unix timestamps in seconds; mode is
 * ignored. At most 50 hosts and services are taken; a range the API would refuse is left out.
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

  const start = toDate(parameters.get('start'));
  const end = toDate(parameters.get('end'));
  const isValidRange =
    start &&
    end &&
    start.getTime() >= 0 &&
    end > start &&
    end.getTime() - start.getTime() <= maxPeriodDays * 86_400_000;

  return {
    period: isValidRange ? { end, start } : null,
    resources
  };
};

/** The link to this page drawing one service over a range. */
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

/** A resource as the API filters on it: "<host>" or "<host>;<service>". */
export const toResourceFilter = ({
  hostName,
  serviceName
}: ResourceName): string =>
  serviceName ? `${hostName};${serviceName}` : hostName;
