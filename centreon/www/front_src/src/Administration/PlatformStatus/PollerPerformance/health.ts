import type { ConnectionState } from '../BrokerStatistics/models';
import type { DataFlow, MapLink, PollerActivity } from './models';

// `waiting`: not established, though nothing tells that it failed
export type Health = 'down' | 'established' | 'unknown' | 'waiting';

const healths: Record<ConnectionState, Health> = {
  blocked: 'waiting',
  connected: 'established',
  connecting: 'waiting',
  disconnected: 'down',
  listening: 'established',
  sleeping: 'waiting',
  unknown: 'unknown'
};

export const getHealth = ({ state }: MapLink): Health => healths[state];

interface LinkFigures {
  // the links whose state is known, and those of them that are not established
  known: number;
  notEstablished: number;
  queuedEvents: number;
}

export const getLinkFigures = (links: Array<MapLink>): LinkFigures => {
  const known = links.filter((link) => getHealth(link) !== 'unknown');

  return {
    known: known.length,
    notEstablished: known.filter((link) => getHealth(link) !== 'established')
      .length,
    queuedEvents: known.reduce(
      (total, { queuedEvents }) => total + (queuedEvents ?? 0),
      0
    )
  };
};

// What the brokers of a poller send. What they receive counts for the one that
// sends it.
export const getSentLinks = (
  { links, nodes }: DataFlow,
  pollerId: number
): Array<MapLink> => {
  const ids = nodes
    .filter((node) => node.pollerId === pollerId)
    .map(({ id }) => id);

  return links.filter(({ source }) => ids.includes(source));
};

// The part of the map around a poller: its nodes, and those next to them.
export const getDataFlowOf = (
  { links, nodes }: DataFlow,
  pollerId: number
): DataFlow => {
  const ownIds = nodes
    .filter((node) => node.pollerId === pollerId)
    .map(({ id }) => id);
  const ownLinks = links.filter(
    ({ source, target }) => ownIds.includes(source) || ownIds.includes(target)
  );
  const ids = [
    ...ownIds,
    ...ownLinks.flatMap(({ source, target }) => [source, target])
  ];

  return { links: ownLinks, nodes: nodes.filter(({ id }) => ids.includes(id)) };
};

export const hasProblem = (
  dataFlow: DataFlow,
  { id, state }: PollerActivity
): boolean =>
  state !== 'running' ||
  getLinkFigures(getSentLinks(dataFlow, id)).notEstablished > 0;
