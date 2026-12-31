import RefreshIcon from '@mui/icons-material/Refresh';
import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import { type ReactElement, useEffect, useRef } from 'react';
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
import { type PanelTab, usePollerOfUrl } from './hooks/usePollerOfUrl';
import { usePollerPerformance } from './hooks/usePollerPerformance';
import Overview from './Overview/Overview';
import GroupPanel from './Panel/GroupPanel';
import PollerPanel from './Panel/PollerPanel';
import { usePanelWidth } from './Panel/usePanelWidth';
import {
  labelPageDescription,
  labelPerformanceLoadFailed,
  labelPollerPerformance
} from './translatedLabels';

const Page = (): ReactElement => {
  const { t } = useTranslation();
  const {
    close,
    destination,
    isFullView,
    openFullView,
    openGroup,
    openPanel,
    pollerId,
    selectTab,
    tab
  } = usePollerOfUrl();
  const { data, hasFailed, isFetching, refetch } = usePollerPerformance();
  const periodState = usePeriod();
  // the panel shows one at a time
  const isEngineShown = pollerId !== null && (isFullView || tab === 'engine');
  const isBrokerShown = pollerId !== null && (isFullView || tab === 'brokers');
  const engine = useEngineStatistics({
    period: periodState.period,
    pollerId: isEngineShown ? pollerId : null
  });
  const broker = useBrokerStatistics(isBrokerShown ? pollerId : null);
  const { isBeside, ref, resize, width } = usePanelWidth();
  const isPanelOpen =
    (pollerId !== null || destination !== null) &&
    !isFullView &&
    !!data &&
    data.pollers.length > 0;
  const shownDetail = useRef({ isFullView, isPanelOpen });

  // what had the focus may be gone with the full view or the panel
  useEffect(() => {
    const { current: before } = shownDetail;
    const isClosed =
      (before.isFullView && !isFullView) ||
      (before.isPanelOpen && !isPanelOpen);
    if (isClosed && document.activeElement === document.body) {
      ref.current?.focus();
    }
    shownDetail.current = { isFullView, isPanelOpen };
  }, [isFullView, isPanelOpen, ref]);

  // the page may have been open for long
  const pickPoller = (id: number, newTab?: PanelTab): void => {
    periodState.moveToNow();
    openPanel(id, newTab);
  };

  const refresh = (): void => {
    refetch();
    if (isBrokerShown) {
      broker.refetch();
    }
    // the new period loads by itself
    if (isEngineShown && !periodState.moveToNow()) {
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

    if (pollerId !== null && isFullView) {
      return (
        <Detail
          broker={broker}
          close={close}
          engine={engine}
          openGroup={openGroup}
          performance={data}
          periodState={periodState}
          pollerId={pollerId}
          selectPoller={openFullView}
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
        <Overview
          openGroup={openGroup}
          performance={data}
          selectedPollerId={pollerId}
          selectPoller={pickPoller}
        />
      </>
    );
  };

  return (
    <div
      className="relative h-full outline-none"
      ref={ref}
      style={{ paddingRight: isPanelOpen && isBeside ? width : 0 }}
      tabIndex={-1}
    >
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
      {isPanelOpen && destination !== null && (
        <GroupPanel
          close={close}
          destination={destination}
          performance={data}
          resize={resize}
          selectPoller={pickPoller}
          width={width}
        />
      )}
      {isPanelOpen && pollerId !== null && (
        <PollerPanel
          broker={broker}
          close={close}
          engine={engine}
          openFullView={openFullView}
          performance={data}
          periodState={periodState}
          pollerId={pollerId}
          resize={resize}
          selectPoller={pickPoller}
          selectTab={selectTab}
          tab={tab}
          width={width}
        />
      )}
    </div>
  );
};

export default Page;
