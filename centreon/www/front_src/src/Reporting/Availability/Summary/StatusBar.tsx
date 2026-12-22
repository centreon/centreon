import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { StatusAvailability } from '../models';
import { statusLabels } from '../statusLabels';
import { statusClasses } from './statusClasses';

// The share of the period of each status, as one bar. A status that lasted
// shows, however short.
const StatusBar = ({
  label,
  statuses
}: {
  label: string;
  statuses: Array<StatusAvailability>;
}): ReactElement => {
  const { t } = useTranslation();
  const { toPercentage } = useFormat();

  return (
    <div
      aria-label={label}
      className="flex h-2 w-full gap-0.5 overflow-hidden rounded-full"
      role="img"
    >
      {statuses
        .filter(({ percentage }) => percentage > 0)
        .map(({ percentage, status }) => (
          <div
            className={`min-w-0.5 basis-0 ${statusClasses[status].background}`}
            key={status}
            style={{ flexGrow: percentage }}
            title={`${t(statusLabels[status])} ${toPercentage(percentage)}`}
          />
        ))}
    </div>
  );
};

export default StatusBar;
