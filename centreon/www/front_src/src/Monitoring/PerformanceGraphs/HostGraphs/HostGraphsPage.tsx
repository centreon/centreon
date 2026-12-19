import { Alert, AlertTitle, Paper } from '@mui/material';

import { Button, PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtom, useAtomValue } from 'jotai';
import { type ReactElement, useCallback, useMemo } from 'react';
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
  labelMetaServices,
  labelNoHostInLink,
  labelNoHostInLinkDescription,
  labelRetry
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
 * that has no metric they may see, answers alike, with no graph and nothing that would tell them apart.
 */
const HostGraphsPage = (): ReactElement => {
  const { t } = useTranslation();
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
  const { link, openTrends, closeTrends } = useHostGraphsLink({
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
  const trendsGraph = findGraph({ graphs, serviceName: link.serviceName });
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
            metrics={trendsGraph.metrics}
            onBack={closeTrends}
            title={`${hostLabel} · ${trendsGraph.serviceName}`}
          />
        )}
        <HostGraphsView
          display={display}
          graphs={graphs}
          hidden={Boolean(trendsGraph)}
          hostLabel={hostLabel ?? ''}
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
                hostLabel
                  ? t(labelHostGraphsTitle, { host: hostLabel })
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
