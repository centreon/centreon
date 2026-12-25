interface FormatLoadedAtProps {
  date: Date;
  now?: Date;
  toDate: (date: Date) => string;
  toDateTime: (date: Date) => string;
  toTime: (date: Date) => string;
}

// The time alone for a load of today, in the user's timezone; the date as
// well otherwise.
export const formatLoadedAt = ({
  date,
  now = new Date(),
  toDate,
  toDateTime,
  toTime
}: FormatLoadedAtProps): string =>
  toDate(date) === toDate(now) ? toTime(date) : toDateTime(date);
