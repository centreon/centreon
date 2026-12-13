import {
  type ComponentColumnProps,
  useLocaleDateTimeFormat
} from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import type { Downtime } from '../models';
import { labelFlexibleDuration } from '../translatedLabels';

// How long the downtime lasts, humanised. That of a flexible one counts from
// when the resource goes down, which its hint says.
const Duration = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { toHumanizedDuration } = useLocaleDateTimeFormat();
  const { duration, fixed } = row as unknown as Downtime;

  const humanizedDuration = toHumanizedDuration(duration);

  if (fixed) {
    return <span className="whitespace-nowrap">{humanizedDuration}</span>;
  }

  return (
    <span
      className="cursor-default whitespace-nowrap underline decoration-dotted decoration-text-disabled underline-offset-4"
      title={t(labelFlexibleDuration, { duration: humanizedDuration })}
    >
      {humanizedDuration}
    </span>
  );
};

export default Duration;
