import {
  DateTimePicker,
  type DateTimePickerProps,
  LocalizationProvider
} from '@mui/x-date-pickers';
import { AdapterDayjs } from '@mui/x-date-pickers/AdapterDayjs';

import { userAtom } from '@centreon/ui-context';

import dayjs, { type Dayjs } from 'dayjs';
import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useCallback, useState } from 'react';

import { useLocale } from '../utils';
import type { CustomTimePeriodProperty } from './models';

interface ChangeDateProps {
  date: Date;
  property: CustomTimePeriodProperty | string;
}

interface Props {
  changeDate: (props: ChangeDateProps) => void;
  date: Date | null;
  desktopMediaQuery?: string;
  disabled?: boolean;
  locale?: string;
  maxDate?: Date;
  minDate?: Date;
  minDateTime?: Date;
  property: CustomTimePeriodProperty | string;
  timezone?: string;
}

const DateTimePickerInput = ({
  date,
  maxDate,
  minDate,
  minDateTime,
  property,
  changeDate,
  disabled = false,
  desktopMediaQuery,
  locale,
  timezone,
  ...rest
}: Props & DateTimePickerProps<dayjs.Dayjs>): JSX.Element => {
  const desktopPickerMediaQuery =
    '@media (min-width: 1024px) or (pointer: fine)';

  const user = useAtomValue(userAtom);
  const localeToUse = useLocale();

  const isUTC = equals(timezone ?? user.timezone, 'UTC');

  // What the user is typing. A year not complete yet, such as 0202, loses its
  // time when it is converted from a date: the picker gets back what it gave.
  const [typed, setTyped] = useState<{
    date: Date;
    timezone?: string;
    value: Dayjs;
  } | null>(null);
  const currentTimezone = timezone ?? user.timezone;

  // two dates that are not valid are the same
  const isTyped =
    typed !== null &&
    typed.timezone === currentTimezone &&
    Object.is(typed.date.getTime(), date?.getTime());

  const changeTime = (newValue: dayjs.Dayjs | null): void => {
    const newDate = dayjs(newValue).toDate();
    setTyped(
      newValue && { date: newDate, timezone: currentTimezone, value: newValue }
    );
    changeDate({ date: newDate, property });
  };

  const formatDate = useCallback(
    (currentDate: Date | null): Dayjs => {
      if (timezone) {
        return dayjs(currentDate).tz(timezone);
      }

      return isUTC
        ? dayjs.utc(currentDate)
        : dayjs.tz(currentDate, user.timezone);
    },
    [isUTC, timezone, user.timezone]
  );

  return (
    <LocalizationProvider
      adapterLocale={(locale ?? localeToUse).substring(0, 2)}
      dateAdapter={AdapterDayjs}
      dateLibInstance={dayjs}
    >
      <DateTimePicker<dayjs.Dayjs>
        dayOfWeekFormatter={(dayOfWeek) =>
          dayOfWeek.format('dd').toLocaleUpperCase()
        }
        desktopModeMediaQuery={desktopMediaQuery ?? desktopPickerMediaQuery}
        disabled={disabled}
        // the picker does not follow the timezone of an unchanged instant
        key={currentTimezone}
        maxDateTime={maxDate && formatDate(maxDate)}
        minDateTime={minDate && formatDate(minDate)}
        onChange={changeTime}
        value={isTyped ? typed.value : formatDate(date)}
        {...rest}
      />
    </LocalizationProvider>
  );
};

export default DateTimePickerInput;
