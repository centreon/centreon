// Side-effect free: specs import enums from here, as loading ./commands twice swallows test failures.

export enum PatternType {
  contains = '*',
  endsWith = '$',
  equals = '',
  startsWith = '^'
}

export enum CopyToContainerContentType {
  Directory = 'directory',
  File = 'file'
}
