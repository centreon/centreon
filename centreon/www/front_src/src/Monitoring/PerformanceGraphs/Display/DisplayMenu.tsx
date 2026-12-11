import TuneOutlinedIcon from '@mui/icons-material/TuneOutlined';
import {
  Popover,
  ToggleButton,
  ToggleButtonGroup,
  Tooltip,
  Typography
} from '@mui/material';

import { Button } from '@centreon/ui/components';

import { useAtom, useAtomValue } from 'jotai';
import { type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { displayAtom, metricColorsAtom, selectedMetricsAtom } from '../atoms';
import { toHostLabel } from '../models';
import {
  labelAggregation,
  labelAggregationHint,
  labelAggregationNeedsInterval,
  labelAutoInterval,
  labelAutoIntervalAsStored,
  labelBars,
  labelChartType,
  labelCurves,
  labelDisplay,
  labelInterval,
  labelIntervalTooCoarse,
  labelIntervalTooFine,
  labelLineShape,
  labelLinesAndAreas,
  labelMetaServices,
  labelResetDisplay,
  labelRightClickLegend
} from '../translatedLabels';
import {
  getBarSamplingInterval,
  getIntervalAvailability,
  getLineInterval,
  getMaxBars,
  getSeriesStyle,
  hasBars,
  isBarType,
  withSeriesStyle
} from './display';
import {
  aggregations,
  chartTypes,
  curveShapes,
  defaultDisplay,
  fixedIntervals,
  type SamplingInterval,
  type SeriesType,
  seriesTypes
} from './models';
import {
  aggregationLabels,
  chartTypeOptions,
  curveShapeLabels,
  intervalLabels
} from './options';

interface Props {
  /** The length of the period on display, to tell which intervals fit it. */
  periodSeconds: number;
}

/** A titled block of the menu, with an optional hint below. */
const Section = ({
  title,
  children,
  hint
}: {
  children: ReactNode;
  hint?: string;
  title: string;
}): JSX.Element => (
  <section className="flex flex-col gap-1.5">
    <Typography color="text.secondary" component="h3" variant="overline">
      {title}
    </Typography>
    {children}
    {hint && (
      <Typography color="text.secondary" variant="caption">
        {hint}
      </Typography>
    )}
  </section>
);

/** Selected options filled with the primary colour, like the period buttons, rather than the faint MUI default. */
const selectedSx = {
  '& .MuiToggleButton-root.Mui-selected, & .MuiToggleButton-root.Mui-selected:hover':
    {
      bgcolor: 'primary.main',
      color: 'primary.contrastText'
    }
};

const toggleGroupSx = {
  ...selectedSx,
  '& .MuiToggleButton-root': {
    flex: 1,
    gap: 0.75,
    px: 1,
    py: 0.5,
    textTransform: 'none',
    whiteSpace: 'nowrap'
  },
  width: '100%'
};

/**
 * Auto and every fixed interval; those that do not suit the period are disabled, with the reason as tooltip, rather
 * than hidden, so that the list stays the same from one period to another.
 */
const IntervalPicker = ({
  value,
  onChange,
  periodSeconds,
  label,
  hint
}: {
  hint?: string;
  label?: string;
  onChange: (interval: SamplingInterval) => void;
  periodSeconds: number;
  value: SamplingInterval;
}): JSX.Element => {
  const { t } = useTranslation();

  const unavailableReason = (interval: SamplingInterval): string => {
    const availability = getIntervalAvailability(interval, periodSeconds);
    if (availability === 'tooFine') {
      return t(labelIntervalTooFine);
    }

    return availability === 'tooCoarse' ? t(labelIntervalTooCoarse) : '';
  };

  return (
    <div className="flex flex-col gap-1">
      {label && <Typography variant="body2">{label}</Typography>}
      <ToggleButtonGroup
        aria-label={label}
        exclusive
        onChange={(_event, interval: SamplingInterval | null): void => {
          if (interval) {
            onChange(interval);
          }
        }}
        size="small"
        sx={toggleGroupSx}
        value={value}
      >
        {(['auto', ...fixedIntervals] as Array<SamplingInterval>).map(
          (interval) => {
            const reason = unavailableReason(interval);

            return (
              <ToggleButton
                disabled={reason !== ''}
                key={interval}
                title={reason}
                value={interval}
              >
                {t(intervalLabels[interval])}
              </ToggleButton>
            );
          }
        )}
      </ToggleButtonGroup>
      {hint && (
        <Typography color="text.secondary" variant="caption">
          {hint}
        </Typography>
      )}
    </div>
  );
};

/**
 * The "Display" popover, Grafana-like: one chart type and line shape for every curve, overridden curve by curve, and
 * the sampling interval and aggregation, lines and bars each at their own interval. Writes displayAtom; the chart
 * redraws as options change, without an apply button.
 */
const DisplayMenu = ({ periodSeconds }: Props): JSX.Element => {
  const { t } = useTranslation();
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const isOpen = Boolean(anchor);
  const [display, setDisplay] = useAtom(displayAtom);
  const selectedMetrics = useAtomValue(selectedMetricsAtom);
  const metricColors = useAtomValue(metricColorsAtom);
  const metricIds = selectedMetrics.map(({ id }) => id);

  const lineInterval = getLineInterval(display, periodSeconds);
  const showsBars = hasBars(display, metricIds);
  // computed as the chart does, to name the interval Auto resolves to
  const barInterval = getBarSamplingInterval(
    display,
    periodSeconds,
    getMaxBars(window.innerWidth)
  );
  // the aggregation only matters when some points are summed up: disabled otherwise, with a hint saying why
  const isSampled = lineInterval !== 'auto' || showsBars;
  const isCustomized =
    JSON.stringify(display) !== JSON.stringify(defaultDisplay);

  return (
    <>
      <div>
        <Button
          aria-expanded={isOpen}
          aria-haspopup="dialog"
          icon={<TuneOutlinedIcon />}
          iconVariant="start"
          onClick={(event): void => setAnchor(event.currentTarget)}
          size="small"
          variant="secondary"
        >
          {t(labelDisplay)}
        </Button>
      </div>
      <Popover
        anchorEl={anchor}
        anchorOrigin={{ horizontal: 'right', vertical: 'bottom' }}
        onClose={(): void => setAnchor(null)}
        open={isOpen}
        slotProps={{
          paper: {
            'aria-label': t(labelDisplay),
            className: 'mt-1 w-[640px] max-w-[calc(100vw-32px)]',
            role: 'dialog'
          }
        }}
        transformOrigin={{ horizontal: 'right', vertical: 'top' }}
      >
        <div className="flex max-h-[70vh] flex-col gap-4 overflow-y-auto p-4">
          <Section title={t(labelChartType)}>
            <ToggleButtonGroup
              exclusive
              onChange={(_event, type): void => {
                if (type) {
                  setDisplay({ ...display, type });
                }
              }}
              size="small"
              sx={toggleGroupSx}
              value={display.type}
            >
              {chartTypes.map((type) => {
                const { Icon, label } = chartTypeOptions[type];

                return (
                  <ToggleButton key={type} value={type}>
                    <Icon fontSize="small" />
                    {t(label)}
                  </ToggleButton>
                );
              })}
            </ToggleButtonGroup>
          </Section>

          <Section title={t(labelLineShape)}>
            <ToggleButtonGroup
              disabled={isBarType(display.type)}
              exclusive
              onChange={(_event, curve): void => {
                if (curve) {
                  setDisplay({ ...display, curve });
                }
              }}
              size="small"
              sx={toggleGroupSx}
              value={display.curve}
            >
              {curveShapes.map((curve) => (
                <ToggleButton key={curve} value={curve}>
                  {t(curveShapeLabels[curve])}
                </ToggleButton>
              ))}
            </ToggleButtonGroup>
          </Section>

          <Section title={t(labelInterval)}>
            <IntervalPicker
              hint={
                display.interval === 'auto'
                  ? t(labelAutoIntervalAsStored)
                  : undefined
              }
              label={showsBars ? t(labelLinesAndAreas) : undefined}
              onChange={(interval): void =>
                setDisplay({ ...display, interval })
              }
              periodSeconds={periodSeconds}
              value={display.interval}
            />
            {showsBars && (
              <IntervalPicker
                hint={
                  display.barInterval === 'auto'
                    ? t(labelAutoInterval, {
                        interval: t(intervalLabels[barInterval])
                      })
                    : undefined
                }
                label={t(labelBars)}
                onChange={(interval): void =>
                  setDisplay({ ...display, barInterval: interval })
                }
                periodSeconds={periodSeconds}
                value={display.barInterval}
              />
            )}
          </Section>

          <Section
            hint={
              isSampled
                ? t(labelAggregationHint)
                : t(labelAggregationNeedsInterval)
            }
            title={t(labelAggregation)}
          >
            <ToggleButtonGroup
              disabled={!isSampled}
              exclusive
              onChange={(_event, aggregation): void => {
                if (aggregation) {
                  setDisplay({ ...display, aggregation });
                }
              }}
              size="small"
              sx={toggleGroupSx}
              value={display.aggregation}
            >
              {aggregations.map((aggregation) => (
                <ToggleButton key={aggregation} value={aggregation}>
                  {t(aggregationLabels[aggregation])}
                </ToggleButton>
              ))}
            </ToggleButtonGroup>
          </Section>

          {selectedMetrics.length > 1 && (
            <Section hint={t(labelRightClickLegend)} title={t(labelCurves)}>
              <ul className="m-0 flex max-h-[220px] list-none flex-col gap-1 overflow-y-auto p-0">
                {selectedMetrics.map((metric) => {
                  const style = getSeriesStyle(display, metric.id);
                  const label = `${toHostLabel(metric.hostName, t(labelMetaServices))} · ${metric.serviceName} · ${metric.name}`;

                  return (
                    <li
                      className="flex items-center justify-between gap-2"
                      key={metric.id}
                    >
                      <span className="flex min-w-0 items-center gap-2">
                        <span
                          aria-hidden
                          className="h-2.5 w-2.5 shrink-0 rounded-full"
                          style={{ background: metricColors[metric.id] }}
                        />
                        <Typography noWrap title={label} variant="body2">
                          {label}
                        </Typography>
                      </span>
                      <ToggleButtonGroup
                        aria-label={label}
                        exclusive
                        // clicking the selected type again unselects it: the curve goes back to the chart style
                        onChange={(_event, type: SeriesType | null): void => {
                          setDisplay(
                            type
                              ? withSeriesStyle(display, metric.id, { type })
                              : {
                                  ...display,
                                  series: display.series.filter(
                                    ({ metricId }) => metricId !== metric.id
                                  )
                                }
                          );
                        }}
                        size="small"
                        sx={selectedSx}
                        value={style.type}
                      >
                        {seriesTypes.map((type) => {
                          const { Icon, label: typeLabel } =
                            chartTypeOptions[type];

                          return (
                            <Tooltip key={type} title={t(typeLabel)}>
                              <ToggleButton
                                aria-label={t(typeLabel)}
                                className="px-1.5 py-0.5"
                                value={type}
                              >
                                <Icon fontSize="small" />
                              </ToggleButton>
                            </Tooltip>
                          );
                        })}
                      </ToggleButtonGroup>
                    </li>
                  );
                })}
              </ul>
            </Section>
          )}

          <div className="flex justify-end">
            <Button
              disabled={!isCustomized}
              onClick={(): void => setDisplay(defaultDisplay)}
              size="small"
              variant="ghost"
            >
              {t(labelResetDisplay)}
            </Button>
          </div>
        </div>
      </Popover>
    </>
  );
};

export default DisplayMenu;
