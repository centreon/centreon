import { Typography } from '@mui/material';

import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import localizedFormat from 'dayjs/plugin/localizedFormat';
import { useAtomValue } from 'jotai';
import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import type { ReportingPeriod } from '../models';
import { labelDaysCountedIn, labelPeriodRange } from '../translatedLabels';

dayjs.extend(localizedFormat);

// The days reported on, as the platform counts them: from the first one to
// the last one, in the time zone the archive is cut into days.
const PeriodDescription = ({
  children,
  period
}: {
  children?: ReactNode;
  period: ReportingPeriod;
}): ReactElement => {
  const { t } = useTranslation();
  const { locale } = useAtomValue(userAtom);
  const language = (locale ?? 'en').substring(0, 2);
  // the calendar days of the platform: their date, without time zone
  const toDay = (date: string): string =>
    dayjs(date.substring(0, 10)).locale(language).format('LL');
  const lastDay = dayjs(period.end.substring(0, 10))
    .subtract(1, 'day')
    .format('YYYY-MM-DD');

  return (
    <Typography className="text-text-secondary" variant="body2">
      {t(labelPeriodRange, {
        end: toDay(lastDay),
        start: toDay(period.start)
      })}
      {' · '}
      {t(labelDaysCountedIn, { timezone: period.timezone })}
      {children}
    </Typography>
  );
};

export default PeriodDescription;
