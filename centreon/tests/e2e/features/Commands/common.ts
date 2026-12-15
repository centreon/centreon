const generatedCommandsFile =
  '/var/cache/centreon/config/engine/1/commands.cfg';

const commandLineParts = [
  '$USER1$/check_dummy --mode=cpu',
  '--warning=80',
  '--critical=90'
];

const buildMultiLineCommandLine = (): string => commandLineParts.join('\n');

const buildExpectedCommandLine = (isShellEnabled: boolean): string => {
  const commandLine = commandLineParts.join(' ');

  return isShellEnabled ? `/bin/sh -c '${commandLine}'` : commandLine;
};

const extractCommandLine = (
  commandsFile: string,
  commandName: string
): string | undefined => {
  const blocks = commandsFile.split(/define command \{/).slice(1);
  const block = blocks.find((candidate) =>
    new RegExp(`^\\s*command_name\\s+${commandName}\\s*$`, 'm').test(candidate)
  );

  return block?.match(/^\s*command_line\s+(.*?)\s*$/m)?.[1];
};

export {
  buildExpectedCommandLine,
  buildMultiLineCommandLine,
  extractCommandLine,
  generatedCommandsFile
};
