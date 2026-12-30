import { object } from 'yup';

import type { Form } from '../../models';

// The fields, their layout and validation are the form subtask's
// (MON-218169): until then, a row or the add button opens an empty panel.
export const form: Form = {
  defaultValues: {},
  groups: [],
  inputs: [],
  validationSchema: object()
};
