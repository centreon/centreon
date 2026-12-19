import { Typography } from '@mui/material';

import { isOnPublicPageAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { isNil } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { NoResourcesFound } from '../../NoResourcesFound';
import { maxHostGroups } from './api/endpoints';
import { getSquareSize } from './appearanceClasses';
import Cluster from './Cluster';
import LoadingSkeleton from './LoadingSkeleton';
import type { WidgetProps } from './models';
import { getSelectedHostGroupIds } from './selection';
import {
  labelClusterStatusError,
  labelNoHostGroupAvailable,
  labelNotAvailableOnPublicPage,
  labelTooManyHostGroups,
  labelUnavailableHostGroups
} from './translatedLabels';
import { useHostGroupHealth } from './useHostGroupHealth';

const ClusterStatus = ({
  panelData,
  panelOptions,
  globalRefreshInterval,
  refreshCount,
  widgetPrefixQuery,
  isInViewport,
  isFromPreview
}: WidgetProps): ReactElement => {
  const { t } = useTranslation();
  const isOnPublicPage = useAtomValue(isOnPublicPageAtom);

  const selectedHostGroupIds = getSelectedHostGroupIds(panelData.resources);
  const hostGroupIds = selectedHostGroupIds.slice(0, maxHostGroups);

  const ignoreHandledProblems = panelOptions.ignoreHandledProblems ?? true;

  const {
    hostGroups: fetchedHostGroups,
    hasError,
    isLoading
  } = useHostGroupHealth({
    globalRefreshInterval,
    hostGroupIds,
    ignoreHandledProblems,
    isEnabled: !isOnPublicPage && (isInViewport ?? true),
    panelOptions,
    refreshCount,
    widgetPrefixQuery
  });

  if (isOnPublicPage) {
    return <NoResourcesFound label={labelNotAvailableOnPublicPage} />;
  }

  // The data of a previous selection stays until the new one is read.
  const hostGroups = fetchedHostGroups?.filter(({ id }) =>
    hostGroupIds.includes(id)
  );

  if (isNil(hostGroups)) {
    return hasError ? (
      <NoResourcesFound label={labelClusterStatusError} />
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

  // Never which ones: their names would tell what the user may not see.
  const unavailableCount = Math.max(hostGroupIds.length - hostGroups.length, 0);
  const squareSizeClassName = getSquareSize(
    hostGroups.reduce((count, { hosts }) => count + hosts.length, 0)
  );

  return (
    <div className="flex h-full flex-col gap-2 overflow-auto">
      {hasError && (
        <Typography className="text-error-main" role="alert" variant="caption">
          {t(labelClusterStatusError)}
        </Typography>
      )}
      {hostGroups.map((hostGroup) => (
        <Cluster
          criticalThreshold={panelOptions.criticalThreshold}
          degradedThreshold={panelOptions.degradedThreshold}
          hostGroup={hostGroup}
          ignoreHandledProblems={ignoreHandledProblems}
          isFromPreview={isFromPreview}
          key={hostGroup.id}
          sortBy={panelOptions.sortBy ?? 'severity'}
          squareSizeClassName={squareSizeClassName}
        />
      ))}
      {unavailableCount > 0 && (
        <Typography className="text-text-secondary" variant="caption">
          {t(labelUnavailableHostGroups, { count: unavailableCount })}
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
