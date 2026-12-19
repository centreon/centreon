import { Typography } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useDays } from '../hooks/useDays';
import type { PeriodQuery } from '../models';
import { labelDays, labelNoDay } from '../translatedLabels';
import DayTile from './DayTile';

// The archived reporting days of the period, oldest first: the availability
// of each, and the alerts it raised.
const DaysStrip = ({
  endpoint,
  period
}: {
  endpoint: string;
  period: PeriodQuery;
}): ReactElement => {
  const { t } = useTranslation();
  const { days, isLoading } = useDays({ endpoint, period });

  return (
    <section
      aria-label={t(labelDays)}
      className="flex flex-col gap-2 rounded-sm border border-solid border-divider bg-background-paper p-4"
    >
      <Typography component="h2" variant="h6">
        {t(labelDays)}
      </Typography>
      {isLoading && days === undefined && (
        <LoadingSkeleton height={32} variant="rectangular" />
      )}
      {days !== undefined && days.length === 0 && (
        <p className="m-0 text-sm text-text-secondary">{t(labelNoDay)}</p>
      )}
      {days !== undefined && days.length > 0 && (
        <ul className="m-0 flex list-none flex-wrap gap-1 p-0">
          {days.map((day) => (
            <li key={day.date}>
              <DayTile day={day} />
            </li>
          ))}
        </ul>
      )}
    </section>
  );
};

export default DaysStrip;
