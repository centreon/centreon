import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router';

import {
  getHostServicesEndpoint,
  getPeriodParameters,
  getPickerEndpoint,
  getServiceEndpoint,
  hostsEndpoint
} from '../api/endpoints';
import DaysStrip from '../Days/DaysStrip';
import { useReport } from '../hooks/useReport';
import { useReportLinks } from '../hooks/useReportLinks';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { NamedResource } from '../models';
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
  labelService,
  labelServiceAvailability
} from '../translatedLabels';

// Reporting > Availability > Services: the availability of a service of a
// host, reached from the report of the host.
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
  // the host picked, shown until a service report names it
  const [pickedHost, setPickedHost] = useState<NamedResource | null>(null);
  const shownHost =
    report.data?.host ??
    (pickedHost !== null && pickedHost.id === hostId ? pickedHost : null);
  const { getLink } = useReportLinks(period);
  const hostLink =
    hostId === null ? null : getLink('availabilityHosts', { host: hostId });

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
            label={labelHost}
            pick={(host) => {
              setPickedHost(host);
              setIds({ host: host?.id ?? null, service: null });
            }}
            queryKey="availability-host-picker"
            value={hostId === null ? null : shownHost}
          />
          <ResourcePicker
            disabled={hostId === null}
            getEndpoint={getPickerEndpoint(
              hostId === null ? hostsEndpoint : getHostServicesEndpoint(hostId),
              getPeriodParameters(period)
            )}
            label={labelService}
            pick={(service) => setIds({ service: service?.id ?? null })}
            queryKey={`availability-service-picker-${hostId}`}
            value={serviceId === null ? null : (report.data ?? null)}
          />
        </>
      }
      platformTimezone={report.data?.period.timezone}
      title={labelServiceAvailability}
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
                          {t(labelBackToHost)} {service.host?.name}
                        </Link>
                      </>
                    )}
                  </PeriodDescription>
                }
                statuses={service.statuses}
                title={`${service.host?.name ?? ''} / ${service.name}`}
                totalAlerts={service.totalAlerts}
              />
              {endpoint !== null && (
                <DaysStrip endpoint={endpoint} period={period} />
              )}
            </>
          )}
        </ReportState>
      )}
    </ReportLayout>
  );
};

export default ServicesPage;
