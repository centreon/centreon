import type { FormValues } from '../../ResourceForm/models';

// Form key of the parent template ({ id, name } | null); read by the check command and macros.
export const parentTemplateKey = 'template';

// A parent may itself supply the command, so a parent counts as an inherited command (as legacy).
export const hasParentTemplate = (values: FormValues): boolean =>
  !!values[parentTemplateKey];
