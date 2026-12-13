import type { MonitoredResource } from './models';

// Mirrors CommentText::MAX_LENGTH on the server, which checks the text of a
// comment and the comment of a downtime alike.
export const commentMaxLength = 4096;

// Hosts behind meta services and business activities are named after their
// module; other `_Module_*` hosts show as plain hosts.
const metaServiceHostName = '_Module_Meta';
const businessActivityHostPrefix = '_Module_BAM_';

type ResourceKind = 'host' | 'service' | 'metaService' | 'businessActivity';

export const getResourceKind = ({
  host,
  resourceType
}: MonitoredResource): ResourceKind => {
  if (resourceType === 'host') {
    return 'host';
  }

  if (host.name === metaServiceHostName) {
    return 'metaService';
  }

  return host.name.startsWith(businessActivityHostPrefix)
    ? 'businessActivity'
    : 'service';
};

// How a resource reads in a sentence: the host, or the service on its host. A
// meta service or a business activity reads as its own name, its technical
// host being meaningless to users.
export const getResourceLabel = (resource: MonitoredResource): string => {
  const kind = getResourceKind(resource);

  if (kind === 'host') {
    return resource.host.name;
  }

  const serviceName = resource.service?.name ?? '';

  return kind === 'service'
    ? `${resource.host.name} / ${serviceName}`
    : serviceName;
};

// The service option ids join the host id and the service id: see the service
// choices decoder.
export const toResourcesPayload = ({
  hosts,
  services
}: {
  hosts: Array<{ id: number | string }>;
  services: Array<{ id: number | string }>;
}): Array<{ host_id: number; service_id?: number }> => [
  ...hosts.map(({ id }) => ({ host_id: Number(id) })),
  ...services.map(({ id }) => {
    const [hostId, serviceId] = String(id).split(':').map(Number);

    return { host_id: hostId, service_id: serviceId };
  })
];

// A comment travels to the engine as one line: line breaks, tabulations and
// any other control character typed in the field become spaces rather than
// being refused.
export const toSingleLine = (text: string): string =>
  text
    .replace(/\p{Cc}+/gu, ' ')
    .replace(/ {2,}/g, ' ')
    .trim();

// Digits only: Number() would also read "1e1", "0x10" or " 7 " as ids.
const toPositiveInteger = (value: string | null): number | null => {
  if (value === null || !/^\d+$/.test(value)) {
    return null;
  }

  const parsed = Number(value);

  return Number.isSafeInteger(parsed) && parsed > 0 ? parsed : null;
};

export type AddFormDeepLink =
  // An id given but unreadable, such as the empty service id of a service not
  // monitored yet: the link must not turn into one to another resource.
  | { isReadable: false }
  | {
      hostId: number | null;
      isReadable: true;
      serviceId: number | null;
    };

// Other pages open an add form with `?mode=add&host_id=<id>`, plus
// `service_id=<id>` for a service; `mode=add` alone opens it empty. A `name`
// they may add is not read: the label shown is the API's.
export const readAddFormDeepLink = (
  searchParams: URLSearchParams
): AddFormDeepLink => {
  const hostId = toPositiveInteger(searchParams.get('host_id'));
  const serviceId = toPositiveInteger(searchParams.get('service_id'));

  const isUnreadable = (key: string, id: number | null): boolean =>
    searchParams.has(key) && id === null;

  if (
    isUnreadable('host_id', hostId) ||
    isUnreadable('service_id', serviceId) ||
    (serviceId !== null && hostId === null)
  ) {
    return { isReadable: false };
  }

  return { hostId, isReadable: true, serviceId };
};

// The rows of the listing as it shows now that are selected and allowed: the
// selection holds the rows as they were when picked, whose state may have
// changed since.
export const getActionableRows = <Row extends { id: number }>({
  isAllowed,
  rows,
  selected
}: {
  isAllowed: (row: Row) => boolean;
  rows: Array<Row>;
  selected: Array<{ id: number }>;
}): Array<Row> =>
  rows.filter(
    (row) => selected.some(({ id }) => id === row.id) && isAllowed(row)
  );

// The distinct reasons of the failures, the first three of them: requests
// refused for the same reason say it once.
const maxReasons = 3;
export const toReasons = (reasons: Array<string>): string => {
  const distinct = [...new Set(reasons)];

  return `${distinct.slice(0, maxReasons).join('; ')}${
    distinct.length > maxReasons ? '; …' : ''
  }`;
};
