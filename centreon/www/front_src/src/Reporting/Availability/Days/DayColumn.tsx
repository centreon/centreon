import { Tooltip } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../hooks/useFormat';
import type { DayAvailability } from '../models';
import { getAvailability } from '../Summary/getAvailability';
import { statusClasses } from '../Summary/statusClasses';
import {
  labelDayFigures,
  labelDayNotReported,
  labelDayToCome,
  labelDayUndetermined
} from '../translatedLabels';
import DayFigures from './DayFigures';

interface Props {
  date: string;
  // none when the archive holds nothing for the day
  day?: DayAvailability;
  isTabStop: boolean;
  // left in the current week, month or year
  isToCome: boolean;
  // the date, below the columns that show it
  label?: string;
  onFocus: () => void;
  open: () => void;
  // enough for its alerts above it, and for an outline
  isWide: boolean;
}

// A day: its figures show on hover or focus.
const DayColumn = ({
  date,
  day,
  isTabStop,
  isToCome,
  label,
  onFocus,
  open,
  isWide
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { toDay, toNumber, toPercentage } = useFormat();
  const formattedDate = toDay(date, 'll');
  const availability = day ? getAvailability(day.statuses) : null;
  const emptyName = t(isToCome ? labelDayToCome : labelDayNotReported, {
    date: formattedDate
  });
  const outlineClass = isWide ? 'border border-dashed border-divider' : '';
  const emptyClass = isToCome ? outlineClass : 'bg-background-widget';
  const name = t(
    availability === null ? labelDayUndetermined : labelDayFigures,
    {
      alerts: day?.totalAlerts ?? 0,
      availability: availability === null ? '' : toPercentage(availability),
      date: formattedDate
    }
  );

  return (
    <li className="flex min-w-0 max-w-12 flex-1 flex-col gap-1">
      {isWide && (
        <span
          aria-hidden
          className="h-4 text-center text-xs text-text-secondary"
        >
          {day !== undefined && day.totalAlerts > 0
            ? toNumber(day.totalAlerts)
            : ''}
        </span>
      )}
      {day === undefined ? (
        <Tooltip followCursor={false} label={emptyName} position="top">
          <div
            aria-label={emptyName}
            className={`box-border h-32 rounded-xs ${emptyClass}`}
            role="img"
          />
        </Tooltip>
      ) : (
        <Tooltip
          followCursor={false}
          label={<DayFigures date={formattedDate} day={day} />}
          position="top"
        >
          <button
            aria-label={name}
            className="flex h-32 cursor-pointer flex-col-reverse gap-px overflow-hidden rounded-xs border-0 bg-transparent p-0 hover:opacity-75 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-primary-main"
            data-date={date}
            onClick={open}
            onFocus={onFocus}
            tabIndex={isTabStop ? 0 : -1}
            type="button"
          >
            {day.statuses
              .filter(({ duration }) => duration > 0)
              .map(({ duration, status }) => (
                <span
                  className={`min-h-0.5 w-full basis-0 ${statusClasses[status].background}`}
                  key={status}
                  style={{ flexGrow: duration }}
                />
              ))}
          </button>
        </Tooltip>
      )}
      <span
        aria-hidden
        className="h-4 whitespace-nowrap text-xs text-text-secondary"
      >
        {label}
      </span>
    </li>
  );
};

export default DayColumn;
