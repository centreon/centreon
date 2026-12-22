import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getHostEndpoint,
  getHostServicesEndpoint,
  getPickerEndpoint,
  hostsEndpoint
} from '../api/endpoints';
import DaysChart from '../Days/DaysChart';
import { useReport } from '../hooks/useReport';
import { useReportLinks } from '../hooks/useReportLinks';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import MembersListing from '../Members/MembersListing';
import ExportButton from '../Report/ExportButton';
import Message from '../Report/Message';
import PeriodDescription from '../Report/PeriodDescription';
import ReportLayout from '../Report/ReportLayout';
import ReportState from '../Report/ReportState';
import ResourcePicker from '../Report/ResourcePicker';
import AvailabilitySummary from '../Summary/AvailabilitySummary';
import AverageMember from '../Summary/AverageMember';
import {
  labelAverageService,
  labelAverageServiceOf,
  labelHost,
  labelHostAvailability,
  labelSelectAHost,
  labelServices
} from '../translatedLabels';

// Reporting > Availability > Hosts: the availability of a host, and of each
// of its services.
const HostsPage = (): ReactElement => {
  const { t } = useTranslation();
  const { getId, period, setIds } = useReportSearchParams();
  const hostId = getId('host');
  const report = useReport({
    endpoint: hostId === null ? null : getHostEndpoint(hostId),
    period
  });
  const { getLink } = useReportLinks(period);

  return (
    <ReportLayout
      actions={
        hostId !== null && (
          <ExportButton endpoint={getHostEndpoint(hostId)} period={period} />
        )
      }
      pickers={
        <ResourcePicker
          getEndpoint={getPickerEndpoint(hostsEndpoint)}
          label={labelHost}
          pick={(host) => setIds({ host: host?.id ?? null })}
          queryKey="availability-host-picker"
          value={hostId === null ? null : (report.data ?? null)}
        />
      }
      platformTimezone={report.data?.period.timezone}
      title={labelHostAvailability}
    >
      {hostId === null ? (
        <Message message={t(labelSelectAHost)} />
      ) : (
        <ReportState {...report}>
          {(host) => (
            <>
              <AvailabilitySummary
                description={<PeriodDescription period={host.period} />}
                statuses={host.statuses}
                title={host.name}
                totalAlerts={host.totalAlerts}
              />
              <DaysChart
                endpoint={getHostEndpoint(host.id)}
                period={host.period}
              />
              {host.services && (
                <AverageMember
                  description={t(labelAverageServiceOf, {
                    count: host.services.count
                  })}
                  members={host.services}
                  title={t(labelAverageService)}
                />
              )}
              <MembersListing
                endpoint={getHostServicesEndpoint(host.id)}
                getLink={(service) =>
                  getLink('availabilityServices', {
                    host: host.id,
                    service: service.id
                  })
                }
                period={period}
                title={t(labelServices)}
                type="service"
              />
            </>
          )}
        </ReportState>
      )}
    </ReportLayout>
  );
};

export default HostsPage;
