import CalendarMonthOutlinedIcon from '@mui/icons-material/CalendarMonthOutlined';
import { Button, ButtonGroup, Popover, Tooltip } from '@mui/material';

import { SimpleCustomTimePeriod, useSnackbar } from '@centreon/ui';

import dayjs from 'dayjs';
import 'dayjs/locale/en';
import 'dayjs/locale/es';
import 'dayjs/locale/fr';
import 'dayjs/locale/pt';

import duration from 'dayjs/plugin/duration';
import isSameOrAfter from 'dayjs/plugin/isSameOrAfter';
import timezonePlugin from 'dayjs/plugin/timezone';
import utcPlugin from 'dayjs/plugin/utc';
import { useAtom } from 'jotai';
import { type ComponentProps, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { periodAtom } from './atoms';
import { maxPeriodDays } from './models';
import {
  type Period,
  relativePeriods,
  resolveRelativePeriod,
  toCustomPeriod
} from './period';
import {
  labelCustomPeriod,
  labelPeriodEndsBeforeStart,
  labelPeriodTooLong
} from './translatedLabels';

// SimpleCustomTimePeriod relies on these plugins; TimePeriods of @centreon/ui registers them, and this page does not
// render TimePeriods, so it registers them itself.
dayjs.extend(isSameOrAfter);
dayjs.extend(utcPlugin);
dayjs.extend(timezonePlugin);
dayjs.extend(duration);

type ChangeDate = ComponentProps<typeof SimpleCustomTimePeriod>['changeDate'];

interface Props {
  period: Period;
}

/**
 * The period buttons above the chart: one per relative period, then "Custom period", which opens date pickers in a
 * popover. Writes periodAtom. A range picked, zoomed into or shifted highlights "Custom period"; clicking a relative
 * period, even the current one, resolves it again as of now.
 */
const PeriodSelector = ({ period }: Props): JSX.Element => {
  const { t } = useTranslation();
  const [, setPeriod] = useAtom(periodAtom);
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const { showWarningMessage } = useSnackbar();

  // The API refuses a reversed range or one longer than maxPeriodDays: both are refused here with a warning, keeping
  // the previous period, rather than drawing an error in the chart.
  const changeDate: ChangeDate = ({ date, property }): void => {
    const range = {
      end: new Date(period.end),
      start: new Date(period.start),
      [property]: date
    };

    if (range.start >= range.end) {
      showWarningMessage(t(labelPeriodEndsBeforeStart));

      return;
    }
    if (dayjs(range.end).diff(range.start, 'day', true) > maxPeriodDays) {
      showWarningMessage(t(labelPeriodTooLong, { days: maxPeriodDays }));

      return;
    }
    setPeriod(toCustomPeriod(range));
  };

  return (
    <div className="flex flex-wrap items-center gap-2">
      <ButtonGroup color="primary" size="small">
        {relativePeriods.map(({ id, name, largeName }) => (
          <Tooltip key={id} placement="top" title={t(largeName)}>
            <Button
              aria-pressed={period.id === id}
              data-testid={id}
              onClick={(): void => setPeriod(resolveRelativePeriod(id))}
              variant={period.id === id ? 'contained' : 'outlined'}
            >
              {t(name)}
            </Button>
          </Tooltip>
        ))}
      </ButtonGroup>
      <Button
        aria-expanded={Boolean(anchor)}
        aria-haspopup="dialog"
        color="primary"
        onClick={(event): void => setAnchor(event.currentTarget)}
        size="small"
        startIcon={<CalendarMonthOutlinedIcon fontSize="small" />}
        variant={period.id === null ? 'contained' : 'outlined'}
      >
        {t(labelCustomPeriod)}
      </Button>
      <Popover
        anchorEl={anchor}
        anchorOrigin={{ horizontal: 'left', vertical: 'bottom' }}
        onClose={(): void => setAnchor(null)}
        open={Boolean(anchor)}
        slotProps={{ paper: { className: 'mt-1 p-4' } }}
      >
        <SimpleCustomTimePeriod
          changeDate={changeDate}
          endDate={new Date(period.end)}
          startDate={new Date(period.start)}
        />
      </Popover>
    </div>
  );
};

export default PeriodSelector;
