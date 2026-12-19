import type { ComponentColumnProps } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';

import type { AvailabilityStatus, MemberAvailability } from '../models';
import { formatPercentage } from '../Summary/formatPercentage';

// The share of the period a member spent in a status, and, for a known one,
// the alerts it raised.
const StatusShareCell = ({
  row,
  status
}: ComponentColumnProps & { status: AvailabilityStatus }): ReactElement => {
  const { locale } = useAtomValue(userAtom);
  const member = row as unknown as MemberAvailability;
  const share = member.statuses.find(
    (statusAvailability) => statusAvailability.status === status
  );

  if (share === undefined) {
    return <span />;
  }

  return (
    <span className="whitespace-nowrap">
      {formatPercentage({ locale: locale ?? 'en', value: share.percentage })}
      {share.alerts !== null && share.alerts > 0 && (
        <span className="ml-1 text-text-secondary">({share.alerts})</span>
      )}
    </span>
  );
};

export default StatusShareCell;
