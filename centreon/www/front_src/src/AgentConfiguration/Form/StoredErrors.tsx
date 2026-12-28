import { setNestedObjectValues, useFormikContext } from 'formik';
import { isEmpty, isNil } from 'ramda';
import { useEffect } from 'react';

import type { AgentConfigurationForm } from '../models';

// Shows what an agent holds that is no longer accepted, as soon as it opens and
// again once its changes are reset.
const StoredErrors = (): null => {
  const { dirty, initialValues, setTouched, validateForm, values } =
    useFormikContext<AgentConfigurationForm>();

  useEffect(() => {
    if (isNil(values.id) || dirty) {
      return;
    }

    validateForm().then((errors) => {
      if (!isEmpty(errors)) {
        setTouched(setNestedObjectValues(errors, true), false);
      }
    });
  }, [dirty, initialValues]);

  return null;
};

export default StoredErrors;
