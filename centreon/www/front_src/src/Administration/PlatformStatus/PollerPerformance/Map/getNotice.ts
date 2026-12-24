import type { Failure } from '../../BrokerStatistics/models';
import {
  labelBrokerNotCollected,
  labelBrokerNotPublished,
  labelBrokerNotRenewed,
  labelBrokerUnreadable
} from '../../BrokerStatistics/translatedLabels';
import type { MapNode } from '../models';

const failures: Record<Failure, string> = {
  not_collected: labelBrokerNotCollected,
  not_published: labelBrokerNotPublished,
  unreadable: labelBrokerUnreadable
};

// Why the state of the links of a node is not known, null when it is.
export const getNotice = ({ failure, isOutdated }: MapNode): string | null => {
  if (failure !== null) {
    return failures[failure];
  }

  return isOutdated ? labelBrokerNotRenewed : null;
};
