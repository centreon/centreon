import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { DataTable, PageHeader, PageLayout } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { isNil } from 'ramda';
import { type ReactElement, useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { ldapSynchronizationUserAtom, logoutUserAtom } from './atoms';
import LdapSynchronizationDialog from './Dialogs/LdapSynchronizationDialog';
import LogoutDialog from './Dialogs/LogoutDialog';
import { useSessions } from './hooks/useSessions';
import Listing from './Listing/Listing';
import LoadFailure from './Listing/LoadFailure';
import { labelSessions, labelSessionsLoadFailed } from './translatedLabels';

// Administration > Sessions: who is logged in and when they were last active;
// administrators also see from where and on which page. A user with the
// read-write access logs a user out, or has an LDAP user synchronized.
const Page = (): ReactElement => {
  const { t } = useTranslation();
  const { data, hasFailed, isFetching, isLoading } = useSessions();
  const setLdapSynchronizationUser = useSetAtom(ldapSynchronizationUserAtom);
  const setLogoutUser = useSetAtom(logoutUserAtom);

  // The atoms outlive the page: a dialog left open must not come back on the
  // next visit.
  useEffect(
    () => (): void => {
      setLdapSynchronizationUser(null);
      setLogoutUser(null);
    },
    []
  );

  const renderBody = (): ReactElement => {
    if (isNil(data) && isLoading) {
      return <LoadingSkeleton />;
    }

    if (isNil(data)) {
      return <LoadFailure isFetching={isFetching} />;
    }

    return <Listing isFetching={isFetching} sessions={data.result} />;
  };

  return (
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title title={t(labelSessions)} />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        {/* Rendered even when empty: the body gives its first child a row
            sized to its content; the table taking that row would lose its
            height. */}
        <div>
          {/* After a failed reload, the sessions shown are those of the last
              successful load. */}
          {hasFailed && !isNil(data) && (
            <Alert className="mb-2" severity="warning">
              {t(labelSessionsLoadFailed)}
            </Alert>
          )}
        </div>
        <DataTable variant="listing">{renderBody()}</DataTable>
      </PageLayout.Body>
      <LdapSynchronizationDialog />
      <LogoutDialog />
    </PageLayout>
  );
};

export default Page;
