import type { FormValues, Payload } from '../models';

// Nothing typed is null for the API, never an empty string. The usage is read
// only, so it is not sent. The default flag is sent only once switched on: left
// as opened, a save must not undo a change of the default made meanwhile.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  base: values.base,
  comment: values.comment.trim() || null,
  ...(values.isDefault !== values.wasDefault && {
    is_default: values.isDefault
  }),
  minimum_value:
    values.minimumValue.trim() === '' ? null : Number(values.minimumValue),
  name: values.name.trim()
});
