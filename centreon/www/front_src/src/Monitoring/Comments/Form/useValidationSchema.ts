import { useTranslation } from 'react-i18next';
import { array, bool, object, type Schema, string } from 'yup';

import {
  labelCommentTooLong,
  labelRequired
} from '../../shared/translatedLabels';
import { commentMaxLength } from '../../shared/utils';
import type { CommentFormValues } from '../models';
import { labelResourcesRequired } from '../translatedLabels';

// What the API checks too: it stays the authority, this only spares a request
// it would refuse.
export const useValidationSchema = (): Schema<CommentFormValues> => {
  const { t } = useTranslation();

  // At least one resource, host or service: checked on both fields, as a user
  // allowed to comment only one kind is offered only that field.
  const hasResource = (
    resources: Array<unknown> | undefined,
    otherResources: Array<unknown> | undefined
  ): boolean => (resources?.length ?? 0) + (otherResources?.length ?? 0) > 0;

  return object({
    hosts: array().test(
      'resources',
      t(labelResourcesRequired),
      (hosts, { parent }) => hasResource(hosts, parent.services)
    ),
    persistent: object({ checked: bool() }),
    services: array().test(
      'resources',
      t(labelResourcesRequired),
      (services, { parent }) => hasResource(services, parent.hosts)
    ),
    text: string()
      .trim()
      .required(t(labelRequired))
      .max(commentMaxLength, t(labelCommentTooLong, { max: commentMaxLength }))
  }) as unknown as Schema<CommentFormValues>;
};
