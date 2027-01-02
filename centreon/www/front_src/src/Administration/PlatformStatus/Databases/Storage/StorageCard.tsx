import { Tooltip } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import Card from '../Card';
import { useSize } from '../hooks/useSize';
import type { Databases } from '../models';
import { getFreeSize, getStorageParts, storageParts } from '../storage';
import {
  labelStorage,
  labelStoredInTables,
  labelUnusedSpace
} from '../translatedLabels';
import { partColors, partLabels } from './parts';

// What takes the space, at a glance.
const StorageCard = ({ databases }: { databases: Databases }): ReactElement => {
  const { t } = useTranslation();
  const { toPercentage, toSize } = useSize();
  const sizes = getStorageParts(databases);
  const total = Object.values(sizes).reduce((sum, size) => sum + size, 0);
  const tableCount = databases.databases.reduce(
    (count, { tables }) => count + tables.length,
    0
  );
  const parts = storageParts.map((part) => ({
    label: t(partLabels[part]),
    part,
    share: total === 0 ? 0 : sizes[part] / total,
    size: toSize(sizes[part])
  }));

  return (
    <Card
      action={
        <span className="text-sm text-text-secondary">
          {t(labelStoredInTables, { total: tableCount })}
        </span>
      }
      title={t(labelStorage)}
    >
      <div aria-hidden className="flex h-7 gap-0.5">
        {parts
          .filter(({ share }) => share > 0)
          .map(({ label, part, share, size }) => (
            <Tooltip
              followCursor
              key={part}
              title={`${label}: ${size} (${toPercentage(share)})`}
            >
              <div
                className={`min-w-1 rounded transition-[flex-grow] duration-700 hover:brightness-110 motion-reduce:transition-none ${partColors[part]}`}
                style={{ flexBasis: 0, flexGrow: share }}
              />
            </Tooltip>
          ))}
      </div>
      <ul className="m-0 grid list-none grid-cols-1 gap-x-8 gap-y-2 p-0 @3xl:grid-cols-2">
        {parts.map(({ label, part, share, size }) => (
          <li className="flex items-center gap-2" key={part}>
            <span
              aria-hidden
              className={`size-3 shrink-0 rounded-sm ${partColors[part]}`}
            />
            <span className="flex-1">{label}</span>
            <span className="tabular-nums">{size}</span>
            <span className="w-14 text-right text-sm tabular-nums text-text-secondary">
              {toPercentage(share)}
            </span>
          </li>
        ))}
      </ul>
      <p className="m-0 mt-auto text-sm text-text-secondary">
        {t(labelUnusedSpace, { size: toSize(getFreeSize(databases)) })}
      </p>
    </Card>
  );
};

export default StorageCard;
