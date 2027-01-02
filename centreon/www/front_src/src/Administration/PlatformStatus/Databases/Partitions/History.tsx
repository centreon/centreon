import CheckIcon from '@mui/icons-material/CheckCircleOutline';
import WarningIcon from '@mui/icons-material/ReportProblemOutlined';

import {
  useLocaleDateTimeFormat,
  usePluralizedTranslation
} from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import Card from '../Card';
import { getProblemKinds, getProblems } from '../health';
import { useSize } from '../hooks/useSize';
import type { PartitionedTable } from '../models';
import { tableLabels } from '../Storage/parts';
import { getDailySize, getSize } from '../storage';
import {
  labelAllCleaned,
  labelDays,
  labelDaysHeld,
  labelHistory,
  labelKeepsEverything,
  labelNewDataPerDay,
  labelNotPartitioned,
  labelOldestDay,
  labelProblem,
  labelReadyUntil,
  labelRetention,
  labelShowDays,
  labelShowHistory,
  labelUpToDate
} from '../translatedLabels';
import DaysChart from './DaysChart';
import DaysTable from './DaysTable';
import { getDays } from './days';

interface Props {
  now: number;
  tables: Array<PartitionedTable>;
}

// The tables that keep the history, and the days each of them holds.
const History = ({ now, tables }: Props): ReactElement | null => {
  const { t } = useTranslation();
  const { pluralizedT } = usePluralizedTranslation();
  const { format } = useLocaleDateTimeFormat();
  const { toSize } = useSize();
  const problems = getProblems(tables);
  // one with a problem first, as it is the one to look at
  const [selectedName, setSelectedName] = useState(
    problems[0]?.tableNames[0] ?? tables[0]?.name
  );
  const [isTableShown, setIsTableShown] = useState(false);

  const selected = tables.find(({ name }) => name === selectedName);
  if (!selected) {
    return null;
  }

  const days = getDays(selected, now);
  const heldDays = days.filter(
    ({ kind, rowCount }) =>
      kind === 'past' || (kind === 'today' && rowCount > 0)
  );
  const upcoming = days.filter(
    ({ date, kind }) => date !== null && kind !== 'past'
  );
  const toDay = (date: string | null | undefined): string =>
    date ? format({ date, formatString: 'L' }) : '-';
  const countDays = (count: number): string =>
    `${count} ${pluralizedT({ count, label: labelDays })}`;

  const facts = [
    { label: labelDaysHeld, value: countDays(heldDays.length) },
    {
      label: labelRetention,
      value:
        selected.retentionInDays === null
          ? t(labelKeepsEverything)
          : countDays(selected.retentionInDays)
    },
    { label: labelOldestDay, value: toDay(days[0]?.date) },
    { label: labelReadyUntil, value: toDay(upcoming.at(-1)?.date) },
    { label: labelNewDataPerDay, value: toSize(getDailySize(selected, now)) }
  ];

  return (
    <Card
      action={
        days.length > 0 && (
          <Button
            onClick={() => setIsTableShown(!isTableShown)}
            size="small"
            variant="ghost"
          >
            {t(isTableShown ? labelShowHistory : labelShowDays)}
          </Button>
        )
      }
      title={t(labelHistory)}
    >
      {problems.length === 0 && (
        <p
          className="m-0 flex items-center gap-2 text-sm text-text-secondary"
          role="status"
        >
          <CheckIcon className="text-success-main" fontSize="small" />
          {t(labelAllCleaned)}
        </p>
      )}
      <div className="grid grid-cols-2 gap-2 @3xl:grid-cols-4">
        {tables.map((table) => {
          const isSelected = table.name === selectedName;
          const hasProblem = getProblemKinds(table).length > 0;
          const Icon = hasProblem ? WarningIcon : CheckIcon;

          return (
            <button
              aria-pressed={isSelected}
              className={`flex cursor-pointer flex-col gap-1 rounded-lg border border-solid bg-transparent p-3 text-left font-body text-text-primary hover:bg-action-hover ${isSelected ? 'border-primary-main ring-1 ring-primary-main' : 'border-divider'}`}
              key={table.name}
              onClick={() => setSelectedName(table.name)}
              type="button"
            >
              <span className="flex w-full items-center justify-between gap-2">
                <span className="text-base font-medium">
                  {t(tableLabels[table.name] ?? table.name)}
                </span>
                <Icon
                  className={
                    hasProblem ? 'text-warning-main' : 'text-success-main'
                  }
                  fontSize="small"
                  titleAccess={t(hasProblem ? labelProblem : labelUpToDate)}
                />
              </span>
              <span className="flex w-full flex-wrap justify-between gap-x-2 text-sm text-text-secondary">
                <span>{table.name}</span>
                <span className="tabular-nums">
                  {table.partitions.length === 0
                    ? ''
                    : toSize(
                        table.partitions.reduce(
                          (sum, partition) => sum + getSize(partition),
                          0
                        )
                      )}
                </span>
              </span>
            </button>
          );
        })}
      </div>
      {days.length === 0 ? (
        <p className="m-0 py-8 text-center text-text-secondary">
          {t(labelNotPartitioned)}
        </p>
      ) : (
        <>
          <dl className="m-0 flex flex-wrap gap-x-8 gap-y-2">
            {facts.map(({ label, value }) => (
              <div key={label}>
                <dt className="text-sm text-text-secondary">{t(label)}</dt>
                <dd className="m-0 text-base font-medium tabular-nums">
                  {value}
                </dd>
              </div>
            ))}
          </dl>
          {isTableShown ? (
            <DaysTable days={days} table={selected.name} />
          ) : (
            <DaysChart days={days} table={selected.name} />
          )}
        </>
      )}
    </Card>
  );
};

export default History;
