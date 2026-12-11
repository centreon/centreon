import routeMap from '../../reactRoutes/routeMap';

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

/** An ISO 8601 date, or a Unix timestamp in seconds as the legacy page took it. */
const toDate = (value: string | null): Date | null => {
  if (!value) {
    return null;
  }
  const date = /^\d+$/.test(value)
    ? new Date(Number(value) * 1000)
    : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

/** "host" or "host;service", as the legacy page took them: a service name may itself hold a ";". */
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
 * - host=<host>&service=<service>, one service; host=<host> alone, every service of the host (repeat host for
 *   several hosts);
 * - start and end, ISO 8601 dates.
 *
 * Links to the legacy Graphs page are redirected here with their parameters, which are taken too:
 * svc_id=<host>[;<service>], several separated by commas, and start and end as Unix timestamps in seconds; mode is
 * ignored.
 */
export const parseDeepLink = (search: string): DeepLink => {
  const parameters = new URLSearchParams(search);

  const hosts = parameters.getAll('host').filter((host) => host !== '');
  const service = parameters.get('service');
  const fromNames: Array<ResourceName> =
    service && hosts.length > 0
      ? [{ hostName: hosts[0], serviceName: service }]
      : hosts.map((hostName) => ({ hostName }));

  const fromLegacy = parameters
    .getAll('svc_id')
    .flatMap((value) => value.split(','))
    .map((value) => fromSvcId(value.trim()))
    .filter((resource): resource is ResourceName => resource !== null);

  const resources = [...fromNames, ...fromLegacy].filter(
    (resource, index, all) =>
      all.findIndex((other) => isSame(other, resource)) === index
  );

  const start = toDate(parameters.get('start'));
  const end = toDate(parameters.get('end'));

  return {
    period: start && end && end > start ? { end, start } : null,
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
