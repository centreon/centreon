import { Paper } from '@mui/material';

import { PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { isTrendsViewAtom, periodAtom } from './atoms';
import PerformanceChart, { type ChartInterval } from './Chart/PerformanceChart';
import { parseDeepLink } from './deepLink';
import PeriodSelector from './PeriodSelector';
import Picker from './Picker/Picker';
import { resolveRelativePeriod, toCustomPeriod } from './period';
import SavedGraphsMenu from './SavedGraphs/SavedGraphsMenu';
import TrendsView from './Trends/TrendsView';
import {
  labelPerformanceGraphs,
  labelPerformanceGraphsDescription
} from './translatedLabels';
import useDeepLink from './useDeepLink';

/**
 * Monitoring > Performances > Graphs: pick hosts, services then metrics on the left, draw them on one chart on the
 * right, over a period, then save the graph or add it to a dashboard. Both cards fill the viewport so that the picker
 * scrolls inside itself, never the whole page.
 *
 * On mount, applies the deep link of the URL if any and settles the period before anything is drawn, so that the chart
 * never fetches a stale period first.
 */
const PerformanceGraphsPage = (): JSX.Element => {
  const { t } = useTranslation();
  const [period, setPeriod] = useAtom(periodAtom);
  const [isTrendsView, setIsTrendsView] = useAtom(isTrendsViewAtom);
  const [isPeriodResolved, setIsPeriodResolved] = useState(false);

  // ReactRouter renders pages with a location made of the pathname alone, so useLocation() has no query string: the
  // deep link is read from window.location, once, on mount.
  const deepLink = useMemo(() => parseDeepLink(window.location.search), []);
  useDeepLink(deepLink);

  useEffect(() => {
    // A link naming a range draws it. Otherwise the period kept in periodAtom from a previous visit is refreshed: a
    // relative one is resolved again as of now, so "Last 24 hours" is not stuck at the time of the last visit; a fixed
    // range is kept as is. The page always opens on the chart, not the trends view.
    if (deepLink.period) {
      setPeriod(toCustomPeriod(deepLink.period));
    } else if (!period || period.id !== null) {
      setPeriod(resolveRelativePeriod(period?.id));
    }
    setIsTrendsView(false);
    setIsPeriodResolved(true);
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
            {isPeriodResolved && isTrendsView && <TrendsView />}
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
