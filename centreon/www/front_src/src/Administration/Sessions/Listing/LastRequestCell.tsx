import {
  type ComponentColumnProps,
  useLocaleDateTimeFormat
} from '@centreon/ui';

import type { ReactElement } from 'react';

import { toSession } from './toSession';

// The date and time of the last request, in the user's time zone and format:
// a time alone cannot tell a session idle since yesterday.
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
      {format({ date: lastRequest, formatString: 'LLL' })}
    </time>
  );
};

export default LastRequestCell;
