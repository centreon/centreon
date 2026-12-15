import { Form, useSnackbar } from '@centreon/ui';
import {
  type Downtime as DowntimeDefaults,
  defaultDowntime,
  downtimeAtom,
  userAtom
} from '@centreon/ui-context';

import type { FormikHelpers } from 'formik';
import type { TFunction } from 'i18next';
import { useAtomValue, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import PublishedActions from '../../shared/Form/PublishedActions';
import {
  addFormResourcesAtom,
  closeAddFormAtom,
  downtimeFormActionsAtom,
  isDowntimeFormDirtyAtom
} from '../atoms';
import { useAddDowntimes } from '../hooks/useAddDowntimes';
import { usePermissions } from '../hooks/usePermissions';
import type { DowntimeFormValues } from '../models';
import {
  labelDowntimeRequested,
  labelDowntimeSetBy
} from '../translatedLabels';
import {
  toAddDowntimesPayload,
  toDurationInput,
  toFieldViolations
} from '../utils';
import { useFormInputs } from './useFormInputs';
import { useValidationSchema } from './useValidationSchema';

// The form opens filled in, and a deep link may name its resource already: it
// can be sent as it opens.
const Actions = (): JSX.Element => (
  <PublishedActions
    atoms={{
      formActionsAtom: downtimeFormActionsAtom,
      isDirtyAtom: isDowntimeFormDirtyAtom
    }}
    requiresChange={false}
  />
);

interface InitialValuesParameters {
  alias: string;
  defaults: DowntimeDefaults;
  resources: Pick<DowntimeFormValues, 'hosts' | 'services'>;
  t: TFunction;
}

// The values the form opens with: a window from now for the default duration
// set in Administration > Parameters > Monitoring, the default kind and
// services option set there, and the comment Resource Status writes.
const getInitialValues = ({
  alias,
  defaults,
  resources,
  t
}: InitialValuesParameters): DowntimeFormValues => {
  const startTime = new Date();

  return {
    comment: t(labelDowntimeSetBy, {
      alias,
      interpolation: { escapeValue: false }
    }),
    duration: toDurationInput(defaults.duration),
    endTime: new Date(startTime.getTime() + defaults.duration * 1000),
    hostGroups: [],
    kind: defaults.fixed ? 'fixed' : 'flexible',
    pollers: [],
    serviceGroups: [],
    startTime,
    withServices: { checked: defaults.with_services },
    ...resources
  };
};

// Mounted only while the panel is open, so that each opening starts from
// now. The initial values are read once, Formik resetting the form whenever
// they change, but for the platform defaults: a deep link may open the form
// before they arrive.
const AddDowntimeForm = (): JSX.Element => {
  const { t } = useTranslation();
  const { showErrorMessage, showSuccessMessage } = useSnackbar();
  const closeForm = useSetAtom(closeAddFormAtom);
  const resources = useAtomValue(addFormResourcesAtom);
  const defaults = useAtomValue(downtimeAtom);
  const isDirty = useAtomValue(isDowntimeFormDirtyAtom);
  const { alias, timezone } = useAtomValue(userAtom);
  const { canScheduleServices } = usePermissions();

  const [initialValues, setInitialValues] = useState(() =>
    getInitialValues({ alias, defaults, resources, t })
  );
  const [awaitsDefaults, setAwaitsDefaults] = useState(
    defaults === defaultDowntime
  );

  // Applied once, and only over values the user has not changed yet.
  if (awaitsDefaults && defaults !== defaultDowntime) {
    setAwaitsDefaults(false);
    if (!isDirty) {
      setInitialValues(getInitialValues({ alias, defaults, resources, t }));
    }
  }
  const { groups, inputs } = useFormInputs();
  const validationSchema = useValidationSchema();
  const { addDowntimes } = useAddDowntimes();

  const submit = async (
    values: DowntimeFormValues,
    {
      setFieldError,
      setFieldTouched,
      setSubmitting
    }: FormikHelpers<DowntimeFormValues>
  ): Promise<void> => {
    const response = await addDowntimes(
      toAddDowntimesPayload(values, { canScheduleServices, timezone })
    );

    setSubmitting(false);

    // Refused, the form stays open with what was typed. A 422 tells what is
    // wrong with which fields: shown on them, the rest in a message.
    if (response?.statusCode === 422) {
      const { fields, others } = toFieldViolations(response.message);

      Object.entries(fields).forEach(([field, message]) => {
        setFieldTouched(field, true, false);
        setFieldError(field, message);
      });
      if (others.length > 0) {
        showErrorMessage(others.join(' '));
      }

      return;
    }

    if (response) {
      return;
    }

    showSuccessMessage(t(labelDowntimeRequested));
    closeForm();
  };

  return (
    <Form<DowntimeFormValues>
      Buttons={Actions}
      groups={groups}
      initialValues={initialValues}
      inputs={inputs}
      submit={submit}
      validateOnMount
      validationSchema={validationSchema}
    />
  );
};

export default AddDowntimeForm;
