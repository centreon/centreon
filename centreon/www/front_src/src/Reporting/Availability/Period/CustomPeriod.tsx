import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelFrom, labelTo } from '../translatedLabels';
import DayField from './DayField';
import { getYesterday } from './yesterday';

interface Props {
  change: (period: { end: string; start: string }) => void;
  end: string;
  start: string;
  // the time zone the platform counts days in, the user's until known
  timezone: string;
}

// The first and the last day of a custom period, both included, up to
// yesterday.
const CustomPeriod = ({
  change,
  end,
  start,
  timezone
}: Props): ReactElement => {
  const { t } = useTranslation();
  const yesterday = getYesterday(timezone);

  return (
    <div className="flex items-end gap-2">
      <DayField
        change={(day) => change({ end, start: day })}
        dataTestId={labelFrom}
        label={t(labelFrom)}
        max={end}
        value={start}
      />
      <DayField
        change={(day) => change({ end: day, start })}
        dataTestId={labelTo}
        label={t(labelTo)}
        max={yesterday}
        min={start}
        value={end}
      />
    </div>
  );
};

export default CustomPeriod;
