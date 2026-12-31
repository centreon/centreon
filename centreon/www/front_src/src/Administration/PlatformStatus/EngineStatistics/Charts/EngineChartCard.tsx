import { Typography, useTheme } from '@mui/material';

import { type Interval, LineChart, type LineChartData } from '@centreon/ui';

import { type ReactElement, useMemo } from 'react';
import { useTranslation } from 'react-i18next';

import type { EngineChart, Period } from '../models';
import { charts, getMetricColor, metricLabels } from './charts';

interface Props {
  chart: EngineChart;
  isLoading: boolean;
  period: Period;
  times: Array<string>;
  zoom: (interval: Interval) => void;
}

const EngineChartCard = ({
  chart,
  isLoading,
  period,
  times,
  zoom
}: Props): ReactElement => {
  const { t } = useTranslation();
  const theme = useTheme();
  const { label, unit } = charts[chart.name];
  const title = t(label);

  const data = useMemo(
    (): LineChartData => ({
      global: {},
      metrics: chart.metrics.map(({ name, values }, index) => {
        const color = getMetricColor({ name, theme });
        const measured = values.filter((value) => value !== null);
        const hasMeasures = measured.length > 0;

        return {
          average_value: hasMeasures
            ? measured.reduce((total, value) => total + value, 0) /
              measured.length
            : null,
          crit: null,
          critical_high_threshold: null,
          critical_low_threshold: null,
          data: values,
          ds_data: {
            ds_color_area: color,
            ds_color_line: color,
            ds_filled: false,
            ds_invert: null,
            ds_legend: null,
            ds_order: null,
            ds_stack: null,
            ds_transparency: 80
          },
          host_name: null,
          legend: t(metricLabels[name]),
          maximum_value: hasMeasures ? Math.max(...measured) : null,
          metric: t(metricLabels[name]),
          metric_id: index + 1,
          minimum_value: hasMeasures ? Math.min(...measured) : null,
          service_name: null,
          unit,
          warning_high_threshold: null,
          warning_low_threshold: null
        };
      }),
      times
    }),
    [chart, t, theme, times, unit]
  );

  return (
    <section
      aria-label={title}
      className="flex min-w-0 flex-col gap-2 rounded-lg border border-solid border-divider bg-background-paper p-4"
    >
      <Typography component="h2" variant="h6">
        {title}
      </Typography>
      <LineChart
        axis={{ axisX: {}, axisYLeft: { unit } }}
        data={data}
        end={period.end}
        header={{ displayTitle: false }}
        height={280}
        lineStyle={{ lineWidth: 2 }}
        loading={isLoading}
        start={period.start}
        zoomPreview={{ enable: true, getInterval: zoom }}
      />
    </section>
  );
};

export default EngineChartCard;
