import {
  type ComponentColumnProps,
  useLocaleDateTimeFormat
} from '@centreon/ui';

import type { ReactElement } from 'react';

import { toSession } from './toSession';

// The time of the last request, in the user's time zone and format, as the
// legacy page showed it.
const LastRequestCell = ({
  row
}: ComponentColumnProps): ReactElement | null => {
  const { format } = useLocaleDateTimeFormat();
  const { lastRequest } = toSession(row);

  if (lastRequest === null) {
    return null;
  }

  return (
    <time dateTime={lastRequest}>
      {format({ date: lastRequest, formatString: 'LT' })}
    </time>
  );
};

export default LastRequestCell;
