import type { ReportType } from './models';
import {
  labelBackToHost,
  labelBackToHostGroup,
  labelBackToServiceGroup,
  labelHost,
  labelHostGroup,
  labelSelectAHost,
  labelSelectAHostGroup,
  labelSelectAService,
  labelSelectAServiceGroup,
  labelService,
  labelServiceGroup
} from './translatedLabels';

// What can be reported on, in the order it is offered.
export const reportTypes: Array<ReportType> = [
  'host',
  'service',
  'hostGroup',
  'serviceGroup'
];

export const reportTypeLabels: Record<ReportType, string> = {
  host: labelHost,
  hostGroup: labelHostGroup,
  service: labelService,
  serviceGroup: labelServiceGroup
};

// Until a resource is picked.
export const selectionLabels: Record<ReportType, string> = {
  host: labelSelectAHost,
  hostGroup: labelSelectAHostGroup,
  service: labelSelectAService,
  serviceGroup: labelSelectAServiceGroup
};

// Nothing lies under a service: no way leads back to one.
export const backLabels: Record<Exclude<ReportType, 'service'>, string> = {
  host: labelBackToHost,
  hostGroup: labelBackToHostGroup,
  serviceGroup: labelBackToServiceGroup
};
