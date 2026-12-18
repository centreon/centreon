import type { Comment, Filters } from './models';

export const filtersStorageKey = 'centreon-monitoring-comments-filters';
export const selectedColumnsStorageKey = 'centreon-monitoring-comments-columns';

export const defaultFilters: Filters = {
  author: '',
  hostName: '',
  persistentOnly: false,
  search: '',
  serviceName: '',
  text: '',
  types: []
};

export const defaultSelectedColumnIds = [
  'host',
  'service',
  'text',
  'author',
  'entry_time',
  'persistent',
  'actions'
];

// Hosts behind meta services and business activities are named after their
// module; other `_Module_*` hosts show as plain hosts.
const metaServiceHostName = '_Module_Meta';
const businessActivityHostPrefix = '_Module_BAM_';

export type ResourceKind =
  | 'host'
  | 'service'
  | 'metaService'
  | 'businessActivity';

export const getResourceKind = ({
  host,
  resourceType
}: Comment): ResourceKind => {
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

// How a comment's resource reads in a sentence: the host, or the service on
// its host. A meta service or a business activity reads as its own name, its
// technical host being meaningless to users.
export const getResourceLabel = (comment: Comment): string => {
  const kind = getResourceKind(comment);

  if (kind === 'host') {
    return comment.host.name;
  }

  const serviceName = comment.service?.name ?? '';

  return kind === 'service'
    ? `${comment.host.name} / ${serviceName}`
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

// The comment travels to the engine as one line: line breaks, tabulations and
// any other control character typed in the field become spaces rather than
// being refused.
export const toSingleLine = (text: string): string =>
  text
    .replace(/\p{Cc}+/gu, ' ')
    .replace(/ {2,}/g, ' ')
    .trim();
