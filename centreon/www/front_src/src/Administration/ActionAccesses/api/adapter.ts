import { toIds } from '../../../Configuration/ResourceForm/selector';
import type { FormValues, Payload } from '../models';

// The status is left out: the switches of the listing and of the panel write
// it on their own, and a new action access is enabled.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  access_group_ids: toIds(values.accessGroups),
  actions: values.actions,
  description: values.description.trim(),
  name: values.name.trim()
});
