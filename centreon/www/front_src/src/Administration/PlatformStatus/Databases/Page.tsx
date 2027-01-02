import RefreshIcon from '@mui/icons-material/Refresh';
import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../components/LoadFailure';
import { labelRefresh } from '../translatedLabels';
import { useDatabases } from './hooks/useDatabases';
import Status from './Status';
import {
  labelDatabases,
  labelDatabasesDescription,
  labelDatabasesLoadFailed,
  labelRefreshFailed
} from './translatedLabels';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const { data, hasFailed, isFetching, readAt, refetch } = useDatabases();

  const renderBody = (): ReactElement => {
    if (data) {
      return <Status databases={data} readAt={readAt} />;
    }

    return hasFailed && !isFetching ? (
      <LoadFailure message={labelDatabasesLoadFailed} retry={refetch} />
    ) : (
      <LoadingSkeleton className="rounded-lg" height={400} />
    );
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelDatabasesDescription)}
              descriptionPosition="inline"
              title={t(labelDatabases)}
            />
          </PageHeader.Main>
          <PageHeader.Actions>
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
          </PageHeader.Actions>
        </PageHeader>
      </PageLayout.Header>
      {/* longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="@container flex min-w-0 flex-col gap-4 pt-4 pb-4 text-text-primary">
          {hasFailed && data !== undefined && (
            <Alert severity="error" variant="outlined">
              {t(labelRefreshFailed)}
            </Alert>
          )}
          {renderBody()}
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default Page;
