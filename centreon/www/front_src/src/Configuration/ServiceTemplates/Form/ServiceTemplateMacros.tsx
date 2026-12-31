import type { InputPropsWithoutGroup } from '@centreon/ui';

import { type FormikValues, getIn } from 'formik';
import type { ReactElement } from 'react';

import Macros, {
  type InheritedMacrosConfig
} from '../../ConfigurationBase/Form/Macros';
import type { NamedEntity } from '../../ResourceForm/models';
import {
  getServiceTemplateMacrosEndpoint,
  serviceTemplatesBaseEndpoint
} from '../api/endpoints';
import { parentTemplateKey } from './inheritance';

// A template inherits the macros of its parent template and of its check
// command.
const inheritance: InheritedMacrosConfig = {
  baseEndpoint: serviceTemplatesBaseEndpoint,
  getCommandId: (values: FormikValues): number | null =>
    getIn(values, 'checkOptions.command')?.id ?? null,
  getTemplateIds: (values: FormikValues): Array<number> => {
    const template = getIn(values, parentTemplateKey) as NamedEntity | null;

    return template ? [template.id] : [];
  },
  getTemplateMacrosEndpoint: getServiceTemplateMacrosEndpoint,
  queryKey: 'service-template-form-template-macros'
};

// The template's macros, `$_SERVICE<NAME>$`.
const ServiceTemplateMacros = (props: InputPropsWithoutGroup): ReactElement => (
  <Macros {...props} inheritance={inheritance} />
);

export default ServiceTemplateMacros;
