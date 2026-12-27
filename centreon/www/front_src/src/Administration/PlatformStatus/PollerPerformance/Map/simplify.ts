import { groupBy } from 'ramda';

import { getDestinations, toDestination } from '../attachments';
import { getHealth, getLinkFigures, getSentLinks, hasProblem } from '../health';
import type {
  DataFlow,
  MapLink,
  MapNode,
  NodeKind,
  PollerPerformance
} from '../models';

export interface ShownNode extends Omit<MapNode, 'kind'> {
  // of several pollers drawn as one
  group?: {
    // where they send to
    destination: string;
    destinationName: string;
    problems: number;
    total: number;
  };
  // of a poller drawn as one card
  hasConnectionDown?: boolean;
  hasProblem?: boolean;
  // `pollers`: a group; `remote`: a poller that others send to
  kind: NodeKind | 'pollers' | 'remote';
}

export interface ShownDataFlow {
  links: Array<MapLink>;
  nodes: Array<ShownNode>;
}

interface Props extends DataFlow {
  // whose brokers show one by one
  detailedPollerIds: Array<number>;
  // of the whole platform: the links may be those around a poller only
  performance: PollerPerformance;
  selectedPollerId: number | null;
}

// up to there, everything shows
const maxDetailedPollers = 10;
// the pollers that send to the same place, before they are grouped
const maxSiblings = 5;
// those with a problem that stay out of the groups
const maxProblems = 8;

const severities = ['down', 'waiting', 'unknown', 'established'] as const;

// The links in the worst state.
const getWorst = (states: Array<Array<MapLink>>): Array<MapLink> => states[0];

// The links in the state most of them are in, the worst when even.
const getMost = (states: Array<Array<MapLink>>): Array<MapLink> =>
  states.reduce((most, same) => (same.length > most.length ? same : most));

// Several links as one.
const mergeLinks = (
  links: Array<MapLink>,
  source: string,
  target: string,
  pickState: typeof getWorst
): MapLink => {
  const byHealth = groupBy(getHealth, links);
  const [{ state }] = pickState(
    severities.flatMap((health) => {
      const same = byHealth[health];

      return same ? [same] : [];
    })
  );
  const sum = (values: Array<number | null>): number | null => {
    const known = values.filter((value) => value !== null);

    return known.length === 0
      ? null
      : known.reduce((total, value) => total + value, 0);
  };

  return {
    eventsPerSecond: sum(links.map(({ eventsPerSecond }) => eventsPerSecond)),
    isEncrypted: links.some(({ isEncrypted }) => isEncrypted === false)
      ? false
      : links.every(({ isEncrypted }) => isEncrypted) || null,
    name: links[0].name,
    queuedEvents: sum(links.map(({ queuedEvents }) => queuedEvents)),
    source,
    state,
    target
  };
};

// Draws the links again between what the nodes became, without those inside.
const moveLinks = (
  links: Array<MapLink>,
  getNewId: (id: string) => string,
  pickState: typeof getWorst
): Array<MapLink> => {
  const pairs = new Map<string, Array<MapLink>>();
  for (const link of links) {
    const source = getNewId(link.source);
    const target = getNewId(link.target);
    if (source !== target) {
      const key = JSON.stringify([source, target]);
      pairs.set(key, [...(pairs.get(key) ?? []), link]);
    }
  }

  return [...pairs.values()].flatMap((pair) => {
    const source = getNewId(pair[0].source);
    const target = getNewId(pair[0].target);

    // untouched: two links between the same brokers stay two
    return source === pair[0].source && target === pair[0].target
      ? pair
      : [mergeLinks(pair, source, target, pickState)];
  });
};

