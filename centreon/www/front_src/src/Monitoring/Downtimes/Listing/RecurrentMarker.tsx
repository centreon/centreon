import EventRepeatIcon from '@mui/icons-material/EventRepeat';

import type { ComponentColumnProps } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import type { Downtime } from '../models';
import { labelFromRecurrentSchedule } from '../translatedLabels';

// Marks the downtimes a recurrent downtime set; the others show nothing.
const RecurrentMarker = ({ row }: ComponentColumnProps): JSX.Element | null => {
  const { t } = useTranslation();
  const { isRecurrent } = row as unknown as Downtime;

  if (!isRecurrent) {
    return null;
  }

  return (
    <EventRepeatIcon
      aria-label={t(labelFromRecurrentSchedule)}
      className="text-text-secondary"
      fontSize="small"
      role="img"
      titleAccess={t(labelFromRecurrentSchedule)}
    />
  );
};

export default RecurrentMarker;
