import { LoadingSkeleton } from '@centreon/ui';

import type { ReactElement } from 'react';

import { useFolders } from '../hooks/useFolders';
import UploadForm from './UploadForm';

// Stays open once done, to show what happened to each file.
const UploadPanel = (): ReactElement => {
  const { folders, isLoading } = useFolders();

  return (
    <div className="p-5">
      {isLoading ? (
        <LoadingSkeleton height={160} variant="rectangular" width="100%" />
      ) : (
        <UploadForm folders={folders} />
      )}
    </div>
  );
};

export default UploadPanel;
