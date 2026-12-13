import { Form, useSnackbar } from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { type FormikHelpers, useFormikContext } from 'formik';
import { useStore } from 'jotai';
import { useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { isImageFormDirtyAtom } from '../atoms';
import { useFolders } from '../hooks/useFolders';
import { useUpdateImage } from '../hooks/useUpdateImage';
import type { ImageDetails, ImageFormValues } from '../models';
import {
  labelImageUpdated,
  labelNameTaken,
  labelSave
} from '../translatedLabels';
import { toUpdateImagePayload } from '../utils';
import { useImageFormInputs, useImageValidationSchema } from './useImageForm';

const Buttons = (): JSX.Element => {
  const { t } = useTranslation();
  const store = useStore();
  const { dirty, isSubmitting, isValid, submitForm } = useFormikContext();

  // Mirrors Formik's dirty flag into the store, which the form does not
  // otherwise reach: the panel also closes from outside the form (Escape,
  // close button) and must know whether to confirm.
  useEffect(() => {
    store.set(isImageFormDirtyAtom, dirty);

    return () => store.set(isImageFormDirtyAtom, false);
  }, [dirty, store]);

  return (
    <div className="flex justify-end pt-2">
      <Button
        disabled={!dirty || !isValid || isSubmitting}
        onClick={submitForm}
        size="small"
      >
        {t(labelSave)}
      </Button>
    </div>
  );
};

interface Props {
  image: ImageDetails;
}

// Renames, moves or comments the image. Each keeps its id, so the objects
// that show it keep their icon.
const EditImageForm = ({ image }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const { folders } = useFolders();
  const { update } = useUpdateImage();

  const { groups, inputs } = useImageFormInputs(folders);
  const validationSchema = useImageValidationSchema();

  const submit = async (
    values: ImageFormValues,
    { setFieldError, setSubmitting }: FormikHelpers<ImageFormValues>
  ): Promise<void> => {
    const payload = toUpdateImagePayload({
      image,
      values: {
        comment: values.comment,
        folderId: values.folder?.id ?? null,
        name: values.name
      }
    });
    const error = await update(image.id, payload);

    setSubmitting(false);

    if (error) {
      // Any other refusal is reported by the request itself.
      if (error.statusCode === 409) {
        setFieldError('name', t(labelNameTaken));
      }

      return;
    }

    showSuccessMessage(t(labelImageUpdated));
  };

  return (
    <Form<ImageFormValues>
      Buttons={Buttons}
      groups={groups}
      initialValues={{
        comment: image.comment ?? '',
        folder: image.folder,
        name: image.name
      }}
      inputs={inputs}
      submit={submit}
      validationSchema={validationSchema}
    />
  );
};

export default EditImageForm;
