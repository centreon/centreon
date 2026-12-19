// The regular expression the graphs match metric names against, built as
// centreonGraphNg::getCurveDsConfig() builds it: "*" stands for any run of
// characters, the rest is read as a regular expression.
export const toGraphPattern = (value: string): string =>
  `^${value.replace(/\//g, '\\/')}$`.replace(/\*/g, '.*');

// Constructs PCRE reads and JavaScript does not: groups other than the
// lookarounds, named and non-capturing ones, and possessive quantifiers. Left
// to the API to check.
const pcreOnlyConstructs = /\(\?[^:=!<]|[*+?}]\+/;

// Best effort: the API compiles the pattern with PCRE, the browser with its
// own engine, which agree on the mistakes a metric name may hold (an unclosed
// bracket or group, a quantifier with nothing to repeat).
export const isReadableByTheGraphs = (value: string): boolean => {
  const pattern = toGraphPattern(value);

  if (pcreOnlyConstructs.test(pattern)) {
    return true;
  }

  try {
    return new RegExp(pattern, 'i') instanceof RegExp;
  } catch {
    return false;
  }
};

// Angle brackets and ASCII control characters, which the API refuses in the
// texts the legacy graphs print as they are.
export const hasForbiddenCharacters = (value: string): boolean =>
  [...value].some((character) => {
    const code = character.charCodeAt(0);

    return character === '<' || character === '>' || code < 32 || code === 127;
  });

// The number of bytes the value takes once UTF-8 encoded, as the API counts.
export const getByteLength = (value: string): number =>
  [...value].reduce((length, character) => {
    const codePoint = character.codePointAt(0) ?? 0;

    if (codePoint < 0x80) {
      return length + 1;
    }
    if (codePoint < 0x800) {
      return length + 2;
    }

    return length + (codePoint < 0x10000 ? 3 : 4);
  }, 0);
