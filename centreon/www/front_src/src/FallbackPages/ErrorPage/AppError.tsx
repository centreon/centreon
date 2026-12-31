import type { ReactElement } from 'react';

import NewVersionAvailable from './NewVersionAvailable';
import UnexpectedError from './UnexpectedError';
import { useChunkLoadErrorRecovery } from './useChunkLoadErrorRecovery';

interface Props {
  error: unknown;
  fullPage?: boolean;
}

// What an error boundary shows for the error it caught.
const AppError = ({ error, fullPage }: Props): ReactElement | null => {
  const recovery = useChunkLoadErrorRecovery(error);

  if (recovery === 'reloading') {
    return null;
  }

  if (recovery === 'newVersion') {
    return <NewVersionAvailable error={error} fullPage={fullPage} />;
  }

  return <UnexpectedError error={error} fullPage={fullPage} />;
};

export default AppError;
