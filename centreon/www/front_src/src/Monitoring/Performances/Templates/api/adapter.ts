import type { FormValues, Payload } from '../models';

// Nothing typed is null for the API, never an empty string. The usage is read
// only, so it is not sent.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  base: values.base,
  comment: values.comment.trim() || null,
  is_default: values.isDefault,
  minimum_value:
    values.minimumValue.trim() === '' ? null : Number(values.minimumValue),
  name: values.name.trim()
});
