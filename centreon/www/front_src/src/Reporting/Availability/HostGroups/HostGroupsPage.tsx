import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getHostGroupEndpoint,
  getPickerEndpoint,
  hostGroupsEndpoint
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
import {
  labelGroupAverageOf,
  labelHostGroup,
  labelHostGroupAvailability,
  labelHosts,
  labelSelectAHostGroup
} from '../translatedLabels';

// Reporting > Availability > Host Groups: the availability of the average
// host of a group, and of each of its hosts.
const HostGroupsPage = (): ReactElement => {
  const { t } = useTranslation();
  const { getId, period, setIds } = useReportSearchParams();
  const hostGroupId = getId('hostGroup');
  const endpoint =
    hostGroupId === null ? null : getHostGroupEndpoint(hostGroupId);
  const report = useReport({ endpoint, period });
  const { getLink } = useReportLinks(period);

  return (
    <ReportLayout
      actions={
        endpoint !== null && (
          <ExportButton endpoint={endpoint} period={period} />
        )
      }
      pickers={
        <ResourcePicker
          getEndpoint={getPickerEndpoint(hostGroupsEndpoint)}
          label={labelHostGroup}
          pick={(hostGroup) => setIds({ hostGroup: hostGroup?.id ?? null })}
          queryKey="availability-host-group-picker"
          value={hostGroupId === null ? null : (report.data ?? null)}
        />
      }
      platformTimezone={report.data?.period.timezone}
      title={labelHostGroupAvailability}
    >
      {endpoint === null ? (
        <Message message={t(labelSelectAHostGroup)} />
      ) : (
        <ReportState {...report}>
          {(hostGroup) => (
            <>
              <AvailabilitySummary
                description={
                  <PeriodDescription period={hostGroup.period}>
                    {' · '}
                    {t(labelGroupAverageOf, {
                      count: hostGroup.memberCount ?? 0
                    })}
                  </PeriodDescription>
                }
                statuses={hostGroup.statuses}
                title={hostGroup.name}
                totalAlerts={hostGroup.totalAlerts}
              />
              <DaysChart endpoint={endpoint} period={hostGroup.period} />
              <MembersListing
                endpoint={`${endpoint}/hosts`}
                getLink={(host) =>
                  getLink('availabilityHosts', { host: host.id })
                }
                period={period}
                title={t(labelHosts)}
                type="host"
              />
            </>
          )}
        </ReportState>
      )}
    </ReportLayout>
  );
};

export default HostGroupsPage;
