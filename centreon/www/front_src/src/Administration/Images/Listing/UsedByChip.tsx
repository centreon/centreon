import type { ComponentColumnProps } from '@centreon/ui';

import { isNil } from 'ramda';
import { useTranslation } from 'react-i18next';

import { emptyCellValue } from '../../shared/Listing/emptyCellValue';
import type { Image } from '../models';
import {
  labelNotUsed,
  labelUsedByCount,
  labelUsedByOne
} from '../translatedLabels';

// How many objects show the image: a tinted chip when some do, an outlined
// one otherwise, as deleting the image matters only in the first case.
const UsedByChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { usedBy } = row as unknown as Image;

  if (isNil(usedBy)) {
    return <span>{emptyCellValue}</span>;
  }

  const label =
    usedBy === 0
      ? t(labelNotUsed)
      : usedBy === 1
        ? t(labelUsedByOne)
        : t(labelUsedByCount, { count: usedBy });

  return (
    <span
      className={`inline-flex h-6 min-w-6 items-center justify-center rounded-sm px-2 text-xs font-medium ${
        usedBy > 0
          ? 'bg-primary-light text-primary-main dark:bg-primary-dark dark:text-text-primary'
          : 'border border-divider text-text-secondary'
      }`}
      title={label}
    >
      <span aria-hidden>{usedBy}</span>
      <span className="sr-only">{label}</span>
    </span>
  );
};

export default UsedByChip;
