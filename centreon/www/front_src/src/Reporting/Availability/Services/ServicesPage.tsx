import type { ReactElement } from 'react';

import {
  getHostServicesEndpoint,
  getPeriodParameters,
  getPickerEndpoint,
  getServiceEndpoint,
  hostsEndpoint
} from '../api/endpoints';
import { useHost } from '../hooks/useHost';
import { useReport } from '../hooks/useReport';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import ReportLayout from '../Report/ReportLayout';
import ResourcePicker from '../Report/ResourcePicker';
import { labelHost, labelService } from '../translatedLabels';

// The availability of a service of a host.
const ServicesPage = (): ReactElement => {
  const { getId, period, setIds } = useReportSearchParams();
  const hostId = getId('host');
  const serviceId = getId('service');
  const endpoint =
    hostId === null || serviceId === null
      ? null
      : getServiceEndpoint({ hostId, serviceId });
  const report = useReport({ endpoint, period });
  // the report of the service names its host; without one, the host does
  const host = useHost({
    hostId: serviceId === null || report.hasFailed ? hostId : null,
    period
  });

  return (
    <ReportLayout
      endpoint={endpoint}
      period={period}
      pickers={
        <>
          <ResourcePicker
            getEndpoint={getPickerEndpoint(hostsEndpoint)}
            id={hostId}
            label={labelHost}
            pick={(picked) =>
              setIds({
                host: picked?.id ?? null,
                hostGroup: null,
                service: null,
                serviceGroup: null
              })
            }
            queryKey="availability-host-picker"
            resource={report.data?.host ?? host}
          />
          <ResourcePicker
            disabled={hostId === null}
            getEndpoint={getPickerEndpoint(
              hostId === null ? hostsEndpoint : getHostServicesEndpoint(hostId),
              getPeriodParameters(period)
            )}
            id={serviceId}
            label={labelService}
            pick={(service) =>
              // may lie out of the service group the previous one was opened from
              setIds({ service: service?.id ?? null, serviceGroup: null })
            }
            queryKey={`availability-service-picker-${hostId}`}
            resource={report.data}
          />
        </>
      }
      report={report}
      type="service"
    />
  );
};

export default ServicesPage;
