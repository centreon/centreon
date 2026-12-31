import {
  getAcknowledgmentTimeoutBlock,
  getEventHandlerBlock,
  getFlappingBlock,
  getFreshnessBlock,
  getObsessRetainAndStalkingBlock
} from '../../../ResourceForm/fieldBlocks/dataProcessing';
import { getCommentBlock } from '../../../ResourceForm/fieldBlocks/extendedInfos';
import type { FormValues } from '../../../ResourceForm/models';
import { serviceTemplateFormCommandsEndpoint } from '../../api/endpoints';
import { labelMustBeIntegerBetweenZeroAndOneHundred } from '../../translatedLabels';
import { serviceTemplateResource as resource } from './resource';

// Where the service templates API keeps the data processing, and the comment
// with it, as the services API does.
const advancedGroup = 'advanced';

// As the Services form: a Centreon Monitoring Agent check command forces the
// freshness check. The command is the check command block's value
// (`checkOptions`, Service monitoring properties): without it, never forced.
const hasCentreonMonitoringAgentCommand = (values: FormValues): boolean =>
  (
    values.checkOptions as {
      command?: { isCentreonMonitoringAgent?: boolean } | null;
    } | null
  )?.command?.isCentreonMonitoringAgent === true;

// As the Services form: process perf data and parallel check are left out; Services cloud rules apply.
export const advancedBlocks = [
  getEventHandlerBlock({
    apiGroup: advancedGroup,
    commandsEndpoint: serviceTemplateFormCommandsEndpoint,
    resource,
    withArgumentsRules: true
  }),
  getFreshnessBlock({
    apiGroup: advancedGroup,
    isForced: hasCentreonMonitoringAgentCommand,
    resource
  }),
  getAcknowledgmentTimeoutBlock({ apiGroup: advancedGroup, resource }),
  getFlappingBlock({
    apiGroup: advancedGroup,
    maxThreshold: {
      max: 100,
      message: labelMustBeIntegerBetweenZeroAndOneHundred
    },
    resource
  }),
  getObsessRetainAndStalkingBlock({ apiGroup: advancedGroup, resource }),
  getCommentBlock({ apiGroup: advancedGroup, resource })
] as const;
