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
import { labelPerformanceGraphs } from './translatedLabels';
import useDeepLink from './useDeepLink';

/**
 * Picker on the left, period and chart on the right, both as cards that fill
 * the viewport: the picker scrolls inside itself, never the whole page.
 */
const PerformanceGraphsPage = (): JSX.Element => {
  const { t } = useTranslation();
  const [period, setPeriod] = useAtom(periodAtom);
  const [isTrendsView, setIsTrendsView] = useAtom(isTrendsViewAtom);
  const [isPeriodResolved, setIsPeriodResolved] = useState(false);

  // Pages are routed on the pathname alone: the query string is only in window.location.
  const deepLink = useMemo(() => parseDeepLink(window.location.search), []);
  useDeepLink(deepLink);

  useEffect(() => {
    // A link naming a range draws it. Otherwise the selection outlives the page, its moment does not: a relative
    // period is resolved again as of now, a range picked is kept, and the page opens on the chart.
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
            <PageHeader.Title title={t(labelPerformanceGraphs)} />
          </PageHeader.Main>
          <PageHeader.Actions>
            <SavedGraphsMenu />
          </PageHeader.Actions>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        <div className="mt-4 grid h-[calc(100vh-186px)] min-h-[600px] grid-cols-[260px_minmax(0,1fr)] gap-4">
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
