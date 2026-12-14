import type { FormValues } from '../../ResourceForm/models';

// The form key of the template's one parent template, which the template
// block fills with `{ id, name } | null`. The check command and the macros
// read it: a parent brings a command and macros of its own.
export const parentTemplateKey = 'template';

// A template may be partial: its parent may bring no command either. The
// form cannot tell without fetching the chain, so a parent counts as one, as
// the legacy form let the arguments be filled with a parent only.
export const hasParentTemplate = (values: FormValues): boolean =>
  !!values[parentTemplateKey];
