import type { ReportType } from './models';
import {
  labelHost,
  labelHostGroup,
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
