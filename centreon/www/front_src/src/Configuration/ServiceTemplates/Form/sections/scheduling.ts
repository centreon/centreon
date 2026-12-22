import {
  getActionUrlBlock,
  getNotesAndIconsBlock
} from '../../../ResourceForm/fieldBlocks/extendedInfos';
import {
  getActiveAndPassiveChecksBlock,
  getCheckPeriodAndIntervalsBlock
} from '../../../ResourceForm/fieldBlocks/scheduling';
import {
  serviceTemplateFormMediasEndpoint,
  serviceTemplateFormTimePeriodsEndpoint
} from '../../api/endpoints';
import { serviceTemplateResource as resource } from './resource';

// Where the service templates API keeps the scheduling options and most of
// the extended informations, as the services API does.
const monitoringEngineGroup = 'monitoring_engine';

// As a service's monitoring engine, minus the geo coordinates a template never has; cloud drops the Yes/No/Default buttons.
export const schedulingBlocks = [
  getNotesAndIconsBlock({
    apiGroup: monitoringEngineGroup,
    mediasEndpoint: serviceTemplateFormMediasEndpoint,
    resource
  }),
  getActionUrlBlock({ apiGroup: monitoringEngineGroup, resource }),
  getCheckPeriodAndIntervalsBlock({
    apiGroup: monitoringEngineGroup,
    resource,
    timePeriodsEndpoint: serviceTemplateFormTimePeriodsEndpoint
  }),
  getActiveAndPassiveChecksBlock({
    apiGroup: monitoringEngineGroup,
    resource,
    withVolatile: true
  })
] as const;
