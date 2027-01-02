import { useLocaleDateTimeFormat } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useFormat } from '../../hooks/useFormat';
import { useSize } from '../hooks/useSize';
import { getSize } from '../storage';
import {
  labelData,
  labelDay,
  labelIndexes,
  labelLastPartition,
  labelRows,
  labelSize
} from '../translatedLabels';
import type { Day } from './days';

const columns = [labelDay, labelRows, labelData, labelIndexes, labelSize];

// The same days as the chart, the newest first.
const DaysTable = ({ days }: { days: Array<Day> }): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();
  const { toNumber } = useFormat();
  const { toSize } = useSize();

  return (
    <div className="max-h-96 overflow-auto">
      <table className="w-full border-collapse text-sm">
        <thead className="sticky top-0 bg-background-paper">
          <tr>
            {columns.map((label) => (
              <th
                className="py-2 pr-4 text-right font-medium text-text-secondary first:text-left"
                key={label}
                scope="col"
              >
                {t(label)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {[...days].reverse().map((day) => (
            <tr
              className="border-0 border-t border-solid border-divider"
              key={day.name}
            >
              <th className="py-1.5 pr-4 text-left font-normal" scope="row">
                {day.date === null
                  ? t(labelLastPartition)
                  : format({ date: day.date, formatString: 'L' })}{' '}
                <span className="text-text-secondary">{day.name}</span>
              </th>
              {[
                toNumber(day.rowCount),
                toSize(day.dataSize),
                toSize(day.indexSize),
                toSize(getSize(day))
              ].map((value, index) => (
                <td
                  className="py-1.5 pr-4 text-right tabular-nums"
                  key={columns[index + 1]}
                >
                  {value}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
};

export default DaysTable;
