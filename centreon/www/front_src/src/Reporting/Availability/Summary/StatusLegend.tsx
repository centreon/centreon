import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { AvailabilityStatus } from '../models';
import { statusLabels } from '../statusLabels';
import StatusDot from './StatusDot';

// Names the colours of a chart, with the figure of each status when given.
const StatusLegend = ({
  items
}: {
  items: Array<{ status: AvailabilityStatus; value?: string }>;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <ul className="m-0 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-sm">
      {items.map(({ status, value }) => (
        <li className="flex items-center gap-1.5" key={status}>
          <StatusDot status={status} />
          <span className="text-text-secondary">{t(statusLabels[status])}</span>
          {value}
        </li>
      ))}
    </ul>
  );
};

export default StatusLegend;
