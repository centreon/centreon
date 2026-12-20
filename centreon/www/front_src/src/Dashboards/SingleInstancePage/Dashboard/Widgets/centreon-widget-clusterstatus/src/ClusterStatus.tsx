import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';
import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { isNil, symmetricDifference } from 'ramda';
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
  labelClusterStatusPublisherForbidden,
  labelClusterStatusStale,
  labelClusterStatusUnreachable,
  labelDashboardChanged,
  labelNoHostGroupAvailable,
  labelNoValidHostGroup,
  labelThresholdsInverted,
  labelTooManyHostGroups,
  labelUnavailableHostGroups,
  labelUpdatedAt
} from './translatedLabels';
import { useHostGroupHealth } from './useHostGroupHealth';
import { useIsOverdue } from './useIsOverdue';
import { useNow } from './useNow';

// The cause in words when the widget can tell it, the generic text otherwise.
// 0 is a request that never reached Centreon, or whose answer could not be
// read. On a public page the viewer is anonymous: a 403 is the publisher's.
const errorLabels: Record<number, string> = {
  0: labelClusterStatusUnreachable,
  403: labelClusterStatusForbidden
};

const publicErrorLabels: Record<number, string> = {
  ...errorLabels,
  403: labelClusterStatusPublisherForbidden
};

const getErrorLabel = ({
  isOnPublicPage,
  statusCode
}: {
  isOnPublicPage: boolean;
  statusCode?: number;
}): string =>
  (statusCode === undefined
    ? undefined
    : (isOnPublicPage ? publicErrorLabels : errorLabels)[statusCode]) ??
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
    lastLoadedAt,
    refreshInterval
  } = useHostGroupHealth({
    dashboardId,
    globalRefreshInterval,
    hostGroupIds,
    ignoreHandledProblems,
    // no host group id (a regex selection names none): nothing to ask for
    isEnabled: (isInViewport ?? true) && hostGroupIds.length > 0,
    isOnPublicPage,
    panelOptions,
    playlistHash,
    refreshCount,
    widgetId,
    widgetPrefixQuery
  });

  const hasError = error !== null;
  // A failed refresh, or one that has not answered for two intervals: the
  // data shown may be out of date.
  const isOverdue = useIsOverdue({
    loadedAt: lastLoadedAt?.getTime(),
    refreshInterval
  });
  const isStale = hasError || isOverdue;
  // Renewed every minute, so that a load of yesterday is told with its date.
  const now = useNow();

  if (hostGroupIds.length === 0) {
    return <NoResourcesFound label={labelNoValidHostGroup} />;
  }

  // The public endpoint answers the panel as saved on the server, which its
  // publisher may have changed since this page loaded: show only the groups
  // this widget selects.
  const hostGroups = fetchedHostGroups?.filter(({ id }) =>
    hostGroupIds.includes(id)
  );
  // There, groups answered other than those selected here mean the dashboard
  // changed: neither missing nor hidden, it is to be reloaded.
  const hasDashboardChanged =
    isOnPublicPage &&
    Boolean(playlistHash) &&
    !isNil(fetchedHostGroups) &&
    symmetricDifference(
      fetchedHostGroups.map(({ id }) => id),
      hostGroupIds
    ).length > 0;

  if (isNil(hostGroups) || (hostGroups.length === 0 && hasError)) {
    return hasError ? (
      <NoResourcesFound
        label={getErrorLabel({ isOnPublicPage, statusCode: error?.statusCode })}
      />
    ) : (
      <LoadingSkeleton />
    );
  }

  if (hostGroups.length === 0) {
    return isLoading ? (
      <LoadingSkeleton />
    ) : (
      <NoResourcesFound
        label={
          hasDashboardChanged
            ? labelDashboardChanged
            : labelNoHostGroupAvailable
        }
      />
    );
  }

  // How many, never which: their names would tell what the user may not see.
  const unavailableCount =
    isLoading || isStale || hasDashboardChanged
      ? 0
      : Math.max(hostGroupIds.length - hostGroups.length, 0);
  const squareSizeClassName = getSquareSize(
    hostGroups.reduce((count, { hosts }) => count + hosts.length, 0)
  );

  const loadedAt =
    lastLoadedAt &&
    formatLoadedAt({
      date: lastLoadedAt,
      // never before the load, which may be newer than the last tick
      now: new Date(Math.max(now, lastLoadedAt.getTime())),
      toDate,
      toDateTime,
      toTime
    });

  return (
    <div className="flex h-full flex-col gap-2 overflow-auto">
      {isStale && loadedAt && (
        <Typography className="text-error-main" role="alert" variant="caption">
          {t(labelClusterStatusStale, {
            // React escapes the text: i18next must not escape the date too
            interpolation: { escapeValue: false },
            time: loadedAt
          })}
          {hasError &&
            ` ${t(getErrorLabel({ isOnPublicPage, statusCode: error?.statusCode }))}`}
        </Typography>
      )}
      <div
        className={`flex flex-col gap-2 ${isStale ? 'opacity-60' : ''}`}
        data-stale={isStale}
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
      {hasDashboardChanged && !isLoading && !isStale && (
        <Typography
          className="text-text-secondary"
          role="status"
          variant="caption"
        >
          {t(labelDashboardChanged)}
        </Typography>
      )}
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
      {loadedAt && (
        <Typography
          className="text-text-secondary"
          data-testid="cluster-status-updated-at"
          variant="caption"
        >
          {t(labelUpdatedAt, {
            interpolation: { escapeValue: false },
            time: loadedAt
          })}
        </Typography>
      )}
    </div>
  );
};

export default ClusterStatus;
