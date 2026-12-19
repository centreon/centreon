import { Box, Tooltip } from '@mui/material';

import { userAtom } from '@centreon/ui-context';

import dayjs from 'dayjs';
import localizedFormat from 'dayjs/plugin/localizedFormat';
import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useStatusColors } from '../hooks/useStatusColors';
import type { DayAvailability } from '../models';
import { formatPercentage } from '../Summary/formatPercentage';
import { statusLabels } from '../statusLabels';
import { labelAlerts, labelUndetermined } from '../translatedLabels';
import {
  type DayLevel,
  getDayAvailability,
  getDayLevel
} from './dayAvailability';

dayjs.extend(localizedFormat);

// A day of the strip: its colour tells its availability, its number the
// alerts it raised; its figures show on hover or focus.
const DayTile = ({ day }: { day: DayAvailability }): ReactElement => {
  const { t } = useTranslation();
  const { locale } = useAtomValue(userAtom);
  const colors = useStatusColors();
  const userLocale = locale ?? 'en';
  const availability = getDayAvailability(day);
  const levelColors: Record<DayLevel, string> = {
    available: colors.up,
    degraded: colors.warning,
    unavailable: colors.down,
    unknown: colors.undetermined
  };
  // the day as archived, a calendar day: no time zone to convert it from
  const date = dayjs(day.date).locale(userLocale.substring(0, 2)).format('ll');
  const toPercentage = (value: number): string =>
    formatPercentage({ locale: userLocale, value });
  const label = `${date}: ${availability === null ? t(labelUndetermined) : toPercentage(availability)}, ${t(labelAlerts)} ${day.totalAlerts}`;

  return (
    <Tooltip
      title={
        <div className="flex flex-col gap-1">
          <strong>{date}</strong>
          {day.statuses
            .filter(({ duration }) => duration > 0)
            .map(({ percentage, status }) => (
              <span key={status}>
                {t(statusLabels[status])}: {toPercentage(percentage)}
              </span>
            ))}
          <span>
            {t(labelAlerts)}: {day.totalAlerts}
          </span>
        </div>
      }
    >
      <Box
        aria-label={label}
        className="flex h-8 w-8 items-center justify-center rounded-sm text-xs"
        role="img"
        sx={{ backgroundColor: levelColors[getDayLevel(availability)] }}
        tabIndex={0}
      >
        {day.totalAlerts > 0 ? day.totalAlerts : ''}
      </Box>
    </Tooltip>
  );
};

export default DayTile;
