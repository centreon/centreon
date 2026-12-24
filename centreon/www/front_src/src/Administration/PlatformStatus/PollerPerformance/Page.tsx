import RefreshIcon from '@mui/icons-material/Refresh';
import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useBrokerStatistics } from '../BrokerStatistics/hooks/useBrokerStatistics';
import {
  labelCollectionDisabled,
  labelRefreshFailed
} from '../BrokerStatistics/translatedLabels';
import LoadFailure from '../components/LoadFailure';
import Message from '../components/Message';
import { useEngineStatistics } from '../EngineStatistics/hooks/useEngineStatistics';
import { usePeriod } from '../EngineStatistics/Period/usePeriod';
import { labelNoPoller, labelRefresh } from '../translatedLabels';
import Detail from './Detail/Detail';
import { usePollerOfUrl } from './hooks/usePollerOfUrl';
import { usePollerPerformance } from './hooks/usePollerPerformance';
import Overview from './Overview/Overview';
import {
  labelPageDescription,
  labelPerformanceLoadFailed,
  labelPollerPerformance
} from './translatedLabels';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const { pollerId, selectPoller } = usePollerOfUrl();
  const { data, hasFailed, isFetching, refetch } = usePollerPerformance();
  const periodState = usePeriod();
  const engine = useEngineStatistics({ period: periodState.period, pollerId });
  const broker = useBrokerStatistics(pollerId);

  const refresh = (): void => {
    refetch();
    if (pollerId === null) {
      return;
    }
    broker.refetch();
    // the new period loads by itself
    if (!periodState.moveToNow()) {
      engine.refetch();
    }
  };

  const renderBody = (): ReactElement => {
    if (data === undefined) {
      return hasFailed ? (
        <LoadFailure message={labelPerformanceLoadFailed} retry={refetch} />
      ) : (
        <LoadingSkeleton className="rounded-lg" height={400} />
      );
    }

    if (data.pollers.length === 0) {
      return <Message message={t(labelNoPoller)} />;
    }

    if (pollerId !== null) {
      return (
        <Detail
          broker={broker}
          close={() => selectPoller(null)}
          engine={engine}
          performance={data}
          periodState={periodState}
          pollerId={pollerId}
        />
      );
    }

    const isCollectionMissing =
      !data.isCollectionEnabled && data.pollers.some(({ isLocal }) => !isLocal);

    return (
      <>
        {isCollectionMissing && (
          <Alert severity="info" variant="outlined">
            {t(labelCollectionDisabled)}
          </Alert>
        )}
        <Overview performance={data} selectPoller={selectPoller} />
      </>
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
              title={t(labelPollerPerformance)}
            />
          </PageHeader.Main>
          <PageHeader.Actions>
            <Button
              disabled={isFetching}
              icon={<RefreshIcon />}
              iconVariant="start"
              onClick={refresh}
              size="small"
              variant="ghost"
            >
              {t(labelRefresh)}
            </Button>
          </PageHeader.Actions>
        </PageHeader>
      </PageLayout.Header>
      {/* what is known of the pollers is longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="flex min-w-0 flex-col gap-4 pt-4 pb-4 text-text-primary">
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
