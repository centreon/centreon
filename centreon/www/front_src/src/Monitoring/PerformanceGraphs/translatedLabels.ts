export const labelPerformanceGraphs = 'Graphs';
export const labelPerformanceGraphsDescription =
  'Explore the metrics of your hosts and services over time';
export const labelHosts = 'Hosts';
export const labelServices = 'Services';
export const labelMetrics = 'Metrics';
export const labelSearch = 'Search';
export const labelSelectHostsFirst = 'Select at least one host';
export const labelSelectServicesFirst = 'Select at least one service';
export const labelNoResult = 'No result';
export const labelSelectMetricsTitle = 'Select metrics to draw a chart';
export const labelSelectMetricsDescription =
  'Pick hosts, then services, then the metrics to compare. Metrics of several services can share one chart.';
export const labelTooManyMetrics =
  'You can draw up to 300 metrics at once: deselect some to add others';
export const labelLargeChart =
  'Charts with many curves are hard to read: hide curves from the legend to focus on some';
export const labelWarning = 'Warning';
export const labelCritical = 'Critical';
export const labelLast3Hours = 'Last 3 hours';
export const label3Hours = '3 hours';
export const labelLast12Hours = 'Last 12 hours';
export const label12Hours = '12 hours';
export const labelLast3Months = 'Last 3 months';
export const label3Months = '3 months';
export const labelLastYear = 'Last year';
export const label1Year = '1 year';
export const labelPerformanceGraph = 'Performance graph';
export const labelClear = 'Clear';
export const labelShowThresholds = 'Show thresholds';
export const labelMetricsOnHosts = '{{metrics}} metrics on {{hosts}} hosts';
export const labelLastDay = 'Last 24 hours';
export const label1Day = '1 day';
export const labelLast7Days = 'Last 7 days';
export const label7Days = '7 days';
export const labelLast31Days = 'Last 31 days';
export const label31Days = '31 days';
export const labelLast6Hours = 'Last 6 hours';
export const labelLastWeek = 'Last week';
export const labelLastMonth = 'Last month';
export const labelAnalyzeTrends = 'Analyze trends';
export const labelTrends = 'Trends';
export const labelBack = 'Back';
export const labelSave = 'Save';
export const labelSaveAsNew = 'Save as new';
export const labelSaveGraph = 'Save the graph';
export const labelName = 'Name';
export const labelCancel = 'Cancel';
export const labelSavedGraphs = 'Saved graphs';
export const labelNoSavedGraph =
  'No saved graph yet: draw a chart, then save it to find it here';
export const labelGraphSaved = 'Graph saved';
export const labelSavedGraphDeleted = 'Saved graph deleted';
export const labelDelete = 'Delete';
export const labelDeleteSavedGraph = 'Delete the saved graph';
export const labelDeleteSavedGraphDescription =
  'Delete "{{name}}"? This cannot be undone.';
export const labelNameAlreadyUsed =
  'You already have a saved graph with this name';
export const labelMetricsNoLongerAvailable =
  '{{count}} metrics of this graph are no longer available to you';
export const labelMetricCount = '{{count}} metrics';
export const labelAddToDashboard = 'Add to dashboard';
export const labelDashboard = 'Dashboard';
export const labelExistingDashboard = 'Existing dashboard';
export const labelNewDashboard = 'New dashboard';
export const labelAddToDashboardDescription =
  'The dashboard opens in edit mode with this graph added: save the dashboard to keep it.';
export const labelAdd = 'Add';
export const labelNoEditableDashboard =
  'There is no dashboard you can edit: create one';
export const labelTooManyMetricsForDashboard =
  'These hosts have too many metrics to add this exact selection to a dashboard: select fewer hosts';
export const labelSomethingWentWrong = 'Something went wrong';
export const labelCustomPeriod = 'Custom';
export const labelStatus = 'Status';
export const labelOk = 'OK';
export const labelUnknown = 'Unknown';
export const labelStatusUnavailable =
  'The status history could not be loaded: {{reason}}';
export const labelSaveIncompleteGraphAsNew =
  'Some metrics of this saved graph are no longer available to you: it is saved as a new graph, the original is kept';
export const labelMetricsRemoved =
  'Some selected metrics are no longer available to you: they were deselected';
