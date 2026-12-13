import type { ComponentColumnProps } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import type { Downtime } from '../models';
import {
  labelFixed,
  labelFixedDescription,
  labelFlexible,
  labelFlexibleDescription
} from '../translatedLabels';

// Fixed or flexible: outlined alike, neither being a state to notice; the
// border of a flexible one is dashed, as its start is not set.
const TypeChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { fixed } = row as unknown as Downtime;

  return (
    <span
      className={`inline-flex h-6 items-center rounded-sm border border-divider px-2 text-xs font-medium text-text-primary ${
        fixed ? '' : 'border-dashed'
      }`}
      data-fixed={fixed}
      title={t(fixed ? labelFixedDescription : labelFlexibleDescription)}
    >
      {t(fixed ? labelFixed : labelFlexible)}
    </span>
  );
};

export default TypeChip;
