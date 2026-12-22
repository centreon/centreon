import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import {
  getHostServicesEndpoint,
  getPeriodParameters,
  getPickerEndpoint,
  getServiceEndpoint,
  hostsEndpoint
} from '../api/endpoints';
import DaysChart from '../Days/DaysChart';
import { useHost } from '../hooks/useHost';
import { useReport } from '../hooks/useReport';
import { useReportLinks } from '../hooks/useReportLinks';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import ExportButton from '../Report/ExportButton';
import Message from '../Report/Message';
import PeriodDescription from '../Report/PeriodDescription';
import ReportLayout from '../Report/ReportLayout';
import ReportState from '../Report/ReportState';
import ResourcePicker from '../Report/ResourcePicker';
import AvailabilitySummary from '../Summary/AvailabilitySummary';
import {
  labelBackToHost,
  labelHost,
  labelSelectAService,
  labelService
} from '../translatedLabels';

// The availability of a service of a host.
const ServicesPage = (): ReactElement => {
  const { t } = useTranslation();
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
  const { getLink } = useReportLinks(period);
  const hostLink = hostId === null ? null : getLink('host', { host: hostId });

  return (
    <ReportLayout
      actions={
        endpoint !== null && (
          <ExportButton endpoint={endpoint} period={period} />
        )
      }
      pickers={
        <>
          <ResourcePicker
            getEndpoint={getPickerEndpoint(hostsEndpoint)}
            id={hostId}
            label={labelHost}
            pick={(picked) =>
              setIds({ host: picked?.id ?? null, service: null })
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
            pick={(service) => setIds({ service: service?.id ?? null })}
            queryKey={`availability-service-picker-${hostId}`}
            resource={report.data}
          />
        </>
      }
      platformTimezone={report.data?.period.timezone}
      type="service"
    >
      {endpoint === null ? (
        <Message message={t(labelSelectAService)} />
      ) : (
        <ReportState {...report}>
          {(service) => (
            <>
              <AvailabilitySummary
                description={
                  <PeriodDescription period={service.period}>
                    {hostLink !== null && (
                      <>
                        {' · '}
                        <Link className="text-primary-main" to={hostLink}>
                          {t(labelBackToHost, {
                            interpolation: { escapeValue: false },
                            name: service.host?.name
                          })}
                        </Link>
                      </>
                    )}
                  </PeriodDescription>
                }
                statuses={service.statuses}
                title={`${service.host?.name ?? ''} / ${service.name}`}
                totalAlerts={service.totalAlerts}
              />
              <DaysChart endpoint={endpoint} period={service.period} />
            </>
          )}
        </ReportState>
      )}
    </ReportLayout>
  );
};

export default ServicesPage;
