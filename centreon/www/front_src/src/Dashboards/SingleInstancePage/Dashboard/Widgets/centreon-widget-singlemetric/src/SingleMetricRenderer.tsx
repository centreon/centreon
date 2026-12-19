// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { Box } from '@mui/material';

import {
  Gauge,
  GraphText,
  type LineChartData,
  SingleBar,
  Thresholds
} from '@centreon/ui';

import { always, cond, equals, T } from 'ramda';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelCritical, labelWarning } from '../../translatedLabels';
import { useGraphStyles } from './Graph.styles';
import { SingleMetricGraphType } from './models';
import TextWithGraph from './TextWithGraph/TextWithGraph';

interface Props {
  graphProps: {
    baseColor?: string;
    data?: unknown;
    displayAsRaw?: boolean;
    thresholds: Thresholds;
  };
  // The recent values of the metric, read for the `sparkline` display only.
  history?: LineChartData;
  singleMetricGraphType: SingleMetricGraphType;
}

const SingleMetricRenderer = ({
  singleMetricGraphType,
  graphProps,
  history
}: Props): ReactElement => {
  const { classes: graphClasses } = useGraphStyles();

  const { t } = useTranslation();

  const hasTwoThresholds =
    graphProps.thresholds.critical.length === 2 ||
    graphProps.thresholds.warning.length === 2;

  return (
    <Box className={graphClasses.graphContainer}>
      <Box className={graphClasses.content}>
        {cond([
          [equals('gauge'), always(<Gauge {...graphProps} />)],
          [equals('bar'), always(<SingleBar {...graphProps} />)],
          [
            equals('sparkline'),
            always(<TextWithGraph {...graphProps} history={history} />)
          ],
          [
            T,
            always(
              <GraphText
                {...graphProps}
                labels={{
                  critical: t(labelCritical),
                  warning: t(labelWarning)
                }}
                minThresholds="8px"
                prefThresholds={hasTwoThresholds ? 7 : 11}
              />
            )
          ]
        ])(singleMetricGraphType)}
      </Box>
    </Box>
  );
};

export default SingleMetricRenderer;
