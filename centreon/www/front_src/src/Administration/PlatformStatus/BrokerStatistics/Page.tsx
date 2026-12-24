import RefreshIcon from '@mui/icons-material/Refresh';

import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../components/LoadFailure';
import Message from '../components/Message';
import PollerPicker from '../components/PollerPicker';
import { useSelectedPoller } from '../hooks/useSelectedPoller';
import { labelNoPoller, labelPollersLoadFailed } from '../translatedLabels';
import { brokerStatisticsPollersEndpoint } from './api/endpoints';
import { useBrokerStatistics } from './hooks/useBrokerStatistics';
import Statistics from './Statistics';
import {
  labelBrokerStatistics,
  labelPageDescription,
  labelRefresh
} from './translatedLabels';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const selection = useSelectedPoller(brokerStatisticsPollersEndpoint);
  const statistics = useBrokerStatistics(selection.id);
  const { data } = statistics;
  // the URL only gives the id of the poller: its name comes with the statistics
  const poller =
    selection.poller ??
    (data ? { id: data.pollerId, name: data.pollerName } : null);

  const renderBody = (): ReactElement => {
    if (selection.hasNoPoller) {
      return <Message message={t(labelNoPoller)} />;
    }

    if (selection.id === null && selection.hasFailed) {
      return (
        <LoadFailure
          message={labelPollersLoadFailed}
          retry={selection.refetch}
        />
      );
    }

    return <Statistics {...statistics} />;
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelPageDescription)}
              descriptionPosition="inline"
              title={t(labelBrokerStatistics)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      {/* the brokers are longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="flex min-w-0 flex-col gap-4 pt-4 pb-4 text-text-primary">
          <div className="flex flex-wrap items-center justify-between gap-4">
            <PollerPicker
              endpoint={brokerStatisticsPollersEndpoint}
              select={selection.select}
              value={poller}
            />
            <Button
              disabled={selection.id === null || statistics.isFetching}
              icon={<RefreshIcon />}
              iconVariant="start"
              onClick={statistics.refetch}
              size="small"
              variant="ghost"
            >
              {t(labelRefresh)}
            </Button>
          </div>
          {renderBody()}
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default Page;
