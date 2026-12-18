import { getCheckCommandBlock } from '../../../ResourceForm/fieldBlocks/checkCommand';
import { getMacrosBlock } from '../../../ResourceForm/fieldBlocks/macros';
import { getTemplateBlock } from '../../../ResourceForm/fieldBlocks/template';
import {
  serviceTemplateFormCommandsEndpoint,
  serviceTemplateFormServiceTemplatesEndpoint
} from '../../api/endpoints';
import { labelTemplate } from '../../translatedLabels';
import { hasParentTemplate } from '../inheritance';
import ParentTemplate from '../ParentTemplate';
import ServiceTemplateMacros from '../ServiceTemplateMacros';
import { serviceTemplateResource as resource } from './resource';

// Service monitoring properties: the check command and its arguments, the
// parent template and the custom macros.
export const monitoringPropertiesBlocks = [
  // Never required, unlike a service's: a template may be partial. The
  // arguments go with a command, the template's own or its parent's.
  getCheckCommandBlock({
    endpoint: serviceTemplateFormCommandsEndpoint,
    hasInheritedCommand: hasParentTemplate,
    resource,
    validateArguments: true
  }),
  // Optional, on a cloud platform too. Leaves the edited template and its
  // descendants out of the choices.
  getTemplateBlock({
    Component: ParentTemplate,
    endpoint: serviceTemplateFormServiceTemplatesEndpoint,
    label: labelTemplate,
    payloadKey: 'service_template_id',
    resource
  }),
  // No value required, as the legacy form: a template often declares a macro
  // its services fill in.
  getMacrosBlock({
    Component: ServiceTemplateMacros,
    prefix: '$_SERVICE',
    reservedNames: ['$_SERVICECRITICALITY_LEVEL$', '$_SERVICECRITICALITY_ID$'],
    resource
  })
] as const;
