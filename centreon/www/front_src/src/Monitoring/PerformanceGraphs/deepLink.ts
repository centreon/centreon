import routeMap from '../../reactRoutes/routeMap';

/** The route of the page, as the menu and links name it. */
export const performanceGraphsPath = routeMap.performanceGraphs;

export interface ServiceName {
  hostName: string;
  serviceName: string;
}

export interface DeepLink {
  /** A fixed range to draw, if the link names one. */
  period: { end: Date; start: Date } | null;
  services: Array<ServiceName>;
}

/** A Unix timestamp in seconds, as the legacy page takes it, or an ISO 8601 date. */
const toDate = (value: string | null): Date | null => {
  if (!value) {
    return null;
  }
  const date = /^\d+$/.test(value)
    ? new Date(Number(value) * 1000)
    : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

/** "host;service", as the legacy page takes it: the service name may itself hold a ";". */
const toServiceName = (value: string): ServiceName | null => {
  const separator = value.indexOf(';');
  if (separator <= 0 || separator === value.length - 1) {
    return null;
  }

  return {
    hostName: value.slice(0, separator),
    serviceName: value.slice(separator + 1)
  };
};

/**
 * What a link asks the page to draw. It takes the parameters of the legacy Graphs page, so that links to it keep
 * working here:
 * - svc_id=<host>;<service>, several separated by commas;
 * - start and end, Unix timestamps in seconds (or ISO 8601 dates);
 * - host=<host>&service=<service>, the page's own short form;
 * - mode, used by the legacy page only, is ignored.
 */
export const parseDeepLink = (search: string): DeepLink => {
  const parameters = new URLSearchParams(search);

  const fromSvcId = parameters
    .getAll('svc_id')
    .flatMap((value) => value.split(','))
    .map((value) => toServiceName(value.trim()))
    .filter((service): service is ServiceName => service !== null);
  const host = parameters.get('host');
  const service = parameters.get('service');
  const fromNames =
    host && service ? [{ hostName: host, serviceName: service }] : [];

  const services = [...fromNames, ...fromSvcId].filter(
    (item, index, all) =>
      all.findIndex(
        ({ hostName, serviceName }) =>
          hostName === item.hostName && serviceName === item.serviceName
      ) === index
  );

  const start = toDate(parameters.get('start'));
  const end = toDate(parameters.get('end'));

  return {
    period: start && end && end > start ? { end, start } : null,
    services
  };
};

/** The link to this page drawing one service over a range, with the parameters the legacy page takes. */
export const getPerformanceGraphsUrl = ({
  hostName,
  serviceName,
  start,
  end
}: ServiceName & { end: Date; start: Date }): string =>
  `${performanceGraphsPath}?${new URLSearchParams({
    end: String(Math.floor(end.getTime() / 1000)),
    start: String(Math.floor(start.getTime() / 1000)),
    svc_id: `${hostName};${serviceName}`
  }).toString()}`;
