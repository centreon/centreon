import type { ComponentColumnProps } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import type { Comment } from '../models';
import { labelNo, labelYes } from '../translatedLabels';

// A tinted chip for a comment kept on engine restart, an outlined one otherwise.
// The dark theme lightens the primary tints: the chip swaps to the darker one
// with the main text colour to stay readable.
const PersistentChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { persistent } = row as unknown as Comment;

  return (
    <span
      className={`inline-flex h-6 items-center rounded-sm px-2 text-xs font-medium ${
        persistent
          ? 'bg-primary-light text-primary-main dark:bg-primary-dark dark:text-text-primary'
          : 'border border-divider text-text-secondary'
      }`}
      data-persistent={persistent}
    >
      {t(persistent ? labelYes : labelNo)}
    </span>
  );
};

export default PersistentChip;
