import { Typography } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import type { StatusAvailability } from '../models';
import { labelStatusBreakdown } from '../translatedLabels';
import StatusDonut from './StatusDonut';
import StatusTable from './StatusTable';

interface Props {
  // what the figures are of: a resource, or the average member of a set
  description?: ReactNode;
  statuses: Array<StatusAvailability>;
  title: string;
  totalAlerts: number;
}

// The time a resource spent in each status over the period: a donut, and
// the figures of the legacy pages.
const AvailabilitySummary = ({
  description,
  statuses,
  title,
  totalAlerts
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <section
      aria-label={title}
      className="flex flex-col gap-3 rounded-sm border border-solid border-divider bg-background-paper p-4"
    >
      <div>
        <Typography component="h2" variant="h6">
          {title}
        </Typography>
        {description}
      </div>
      <div className="flex flex-wrap items-center gap-8">
        <StatusDonut statuses={statuses} title={t(labelStatusBreakdown)} />
        <div className="min-w-96 flex-1">
          <StatusTable
            caption={t(labelStatusBreakdown)}
            statuses={statuses}
            totalAlerts={totalAlerts}
          />
        </div>
      </div>
    </section>
  );
};

export default AvailabilitySummary;
