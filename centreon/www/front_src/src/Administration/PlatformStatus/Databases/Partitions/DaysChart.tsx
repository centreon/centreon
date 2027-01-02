import { useLocaleDateTimeFormat } from '@centreon/ui';

import { type PointerEvent, type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useSize } from '../hooks/useSize';
import { mainColor } from '../Storage/parts';
import { getSize } from '../storage';
import {
  labelData,
  labelIndexes,
  labelLastPartition,
  labelPartitionsChart,
  labelRows,
  labelSize,
  labelToday,
  labelTodayInProgress,
  labelUpcoming
} from '../translatedLabels';
import type { Day } from './days';

interface Props {
  days: Array<Day>;
  table: string;
}

const indexColor = 'bg-[#84b9f3] dark:bg-[#1757ac]';

// Each day as a bar: a gap, a day that swells or the end of the days that are
// ready show at once.
const DaysChart = ({ days, table }: Props): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();
  const { toCompact, toSize } = useSize();
  const [hovered, setHovered] = useState<number | null>(null);

  const highest = Math.max(1, ...days.map(getSize));
  const todayIndex = days.findIndex(({ kind }) => kind === 'today');
  // the next table may hold fewer days
  const day = hovered === null ? undefined : days[hovered];

  const getTitle = ({ date }: Day): string =>
    date === null
      ? t(labelLastPartition)
      : format({ date, formatString: 'LL' });

  const hover = ({ clientX, currentTarget }: PointerEvent): void => {
    const { left, width } = currentTarget.getBoundingClientRect();
    const index = Math.floor(((clientX - left) / width) * days.length);
    setHovered(Math.max(0, Math.min(days.length - 1, index)));
  };

  const getPosition = (index: number): number =>
    ((index + 0.5) / days.length) * 100;

  const legend = [
    { color: mainColor, label: labelData },
    { color: indexColor, label: labelIndexes },
    ...(days.some(({ kind }) => kind === 'upcoming')
      ? [{ color: 'bg-success-main', label: labelUpcoming }]
      : []),
    ...(days.some(({ kind }) => kind === 'rest')
      ? [{ color: 'bg-error-main', label: labelLastPartition }]
      : [])
  ];

  return (
    <div className="flex flex-col gap-2">
      <ul className="m-0 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-sm">
        {legend.map(({ color, label }) => (
          <li className="flex items-center gap-2" key={label}>
            <span aria-hidden className={`size-3 rounded-sm ${color}`} />
            {t(label)}
          </li>
        ))}
      </ul>
      <div className="flex gap-2">
        <div
          aria-hidden
          className="flex h-52 w-16 shrink-0 flex-col justify-between text-right text-xs tabular-nums text-text-secondary"
        >
          <span>{toSize(highest)}</span>
          <span>{toSize(highest / 2)}</span>
          <span>0</span>
        </div>
        <div className="relative h-52 min-w-0 flex-1">
          <div
            aria-hidden
            className="absolute inset-0 flex flex-col justify-between"
          >
            {['top', 'middle', 'bottom'].map((line) => (
              <div
                className="border-0 border-t border-solid border-divider"
                key={line}
              />
            ))}
          </div>
          <div
            aria-label={t(labelPartitionsChart, { table })}
            className="absolute inset-0 flex items-end"
            onPointerLeave={() => setHovered(null)}
            onPointerMove={hover}
            role="img"
          >
            {days.map(({ dataSize, indexSize, kind, name }, index) => (
              <div
                className={`flex h-full min-w-0 flex-1 flex-col items-center justify-end ${hovered === index ? 'bg-action-hover' : ''}`}
                key={name}
              >
                {kind === 'upcoming' ? (
                  <div className="h-1.5 w-[84%] max-w-6 rounded-t bg-success-main" />
                ) : (
                  <>
                    <div
                      className={`w-[84%] max-w-6 rounded-t-sm ${kind === 'rest' ? 'bg-error-light' : indexColor} ${kind === 'today' ? 'opacity-60' : ''}`}
                      style={{ height: `${(indexSize / highest) * 100}%` }}
                    />
                    <div
                      className={`w-[84%] max-w-6 ${kind === 'rest' ? 'bg-error-main' : mainColor} ${kind === 'today' ? 'opacity-60' : ''}`}
                      style={{ height: `${(dataSize / highest) * 100}%` }}
                    />
                  </>
                )}
              </div>
            ))}
          </div>
          {day && hovered !== null && (
            <div
              className={`pointer-events-none absolute top-2 z-10 flex w-max flex-col gap-1 rounded-lg border border-solid border-divider bg-background-paper p-3 text-sm shadow-lg ${getPosition(hovered) > 50 ? '-translate-x-full' : ''}`}
              data-testid="day-details"
              style={{
                left: `calc(${getPosition(hovered)}% ${getPosition(hovered) > 50 ? '- 12px' : '+ 12px'})`
              }}
            >
              <strong className="font-medium">{getTitle(day)}</strong>
              {day.kind === 'today' && (
                <span className="text-text-secondary">
                  {t(labelTodayInProgress)}
                </span>
              )}
              {day.kind === 'upcoming' ? (
                <span className="text-text-secondary">{t(labelUpcoming)}</span>
              ) : (
                [
                  { label: labelSize, value: toSize(getSize(day)) },
                  { label: labelData, value: toSize(day.dataSize) },
                  { label: labelIndexes, value: toSize(day.indexSize) },
                  { label: labelRows, value: toCompact(day.rowCount) }
                ].map(({ label, value }) => (
                  <span className="flex justify-between gap-6" key={label}>
                    <span className="text-text-secondary">{t(label)}</span>
                    <span className="font-medium tabular-nums">{value}</span>
                  </span>
                ))
              )}
            </div>
          )}
        </div>
      </div>
      <div
        aria-hidden
        className="relative ml-18 h-5 text-xs text-text-secondary"
      >
        {days[0]?.date && todayIndex !== 0 && (
          <span className="absolute left-0">
            {format({ date: days[0].date, formatString: 'L' })}
          </span>
        )}
        {todayIndex >= 0 && (
          <span
            className="absolute -translate-x-1/2 font-medium text-text-primary"
            style={{ left: `${getPosition(todayIndex)}%` }}
          >
            {t(labelToday)}
          </span>
        )}
      </div>
    </div>
  );
};

export default DaysChart;
