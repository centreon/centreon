import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';

import { moveImagesDialogAtom } from '../atoms';
import { labelMove } from '../translatedLabels';
import FormFooter from './FormFooter';

// The footer of the move form.
const MoveImagesButtons = (): ReactElement => {
  const setDialog = useSetAtom(moveImagesDialogAtom);

  return (
    <FormFooter
      onCancel={() => setDialog((dialog) => ({ ...dialog, isOpen: false }))}
      submitLabel={labelMove}
    />
  );
};

export default MoveImagesButtons;
