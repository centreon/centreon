import dayjs from 'dayjs';
import timezone from 'dayjs/plugin/timezone';
import utc from 'dayjs/plugin/utc';

dayjs.extend(utc);
dayjs.extend(timezone);

// The last day a report may end on, YYYY-MM-DD: a day is reported once over.
export const getYesterday = (userTimezone: string): string =>
  dayjs().tz(userTimezone).subtract(1, 'day').format('YYYY-MM-DD');
