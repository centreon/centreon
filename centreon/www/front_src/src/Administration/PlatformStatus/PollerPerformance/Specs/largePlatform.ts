// A central, remote servers, and hundreds of pollers that send to them.
const remoteCount = 6;
const pollersByRemote = 35;
const stoppedIds = [120, 130];

interface Poller {
  id: number;
  is_local: boolean;
  last_alive_at: string;
  name: string;
  service_check_latency: number;
  state: string;
  version: string;
}

const poller = (id: number, name: string): Poller => ({
  id,
  is_local: id === 1,
  last_alive_at: '2026-10-05T10:00:00+00:00',
  name,
  service_check_latency: 0.2,
  state: stoppedIds.includes(id) ? 'stopped' : 'running',
  version: '26.10.1'
});

const node = (
  id: string,
  kind: string,
  pollerId?: number
): Record<string, unknown> => ({
  id,
  is_outdated: false,
  kind,
  name: id,
  poller_id: pollerId
});

interface Link {
  events_per_second: number;
  is_encrypted: boolean;
  name: string;
  queued_events: number;
  source: string;
  state: string;
  target: string;
}

const link = (source: string, target: string, isDown = false): Link => ({
  events_per_second: isDown ? 0 : 2,
  is_encrypted: false,
  name: source,
  queued_events: isDown ? 500 : 0,
  source,
  state: isDown ? 'disconnected' : 'connected',
  target
});

const remotes = Array.from({ length: remoteCount }, (_, index) => index + 2);
const pollers = remotes.flatMap((remoteId) =>
  Array.from({ length: pollersByRemote }, (_, index) => ({
    id: remoteId * 100 - 100 + index,
    remoteId
  }))
);

export const largePlatform = {
  is_collection_enabled: true,
  links: [
    link('module-1', 'master-1'),
    link('master-1', 'rrd-1'),
    link('master-1', 'sql-1'),
    link('rrd-1', 'graphs-1'),
    ...remotes.flatMap((id) => [
      link(`module-${id}`, `master-${id}`),
      link(`master-${id}`, `rrd-${id}`),
      link(`master-${id}`, `sql-${id}`),
      link(`rrd-${id}`, `graphs-${id}`),
      link(`master-${id}`, 'master-1')
    ]),
    ...pollers.map(({ id, remoteId }) =>
      link(`module-${id}`, `master-${remoteId}`, stoppedIds.includes(id))
    )
  ],
  nodes: [
    ...[1, ...remotes].flatMap((id) => [
      node(`module-${id}`, 'engine', id),
      node(`master-${id}`, 'broker', id),
      node(`rrd-${id}`, 'broker', id),
      node(`sql-${id}`, 'database'),
      node(`graphs-${id}`, 'graphs')
    ]),
    ...pollers.map(({ id }) => node(`module-${id}`, 'engine', id))
  ],
  pollers: [
    poller(1, 'Central'),
    ...remotes.map((id) => poller(id, `Remote ${id}`)),
    ...pollers.map(({ id }) => poller(id, `Poller ${id}`))
  ]
};
