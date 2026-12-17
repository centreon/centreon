import {
  type ComponentColumnProps,
  useLocaleDateTimeFormat
} from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { useTranslation } from 'react-i18next';

import type { Downtime } from '../models';
import { labelFlexibleDuration } from '../translatedLabels';

// How long the downtime lasts, humanised. That of a flexible one counts from
// when the resource goes down, which its hint says on hover or keyboard focus.
const Duration = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { toHumanizedDuration } = useLocaleDateTimeFormat();
  const { duration, fixed } = row as unknown as Downtime;

  const humanizedDuration = toHumanizedDuration(duration);

  if (fixed) {
    return <span className="whitespace-nowrap">{humanizedDuration}</span>;
  }

  return (
    <Tooltip
      describeChild
      followCursor={false}
      hasCaret
      label={t(labelFlexibleDuration, { duration: humanizedDuration })}
      position="top"
    >
      <span
        className="cursor-default whitespace-nowrap underline decoration-dotted decoration-text-disabled underline-offset-4"
        // biome-ignore lint/a11y/noNoninteractiveTabindex: the hint shows on focus too
        tabIndex={0}
      >
        {humanizedDuration}
      </span>
    </Tooltip>
  );
};

export default Duration;
