import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { DayAvailability } from '../models';
import { statusLabels } from '../statusLabels';
import { labelAlertCount } from '../translatedLabels';

// The figures of a day, in the tooltip of its column.
const DayFigures = ({
  date,
  day
}: {
  date: string;
  day: DayAvailability;
}): ReactElement => {
  const { t } = useTranslation();
  const { toPercentage } = useFormat();

  return (
    <div className="flex flex-col gap-1">
      <strong>{date}</strong>
      {day.statuses
        .filter(({ duration }) => duration > 0)
        .map(({ percentage, status }) => (
          <span className="flex justify-between gap-4" key={status}>
            {t(statusLabels[status])}
            <span>{toPercentage(percentage)}</span>
          </span>
        ))}
      <span>{t(labelAlertCount, { count: day.totalAlerts })}</span>
    </div>
  );
};

export default DayFigures;
