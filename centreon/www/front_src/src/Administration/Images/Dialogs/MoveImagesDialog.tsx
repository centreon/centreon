import { Form } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import type { FormikHelpers } from 'formik';
import { useAtom, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { moveImagesDialogAtom, selectedImagesAtom } from '../atoms';
import { useFolders } from '../hooks/useFolders';
import { useMoveImages } from '../hooks/useImageBatches';
import {
  labelMove,
  labelMoveDescription,
  labelMoveImagesTitle,
  labelMoveImageTitle
} from '../translatedLabels';
import FormFooter from './FormFooter';
import {
  type MoveFormValues,
  useMoveFormInputs,
  useMoveValidationSchema
} from './useMoveForm';

const initialValues: MoveFormValues = { folder: null };

const Buttons = (): JSX.Element => {
  const setDialog = useSetAtom(moveImagesDialogAtom);

  return (
    <FormFooter
      onCancel={() => setDialog((dialog) => ({ ...dialog, isOpen: false }))}
      submitLabel={labelMove}
    />
  );
};

// Moves one image, or a selection, to another folder. The keyboard's way to
// what dragging an image onto a folder does.
const MoveImagesDialog = (): JSX.Element => {
  const { t } = useTranslation();
  const [{ images, isOpen }, setDialog] = useAtom(moveImagesDialogAtom);
  const [selected, setSelected] = useAtom(selectedImagesAtom);
  const { folders } = useFolders();
  const { move } = useMoveImages();

  const { groups, inputs } = useMoveFormInputs({
    currentFolderIds: images.map(({ folder }) => folder.id),
    folders
  });
  const validationSchema = useMoveValidationSchema();

  const close = (): void => setDialog({ images, isOpen: false });

  const submit = async (
    { folder }: MoveFormValues,
    { setSubmitting }: FormikHelpers<MoveFormValues>
  ): Promise<void> => {
    if (folder === null) {
      return;
    }

    const ids = images.map(({ id }) => id);
    const failedIds = await move(ids, folder.id);
    const movedIds = ids.filter((id) => !failedIds.includes(id));

    setSubmitting(false);
    // Moved, the images may leave the page: they leave the selection too.
    setSelected(selected.filter(({ id }) => !movedIds.includes(id)));
    close();
  };

  return (
    <Modal onClose={close} open={isOpen} size="medium">
      <Modal.Header>
        {images.length === 1
          ? t(labelMoveImageTitle)
          : t(labelMoveImagesTitle, { count: images.length })}
      </Modal.Header>
      <Modal.Body>
        <p className="mt-0 mb-4 text-sm text-text-secondary">
          {t(labelMoveDescription)}
        </p>
        <Form<MoveFormValues>
          Buttons={Buttons}
          groups={groups}
          initialValues={initialValues}
          inputs={inputs}
          submit={submit}
          validationSchema={validationSchema}
        />
      </Modal.Body>
    </Modal>
  );
};

export default MoveImagesDialog;
