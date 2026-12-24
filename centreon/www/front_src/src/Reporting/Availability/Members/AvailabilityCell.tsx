import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { MemberAvailability } from '../models';
import { getAvailability } from '../Summary/getAvailability';
import StatusBar from '../Summary/StatusBar';
import { labelAvailabilityOf } from '../translatedLabels';

// The availability of a member, and its statuses in one bar.
const AvailabilityCell = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const { toPercentage } = useFormat();
  const member = row as unknown as MemberAvailability;
  const availability = getAvailability(member.statuses);

  return (
    <div className="flex w-full items-center gap-2">
      <span className="w-16 shrink-0 text-right font-medium">
        {availability === null ? '-' : toPercentage(availability)}
      </span>
      <StatusBar
        label={t(labelAvailabilityOf, {
          // React escapes it already: Disk-/var
          interpolation: { escapeValue: false },
          name: member.name
        })}
        statuses={member.statuses}
      />
    </div>
  );
};

export default AvailabilityCell;
