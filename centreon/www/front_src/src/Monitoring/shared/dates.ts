// How far a date is from now, in the largest unit that keeps a whole number of
// it. Intl rather than dayjs: dayjs has no short relative format ("5 min.
// ago"), and Intl speaks every locale without loading any.

const units: Array<[Intl.RelativeTimeFormatUnit, number]> = [
  ['year', 365 * 24 * 3600],
  ['month', 30 * 24 * 3600],
  ['week', 7 * 24 * 3600],
  ['day', 24 * 3600],
  ['hour', 3600],
  ['minute', 60]
];

// Centreon stores locales as `fr_FR`, `fr_FR.UTF-8` or `fr-FR`; Intl takes
// the last form only, and throws on what it does not know.
export const toIntlLocale = (locale?: string | null): string => {
  const candidate = (locale ?? '').split('.')[0].replace(/_/g, '-');

  try {
    return Intl.getCanonicalLocales(candidate)[0] ?? 'en';
  } catch {
    return 'en';
  }
};

interface RelativeTimeParameters {
  // Whether a date ahead of the clock reads as such ("in 2 hr."), as the
  // start of a downtime to come. Otherwise it reads as now: a clock slightly
  // behind the server's must not make a comment written in the future.
  allowFuture?: boolean;
  date: Date | string;
  locale: string;
  now: number;
}

// "5 min. ago", "il y a 2 h", "yesterday", "in 3 days"; under a minute reads
// as "now". Null for a date that cannot be read.
export const toRelativeTime = ({
  allowFuture = false,
  date,
  locale,
  now
}: RelativeTimeParameters): string | null => {
  const time = new Date(date).getTime();
  if (Number.isNaN(time)) {
    return null;
  }

  const format = new Intl.RelativeTimeFormat(locale, {
    numeric: 'auto',
    style: 'short'
  });
  const aheadInSeconds = (time - now) / 1000;
  const isAhead = allowFuture && aheadInSeconds > 0;
  const distanceInSeconds = isAhead
    ? aheadInSeconds
    : Math.max(0, -aheadInSeconds);
  const unit = units.find(([, length]) => distanceInSeconds >= length);

  if (!unit) {
    return format.format(0, 'second');
  }

  const count = Math.floor(distanceInSeconds / unit[1]);

  return format.format(isAhead ? count : -count, unit[0]);
};
