import RefreshIcon from '@mui/icons-material/Refresh';

import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import type { useSelectedPoller } from '../hooks/useSelectedPoller';
import type { Poller } from '../models';
import {
  labelNoPoller,
  labelPollersLoadFailed,
  labelRefresh
} from '../translatedLabels';
import LoadFailure from './LoadFailure';
import Message from './Message';
import PollerPicker from './PollerPicker';

interface Props {
  children: ReactNode;
  description: string;
  isFetching: boolean;
  // the name of the poller, which the URL does not give
  loadedPoller: Pick<Poller, 'id' | 'name'> | null;
  // next to the poller
  period?: ReactNode;
  pollersEndpoint: string;
  refresh: () => void;
  selection: ReturnType<typeof useSelectedPoller>;
  title: string;
}

// A page on the status of a poller: which poller, then what is known of it.
const StatusPage = ({
  children,
  description,
  isFetching,
  loadedPoller,
  period,
  pollersEndpoint,
  refresh,
  selection,
  title
}: Props): ReactElement => {
  const { t } = useTranslation();

  const renderBody = (): ReactNode => {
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

    return children;
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(description)}
              descriptionPosition="inline"
              title={t(title)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      {/* what is known of a poller is longer than the page: its body scrolls */}
      <PageLayout.Body className="overflow-y-auto">
        <div className="flex min-w-0 flex-col gap-4 pt-4 pb-4 text-text-primary">
          <div className="flex flex-wrap items-center justify-between gap-4">
            <PollerPicker
              endpoint={pollersEndpoint}
              select={selection.select}
              value={selection.poller ?? loadedPoller}
            />
            {period && <div className="min-w-80 flex-1">{period}</div>}
            <Button
              disabled={selection.id === null || isFetching}
              icon={<RefreshIcon />}
              iconVariant="start"
              onClick={refresh}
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

export default StatusPage;
