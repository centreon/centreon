import ArrowBackIcon from '@mui/icons-material/ArrowBack';
import { Alert, Divider, Typography } from '@mui/material';

import { Button } from '@centreon/ui/components';

import { Fragment, type ReactElement, type ReactNode, useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import useDroppedMetrics from '../Chart/useDroppedMetrics';
import type { GraphDisplay } from '../Display/models';
import type { PerformanceMetric } from '../models';
import { trendPeriods } from '../period';
import {
  labelBack,
  labelGraphMetricsGone,
  labelGraphMetricsLeftOut,
  labelTrends
} from '../translatedLabels';
import TrendChart from './TrendChart';

interface Props {
  /** Shown at the end of the header, such as the thresholds switch. */
  actions?: ReactNode;
  display: GraphDisplay;
  /**
   * Whether the metrics are the selection of the page: the metrics no longer available are then deselected and told,
   * and the curves can be styled from their legend. Otherwise they are left out of this view, with a notice.
   */
  isPageSelection: boolean;
  metrics: Array<PerformanceMetric>;
  /** Said under the header, such as how many metrics of the service the view leaves out. */
  notice?: string;
  /** "Back"; also called once `metrics` is empty, as when the page's selection is all deselected. */
  onBack: () => void;
  title: string;
}

/**
 * "Analyze trends": the metrics over four fixed periods, one under the other, to compare the short term with the
 * long term, drawn with the given display. The period the caller had is left untouched, for "Back" to return to it.
 */
const TrendsView = ({
  actions,
  display,
  isPageSelection,
  metrics,
  notice,
  onBack,
  title
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { drop, hasDropped, metrics: kept } = useDroppedMetrics(metrics);
  // metrics left out here stay in `metrics`: the view says they are gone rather than going back
  const isEveryMetricGone = !isPageSelection && kept.length === 0;

  // the caller emptied `metrics`: back to where the view was opened from
  useEffect(() => {
    if (metrics.length === 0) {
      onBack();
    }
  }, [metrics.length, onBack]);

  return (
    <div className="flex h-full min-h-0 flex-col gap-4">
      <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
        <div className="flex min-w-0 items-center gap-3">
          <Button
            icon={<ArrowBackIcon />}
            iconVariant="start"
            onClick={onBack}
            size="small"
            variant="ghost"
          >
            {t(labelBack)}
          </Button>
          <Typography component="h2" noWrap title={title} variant="h6">
            {`${t(labelTrends)} · ${title}`}
          </Typography>
        </div>
        {actions}
      </header>
      {notice && (
        <Typography color="text.secondary" variant="caption">
          {notice}
        </Typography>
      )}
      {hasDropped && !isEveryMetricGone && (
        <Alert className="py-0" severity="info">
          {t(labelGraphMetricsLeftOut)}
        </Alert>
      )}
      {isEveryMetricGone ? (
        <Typography
          className="flex flex-1 items-center justify-center"
          color="text.secondary"
          variant="body2"
        >
          {t(labelGraphMetricsGone)}
        </Typography>
      ) : (
        <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto pr-2">
          {trendPeriods.map((period, index) => (
            <Fragment key={period.largeName}>
              {index > 0 && <Divider />}
              <TrendChart
                {...period}
                display={display}
                isPageSelection={isPageSelection}
                metrics={kept}
                onMissingMetrics={isPageSelection ? undefined : drop}
                // the selection is deselected and told by one chart only, or the user would be told four times
                reportsMissingMetrics={isPageSelection && index === 0}
              />
            </Fragment>
          ))}
        </div>
      )}
    </div>
  );
};

export default TrendsView;
