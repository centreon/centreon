import { PageHeader, PageLayout } from '@centreon/ui/components';

import { type ReactElement, type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';

import DaysChart from '../Days/DaysChart';
import type { ReportQuery } from '../hooks/useReport';
import type { PeriodQuery, Report, ReportType } from '../models';
import PeriodSelector from '../Period/PeriodSelector';
import { selectionLabels } from '../reportTypes';
import AvailabilitySummary from '../Summary/AvailabilitySummary';
import { labelAvailability } from '../translatedLabels';
import BackButton from './BackButton';
import ExportButton from './ExportButton';
import Message from './Message';
import PeriodDescription from './PeriodDescription';
import ReportState from './ReportState';
import ReportTypeSelector from './ReportTypeSelector';

interface Props {
  // what follows the summary and the days
  children?: (report: Report) => ReactNode;
  // completes the description of the period
  details?: (report: Report) => ReactNode;
  // null until a resource is picked
  endpoint: string | null;
  period: PeriodQuery;
  pickers: ReactNode;
  report: ReportQuery;
  type: ReportType;
}

// Reporting > Availability: what to report on and over which period, then the
// report.
const ReportLayout = ({
  children,
  details,
  endpoint,
  period,
  pickers,
  report,
  type
}: Props): ReactElement => {
  const { t } = useTranslation();
  // the time zone the platform counts days in, the same for every report: kept
  // while the next one loads
  const platformTimezone = report.data?.period.timezone;
  const [knownTimezone, setKnownTimezone] = useState(platformTimezone);
  if (platformTimezone !== undefined && platformTimezone !== knownTimezone) {
    setKnownTimezone(platformTimezone);
  }

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title title={t(labelAvailability)} />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      {/* a report is longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="flex min-w-0 flex-col gap-4 pt-4 pb-4">
          <BackButton type={type} />
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="flex flex-wrap items-end gap-4">
              <ReportTypeSelector type={type} />
              {pickers}
              <PeriodSelector platformTimezone={knownTimezone} />
            </div>
            {endpoint !== null && (
              <ExportButton endpoint={endpoint} period={period} />
            )}
          </div>
          {endpoint === null ? (
            <Message message={t(selectionLabels[type])} />
          ) : (
            <ReportState {...report}>
              {(data) => (
                <>
                  <AvailabilitySummary
                    description={
                      <PeriodDescription period={data.period}>
                        {details?.(data)}
                      </PeriodDescription>
                    }
                    statuses={data.statuses}
                    title={
                      data.host ? `${data.host.name} / ${data.name}` : data.name
                    }
                    totalAlerts={data.totalAlerts}
                  />
                  <DaysChart endpoint={endpoint} period={data.period} />
                  {children?.(data)}
                </>
              )}
            </ReportState>
          )}
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default ReportLayout;
