import { Paper } from '@mui/material';

import { PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { type ReactElement, useCallback, useEffect, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import { isTrendsViewAtom, periodAtom } from './atoms';
import PerformanceChart, { type ChartInterval } from './Chart/PerformanceChart';
import { parseDeepLink } from './deepLink';
import PeriodSelector from './PeriodSelector';
import Picker from './Picker/Picker';
import { toCustomPeriod } from './period';
import SavedGraphsMenu from './SavedGraphs/SavedGraphsMenu';
import SelectionTrends from './Trends/SelectionTrends';
import {
  labelPerformanceGraphs,
  labelPerformanceGraphsDescription
} from './translatedLabels';
import useDeepLink from './useDeepLink';
import useOpeningPeriod from './useOpeningPeriod';

/**
 * Monitoring > Performances > Graphs: pick hosts, services then metrics on the left, draw them on one chart on the
 * right, over a period, then save the graph or add it to a dashboard. Both cards fill the viewport so that the picker
 * scrolls inside itself, never the whole page.
 *
 * On mount, applies the deep link of the URL if any and settles the period before anything is drawn, so that the chart
 * never fetches a stale period first.
 */
const PerformanceGraphsPage = (): ReactElement => {
  const { t } = useTranslation();
  const [period, setPeriod] = useAtom(periodAtom);
  const [isTrendsView, setIsTrendsView] = useAtom(isTrendsViewAtom);

  // ReactRouter renders pages with a location made of the pathname alone, so useLocation() has no query string: the
  // deep link is read from window.location, once, on mount.
  const deepLink = useMemo(() => parseDeepLink(window.location.search), []);
  useDeepLink(deepLink);
  const isPeriodResolved = useOpeningPeriod({ range: deepLink.period });

  // isTrendsViewAtom outlives the page: reopening it starts on the chart
  useEffect(() => {
    setIsTrendsView(false);
  }, []);

  const changeInterval = useCallback(
    (interval: ChartInterval): void => setPeriod(toCustomPeriod(interval)),
    [setPeriod]
  );

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelPerformanceGraphsDescription)}
              descriptionPosition="inline"
              title={t(labelPerformanceGraphs)}
            />
          </PageHeader.Main>
          <PageHeader.Actions>
            <SavedGraphsMenu />
          </PageHeader.Actions>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        <div className="grid h-full min-h-[600px] grid-cols-[260px_minmax(0,1fr)] gap-4 pt-4">
          <Paper className="flex min-h-0 flex-col p-3" variant="outlined">
            <Picker />
          </Paper>
          <Paper
            className="flex min-h-0 min-w-0 flex-col gap-4 p-4"
            variant="outlined"
          >
            {isPeriodResolved && isTrendsView && <SelectionTrends />}
            {isPeriodResolved && !isTrendsView && period && (
              <>
                <PeriodSelector period={period} />
                <div className="min-h-0 flex-1">
                  <PerformanceChart
                    end={period.end}
                    onIntervalChange={changeInterval}
                    start={period.start}
                  />
                </div>
              </>
            )}
          </Paper>
        </div>
      </PageLayout.Body>
    </PageLayout>
  );
};

export default PerformanceGraphsPage;
