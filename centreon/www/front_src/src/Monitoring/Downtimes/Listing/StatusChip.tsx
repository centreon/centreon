import type { ComponentColumnProps } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';

import { useTranslation } from 'react-i18next';

import type { Downtime, DowntimeStatus } from '../models';
import {
  labelCancelled,
  labelCancelledDescription,
  labelFinished,
  labelFinishedDescription,
  labelInProgress,
  labelInProgressDescription,
  labelScheduled,
  labelScheduledDescription
} from '../translatedLabels';

export const statusLabels: Record<DowntimeStatus, string> = {
  cancelled: labelCancelled,
  finished: labelFinished,
  in_progress: labelInProgress,
  scheduled: labelScheduled
};

const statusDescriptions: Record<DowntimeStatus, string> = {
  cancelled: labelCancelledDescription,
  finished: labelFinishedDescription,
  in_progress: labelInProgressDescription,
  scheduled: labelScheduledDescription
};

// A downtime under way takes the "In downtime" colours of the resources it
// covers; one to come a neutral tint; one over is only outlined.
const statusClassNames: Record<DowntimeStatus, string> = {
  cancelled: 'border border-divider text-text-secondary',
  finished: 'border border-divider text-text-secondary',
  in_progress: 'bg-action-in-downtime-background text-action-in-downtime',
  // The dark theme's light primary is too pale for its text.
  scheduled:
    'bg-primary-light text-primary-main dark:bg-primary-dark dark:text-text-primary'
};

// What the status means shows on hover, or on keyboard focus.
const StatusChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { t } = useTranslation();
  const { status } = row as unknown as Downtime;

  return (
    <Tooltip
      describeChild
      followCursor={false}
      hasCaret
      label={t(statusDescriptions[status])}
      position="top"
    >
      <span
        className={`inline-flex h-6 cursor-default items-center whitespace-nowrap rounded-sm px-2 text-xs font-medium ${statusClassNames[status]}`}
        data-status={status}
        // biome-ignore lint/a11y/noNoninteractiveTabindex: the description shows on focus too
        tabIndex={0}
      >
        {t(statusLabels[status])}
      </span>
    </Tooltip>
  );
};

export default StatusChip;
