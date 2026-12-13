import { useLocale, useLocaleDateTimeFormat } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import { nowAtom } from '../atoms';
import { toIntlLocale, toRelativeTime } from '../dates';
import { emptyCellValue } from './emptyCellValue';

interface Props {
  date?: string | null;
  // `relative`: how long ago, for a date always past, as an entry time.
  // `absolute`: the date and time, for one that may be ahead, as the start of
  // a downtime; how far it is from now then shows with the exact time.
  variant: 'relative' | 'absolute';
}

// A date in a cell; hovering it, or focusing it from the keyboard, tells
// exactly when, in the user's time zone.
const DateTime = ({ date, variant }: Props): JSX.Element => {
  const now = useAtomValue(nowAtom);
  const { timezone } = useAtomValue(userAtom);
  const locale = toIntlLocale(useLocale());
  const { format, toDateTime } = useLocaleDateTimeFormat();

  const relativeTime = date
    ? toRelativeTime({
        allowFuture: variant === 'absolute',
        date,
        locale,
        now
      })
    : null;

  if (!date) {
    return <span>{emptyCellValue}</span>;
  }

  // Shown as received: a dash would read as no date at all.
  if (relativeTime === null) {
    return <span>{date}</span>;
  }

  const isRelative = variant === 'relative';

  return (
    <Tooltip
      followCursor={false}
      hasCaret
      label={
        <span className="flex flex-col gap-0.5 px-1 py-0.5">
          <span className="font-medium">
            {format({ date, formatString: 'dddd LL' })}
          </span>
          <span className="opacity-80">
            {format({ date, formatString: 'LTS' })} · {timezone}
          </span>
          {!isRelative && <span className="opacity-80">{relativeTime}</span>}
        </span>
      }
      position="top"
    >
      <time
        className="cursor-default whitespace-nowrap underline decoration-dotted decoration-text-disabled underline-offset-4"
        dateTime={date}
        // biome-ignore lint/a11y/noNoninteractiveTabindex: the exact time shows on focus too
        tabIndex={0}
      >
        {isRelative ? relativeTime : toDateTime(date)}
      </time>
    </Tooltip>
  );
};

export default DateTime;
