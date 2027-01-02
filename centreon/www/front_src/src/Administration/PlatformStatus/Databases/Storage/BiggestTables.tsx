import { Button } from '@centreon/ui/components';

import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import Card from '../Card';
import { useSize } from '../hooks/useSize';
import type { Database } from '../models';
import { getSize } from '../storage';
import {
  labelAllTables,
  labelBiggestTables,
  labelData,
  labelDatabase,
  labelFewerTables,
  labelIndexes,
  labelRows,
  labelSize,
  labelTable,
  labelUnused
} from '../translatedLabels';
import { mainColor } from './parts';

const shownCount = 10;

const columns = [
  { isNumber: false, label: labelTable },
  { isNumber: false, label: labelDatabase },
  { isNumber: true, label: labelRows },
  { isNumber: true, label: labelData },
  { isNumber: true, label: labelIndexes },
  { isNumber: true, label: labelUnused },
  { isNumber: true, label: labelSize }
];

const BiggestTables = ({
  databases
}: {
  databases: Array<Database>;
}): ReactElement => {
  const { t } = useTranslation();
  const { toCompact, toSize } = useSize();
  const [areAllShown, setAreAllShown] = useState(false);

  const tables = databases
    .flatMap(({ name, tables: ofDatabase }) =>
      ofDatabase.map((table) => ({ ...table, database: name }))
    )
    .sort((first, second) => getSize(second) - getSize(first));
  const biggest = tables.length === 0 ? 0 : getSize(tables[0]);
  const shown = areAllShown ? tables : tables.slice(0, shownCount);

  return (
    <Card
      action={
        tables.length > shownCount && (
          <Button
            onClick={() => setAreAllShown(!areAllShown)}
            size="small"
            variant="ghost"
          >
            {areAllShown
              ? t(labelFewerTables)
              : t(labelAllTables, { total: tables.length })}
          </Button>
        )
      }
      title={t(labelBiggestTables)}
    >
      <div className="overflow-x-auto">
        <table className="w-full border-collapse text-sm">
          <thead>
            <tr>
              {columns.map(({ isNumber, label }) => (
                <th
                  className={`py-2 pr-4 font-medium text-text-secondary last:pr-0 ${isNumber ? 'text-right' : 'text-left'}`}
                  key={label}
                  scope="col"
                >
                  {t(label)}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {shown.map((table) => (
              <tr
                className="border-0 border-t border-solid border-divider"
                key={`${table.database}.${table.name}`}
              >
                <th
                  className="w-1/3 min-w-48 py-2 pr-4 text-left font-normal"
                  scope="row"
                >
                  <span className="break-all">{table.name}</span>
                  <div aria-hidden className="mt-1 h-1.5">
                    <div
                      className={`h-full rounded-r ${mainColor}`}
                      style={{
                        width: `${biggest === 0 ? 0 : (getSize(table) / biggest) * 100}%`
                      }}
                    />
                  </div>
                </th>
                <td className="py-2 pr-4 text-text-secondary">
                  {table.database}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toCompact(table.rowCount)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSize(table.dataSize)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums">
                  {toSize(table.indexSize)}
                </td>
                <td className="py-2 pr-4 text-right tabular-nums text-text-secondary">
                  {toSize(table.freeSize)}
                </td>
                <td className="py-2 text-right font-medium tabular-nums">
                  {toSize(getSize(table))}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </Card>
  );
};

export default BiggestTables;
