const generatedCommandsFile =
  '/var/cache/centreon/config/engine/1/commands.cfg';

const multiLineCommandOptions = ['--warning=80', '--critical=90'];

const buildMultiLineCommandLine = (): string =>
  ['$USER1$/check_dummy --mode=cpu', ...multiLineCommandOptions].join('\n');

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
  buildMultiLineCommandLine,
  extractCommandLine,
  generatedCommandsFile,
  multiLineCommandOptions
};
