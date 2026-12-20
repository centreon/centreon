import type { HostGroupHealth } from '../models';

interface ServiceCountsResponse {
  critical: { handled: number; unhandled: number };
  ok: number;
  pending: number;
  total: number;
  unknown: { handled: number; unhandled: number };
  warning: { handled: number; unhandled: number };
}

const none = { handled: 0, unhandled: 0 };

const services = (
  counts: Partial<Omit<ServiceCountsResponse, 'total'>>
): ServiceCountsResponse => {
  const all = {
    critical: none,
    ok: 0,
    pending: 0,
    unknown: none,
    warning: none,
    ...counts
  };

  return {
    ...all,
    total:
      all.ok +
      all.pending +
      [all.critical, all.warning, all.unknown].reduce(
        (total, { handled, unhandled }) => total + handled + unhandled,
        0
      )
  };
};

// Linux: web-01 down, db-01 with 1 critical service out of 40, app-01 with a
// critical acknowledged, web-02 ok; two more hosts the limit left out, ok.
// The colours are the API's with the handled problems ignored.
export const linuxGroup = {
  '@id': '/api/monitoring/host_groups/3/health',
  '@type': 'HostGroupHealth',
  host_counts: { critical: 2, ok: 4, pending: 0, unknown: 0, warning: 0 },
  hosts: [
    {
      affected_services: 0,
      color: 'critical',
      id: 11,
      is_acknowledged: false,
      is_host_down: true,
      is_in_downtime: false,
      is_poller_running: true,
      name: 'web-01',
      problems: [],
      services: services({ ok: 10 }),
      status: 'down'
    },
    {
      affected_services: 1,
      color: 'critical',
      id: 12,
      is_acknowledged: false,
      is_host_down: false,
      is_in_downtime: false,
      is_poller_running: true,
      name: 'db-01',
      problems: [
        {
          is_acknowledged: false,
          is_in_downtime: false,
          name: 'Disk /var',
          status: 'critical'
        }
      ],
      services: services({ critical: { handled: 0, unhandled: 1 }, ok: 39 }),
      status: 'up'
    },
    {
      affected_services: 0,
      color: 'ok',
      id: 13,
      is_acknowledged: false,
      is_host_down: false,
      is_in_downtime: false,
      is_poller_running: true,
      name: 'app-01',
      problems: [
        {
          is_acknowledged: true,
          is_in_downtime: false,
          name: 'Memory',
          status: 'critical'
        }
      ],
      services: services({ critical: { handled: 1, unhandled: 0 }, ok: 3 }),
      status: 'up'
    },
    {
      affected_services: 0,
      color: 'ok',
      id: 14,
      is_acknowledged: false,
      is_host_down: false,
      is_in_downtime: false,
      is_poller_running: true,
      name: 'web-02',
      problems: [],
      services: services({ ok: 5 }),
      status: 'up'
    }
  ],
  hosts_on_stopped_poller: 0,
  id: 3,
  name: 'Linux',
  total_hosts: 6
};

export const emptyGroup = {
  '@id': '/api/monitoring/host_groups/5/health',
  '@type': 'HostGroupHealth',
  host_counts: { critical: 0, ok: 0, pending: 0, unknown: 0, warning: 0 },
  hosts: [],
  hosts_on_stopped_poller: 0,
  id: 5,
  name: 'Empty',
  total_hosts: 0
};

export const healthResponse = (
  member: Array<unknown> = [emptyGroup, linuxGroup]
): Record<string, unknown> => ({
  '@context': '/api/contexts/HostGroupHealth',
  '@id': '/api/monitoring/host_groups/health',
  '@type': 'Collection',
  member,
  totalItems: member.length
});

export const selectedHostGroups = (
  groups: Array<Pick<HostGroupHealth, 'id' | 'name'>>
): Array<{
  resourceType: string;
  resources: Array<{ id: number; name: string }>;
}> => [
  {
    resources: groups.map(({ id, name }) => ({ id, name })),
    resourceType: 'host-group'
  }
];
