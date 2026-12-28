import { setNestedObjectValues, useFormikContext } from 'formik';
import { isEmpty, isNil } from 'ramda';
import { useEffect } from 'react';

import type { AgentConfigurationForm } from '../models';

// Shows what an agent holds that is no longer accepted as soon as it opens.
const StoredErrors = (): null => {
  const { setTouched, validateForm, values } =
    useFormikContext<AgentConfigurationForm>();

  useEffect(() => {
    if (isNil(values.id)) {
      return;
    }

    validateForm().then((errors) => {
      if (!isEmpty(errors)) {
        setTouched(setNestedObjectValues(errors, true), false);
      }
    });
  }, [values.id]);

  return null;
};

export default StoredErrors;
