import { getHealth } from './health';
import type { MapLink, PollerActivity, PollerPerformance } from './models';

export interface Exchange {
  isSent: boolean;
  link: MapLink;
  // the one at the other end
  poller: PollerActivity;
}

// The links between a poller and the others, those with a problem first.
export const getExchanges = (
  { links, nodes, pollers }: PollerPerformance,
  pollerId: number
): Array<Exchange> => {
  const pollerIds = new Map(
    nodes.map(({ id, pollerId: owner }) => [id, owner])
  );
  const isDown = ({ link }: Exchange): boolean =>
    ['down', 'waiting'].includes(getHealth(link));

  return links
    .flatMap((link) => {
      const source = pollerIds.get(link.source);
      const target = pollerIds.get(link.target);
      if (source === target || ![source, target].includes(pollerId)) {
        return [];
      }
      const isSent = source === pollerId;
      const poller = pollers.find(
        ({ id }) => id === (isSent ? target : source)
      );

      return poller ? [{ isSent, link, poller }] : [];
    })
    .sort(
      (first, second) =>
        Number(isDown(second)) - Number(isDown(first)) ||
        first.poller.name.localeCompare(second.poller.name)
    );
};