export const labelDisplay = 'Display';
export const labelChartType = 'Chart type';
export const labelAsCurveTemplates = 'As templates';
export const labelLine = 'Line';
export const labelArea = 'Area';
export const labelBars = 'Bars';
export const labelStackedBars = 'Stacked bars';
export const labelLineShape = 'Line shape';
export const labelSmooth = 'Smooth';
export const labelStraight = 'Straight';
export const labelSteps = 'Steps';
export const labelInterval = 'Interval';
export const labelAuto = 'Auto';
export const label5Minutes = '5 min';
export const labelAggregation = 'Aggregation';
export const labelAverage = 'Average';
export const labelMaximum = 'Max';
export const labelMinimum = 'Min';
export const labelCurves = 'Curves';
export const labelResetDisplay = 'Reset display';
export const labelIntervalTooFine = 'Too many points for this period';
export const labelIntervalTooCoarse = 'Longer than the period';
export const labelAutoInterval = 'Auto: {{interval}} per bar over this period';
export const labelAutoIntervalAsStored = 'Auto: the data as stored';
export const labelAggregationHint =
  'Centreon stores averages: the max of an interval is its highest stored average, not an instantaneous peak.';
export const labelAggregationNeedsInterval =
  'Choose an interval to aggregate the points.';
export const labelRightClickLegend =
  'Tip: right-click a curve in the legend to style it alone.';
export const labelAsChart = 'As the chart';
export const labelPerInterval = '{{aggregation}} per {{interval}}';
export const labelDashboardDrawsAlike =
  'The dashboard widget draws every curve alike ({{type}}) and has no interval setting: the chart may look different there.';
export const labelLinesSampling = 'Lines: {{sampling}}';
export const labelBarsSampling = 'Bars: {{sampling}}';
export const labelLinesAndAreas = 'Lines and areas';
export const labelIntervalFifteenMinutes = '15 min';
export const labelIntervalThirtyMinutes = '30 min';
export const labelIntervalOneHour = '1 h';
export const labelIntervalThreeHours = '3 h';
export const labelIntervalSixHours = '6 h';
export const labelIntervalTwelveHours = '12 h';
export const labelIntervalOneDay = '1 d';
export const labelIntervalOneWeek = '1 wk';
export const labelLinkNothingFound =
  'Nothing this link names could be found among the resources you may see';
export const labelLinkPartlyFound =
  'Not found among the resources you may see: {{names}}';
export const labelMetaServices = 'Meta services';
export const labelPeriodEndsBeforeStart =
  'The end of the period must be after its start';
export const labelPeriodTooLong =
  'A period cannot be longer than {{days}} days';
export const labelMetricsWithoutData = 'No data is stored yet for: {{metrics}}';
export const labelChartUnavailable = 'The chart could not be drawn';
export const labelLinkTooManyMetrics =
  'This link names {{total}} metrics: the first {{count}} are drawn';
export const labelHostGraphs = 'Host graphs';
export const labelHostGraphsTitle = 'Graphs of {{host}}';
export const labelHostGraphsDescription =
  'Every graph of the host, over the same period';
export const labelNoHostInLink = 'No host to show';
export const labelNoHostInLinkDescription =
  'The link does not name a host as this page expects: open it from a link to the graphs of a host.';
export const labelHostNotFound = 'No graph to show';
export const labelHostNotFoundDescription =
  'This host does not exist, has no performance data, or you are not allowed to see it.';
export const labelHostGraphsUnavailable =
  'The graphs of this host could not be listed';
export const labelRetry = 'Retry';
export const labelOpenTrendsOf = 'Analyze the trends of {{name}}';
export const labelResetZoom = 'Reset zoom';
export const labelColumns = 'Columns';
export const labelOneColumn = 'One column';
export const labelTwoColumns = 'Two columns';
export const labelExportToCsv = 'Export to CSV';
export const labelCsvExportFailed = 'The CSV export failed';
export const labelHostMetricsCut =
  'This host has {{total}} metrics: the graphs of the first {{count}} are shown';
export const labelGraphMetricsLeftOut =
  'Some metrics of this graph are no longer available to you: they are left out';
export const labelGraphMetricsGone =
  'The metrics of this graph are no longer available to you';
export const labelGraphMetricsCut =
  'This service has {{total}} metrics: the first {{count}} are drawn';
export const labelSeveralHostsMatch = 'Several hosts answer to this name';
export const labelSeveralHostsMatchDescription =
  'Open the graphs of the host from a link naming it by its id.';
export const labelLinkPeriodIgnored =
  'A period of the link could not be used: it is ignored';
export const labelLinkGraphNotFound =
  'The graph the link opens is not among the graphs of this host: every graph is shown';
export const labelUnreadableAnswer =
  'The server could not be reached, or its answer could not be read';
export const labelGraphMetricsMayBeCut =
  'This host has more metrics than are listed: this service may have more than the {{count}} drawn';
export const labelCsvExportCut =
  'This service has more metrics than the graph draws: the export holds only those drawn';
