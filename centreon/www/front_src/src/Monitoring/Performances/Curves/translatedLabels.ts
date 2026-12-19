// Page
export const labelCurves = 'Curves';
export const labelCurvesDescription =
  'How each metric is drawn in every performance graph';
export const labelTemplates = 'Templates';
export const labelVirtualMetrics = 'Virtual metrics';
export const labelWelcomeToCurves = 'Welcome to the Curves page';
export const labelWelcomeDescription =
  'A curve sets the colour, the filling and the legend of a metric in every performance graph, from Resource Status to dashboards. Metrics no curve matches are drawn with the default curve.';
export const labelAddCurve = 'Add a curve';

// Listing
export const labelName = 'Name';
export const labelMetricName = 'Metric name';
export const labelScope = 'Scope';
export const labelLegend = 'Legend';
export const labelStyle = 'Style';
export const labelDefault = 'Default';
export const labelAllServices = 'All services';
export const labelRandomColor = 'Random colour';
export const labelFilled = 'Filled';
export const labelStacked = 'Stacked';
export const labelStackedAt = 'Stacked, order {{order}}';
export const labelInverted = 'Inverted';
export const labelWildcard = 'Wildcard: matches any characters';
export const labelMakeDefault = 'Make default';
export const labelDefaultCurveChanged = 'Default curve changed';

// Form sections
export const labelGeneral = 'General';
export const labelAppearance = 'Appearance';

// General
export const labelMetricNameHelper =
  '* matches any characters, as in traffic_*';
export const labelAppliesTo = 'Applies to';
export const labelOneService = 'One service';
export const labelService = 'Service';
export const labelServiceScopeHelper =
  'On the metrics of this service, it takes precedence over a curve for all services';
export const labelDefaultCurve = 'Default curve';
export const labelDefaultCurveHelper =
  'Styles every metric no other curve matches. It has no legend: the metric name is shown.';
export const labelDefaultCurveLocked =
  'Make another curve the default to change this one.';
export const labelComment = 'Comment';

// Appearance
export const labelColorMode = 'Colour';
export const labelManual = 'Manual';
export const labelRandom = 'Random';
export const labelRandomColorHelper =
  'A colour is picked for each metric the first time it is drawn, then kept.';
export const labelLineColor = 'Line colour';
export const labelFillArea = 'Fill the area under the curve';
export const labelAreaColor = 'Area colour';
export const labelAreaColorPlaceholder = 'Same as the line colour';
export const labelTransparency = 'Transparency';
export const labelStackCurve = 'Stack on the other stacked curves';
export const labelOrder = 'Order';
export const labelInvertCurve = 'Draw below the axis';
export const labelPickColor = 'Pick a colour: {{label}}';
export const labelPreview = 'Preview';

// Legend
export const labelLegendName = 'Legend name';
export const labelLegendNameHelper =
  'Shown in the graph legend instead of the metric name';
export const labelDefaultCurveLegendHelper =
  'The default curve has no legend name: the metric name is shown.';
export const labelLegendValues = 'Values shown in the legend';
export const labelShowMinimum = 'Minimum';
export const labelShowMaximum = 'Maximum';
export const labelShowAverage = 'Average';
export const labelRoundMinMax = 'Round the minimum and maximum';

// Validation
export const labelRequired = 'Required';
export const labelInvalidColor = 'Must be a hexadecimal colour, as #1A2B3C';
export const labelMaxLength = 'At most {{max}} characters';
export const labelForbiddenCharacters =
  'Must not contain <, > nor control characters';
export const labelMaxBytes = 'At most {{max}} bytes';
export const labelUnreadableMetricName =
  'Read as a regular expression by the graphs: escape its special characters with \\';
export const labelBetween = 'Between {{min}} and {{max}}';
export const labelInteger = 'Must be a whole number';
