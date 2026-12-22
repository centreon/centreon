import { useTranslation } from 'react-i18next';
import { type ObjectSchema, object } from 'yup';

import { getSchemaShape } from '../../ResourceForm/blocks';
import { blocks } from './sections';

interface UseValidationSchemaState {
  validationSchema: ObjectSchema<object>;
}

// Built from the same context as the inputs (`useFormInputs`), so a block
// shown is a block validated.
const useValidationSchema = ({
  isAdditiveInheritanceEnabled,
  isCloudPlatform,
  isMassChange = false
}: {
  isAdditiveInheritanceEnabled: boolean;
  isCloudPlatform: boolean;
  isMassChange?: boolean;
}): UseValidationSchemaState => {
  const { t } = useTranslation();

  const validationSchema = object(
    getSchemaShape(blocks, {
      isAdditiveInheritanceEnabled,
      isCloudPlatform,
      isMassChange,
      t
    })
  );

  return { validationSchema };
};

export default useValidationSchema;
