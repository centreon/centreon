import type { ComponentColumnProps } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { useTranslation } from 'react-i18next';

import type { Downtime } from '../models';
import {
  labelFixed,
  labelFixedDescription,
  labelFlexible,
  labelFlexibleDescription
} from '../translatedLabels';

// Fixed or flexible: outlined alike, neither being a state to notice; the
// border of a flexible one is dashed, as its start is not set. What each means
// shows on hover, or on keyboard focus.
const TypeChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { fixed } = row as unknown as Downtime;

  return (
    <Tooltip
      describeChild
      followCursor={false}
      hasCaret
      label={t(fixed ? labelFixedDescription : labelFlexibleDescription)}
      position="top"
    >
      <span
        className={`inline-flex h-6 cursor-default items-center rounded-sm border border-divider px-2 text-xs font-medium text-text-primary ${
          fixed ? '' : 'border-dashed'
        }`}
        data-fixed={fixed}
        // biome-ignore lint/a11y/noNoninteractiveTabindex: the description shows on focus too
        tabIndex={0}
      >
        {t(fixed ? labelFixed : labelFlexible)}
      </span>
    </Tooltip>
  );
};

export default TypeChip;
