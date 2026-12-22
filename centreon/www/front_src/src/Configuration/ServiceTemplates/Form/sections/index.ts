import {
  getAvailableBlocks,
  getInputBlocks
} from '../../../ResourceForm/blocks';
import type {
  Blocks,
  DetailOfBlocks,
  PlatformContext,
  SectionContext
} from '../../../ResourceForm/models';
import { advancedBlocks } from './advanced';
import { generalInformationBlocks } from './generalInformation';
import { monitoringPropertiesBlocks } from './monitoringProperties';
import { notificationsBlocks } from './notifications';
import { relationsBlocks } from './relations';
import { schedulingBlocks } from './scheduling';

export { serviceTemplateResource } from './resource';

// The blocks of fields the service template form edits, one file per section
// of the design. The sections it shows them in, and their order, are
// `../layout.ts`'s.
export const blocks = [
  ...generalInformationBlocks,
  ...monitoringPropertiesBlocks,
  ...relationsBlocks,
  ...schedulingBlocks,
  ...notificationsBlocks,
  ...advancedBlocks
] as const;

// Each available block, as a section of the data.
export const getAvailableSections = (
  context: PlatformContext
): Array<{ section: (typeof blocks)[number] }> =>
  getAvailableBlocks(blocks, context).map((section) => ({ section }));

// Every input block the available blocks hand over.
export const getBlocks = (context: SectionContext): Blocks =>
  getInputBlocks(blocks, context);

// What the form opens on: the fields every block reads back.
export type ServiceTemplateDetail = DetailOfBlocks<typeof blocks>;

export type {
  BlockId,
  Blocks,
  FieldBlock,
  FormValues,
  PlatformContext,
  SectionContext
} from '../../../ResourceForm/models';
