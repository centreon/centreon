// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useTheme } from '@mui/material';

import { DataTable } from '@centreon/ui/components';

import { useAtomValue } from 'jotai';
import { equals, isNil } from 'ramda';
import { ReactElement, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { generatePath, useNavigate } from 'react-router';

import routeMap from '../../../../reactRoutes/routeMap';
import { Dashboard } from '../../../api/models';
import { DashboardLayout } from '../../../models';
import {
  labelCreateADashboard,
  labelWelcomeToDashboardInterface
} from '../../../translatedLabels';
import DashboardCardActions from '../DashboardCardActions/DashboardCardActions';
import { useDashboardConfig } from '../DashboardConfig/useDashboardConfig';
import { DashboardListing } from '../DashboardListing';
import { onlyFavoriteDashboardsAtom } from '../DashboardListing/Actions/favoriteFilter/atoms';
import { searchAtom, viewModeAtom } from '../DashboardListing/atom';
import { ViewMode } from '../DashboardListing/models';
import { useDashboardUserPermissions } from '../DashboardUserPermissions/useDashboardUserPermissions';
import { DashboardsOverviewSkeleton } from './DashboardsOverviewSkeleton';
import { getFallbackThumbnail } from './fallbackThumbnail';
import { libraryClassName } from './libraryClassName';
import { useDashboardsOverview } from './useDashboardsOverview';

const DashboardsOverview = (): ReactElement => {
  const theme = useTheme();
  const { t } = useTranslation();
  // A thumbnail keeps its URL when it is captured again: this has the browser
  // load it anew each time the library is opened, but not on every render.
  const [openedAt] = useState(() => Date.now());

  const viewMode = useAtomValue(viewModeAtom);
  const search = useAtomValue(searchAtom);
  const onlyFavoriteDashboards = useAtomValue(onlyFavoriteDashboardsAtom);

  const { isEmptyList, dashboards, data, isLoading, refetch } =
    useDashboardsOverview();
  const { createDashboard } = useDashboardConfig();
  const { hasEditPermission, canCreateOrManageDashboards } =
    useDashboardUserPermissions();

  const navigate = useNavigate();

  const navigateToDashboard = (dashboard: Dashboard) => (): void =>
    navigate(
      generatePath(routeMap.dashboard, {
        dashboardId: dashboard.id,
        layout: DashboardLayout.Library
      })
    );

  const isCardsView = useMemo(
    () => equals(viewMode, ViewMode.Cards),
    [viewMode]
  );

  const emptyStateLabels = {
    actions: {
      create: t(labelCreateADashboard)
    },
    title: t(labelWelcomeToDashboardInterface)
  };

  const getThumbnail = ({ id, thumbnail }: Dashboard): string =>
    thumbnail
      ? `img/media/${thumbnail.directory}/${thumbnail.name}?${openedAt}`
      : getFallbackThumbnail({ id, themeMode: theme.palette.mode });

  if (isCardsView && isLoading && isNil(data)) {
    return <DashboardsOverviewSkeleton />;
  }

  const GridTable = (
    <div>
      <DataTable isEmpty={isEmptyList} variant="grid">
        {dashboards.map((dashboard) => (
          <DataTable.Item
            Actions={
              <DashboardCardActions
                canEdit={hasEditPermission(dashboard)}
                dashboard={dashboard}
                isFetchingListing={isLoading}
                refetch={refetch}
              />
            }
            description={dashboard.description ?? undefined}
            hasActions
            hasCardAction
            key={dashboard.id}
            onClick={navigateToDashboard(dashboard)}
            thumbnail={getThumbnail(dashboard)}
            title={dashboard.name}
          />
        ))}
      </DataTable>
    </div>
  );

  const isEmptyListing = isEmptyList && !search && !isLoading;

  if (isEmptyListing && !onlyFavoriteDashboards) {
    return (
      <DataTable isEmpty={isEmptyList} variant="grid">
        <DataTable.EmptyState
          aria-label="create"
          buttonCreateTestId="create-dashboard"
          canCreate={canCreateOrManageDashboards}
          labels={emptyStateLabels}
          onCreate={createDashboard}
        />
      </DataTable>
    );
  }

  return (
    <div className={libraryClassName}>
      <DashboardListing
        customListingComponent={GridTable}
        data={data}
        displayCustomListing={isCardsView}
        loading={isLoading}
        openConfig={createDashboard}
      />
    </div>
  );
};

export { DashboardsOverview };
