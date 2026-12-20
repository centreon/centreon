import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';
import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { isNil } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { NoResourcesFound } from '../../NoResourcesFound';
import { maxHostGroups } from './api/endpoints';
import { getSquareSize } from './appearanceClasses';
import Cluster from './Cluster';
import { areThresholdsInverted } from './health';
import LoadingSkeleton from './LoadingSkeleton';
import { formatLoadedAt } from './loadedAt';
import type { WidgetProps } from './models';
import { getSelectedHostGroupIds } from './selection';
import {
  labelClusterStatusError,
  labelClusterStatusForbidden,
  labelClusterStatusStale,
  labelClusterStatusUnreachable,
  labelNoHostGroupAvailable,
  labelNoValidHostGroup,
  labelThresholdsInverted,
  labelTooManyHostGroups,
  labelUnavailableHostGroups
} from './translatedLabels';
import { useHostGroupHealth } from './useHostGroupHealth';

// The cause in words when the widget can tell it, the generic text otherwise;
// 0 is a request that never reached Centreon.
const errorLabels: Record<number, string> = {
  0: labelClusterStatusUnreachable,
  403: labelClusterStatusForbidden
};

const getErrorLabel = (statusCode?: number): string =>
  (statusCode === undefined ? undefined : errorLabels[statusCode]) ??
  labelClusterStatusError;

const ClusterStatus = ({
  dashboardId,
  id: widgetId,
  playlistHash,
  panelData,
  panelOptions,
  globalRefreshInterval,
  refreshCount,
  widgetPrefixQuery,
  isInViewport,
  isFromPreview
}: WidgetProps): ReactElement => {
  const { t } = useTranslation();
  const { toDate, toDateTime, toTime } = useLocaleDateTimeFormat();
  const isOnPublicPage = useAtomValue(isOnPublicPageAtom);

  const selectedHostGroupIds = getSelectedHostGroupIds(panelData.resources);
  const hostGroupIds = selectedHostGroupIds.slice(0, maxHostGroups);

  const ignoreHandledProblems = panelOptions.ignoreHandledProblems ?? true;

  const {
    hostGroups: fetchedHostGroups,
    error,
    isLoading,
    lastLoadedAt
  } = useHostGroupHealth({
    dashboardId,
    globalRefreshInterval,
    hostGroupIds,
    ignoreHandledProblems,
    // a regex selection names no host group: nothing to ask for
    isEnabled: (isInViewport ?? true) && hostGroupIds.length > 0,
    isOnPublicPage,
    panelOptions,
    playlistHash,
    refreshCount,
    widgetId,
    widgetPrefixQuery
  });

  const hasError = error !== null;

  if (hostGroupIds.length === 0) {
    return <NoResourcesFound label={labelNoValidHostGroup} />;
  }

  // The public endpoint answers the panel as saved on the server, which its
  // publisher may have changed since this page loaded: show only the groups
  // this widget selects.
  const hostGroups = fetchedHostGroups?.filter(({ id }) =>
    hostGroupIds.includes(id)
  );

  if (isNil(hostGroups) || (hostGroups.length === 0 && hasError)) {
    return hasError ? (
      <NoResourcesFound label={getErrorLabel(error?.statusCode)} />
    ) : (
      <LoadingSkeleton />
    );
  }

  if (hostGroups.length === 0) {
    return isLoading ? (
      <LoadingSkeleton />
    ) : (
      <NoResourcesFound label={labelNoHostGroupAvailable} />
    );
  }

  // How many, never which: their names would tell what the user may not see.
  const unavailableCount =
    isLoading || hasError
      ? 0
      : Math.max(hostGroupIds.length - hostGroups.length, 0);
  const squareSizeClassName = getSquareSize(
    hostGroups.reduce((count, { hosts }) => count + hosts.length, 0)
  );

  return (
    <div className="flex h-full flex-col gap-2 overflow-auto">
      {hasError && lastLoadedAt && (
        <Typography className="text-error-main" role="alert" variant="caption">
          {t(labelClusterStatusStale, {
            // React escapes the text: i18next must not escape the date too
            interpolation: { escapeValue: false },
            time: formatLoadedAt({
              date: lastLoadedAt,
              toDate,
              toDateTime,
              toTime
            })
          })}
        </Typography>
      )}
      <div
        className={`flex flex-col gap-2 ${hasError ? 'opacity-60' : ''}`}
        data-stale={hasError}
      >
        {hostGroups.map((hostGroup) => (
          <Cluster
            criticalThreshold={panelOptions.criticalThreshold}
            degradedThreshold={panelOptions.degradedThreshold}
            hasLinks={!isFromPreview && !isOnPublicPage}
            hostGroup={hostGroup}
            key={hostGroup.id}
            sortBy={panelOptions.sortBy ?? 'severity'}
            squareSizeClassName={squareSizeClassName}
          />
        ))}
      </div>
      {unavailableCount > 0 && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelUnavailableHostGroups, { count: unavailableCount })}
        </Typography>
      )}
      {areThresholdsInverted(panelOptions) && (
        <Typography
          className="text-text-secondary"
          role="status"
          variant="caption"
        >
          {t(labelThresholdsInverted)}
        </Typography>
      )}
      {selectedHostGroupIds.length > maxHostGroups && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelTooManyHostGroups, { count: maxHostGroups })}
        </Typography>
      )}
    </div>
  );
};

export default ClusterStatus;
