import { Typography, useTheme } from '@mui/material';

import {
  getStatusColors,
  SeverityCode,
  Timeline,
  useFetchQuery
} from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { uniqBy } from 'ramda';
import type { ComponentProps, ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { statusHistoryDecoder } from '../api/decoders';
import {
  getStatusHistoryEndpoint,
  performanceBaseEndpoint,
  statusHistoryEndpoint
} from '../api/endpoints';
import { errorsShownInPlace, toShownError } from '../api/errors';
import {
  type PerformanceMetric,
  type ServiceStatusHistory,
  type ServiceStatusName,
  toHostLabel
} from '../models';
import {
  labelCritical,
  labelMetaServices,
  labelOk,
  labelRetry,
  labelStatus,
  labelStatusUnavailable,
  labelUnknown,
  labelUnreadableAnswer,
  labelWarning
} from '../translatedLabels';
import type { PlotInsets } from './usePlotInsets';

/** Maps the API statuses to the severity codes whose colours Resource Status uses. */
const severityCodes: Record<ServiceStatusName, SeverityCode> = {
  critical: SeverityCode.High,
  ok: SeverityCode.OK,
  unknown: SeverityCode.Low,
  warning: SeverityCode.Medium
};

const statusLabels: Record<ServiceStatusName, string> = {
  critical: labelCritical,
  ok: labelOk,
  unknown: labelUnknown,
  warning: labelWarning
};

/** Timeline draws its own content: the children its ParentSize type asks for are not needed. */
const StatusTimeline = Timeline as (
  props: Omit<ComponentProps<typeof Timeline>, 'children'>
) => JSX.Element;

/** The margin Timeline (@centreon/ui) keeps on each side of its time axis. */
const timelineMargin = 20;

interface Props {
  end: string;
  /** The metrics of the chart above: one bar per service they belong to. */
  metrics: Array<PerformanceMetric>;
  /** Where the chart above plots its values: the bars are aligned on it. */
  plotInsets?: PlotInsets;
  start: string;
}

/**
 * Under the chart, the hard states of each service of its metrics over the same period, one bar per service, drawn
 * by the Timeline of @centreon/ui, to relate a change of the curves to a change of state. An error is shown in place
 * of the bars, with a "Retry" button, never in a snackbar.
 */
const StatusBars = ({
  start,
  end,
  metrics,
  plotInsets
}: Props): ReactElement | null => {
  const { t } = useTranslation();
  const theme = useTheme();

  const services = uniqBy(
    ({ performanceServiceId }) => performanceServiceId,
    metrics
  );
  const serviceIds = services.map(
    ({ performanceServiceId }) => performanceServiceId
  );

  const { data, error, isFetching, refetch } = useFetchQuery<{
    services: Array<ServiceStatusHistory>;
  }>({
    baseEndpoint: performanceBaseEndpoint,
    decoder: statusHistoryDecoder,
    getEndpoint: () => getStatusHistoryEndpoint({ end, serviceIds, start }),
    getQueryKey: () => [statusHistoryEndpoint, serviceIds, start, end],
    httpCodesBypassErrorSnackbar: errorsShownInPlace,
    queryOptions: {
      enabled: serviceIds.length > 0,
      placeholderData: (previous) => previous,
      suspense: false
    }
  });

  if (serviceIds.length === 0) {
    return null;
  }

  const colorOf = (status: ServiceStatusName): string =>
    getStatusColors({ severityCode: severityCodes[status], theme })
      .backgroundColor;
  const isSeveralHosts = new Set(services.map(({ hostId }) => hostId)).size > 1;

  return (
    <section
      aria-label={t(labelStatus)}
      className="flex shrink-0 flex-col"
      // Timeline keeps margins of its own on both sides of its time axis: the rest aligns it on the chart's
      style={{
        paddingLeft: Math.max(0, (plotInsets?.left ?? 0) - timelineMargin),
        paddingRight: Math.max(0, (plotInsets?.right ?? 0) - timelineMargin)
      }}
    >
      <Typography className="font-medium" variant="body2">
        {t(labelStatus)}
      </Typography>
      {/* hidden while the bars are asked for again */}
      {error && !isFetching && (
        <div className="flex items-center gap-2">
          <Typography color="text.secondary" variant="body2">
            {t(labelStatusUnavailable, {
              // React escapes the text: i18next escaping it too would show entities in the message of the API
              interpolation: { escapeValue: false },
              reason: toShownError(error, t(labelUnreadableAnswer))
            })}
          </Typography>
          <Button
            onClick={(): void => {
              refetch();
            }}
            size="small"
            variant="ghost"
          >
            {t(labelRetry)}
          </Button>
        </div>
      )}
      <div className="flex max-h-[200px] flex-col gap-1 overflow-y-auto">
        {/* the bars of another period would be drawn under this one */}
        {(error ? [] : (data?.services ?? [])).map(
          ({ performanceServiceId, hostName, serviceName, segments }) => {
            const label = isSeveralHosts
              ? `${toHostLabel(hostName, t(labelMetaServices))} · ${serviceName}`
              : serviceName;

            return (
              <div className="flex flex-col pb-4" key={performanceServiceId}>
                <Typography
                  color="text.secondary"
                  noWrap
                  title={`${toHostLabel(hostName, t(labelMetaServices))} · ${serviceName}`}
                  variant="caption"
                >
                  {label}
                </Typography>
                {/* the time axis is drawn below the bar, past the height of the svg */}
                <div className="h-[36px] [&_svg]:overflow-visible">
                  <StatusTimeline
                    data={segments.map(({ start: from, end: to, status }) => ({
                      color: colorOf(status),
                      end: to,
                      start: from
                    }))}
                    endDate={end}
                    startDate={start}
                    // Timeline only passes the colour of the segment hovered: the status is found back from it
                    TooltipContent={({
                      color,
                      duration,
                      start: from,
                      end: to
                    }) => {
                      const status = segments.find(
                        (segment) => colorOf(segment.status) === color
                      )?.status;

                      return (
                        <div className="flex flex-col gap-1">
                          <Typography className="font-medium" variant="body2">
                            {`${label} · ${status ? t(statusLabels[status]) : ''}`}
                          </Typography>
                          <Typography variant="caption">{`${from} – ${to} (${duration})`}</Typography>
                        </div>
                      );
                    }}
                  />
                </div>
              </div>
            );
          }
        )}
      </div>
    </section>
  );
};

export default StatusBars;
