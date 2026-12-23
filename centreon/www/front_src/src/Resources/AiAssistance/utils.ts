// The longest check output, command line or performance data the AI
// endpoints accept.
export const maxTextLength = 10_000;

// Cut by code point rather than by UTF-16 unit: the API counts characters,
// and a cut through a surrogate pair would send invalid UTF-16.
export const truncate = (
  value: string | null | undefined,
  maxLength = maxTextLength
): string | null => {
  if (value === null || value === undefined) {
    return null;
  }

  return value.length <= maxLength
    ? value
    : Array.from(value).slice(0, maxLength).join('');
};

// React escapes the rendered text already: escaping the interpolated values
// too would show a "/" in a resource or model name as "&#x2F;".
export const unescaped = { interpolation: { escapeValue: false } };
