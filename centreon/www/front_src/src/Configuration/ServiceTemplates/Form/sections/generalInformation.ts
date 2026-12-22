import { getLockedBlock } from '../../../ResourceForm/fieldBlocks/locked';
import { getServiceTemplateIdentityBlock } from '../blocks/serviceTemplateIdentity';
import { serviceTemplateResource as resource } from './resource';

// General information: the template's name and alias, and whether it is
// locked (read back only).
export const generalInformationBlocks = [
  getServiceTemplateIdentityBlock({ resource }),
  getLockedBlock()
] as const;
