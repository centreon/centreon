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

// Monitoring engine / Scheduling options: the note, its link, the icon and the
// action URL, without the geographic coordinates a template never has; then
// the check period, the check counts and intervals, and the Yes / No / Default
// buttons a cloud platform leaves out.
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
