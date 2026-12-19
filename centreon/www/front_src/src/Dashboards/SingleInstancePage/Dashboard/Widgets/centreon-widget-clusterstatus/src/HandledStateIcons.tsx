import { AcknowledgementIcon, DowntimeIcon } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelAcknowledged, labelInDowntime } from './translatedLabels';

interface Props {
  isAcknowledged: boolean;
  isInDowntime: boolean;
}

const HandledStateIcons = ({
  isAcknowledged,
  isInDowntime
}: Props): ReactElement | null => {
  const { t } = useTranslation();

  if (!isAcknowledged && !isInDowntime) {
    return null;
  }

  return (
    <span className="flex shrink-0 items-center gap-0.5">
      {isAcknowledged && (
        <AcknowledgementIcon
          className="size-4 text-action-acknowledged"
          titleAccess={t(labelAcknowledged)}
        />
      )}
      {isInDowntime && (
        <DowntimeIcon
          className="size-4 text-action-in-downtime"
          titleAccess={t(labelInDowntime)}
        />
      )}
    </span>
  );
};

export default HandledStateIcons;
