// For the values written in a translated label: React already escapes them, a
// second time would show `&#x2F;` instead of the slashes of a date.
export const unescaped = { interpolation: { escapeValue: false } };
