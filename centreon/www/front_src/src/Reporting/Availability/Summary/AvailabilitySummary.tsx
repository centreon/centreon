import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import type { StatusAvailability } from '../models';
import Section from '../Report/Section';
import { labelStatusBreakdown } from '../translatedLabels';
import AvailabilityRing from './AvailabilityRing';
import KeyFigures from './KeyFigures';
import StatusTable from './StatusTable';

interface Props {
  // what the figures are of: a resource, or the average member of a set
  description?: ReactNode;
  statuses: Array<StatusAvailability>;
  title: string;
  totalAlerts: number;
}

// The availability of a resource over the period, its key figures, then the
// detailed ones, those of the legacy pages.
const AvailabilitySummary = ({
  description,
  statuses,
  title,
  totalAlerts
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Section description={description} title={title}>
      <div className="flex flex-wrap items-center gap-8">
        <AvailabilityRing statuses={statuses} />
        <KeyFigures statuses={statuses} totalAlerts={totalAlerts} />
        <div className="min-w-96 flex-2">
          <StatusTable
            caption={t(labelStatusBreakdown)}
            statuses={statuses}
            totalAlerts={totalAlerts}
          />
        </div>
      </div>
    </Section>
  );
};

export default AvailabilitySummary;
