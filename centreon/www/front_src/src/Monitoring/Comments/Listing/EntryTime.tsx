import {
  type ComponentColumnProps,
  useLocale,
  useLocaleDateTimeFormat
} from '@centreon/ui';
import { Tooltip } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';

import { nowAtom } from '../atoms';
import { toIntlLocale, toRelativeTime } from '../dates';
import type { Comment } from '../models';
import { emptyCellValue } from './emptyCellValue';

// How long ago the comment was written; hovering it, or focusing it from the
// keyboard, tells exactly when, in the user's time zone.
const EntryTime = ({ row }: ComponentColumnProps): JSX.Element => {
  const { entryTime } = row as unknown as Comment;
  const now = useAtomValue(nowAtom);
  const { timezone } = useAtomValue(userAtom);
  const locale = toIntlLocale(useLocale());
  const { format } = useLocaleDateTimeFormat();

  const age = toRelativeTime({ date: entryTime, locale, now });

  if (age === null) {
    return <span>{emptyCellValue}</span>;
  }

  return (
    <Tooltip
      followCursor={false}
      hasCaret
      label={
        <span className="flex flex-col gap-0.5 px-1 py-0.5">
          <span className="font-medium">
            {format({ date: entryTime, formatString: 'dddd LL' })}
          </span>
          <span className="opacity-80">
            {format({ date: entryTime, formatString: 'LTS' })} · {timezone}
          </span>
        </span>
      }
      position="top"
    >
      <time
        className="cursor-default underline decoration-dotted decoration-text-disabled underline-offset-4"
        dateTime={entryTime}
        // biome-ignore lint/a11y/noNoninteractiveTabindex: the exact time shows on focus too
        tabIndex={0}
      >
        {age}
      </time>
    </Tooltip>
  );
};

export default EntryTime;
