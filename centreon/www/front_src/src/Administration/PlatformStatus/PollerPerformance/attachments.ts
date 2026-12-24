import type { DataFlow } from './models';

// The poller each poller sends its data to: the central or a remote server. A
// poller that sends to none that is known is left out.
export const getParents = ({ links, nodes }: DataFlow): Map<number, number> => {
  const owners = new Map(nodes.map(({ id, pollerId }) => [id, pollerId]));
  const parents = new Map<number, number>();
  for (const { source, target } of links) {
    const from = owners.get(source) ?? null;
    const to = owners.get(target) ?? null;
    if (from !== null && to !== null && from !== to && !parents.has(from)) {
      parents.set(from, to);
    }
  }

  return parents;
};
