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
      <PageLayout.Header className="p-0!">
        {/* The page title row of the Design System: 48px, then the divider. */}
        <div className="box-border flex min-h-[49px] items-center justify-between border-divider border-b px-4 py-1.5">
          <div className="flex min-w-0 items-center gap-4">
            <Typography
              aria-label="page header title"
              className="whitespace-nowrap font-bold text-[24px] text-header-page-title leading-9"
              variant="h1"
            >
              {t(labelDashboards)}
            </Typography>
            <Divider
              className="h-5 self-center border-header-page-description"
              orientation="vertical"
            />
            <Typography
              aria-label="page header description"
              className="text-header-page-description text-xs"
              variant="body2"
            >
              {t(labelDashboardsDescription)}
            </Typography>
          </div>
          <DashboardNavbar />
        </div>
      </PageLayout.Header>
      <PageLayout.Body className="px-4!">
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
