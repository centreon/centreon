import {
  labelBrokerNotCollected,
  labelBrokerNotPublished,
  labelBrokerNotRenewed,
  labelBrokerUnreadable
} from '../../BrokerStatistics/translatedLabels';
import type { MapNode, NodeFailure } from '../models';
import { labelBrokerNotEnabled } from '../translatedLabels';

const failures: Record<NodeFailure, string> = {
  not_collected: labelBrokerNotCollected,
  not_enabled: labelBrokerNotEnabled,
  not_published: labelBrokerNotPublished,
  unreadable: labelBrokerUnreadable
};

// Why the statistics of a node do not tell the state of its links, null when they do.
export const getNotice = ({
  failure,
  isOutdated
}: Pick<MapNode, 'failure' | 'isOutdated'>): string | null => {
  if (failure !== null) {
    return failures[failure];
  }

  return isOutdated ? labelBrokerNotRenewed : null;
};
