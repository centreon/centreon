import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import {
  Button,
  DataTable,
  PageHeader,
  PageLayout
} from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useConnectedUsers } from './hooks/useConnectedUsers';
import Listing from './Listing/Listing';
import {
  labelConnectedUsersLoadFailed,
  labelPageDescription,
  labelReloadAccessRules,
  labelRetry
} from './translatedLabels';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const { data, hasFailed, isFetching, refetch } = useConnectedUsers();

  const renderBody = (): ReactElement => {
    if (data) {
      return <Listing isFetching={isFetching} users={data.result} />;
    }

    if (!hasFailed) {
      return <LoadingSkeleton />;
    }

    return (
      <Alert
        action={
          <Button
            disabled={isFetching}
            onClick={refetch}
            size="small"
            variant="ghost"
          >
            {t(labelRetry)}
          </Button>
        }
        severity="error"
      >
        {t(labelConnectedUsersLoadFailed)}
      </Alert>
    );
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelPageDescription)}
              descriptionPosition="inline"
              title={t(labelReloadAccessRules)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        <DataTable variant="listing">{renderBody()}</DataTable>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default Page;
