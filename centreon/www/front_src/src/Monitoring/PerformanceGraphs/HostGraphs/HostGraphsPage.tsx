import { Alert, AlertTitle, Paper } from '@mui/material';

import { useSnackbar } from '@centreon/ui';
import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtom, useAtomValue } from 'jotai';
import { uniq } from 'ramda';
import { type ReactElement, useCallback, useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { hostGraphsShowThresholdsAtom, periodAtom } from '../atoms';
import ThresholdsSwitch from '../Chart/ThresholdsSwitch';
import { defaultDisplay } from '../Display/models';
import { parseHostGraphsLink } from '../deepLink';
import { toHostLabel } from '../models';
import TrendsView from '../Trends/TrendsView';
import {
  labelHostGraphs,
  labelHostGraphsDescription,
  labelHostGraphsTitle,
  labelHostGraphsUnavailable,
  labelHostNotFound,
  labelHostNotFoundDescription,
  labelLinkGraphNotFound,
  labelLinkPeriodIgnored,
  labelMetaServices,
  labelNoHostInLink,
  labelNoHostInLinkDescription,
  labelRetry,
  labelSeveralHostsMatch,
  labelSeveralHostsMatchDescription
} from '../translatedLabels';
import useOpeningPeriod from '../useOpeningPeriod';
import HostGraphsLoading from './HostGraphsLoading';
import HostGraphsMessage from './HostGraphsMessage';
import HostGraphsView from './HostGraphsView';
import { findGraph, type HostGraph } from './models';
import useCutNotice from './useCutNotice';
import useHostGraphs from './useHostGraphs';
import useHostGraphsLink from './useHostGraphsLink';

/**
 * Every graph of the host a link names, over one period. A host unknown, hidden or without visible metrics answers
 * alike so that none can be told apart; a name several hosts answer to asks for the id rather than mix their graphs.
 */
const HostGraphsPage = (): ReactElement => {
  const { t } = useTranslation();
  const { showWarningMessage } = useSnackbar();
  // the period of the link is read once, when the page opens: the link then follows the page, see useHostGraphsLink
  const openingLink = useMemo(
    () => parseHostGraphsLink(window.location.search),
    []
  );
  const isPeriodSettled = useOpeningPeriod({
    periodId: openingLink.periodId,
    range: openingLink.range
  });
  const period = useAtomValue(periodAtom);
  const { link, openTrends, closeTrends, forgetService } = useHostGraphsLink({
    period: isPeriodSettled ? period : null
  });
  const { graphs, error, isLoading, retry, total } = useHostGraphs(link.host);
  const [showThresholds, setShowThresholds] = useAtom(
    hostGraphsShowThresholdsAtom
  );

  const display = useMemo(
    () => ({ ...defaultDisplay, showThresholds }),
    [showThresholds]
  );
  // only from what the API returned: a link to a host the user may not see shows nothing of it
  const hostLabel = graphs[0]
    ? toHostLabel(graphs[0].hostName, t(labelMetaServices))
    : undefined;
  const isAmbiguous = uniq(graphs.map(({ hostId }) => hostId)).length > 1;
  const trendsGraph = findGraph({ graphs, serviceName: link.serviceName });
  const trendsNotice = useCutNotice(trendsGraph);
  // one warning covers a hidden service and a missing one, so as not to tell them apart
  const isServiceUnknown =
    link.serviceName !== null && !isLoading && !error && !trendsGraph;

  useEffect(() => {
    if (openingLink.isPeriodIgnored) {
      showWarningMessage(t(labelLinkPeriodIgnored));
    }
  }, []);

  // only as the service turns out unknown, to warn once: forgetService then clears it
  useEffect(() => {
    if (isServiceUnknown && graphs.length > 0 && !isAmbiguous) {
      showWarningMessage(t(labelLinkGraphNotFound));
      forgetService();
    }
  }, [isServiceUnknown]);
  const openGraphTrends = useCallback(
    ({ serviceName }: HostGraph): void => openTrends(serviceName),
    [openTrends]
  );

  const renderContent = (): ReactElement => {
    if (!link.host) {
      return (
        <HostGraphsMessage
          description={t(labelNoHostInLinkDescription)}
          title={t(labelNoHostInLink)}
        />
      );
    }
    if (error) {
      return (
        <Alert
          action={
            <Button onClick={retry} size="small" variant="ghost">
              {t(labelRetry)}
            </Button>
          }
          severity="error"
        >
          <AlertTitle>{t(labelHostGraphsUnavailable)}</AlertTitle>
          {error}
        </Alert>
      );
    }
    if (isLoading || !isPeriodSettled || !period) {
      return <HostGraphsLoading />;
    }
    if (graphs.length === 0) {
      return (
        <HostGraphsMessage
          description={t(labelHostNotFoundDescription)}
          title={t(labelHostNotFound)}
        />
      );
    }
    if (isAmbiguous) {
      return (
        <HostGraphsMessage
          description={t(labelSeveralHostsMatchDescription)}
          title={t(labelSeveralHostsMatch)}
        />
      );
    }

    return (
      <>
        {trendsGraph && (
          <TrendsView
            actions={
              <ThresholdsSwitch
                checked={showThresholds}
                onChange={setShowThresholds}
              />
            }
            display={display}
            isPageSelection={false}
            key={trendsGraph.performanceServiceId}
            metrics={trendsGraph.metrics}
            notice={trendsNotice}
            onBack={closeTrends}
            title={`${hostLabel} · ${trendsGraph.serviceName}`}
          />
        )}
        <HostGraphsView
          display={display}
          graphs={graphs}
          hidden={Boolean(trendsGraph)}
          metricTotal={total}
          onOpenTrends={openGraphTrends}
          period={period}
        />
      </>
    );
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelHostGraphsDescription)}
              descriptionPosition="inline"
              title={
                hostLabel && !isAmbiguous
                  ? t(labelHostGraphsTitle, {
                      host: hostLabel,
                      interpolation: { escapeValue: false }
                    })
                  : t(labelHostGraphs)
              }
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        <div className="flex h-full min-h-0 flex-col pt-4">
          <Paper
            className="flex min-h-0 min-w-0 flex-1 flex-col gap-4 p-4"
            variant="outlined"
          >
            {renderContent()}
          </Paper>
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default HostGraphsPage;
