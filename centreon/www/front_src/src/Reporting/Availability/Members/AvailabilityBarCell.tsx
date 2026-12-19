import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { MemberAvailability } from '../models';
import StatusBar from '../Summary/StatusBar';
import { labelAvailability } from '../translatedLabels';

const AvailabilityBarCell = ({ row }: ComponentColumnProps): ReactElement => {
  const { t } = useTranslation();
  const member = row as unknown as MemberAvailability;

  return (
    <StatusBar
      label={`${t(labelAvailability)} ${member.name}`}
      statuses={member.statuses}
    />
  );
};

export default AvailabilityBarCell;
