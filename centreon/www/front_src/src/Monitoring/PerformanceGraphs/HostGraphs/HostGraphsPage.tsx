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
import useHostGraphs from './useHostGraphs';
import useHostGraphsLink from './useHostGraphsLink';

/**
 * Monitoring > Performances > Graphs > every graph of one host: one graph per service, each with its status bar, over
 * a shared period, without the picker since the link has chosen. A graph opens the trends view of its service.
 *
 * The host is named by the link (see parseHostGraphsLink). A host that does not exist, that the user may not see, or
 * that has no metric they may see, answers alike, with no graph and nothing that would tell them apart. A name several
 * hosts the user may see answer to asks for the host id instead, rather than mixing their graphs.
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
  // Said without telling why: a service hidden from the user and one that does not exist are alike.
  const isServiceUnknown =
    link.serviceName !== null && !isLoading && !error && !trendsGraph;

  useEffect(() => {
    if (openingLink.isPeriodIgnored) {
      showWarningMessage(t(labelLinkPeriodIgnored));
    }
  }, []);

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
