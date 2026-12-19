import {
  type ComponentColumnProps,
  useLocaleDateTimeFormat
} from '@centreon/ui';

import type { ReactElement } from 'react';

import { toSession } from './toSession';

// As the legacy page put it.
export const neverSynchronized = '-';

// For an LDAP user, when their data was last read from the directory, or a
// dash when never. Empty for the other users.
const LastLdapSyncCell = ({
  row
}: ComponentColumnProps): ReactElement | null => {
  const { format } = useLocaleDateTimeFormat();
  const { ldap } = toSession(row);

  if (ldap === null) {
    return null;
  }

  if (ldap.lastSynchronization === null) {
    return <span>{neverSynchronized}</span>;
  }

  return (
    <time dateTime={ldap.lastSynchronization}>
      {format({ date: ldap.lastSynchronization, formatString: 'LLL' })}
    </time>
  );
};

export default LastLdapSyncCell;
