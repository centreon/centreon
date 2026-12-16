import routeMap from '../../../reactRoutes/routeMap';
import {
  labelCurves,
  labelTemplates,
  labelVirtualMetrics
} from './translatedLabels';

// The performance pages next to one another; virtual metrics are still legacy.
export const performancesNavbar = [
  { label: labelTemplates, link: routeMap.performanceTemplates },
  { label: labelCurves, link: routeMap.performanceCurves },
  { label: labelVirtualMetrics, link: '/main.php?p=20408' }
];
