import { LoadingSkeleton } from '@centreon/ui';

import { isEmpty } from 'ramda';
import { type KeyboardEvent, type ReactElement, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { useDays } from '../hooks/useDays';
import { useFormat } from '../hooks/useFormat';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { ReportingPeriod } from '../models';
import { getDaysToCome, getPeriodDays } from '../Period/period';
import LoadFailure from '../Report/LoadFailure';
import Section from '../Report/Section';
import StatusLegend from '../Summary/StatusLegend';
import {
  labelDays,
  labelDaysHint,
  labelDaysLoadFailed,
  labelNoDay
} from '../translatedLabels';
import DayColumn from './DayColumn';

// more days leave no room for the alerts above each column, nor its outline
const maxWideDays = 31;
// more days are drawn closer to each other
const maxSpacedDays = 62;
const maxDateLabels = 6;

interface Props {
  endpoint: string;
  period: ReportingPeriod;
}

// The days of the period, oldest first, each a column filled by the time
// spent in each status; a day left out of the reporting days, or not archived,
// stays empty. The current week, month or year shows whole, its days to come
// empty. A day opens its own report.
//
// The columns are a single tab stop: the arrow keys move from one to another.
const DaysChart = ({ endpoint, period }: Props): ReactElement | null => {
  const { t } = useTranslation();
  const { toMonthDay } = useFormat();
  const { period: query, setPeriod } = useReportSearchParams();
  const periodDays = getPeriodDays(period);
  const isSingleDay = periodDays.length === 1;
  const { days, hasFailed, refetch } = useDays({
    enabled: !isSingleDay,
    endpoint,
    period: query
  });
  const listRef = useRef<HTMLUListElement>(null);
  const [focusedDate, setFocusedDate] = useState<string | null>(null);

  // the summary already tells everything of a single day
  if (isSingleDay) {
    return null;
  }

  if (hasFailed) {
    return <LoadFailure message={labelDaysLoadFailed} retry={refetch} />;
  }

  if (days === undefined) {
    return (
      <Section title={t(labelDays)}>
        <LoadingSkeleton height={128} />
      </Section>
    );
  }

  if (isEmpty(days)) {
    return (
      <Section title={t(labelDays)}>
        <p className="m-0 text-sm text-text-secondary">{t(labelNoDay)}</p>
      </Section>
    );
  }

  const dayByDate = new Map(days.map((day) => [day.date, day]));
  const tabStop =
    focusedDate !== null && dayByDate.has(focusedDate)
      ? focusedDate
      : days[0].date;
  const shownDays = [...periodDays, ...getDaysToCome(period)];
  const labelStep = Math.ceil(shownDays.length / maxDateLabels);
  // a date starts below its column: the last one needs room on its right
  const hasDateLabel = (index: number): boolean =>
    index % labelStep === 0 &&
    shownDays.length - index >= Math.ceil(labelStep / 2);
  const statuses = days[0].statuses
    .map(({ status }) => status)
    .filter((status) =>
      days.some((day) =>
        day.statuses.some(
          (share) => share.status === status && share.duration > 0
        )
      )
    );

  const moveFocus = (event: KeyboardEvent<HTMLUListElement>): void => {
    // such as Alt+Left, back in the browser
    if (event.altKey || event.ctrlKey || event.metaKey) {
      return;
    }
    const index = days.findIndex(({ date }) => date === tabStop);
    const targets: Record<string, number> = {
      ArrowLeft: index - 1,
      ArrowRight: index + 1,
      End: days.length - 1,
      Home: 0
    };
    const target = days[targets[event.key]];
    if (target === undefined) {
      return;
    }

    event.preventDefault();
    setFocusedDate(target.date);
    listRef.current
      ?.querySelector<HTMLButtonElement>(`[data-date="${target.date}"]`)
      ?.focus();
  };

  return (
    <Section
      actions={<StatusLegend items={statuses.map((status) => ({ status }))} />}
      description={t(labelDaysHint)}
      title={t(labelDays)}
    >
      <ul
        className={`m-0 flex list-none justify-center p-0 ${shownDays.length > maxSpacedDays ? 'gap-px' : 'gap-1'}`}
        onKeyDown={moveFocus}
        ref={listRef}
      >
        {shownDays.map((date, index) => (
          <DayColumn
            date={date}
            day={dayByDate.get(date)}
            isTabStop={date === tabStop}
            isToCome={index >= periodDays.length}
            isWide={shownDays.length <= maxWideDays}
            key={date}
            label={hasDateLabel(index) ? toMonthDay(date) : undefined}
            onFocus={() => setFocusedDate(date)}
            open={() => setPeriod({ end: date, start: date })}
          />
        ))}
      </ul>
    </Section>
  );
};

export default DaysChart;
