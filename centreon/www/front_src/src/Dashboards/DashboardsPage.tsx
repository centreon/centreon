import { Divider, Typography } from '@mui/material';

import { PageLayout } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { DashboardAccessRightsModal } from './components/DashboardLibrary/DashboardAccessRights/DashboardAccessRightsModal';
import { DashboardConfigModal } from './components/DashboardLibrary/DashboardConfig/DashboardConfigModal';
import DeleteDashboardModal from './components/DashboardLibrary/DeleteDashboardModal';
import DuplicateDashboardModal from './components/DashboardLibrary/DuplicateDashboardModal';
import DashboardNavbar from './components/DashboardNavbar/DashboardNavbar';
import DashboardPageLayout from './components/DashboardPageLayout';
import {
  labelDashboards,
  labelDashboardsDescription
} from './translatedLabels';

const DashboardsPage = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <PageLayout className="bg-background-paper">
      <PageLayout.Header>
        <div className="flex items-center justify-between border-divider border-b pb-2">
          <div className="flex min-w-0 items-baseline gap-3">
            <Typography
              aria-label="page header title"
              className="whitespace-nowrap font-bold text-header-page-title text-xl"
              variant="h1"
            >
              {t(labelDashboards)}
            </Typography>
            <Divider
              className="h-4 self-center border-header-page-border"
              orientation="vertical"
            />
            <Typography
              aria-label="page header description"
              className="text-header-page-description text-sm"
              variant="body2"
            >
              {t(labelDashboardsDescription)}
            </Typography>
          </div>
          <DashboardNavbar />
        </div>
      </PageLayout.Header>
      <PageLayout.Body>
        <DashboardPageLayout />
      </PageLayout.Body>
      <DashboardConfigModal />
      <DashboardAccessRightsModal />
      <DeleteDashboardModal />
      <DuplicateDashboardModal />
    </PageLayout>
  );
};

export { DashboardsPage };
