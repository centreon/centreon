import { Listing as ListingComponent } from '@centreon/ui';
import { userPermissionsAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import type { ConnectedUser } from '../models';
import { labelNoConnectedUser } from '../translatedLabels';
import ReloadBar from './ReloadBar';
import { useColumns } from './useColumns';

interface Props {
  isFetching: boolean;
  users: Array<ConnectedUser>;
}

const Listing = ({ isFetching, users }: Props): ReactElement => {
  const { t } = useTranslation();
  const canReload =
    !!useAtomValue(userPermissionsAtom)
      ?.administration_access_rules_reload_write;
  const columns = useColumns({ canReload });
  const [selectedIds, setSelectedIds] = useState<Array<number>>([]);

  const selectedUsers = users.filter(({ id }) => selectedIds.includes(id));

  // A user who logged out leaves the selection, for good.
  if (selectedUsers.length < selectedIds.length) {
    setSelectedIds(selectedUsers.map(({ id }) => id));
  }

  return (
    <ListingComponent<ConnectedUser>
      actions={
        canReload ? (
          <ReloadBar
            onReloaded={() => setSelectedIds([])}
            selectedUsers={selectedUsers}
          />
        ) : undefined
      }
      actionsBarMemoProps={[selectedUsers]}
      checkable={canReload}
      columns={columns}
      labelNoResultFound={t(labelNoConnectedUser)}
      loading={isFetching}
      onSelectRows={(rows) => setSelectedIds(rows.map(({ id }) => id))}
      paginated={false}
      rows={users}
      selectedRows={selectedUsers}
      totalRows={users.length}
    />
  );
};

export default Listing;
