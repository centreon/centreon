import { Form, useSnackbar } from '@centreon/ui';

import type { FormikHelpers } from 'formik';
import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { imageNameTakenCode, isNameTaken } from '../api/errors';
import { isImageFormDirtyAtom } from '../atoms';
import { useFolders } from '../hooks/useFolders';
import { useUpdateImage } from '../hooks/useUpdateImage';
import type { ImageDetails, ImageFormValues } from '../models';
import { labelImageUpdated, labelNameTaken } from '../translatedLabels';
import { toUpdateImagePayload } from '../utils';
import { EditedImageContext } from './EditedImageContext';
import EditImageButtons from './EditImageButtons';
import { useImageFormInputs, useImageValidationSchema } from './useImageForm';

interface Props {
  image: ImageDetails;
}

// Renames, moves or comments the image. Each keeps its id, so the objects
// that show it keep their icon.
const EditImageForm = ({ image }: Props): ReactElement => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage } = useSnackbar();
  const { folders } = useFolders();
  const { update } = useUpdateImage();

  const isDirty = useAtomValue(isImageFormDirtyAtom);

  const { groups, inputs } = useImageFormInputs(folders);
  const validationSchema = useImageValidationSchema(image.name);

  // What the form starts from: the image as loaded, and as reloaded while
  // nothing is being changed. While changes are under way, a reload, as after
  // a move by dragging or from the listing, does not start the form over and
  // lose them.
  const loadedValues: ImageFormValues = {
    comment: image.comment ?? '',
    folder: { id: image.folder.id, name: image.folder.name },
    name: image.name
  };
  const [initialValues, setInitialValues] = useState(loadedValues);
  if (!isDirty && !equals(initialValues, loadedValues)) {
    setInitialValues(loadedValues);
  }

  const submit = async (
    values: ImageFormValues,
    { resetForm, setFieldError, setSubmitting }: FormikHelpers<ImageFormValues>
  ): Promise<void> => {
    // Only what the user changed: a move made meanwhile elsewhere stays.
    const payload = toUpdateImagePayload({
      image: {
        comment: initialValues.comment,
        folder: initialValues.folder ?? image.folder,
        name: initialValues.name
      },
      values: {
        comment: values.comment,
        folderId: values.folder?.id ?? null,
        name: values.name
      }
    });
    const error = await update(image.id, payload);

    setSubmitting(false);

    if (error) {
      // A name taken is told on the field; another conflict, such as an image
      // whose stored name holds a path, in the API's words. Any other
      // refusal is reported by the request itself.
      if (isNameTaken({ code: imageNameTakenCode, error })) {
        setFieldError('name', t(labelNameTaken));
      } else if (error.statusCode === 409) {
        showErrorMessage(error.message);
      }

      return;
    }

    // Saved, the values are those the form starts from.
    resetForm({ values });
    showSuccessMessage(t(labelImageUpdated));
  };

  return (
    <EditedImageContext.Provider value={image}>
      <Form<ImageFormValues>
        Buttons={EditImageButtons}
        groups={groups}
        initialValues={initialValues}
        inputs={inputs}
        submit={submit}
        validationSchema={validationSchema}
      />
    </EditedImageContext.Provider>
  );
};

export default EditImageForm;
