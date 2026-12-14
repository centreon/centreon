import { alpha, useTheme } from '@mui/material';

import { useMemoComponent } from '@centreon/ui';

import { equals, prop, slice, sortBy } from 'ramda';
import {
  type Dispatch,
  type KeyboardEvent,
  type MouseEvent,
  type ReactElement,
  type ReactNode,
  type SetStateAction,
  useMemo
} from 'react';

import {
  formatMetricValue,
  getSignificantDecimalPlaces
} from '../../common/timeSeries';
import type { Line } from '../../common/timeSeries/models';
import type { LegendModel } from '../models';
import { labelAvg, labelMax, labelMin } from '../translatedLabels';
import LegendContent from './LegendContent';
import LegendHeader from './LegendHeader';
import { type GetMetricValueProps, LegendDisplayMode } from './models';
import useLegend from './useLegend';

interface Props
  extends Pick<LegendModel, 'placement' | 'mode' | 'showCalculations'> {
  base: number;
  height: number | null;
  limitLegend?: false | number;
  lines: Array<Line>;
  renderExtraComponent?: ReactNode;
  setLinesGraph: Dispatch<SetStateAction<Array<Line> | null>>;
  shouldDisplayLegendInCompactMode: boolean;
  toggable?: boolean;
  secondaryClick?: (props: {
    element: EventTarget | null;
    metricId: number | string;
    position: [number, number];
  }) => void;
  graphHeight: number;
}

const MainLegend = ({
  lines,
  base,
  toggable = true,
  limitLegend = false,
  renderExtraComponent,
  setLinesGraph,
  shouldDisplayLegendInCompactMode,
  placement,
  mode,
  showCalculations = {
    avg: true,
    max: true,
    min: true
  },
  secondaryClick,
  graphHeight
}: Props): ReactElement => {
  const theme = useTheme();

  const { selectMetricLine, clearHighlight, highlightLine, toggleMetricLine } =
    useLegend({ lines, setLinesGraph });

  const sortedData = sortBy(prop('metric_id'), lines);

  const isListMode = useMemo(() => equals(mode, 'list'), [mode]);

  const displayedLines = limitLegend
    ? slice(0, limitLegend, sortedData)
    : sortedData;

  const getMetricValue = ({ value, unit }: GetMetricValueProps): string =>
    formatMetricValue({
      base,
      decimalPlaces: getSignificantDecimalPlaces(value ?? 0),
      unit,
      value
    }) || 'N/A';

  const contextMenuClick =
    (metricId: number) =>
    (event: MouseEvent): void => {
      if (!secondaryClick) {
        return;
      }
      event.preventDefault();
      secondaryClick({
        element: event.target,
        metricId,
        position: [event.pageX, event.pageY]
      });
    };

  const selectMetric = ({
    event,
    metric_id
  }: {
    event: MouseEvent<HTMLLIElement> | KeyboardEvent<HTMLLIElement>;
    metric_id: number;
  }): void => {
    if (!toggable) {
      return;
    }

    if (event.ctrlKey || event.metaKey) {
      toggleMetricLine(metric_id);

      return;
    }

    selectMetricLine(metric_id);
  };

  const itemMode =
    !isListMode && shouldDisplayLegendInCompactMode
      ? LegendDisplayMode.Compact
      : LegendDisplayMode.Normal;

  return (
    <div
      className={`overflow-x-hidden overflow-y-auto ${!equals(placement, 'bottom') ? 'h-full mt-[15px]' : 'ml-[8px] mr-[8px]'}`}
      data-display-side={!equals(placement, 'bottom')}
    >
      <ul
        className={`list-none flex gap-3 w-full overflow-y-auto ${!isListMode && equals(placement, 'bottom') && 'flex-wrap'} ${isListMode || !equals(placement, 'bottom') ? 'flex-col h-full w-fit' : ''} ${equals(placement, 'bottom') ? 'max-h-17' : 'max-h-fit'} ${!equals(placement, 'bottom') ? 'overflow-x-hidden' : ''}`}
        data-as-list={isListMode || !equals(placement, 'bottom')}
        data-legend
        data-mode={itemMode}
        style={{
          height: equals(placement, 'bottom') ? 'auto' : `${graphHeight}px`
        }}
      >
        {displayedLines.map((line) => {
          const { color, display, metric_id, unit } = line;

          const markerColor = display
            ? color
            : alpha(theme.palette.text.disabled, 0.2);

          const minMaxAvg = [
            showCalculations.min && {
              label: labelMin,
              value: line.minimum_value
            },
            showCalculations.max && {
              label: labelMax,
              value: line.maximum_value
            },
            showCalculations.avg && {
              label: labelAvg,
              value: line.average_value
            }
          ].filter(Boolean) as Array<{
            label: string;
            value: number | null;
          }>;

          return (
            <li
              className={`${!display ? 'text-text-disabled' : 'text-text-primary'} flex gap-1 ${toggable && 'cursor-pointer'} ${!equals(placement, 'bottom') ? 'w-fit' : ''}`}
              key={metric_id}
              onClick={(event): void => selectMetric({ event, metric_id })}
              onContextMenu={contextMenuClick(metric_id)}
              onKeyUp={(event) =>
                event.key === 'Enter' && selectMetric({ event, metric_id })
              }
              onMouseEnter={(): void => highlightLine(metric_id)}
              onMouseLeave={(): void => clearHighlight()}
            >
              <div
                className="h-full rounded-sm w-1 min-h-4"
                data-icon
                style={{ backgroundColor: markerColor }}
              />
              <div>
                <LegendHeader
                  isDisplayedOnSide={!equals(placement, 'bottom')}
                  isListMode={isListMode}
                  line={line}
                  minMaxAvg={
                    shouldDisplayLegendInCompactMode ? minMaxAvg : undefined
                  }
                  unit={unit}
                />
                {!shouldDisplayLegendInCompactMode && !isListMode && (
                  <div>
                    <div className="flex flex-wrap gap-1 whitespace-nowrap">
                      {(
                        minMaxAvg as Array<{
                          label: string;
                          value: number | null;
                        }>
                      ).map(({ label, value }) => (
                        <LegendContent
                          data={getMetricValue({ unit: line.unit, value })}
                          key={label}
                          label={label}
                        />
                      ))}
                    </div>
                  </div>
                )}
              </div>
            </li>
          );
        })}
      </ul>
      {renderExtraComponent}
    </div>
  );
};

const Legend = (props: Props): ReactElement => {
  const {
    toggable,
    limitLegend,
    lines,
    base,
    shouldDisplayLegendInCompactMode,
    placement,
    height,
    mode
  } = props;

  return useMemoComponent({
    Component: <MainLegend {...props} />,
    memoProps: [
      lines,
      base,
      toggable,
      limitLegend,
      shouldDisplayLegendInCompactMode,
      placement,
      height,
      mode
    ]
  });
};

export default Legend;
