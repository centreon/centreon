import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Curve } from '../models';
import { labelDefault } from '../translatedLabels';

const DefaultBadge = ({ row }: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const { isDefault } = row as unknown as Curve;

  if (!isDefault) {
    return null;
  }

  return (
    <span className="inline-flex h-6 items-center rounded-sm bg-primary-light px-2 text-xs font-medium text-primary-main dark:bg-primary-dark dark:text-text-primary">
      {t(labelDefault)}
    </span>
  );
};

export default DefaultBadge;
