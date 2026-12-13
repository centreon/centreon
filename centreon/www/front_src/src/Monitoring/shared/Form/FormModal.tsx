import { Modal } from '@centreon/ui/components';

import {
  type PrimitiveAtom,
  useAtom,
  useAtomValue,
  useSetAtom,
  type WritableAtom
} from 'jotai';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { labelDiscard, labelKeepEditing } from '../translatedLabels';

interface Props {
  atoms: {
    closeModalAtom: WritableAtom<null, [], void>;
    isDirtyAtom: PrimitiveAtom<boolean>;
    isDiscardConfirmationOpenAtom: PrimitiveAtom<boolean>;
    isOpenAtom: PrimitiveAtom<boolean>;
  };
  children: ReactNode;
  labels: { discardDescription: string; discardTitle: string; title: string };
  size: 'medium' | 'large';
}

// An add form in a modal. What was typed is not lost on a stray Escape or
// backdrop click: closing a changed form asks first.
const FormModal = ({ atoms, children, labels, size }: Props): JSX.Element => {
  const { t } = useTranslation();
  const isOpen = useAtomValue(atoms.isOpenAtom);
  const closeModal = useSetAtom(atoms.closeModalAtom);
  const isFormDirty = useAtomValue(atoms.isDirtyAtom);
  const [isDiscardConfirmationOpen, setIsDiscardConfirmationOpen] = useAtom(
    atoms.isDiscardConfirmationOpenAtom
  );

  const requestClose = (): void => {
    if (isFormDirty) {
      setIsDiscardConfirmationOpen(true);

      return;
    }

    closeModal();
  };

  return (
    <>
      <Modal onClose={requestClose} open={isOpen} size={size}>
        <Modal.Header>{t(labels.title)}</Modal.Header>
        {/* Unmounted by the modal once its closing transition ends, so the
            form stays drawn while it fades out and starts afresh at each
            opening. */}
        <Modal.Body>{children}</Modal.Body>
      </Modal>
      <Modal
        onClose={() => setIsDiscardConfirmationOpen(false)}
        open={isDiscardConfirmationOpen}
        size="small"
      >
        <Modal.Header>{t(labels.discardTitle)}</Modal.Header>
        <Modal.Body>{t(labels.discardDescription)}</Modal.Body>
        <Modal.Actions
          isDanger
          labels={{ cancel: t(labelKeepEditing), confirm: t(labelDiscard) }}
          onCancel={() => setIsDiscardConfirmationOpen(false)}
          onConfirm={closeModal}
        />
      </Modal>
    </>
  );
};

export default FormModal;
