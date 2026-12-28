export const labelAgents = 'Agents';
export const labelAgentsDescription =
  'Configure how the monitoring agents connect to your pollers';
export const labelWelcomeToTheAgentsConfigurationPage =
  'Welcome to the agent configuration page';
export const labelName = 'Name';
export const labelAgentType = 'Agent type';
export const labelPoller = 'Poller';
export const labelExpand = 'Expand';
export const labelCollapse = 'Collapse';
export const labelPollers = 'Pollers';
export const labelDeletePoller = 'Delete poller';
export const labelCancel = 'Cancel';
export const labelDelete = 'Delete';
export const labelRequired = 'Required';
export const labelAddAgentConfiguration = 'Add agent configuration';

export const labelPort = 'Port';
export const labelPortExpectedAtMost = 'Port number must be at most 65535';
export const labelPortMustStartFrom1 = 'Port number must be at least 1';
export const labelPublicCertificate = 'Public certificate (.crt, .cert, .cer)';
export const labelCaCertificate = 'CA (.crt, .cert, .cer)';
export const labelPrivateKey = 'Private key (.key)';
export const labelOTLPReceiver = 'OTLP Receiver';
export const labelAddressInvalid = 'Invalid address';
export const labelMonitoredHosts = 'Monitored hosts';
export const labelAddAHost = 'Add a host';
export const labelParameters = 'Parameters';
export const labelDNSIP = 'DNS/IP';
export const labelSelectHost = 'Select host';

export const labelAgent = 'Agent';
export const labelConfigurationServer = 'Configuration provider';
export const labelRelativePathAreNotAllowed = 'Relative paths are not allowed';
export const labelInvalidPath = 'Invalid path';
export const labelInvalidExtension = 'Invalid extension';

export const labelWelcomeDescription =
  'An agent is a piece of software you install on the host you want to monitor, that executes the checks.';
export const labelTelegraf = 'Telegraf';
export const labelCMA = 'Centreon Monitoring Agent';

export const labelDeletePollerConfirmation =
  'You are going to delete the configuration for the <strong>{{ poller }}</strong> poller from the <strong>{{ agent }}</strong> agent configuration. All configuration parameters for this poller will be deleted. This action cannot be undone.';

export const labelCACommonName = 'CA Common Name (CN)';

export const labelEncryptionLevel = 'Encryption level';
export const labelWarningEncryptionLevelTelegraf =
  'You have selected No TLS for the encryption level.';
export const labelWarningEncryptionLevelCMA =
  'You have selected No TLS for the encryption level. This parameter is meant for test purposes only and is not allowed in production. The agent monitoring will stop after 1 hour.';

export const labelTLS = 'TLS';
export const labelNoTLS = 'No TLS';
export const labelInsecure = 'Insecure TLS';

export const labelCMAauthenticationToken = 'CMA authentication token(s)';
export const labelSelectExistingCMATokens = 'Select existing CMA token(s)';
export const labelSelectExistingCMAToken = 'Select existing CMA token';
export const labelCreateNewCMAToken = 'Create new CMA token';

export const labelEnable = 'Enable';
export const labelConnectionInitiated = 'Connection initiated';
export const labelByAgent = 'By agent';
export const labelByPoller = 'By poller';
export const labelByAgentTooltip =
  'This is the most common case: the agent initiates the connection to the poller.';
export const labelByPollerTooltip =
  'If the agent is not allowed to connect to the poller for security reasons (e.g. when the poller is in a DMZ), you can use a poller-initiated connection.';

export const labelAtLeastOneConnexionMode =
  'At least one connection mode must be enabled.';

export const labelGenerateInstallationCommand =
  'Generate your CMA installation command';
export const labelCommandWarning =
  'The command is only valid for hosts with an agent-initiated connection to this poller.';
export const labelSelectPollerThatWillMonitor =
  'Select the poller that will monitor your hosts';
export const labelSelectPoller = 'Select poller';
export const labelSelectOperatingSystem = "Select your hosts' operating system";
export const labelWindows = 'Windows';
export const labelLinux = 'Linux';
export const labelExecuteTheScript = 'Execute the script';
export const labelRunTheFollowingCommand =
  'Run the following command on each host you want to monitor with the agent.';
export const labelCopyCommand = 'Copy command';
export const labelCommandCopied = 'Command copied!';
export const labelFailedToCopyTheCommand = 'Failed to copy the command!';
export const labelCommand = 'Command';
export const labelCreateHostAutomatically = 'Create hosts automatically';
export const labelHiddenHosts =
  'Hosts not displayed because you do not have access to them: {{ count }}. They are kept when you save.';
export const labelAddAtLeastOneHost =
  'Add at least one host to connect to, or disable this connection.';
