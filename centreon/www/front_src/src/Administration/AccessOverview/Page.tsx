import RefreshIcon from '@mui/icons-material/Refresh';
import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { Button, PageHeader, PageLayout } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import Navbar from '../../Configuration/ConfigurationBase/NavBar';
import { useReloadAccessRules } from '../AccessRulesReload/hooks/useReloadAccessRules';
import { getMinutesSinceCalculation } from './access';
import LoadFailure from './components/LoadFailure';
import { useAccessOverview } from './hooks/useAccessOverview';
import Overview from './Overview';
import {
  labelAccessOverview,
  labelAccessOverviewDescription,
  labelAccessOverviewLoadFailed,
  labelAdministratorsPage,
  labelAppliedJustNow,
  labelAppliedMinutesAgo,
  labelApplyNow,
  labelRefresh
} from './translatedLabels';
import { useAccessNavbar } from './useAccessNavbar';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const { isAdmin } = useAtomValue(userAtom);
  const navbar = useAccessNavbar();
  const { data, hasFailed, isFetching, refetch } = useAccessOverview(!!isAdmin);
  const { isReloading, reload } = useReloadAccessRules();

  const renderApplied = (): string => {
    const minutes = data ? getMinutesSinceCalculation(data, data.readAt) : null;

    // late: told among the points to check
    if (minutes === null) {
      return '';
    }

    return minutes === 0
      ? t(labelAppliedJustNow)
      : t(labelAppliedMinutesAgo, { count: minutes });
  };

  const renderBody = (): ReactElement => {
    if (!isAdmin) {
      return (
        <Alert severity="info" variant="outlined">
          {t(labelAdministratorsPage)}
        </Alert>
      );
    }

    return (
      <>
        <div className="flex flex-wrap items-center justify-end gap-3">
          <span className="text-sm text-text-secondary">{renderApplied()}</span>
          <Button
            disabled={isFetching}
            icon={<RefreshIcon />}
            iconVariant="start"
            onClick={refetch}
            size="small"
            variant="ghost"
          >
            {t(labelRefresh)}
          </Button>
          <Button
            disabled={isReloading}
            onClick={() => reload()}
            size="small"
            variant="secondary"
          >
            {t(labelApplyNow)}
          </Button>
        </div>
        {hasFailed && !isFetching && (
          <LoadFailure
            message={labelAccessOverviewLoadFailed}
            retry={refetch}
          />
        )}
        {data && <Overview overview={data} />}
        {!data && !(hasFailed && !isFetching) && (
          <LoadingSkeleton className="rounded-lg" height={400} />
        )}
      </>
    );
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelAccessOverviewDescription)}
              descriptionPosition="inline"
              title={t(labelAccessOverview)}
            />
          </PageHeader.Main>
          <PageHeader.Actions>
            <Navbar navbar={navbar} />
          </PageHeader.Actions>
        </PageHeader>
      </PageLayout.Header>
      {/* longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="@container flex min-w-0 flex-col gap-4 pt-2 pb-4 text-text-primary">
          {renderBody()}
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default Page;
