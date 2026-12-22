import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  getPickerEndpoint,
  getServiceGroupEndpoint,
  serviceGroupsEndpoint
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
  labelSelectAServiceGroup,
  labelServiceGroup,
  labelServiceGroupAvailability,
  labelServices
} from '../translatedLabels';

// Reporting > Availability > Service Groups: the availability of the average
// service of a group, and of each of its services.
const ServiceGroupsPage = (): ReactElement => {
  const { t } = useTranslation();
  const { getId, period, setIds } = useReportSearchParams();
  const serviceGroupId = getId('serviceGroup');
  const endpoint =
    serviceGroupId === null ? null : getServiceGroupEndpoint(serviceGroupId);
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
          getEndpoint={getPickerEndpoint(serviceGroupsEndpoint)}
          label={labelServiceGroup}
          pick={(serviceGroup) =>
            setIds({ serviceGroup: serviceGroup?.id ?? null })
          }
          queryKey="availability-service-group-picker"
          value={serviceGroupId === null ? null : (report.data ?? null)}
        />
      }
      platformTimezone={report.data?.period.timezone}
      title={labelServiceGroupAvailability}
    >
      {endpoint === null ? (
        <Message message={t(labelSelectAServiceGroup)} />
      ) : (
        <ReportState {...report}>
          {(serviceGroup) => (
            <>
              <AvailabilitySummary
                description={
                  <PeriodDescription period={serviceGroup.period}>
                    {' · '}
                    {t(labelGroupAverageOf, {
                      count: serviceGroup.memberCount ?? 0
                    })}
                  </PeriodDescription>
                }
                statuses={serviceGroup.statuses}
                title={serviceGroup.name}
                totalAlerts={serviceGroup.totalAlerts}
              />
              <DaysChart endpoint={endpoint} period={serviceGroup.period} />
              <MembersListing
                endpoint={`${endpoint}/services`}
                getLink={(service) =>
                  getLink('availabilityServices', {
                    host: service.host?.id ?? 0,
                    service: service.id
                  })
                }
                period={period}
                title={t(labelServices)}
                type="service"
                withHost
              />
            </>
          )}
        </ReportState>
      )}
    </ReportLayout>
  );
};

export default ServiceGroupsPage;
