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
  date: Date | string;
  locale: string;
  now: number;
}

// "5 min. ago", "il y a 2 h", "yesterday"; under a minute reads as "now",
// and so does a date ahead of the clock: a browser clock slightly behind the
// server's must not date a file in the future. Null for a date that cannot
// be read.
export const toRelativeTime = ({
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
  const distanceInSeconds = Math.max(0, (now - time) / 1000);
  const unit = units.find(([, length]) => distanceInSeconds >= length);

  if (!unit) {
    return format.format(0, 'second');
  }

  const count = Math.floor(distanceInSeconds / unit[1]);

  return format.format(-count, unit[0]);
};
