import { useAtomValue, useSetAtom } from 'jotai';
import type { ReactElement } from 'react';

import { folderFormAtom } from '../atoms';
import { labelCreate, labelSave } from '../translatedLabels';
import FormFooter from './FormFooter';

// The footer of the folder form: Create for a new folder, Save otherwise.
const FolderFormButtons = (): ReactElement => {
  const { folder } = useAtomValue(folderFormAtom);
  const setFolderForm = useSetAtom(folderFormAtom);

  return (
    <FormFooter
      onCancel={() => setFolderForm((form) => ({ ...form, isOpen: false }))}
      submitLabel={folder === null ? labelCreate : labelSave}
    />
  );
};

export default FolderFormButtons;
