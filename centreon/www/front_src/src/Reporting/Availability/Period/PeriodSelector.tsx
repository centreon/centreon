import { SelectField } from '@centreon/ui';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useReportSearchParams } from '../hooks/useReportSearchParams';
import { type PeriodPreset, periodPresets } from '../models';
import {
  labelCustomPeriod,
  labelLast7Days,
  labelLast30Days,
  labelLastMonth,
  labelLastYear,
  labelReportingPeriod,
  labelThisMonth,
  labelThisWeek,
  labelThisYear,
  labelYesterday
} from '../translatedLabels';
import CustomPeriod from './CustomPeriod';
import { isCustomPeriod } from './period';
import { getYesterday } from './yesterday';

const presetLabels: Record<PeriodPreset, string> = {
  last_7_days: labelLast7Days,
  last_30_days: labelLast30Days,
  last_month: labelLastMonth,
  last_year: labelLastYear,
  this_month: labelThisMonth,
  this_week: labelThisWeek,
  this_year: labelThisYear,
  yesterday: labelYesterday
};

const custom = 'custom';

// The legacy predefined periods, or whole days: kept in the URL, so that a
// report can be linked to.
const PeriodSelector = ({
  platformTimezone
}: {
  platformTimezone?: string;
}): ReactElement => {
  const { t } = useTranslation();
  const { timezone } = useAtomValue(userAtom);
  // a day is over once over on the platform: its time zone when known
  const dayTimezone = platformTimezone ?? timezone;
  const { period, setPeriod } = useReportSearchParams();

  const options = [
    ...periodPresets.map((preset) => ({
      id: preset,
      name: t(presetLabels[preset])
    })),
    { id: custom, name: t(labelCustomPeriod) }
  ];

  // what both the native and the MUI select events carry
  const select = (event: { target: { value: unknown } }): void => {
    const value = String(event.target.value);
    if (value === custom) {
      const yesterday = getYesterday(dayTimezone);
      setPeriod({ end: yesterday, start: yesterday });

      return;
    }
    setPeriod({ preset: value as PeriodPreset });
  };

  return (
    <div className="flex flex-wrap items-end gap-2">
      <SelectField
        ariaLabel={t(labelReportingPeriod)}
        dataTestId={labelReportingPeriod}
        label={t(labelReportingPeriod)}
        onChange={select}
        options={options}
        selectedOptionId={isCustomPeriod(period) ? custom : period.preset}
      />
      {isCustomPeriod(period) && (
        <CustomPeriod
          change={setPeriod}
          end={period.end}
          start={period.start}
          timezone={dayTimezone}
        />
      )}
    </div>
  );
};

export default PeriodSelector;
