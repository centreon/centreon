import { toIds } from '../../../Configuration/ResourceForm/selector';
import type { FormValues, Payload } from '../models';

// The status is left out: the switches of the listing and of the panel write
// it on their own, and a new menu access is enabled.
export const adaptFormToApiPayload = (values: FormValues): Payload => ({
  access_group_ids: toIds(values.accessGroups),
  alias: values.alias.trim(),
  comment: values.comment,
  name: values.name.trim(),
  pages: Object.entries(values.pages).map(([id, right]) => ({
    id: Number(id),
    right
  }))
});
