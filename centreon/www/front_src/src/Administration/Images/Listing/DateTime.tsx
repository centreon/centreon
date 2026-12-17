import { useLocale, useLocaleDateTimeFormat } from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import type { ReactElement } from 'react';

import { nowAtom } from '../atoms';
import { toIntlLocale, toRelativeTime } from '../dates';
import { emptyCellValue } from './emptyCellValue';

interface Props {
  date?: string | null;
}

// How long ago a date is; hovering it, or focusing it from the keyboard,
// tells exactly when, in the user's time zone.
const DateTime = ({ date }: Props): ReactElement => {
  const now = useAtomValue(nowAtom);
  const { timezone } = useAtomValue(userAtom);
  const locale = toIntlLocale(useLocale());
  const { format } = useLocaleDateTimeFormat();

  const relativeTime = date ? toRelativeTime({ date, locale, now }) : null;

  if (!date) {
    return <span>{emptyCellValue}</span>;
  }

  // Shown as received: a dash would read as no date at all.
  if (relativeTime === null) {
    return <span>{date}</span>;
  }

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
        {relativeTime}
      </time>
    </Tooltip>
  );
};

export default DateTime;
