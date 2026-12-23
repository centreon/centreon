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
  // Never required: a template may be partial; args come with a command, own or inherited.
  getCheckCommandBlock({
    endpoint: serviceTemplateFormCommandsEndpoint,
    hasInheritedCommand: hasParentTemplate,
    resource,
    validateArguments: true
  }),
  // Optional (cloud too); excludes the edited template and its descendants.
  getTemplateBlock({
    Component: ParentTemplate,
    endpoint: serviceTemplateFormServiceTemplatesEndpoint,
    label: labelTemplate,
    payloadKey: 'service_template_id',
    resource
  }),
  // No value required: a template often declares a macro its services fill in.
  getMacrosBlock({
    Component: ServiceTemplateMacros,
    prefix: '$_SERVICE',
    reservedNames: ['$_SERVICECRITICALITY_LEVEL$', '$_SERVICECRITICALITY_ID$'],
    resource
  })
] as const;
