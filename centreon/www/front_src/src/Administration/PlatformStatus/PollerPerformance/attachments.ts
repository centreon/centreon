import type { DataFlow } from './models';

// Where the pollers whose destination is not on the map send to.
export const unknownDestination = '0';

// The places each poller sends its data to: the ids of the central or of remote
// servers, or those of the nodes of servers that several pollers send to.
export const getDestinations = ({
  links,
  nodes
}: DataFlow): Map<number, Array<string>> => {
  const nodesById = new Map(nodes.map((node) => [node.id, node]));
  const destinations = new Map<number, Set<string>>();
  const senders = new Map<string, Set<number>>();
  for (const { source, target } of links) {
    const from = nodesById.get(source)?.pollerId ?? null;
    const to = nodesById.get(target);
    if (from === null || !to || to.pollerId === from) {
      continue;
    }
    if (to.pollerId === null && to.kind !== 'server') {
      continue;
    }
    const destination = to.pollerId === null ? to.id : String(to.pollerId);
    destinations.set(
      from,
      (destinations.get(from) ?? new Set()).add(destination)
    );
    senders.set(destination, (senders.get(destination) ?? new Set()).add(from));
  }

  return new Map(
    [...destinations].map(([pollerId, ids]) => [
      pollerId,
      [...ids]
        .filter((id) => !nodesById.has(id) || (senders.get(id)?.size ?? 0) > 1)
        .sort()
    ])
  );
};

// The same for the pollers that send to the same places.
export const toDestination = (ids: Array<string> | undefined): string =>
  ids?.length ? ids.join(',') : unknownDestination;
