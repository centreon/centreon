import { object } from 'yup';

import type { Form } from '../../models';

// Placeholder until the form lands (MON-219819): Add opens an empty panel,
// as the Services listing shipped before its form.
export const form: Form = {
  defaultValues: {},
  groups: [],
  inputs: [],
  validationSchema: object()
};