// A map that stays readable with hundreds of pollers: a card for each poller
// but the central, then a card for those that send to the same place. Those
// with a problem and the selected one stay out of the groups.
export const simplify = ({
  detailedPollerIds,
  links,
  nodes,
  performance,
  selectedPollerId
}: Props): ShownDataFlow => {
  const drawnPollerIds = new Set(
    nodes.flatMap(({ pollerId }) => (pollerId === null ? [] : [pollerId]))
  );
  if (drawnPollerIds.size <= maxDetailedPollers) {
    return { links, nodes };
  }

  const { pollers } = performance;
  const pollersById = new Map(pollers.map((poller) => [poller.id, poller]));
  const isReduced = (pollerId: number | null): pollerId is number =>
    pollerId !== null &&
    pollersById.has(pollerId) &&
    !detailedPollerIds.includes(pollerId);
  const toCardId = (pollerId: number): string => `poller-${pollerId}`;

  const newIds = new Map<string, string>();
  for (const { id, pollerId } of nodes) {
    newIds.set(id, isReduced(pollerId) ? toCardId(pollerId) : id);
  }
  // the database or the graphs of a single poller go in its card
  const neighbours = new Map<string, Set<string>>();
  for (const { source, target } of links) {
    neighbours.set(
      target,
      (neighbours.get(target) ?? new Set()).add(newIds.get(source) ?? source)
    );
    neighbours.set(
      source,
      (neighbours.get(source) ?? new Set()).add(newIds.get(target) ?? target)
    );
  }
  for (const { id, pollerId } of nodes) {
    const [only, ...others] = neighbours.get(id) ?? [];
    if (
      pollerId === null &&
      others.length === 0 &&
      only?.startsWith('poller-')
    ) {
      newIds.set(id, only);
    }
  }
  const getCardId = (id: string): string => newIds.get(id) ?? id;
  const cardLinks = moveLinks(links, getCardId, getWorst);

  const nodesByPoller = groupBy(
    ({ pollerId }) => String(pollerId),
    nodes.filter(({ pollerId }) => isReduced(pollerId))
  );
  const problemIds = new Set(
    pollers
      .filter((poller) => hasProblem(performance, poller))
      .map(({ id }) => id)
  );
  const destinations = getDestinations(performance);
  const receiverIds = new Set([...destinations.values()].flat());
  const cards = Object.values(nodesByPoller).flatMap(
    (own): Array<ShownNode> => {
      const pollerId = own?.[0].pollerId ?? null;
      const poller = pollerId === null ? undefined : pollersById.get(pollerId);
      if (!own || !poller) {
        return [];
      }
      const id = toCardId(poller.id);

      return [
        {
          failure: own.find(({ failure }) => failure !== null)?.failure ?? null,
          hasConnectionDown:
            getLinkFigures(getSentLinks(performance, poller.id))
              .notEstablished > 0,
          hasProblem: problemIds.has(poller.id),
          id,
          isOutdated: own.some(({ isOutdated }) => isOutdated),
          kind: receiverIds.has(String(poller.id)) ? 'remote' : 'engine',
          name: own.length === 1 ? own[0].name : poller.name,
          pollerId: poller.id
        }
      ];
    }
  );

  const siblings = groupBy(
    ({ pollerId }) => toDestination(destinations.get(pollerId ?? 0)),
    cards.filter(
      ({ kind, pollerId }) => kind === 'engine' && pollerId !== selectedPollerId
    )
  );
  const nodeNames = new Map(
    performance.nodes.map(({ id, name }) => [id, name])
  );

  const groupIds = new Map<string, string>();
  const groups: Array<ShownNode> = [];
  let shownProblems = 0;
  for (const [destination, members = []] of Object.entries(siblings)) {
    const problems = members.filter((member) => member.hasProblem);
    const alone = problems.slice(0, maxProblems - shownProblems);
    const grouped = members.filter((member) => !alone.includes(member));
    if (members.length > maxSiblings && grouped.length > 1) {
      shownProblems += alone.length;
      const id = `pollers-${destination}`;
      for (const member of grouped) {
        groupIds.set(member.id, id);
      }
      groups.push({
        failure: null,
        group: {
          destination,
          destinationName: destination
            .split(',')
            .flatMap(
              (part) =>
                pollersById.get(Number(part))?.name ?? nodeNames.get(part) ?? []
            )
            .join(', '),
          problems: problems.length - alone.length,
          total: grouped.length
        },
        id,
        isOutdated: false,
        kind: 'pollers',
        name: '',
        pollerId: null
      });
    }
  }

  return {
    links: moveLinks(cardLinks, (id) => groupIds.get(id) ?? id, getMost),
    nodes: [
      ...nodes.filter(({ id }) => getCardId(id) === id),
      ...cards.filter(({ id }) => !groupIds.has(id)),
      ...groups
    ]
  };
};
