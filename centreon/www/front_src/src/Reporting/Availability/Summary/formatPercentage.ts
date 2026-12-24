// A percentage as the API rounds it: to 2 decimals, in the user's locale.
export const formatPercentage = ({
  locale,
  value
}: {
  locale: string;
  value: number;
}): string =>
  `${new Intl.NumberFormat(locale.replace('_', '-'), { maximumFractionDigits: 2 }).format(value)}%`;
