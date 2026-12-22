import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';

import { useFormat } from '../hooks/useFormat';
import type { AvailabilityStatus, MemberAvailability } from '../models';

// The share of the period a member spent in a status, and, for a known one,
// the alerts it raised. A status never met fades, so that the others show.
const StatusShareCell = ({
  row,
  status
}: ComponentColumnProps & { status: AvailabilityStatus }): ReactElement => {
  const { toPercentage } = useFormat();
  const member = row as unknown as MemberAvailability;
  const share = member.statuses.find(
    (statusAvailability) => statusAvailability.status === status
  );

  if (share === undefined) {
    return <span />;
  }

  return (
    <span
      className={`whitespace-nowrap ${share.duration > 0 ? '' : 'text-text-secondary'}`}
    >
      {toPercentage(share.percentage)}
      {share.alerts !== null && share.alerts > 0 && (
        <span className="ml-1 text-text-secondary">({share.alerts})</span>
      )}
    </span>
  );
};

export default StatusShareCell;
