import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { ReportingPeriod } from '../models';
import { getPeriodDays } from '../Period/period';
import { labelDaysCountedIn, labelPeriodRange } from '../translatedLabels';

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
  const { toDay } = useFormat();
  const days = getPeriodDays(period);
  const start = toDay(days[0], 'LL');
  const end = toDay(days[days.length - 1], 'LL');

  return (
    <>
      {start === end ? start : t(labelPeriodRange, { end, start })}
      {' · '}
      {t(labelDaysCountedIn, {
        // React escapes it already: Europe/Paris
        interpolation: { escapeValue: false },
        timezone: period.timezone
      })}
      {children}
    </>
  );
};

export default PeriodDescription;
