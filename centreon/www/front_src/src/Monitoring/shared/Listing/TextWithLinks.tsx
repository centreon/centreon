// An http or https address, up to the next whitespace, quote or angle bracket.
const urlPattern = /(https?:\/\/[^\s<>"']+)/;

interface Props {
  text?: string | null;
}

// Renders a text as plain text, its web addresses as links. Nothing of the
// text is ever interpreted as markup: a text holding HTML shows it as typed,
// and only http and https addresses become links, so no `javascript:` one can.
const TextWithLinks = ({ text }: Props): JSX.Element => {
  const value = text ?? '';

  // Splitting on a capturing pattern puts the addresses at the odd indexes.
  const parts = value.split(urlPattern);

  return (
    <span className="block truncate" title={value}>
      {parts.map((part, index) =>
        index % 2 === 1 ? (
          <a
            className="text-primary-main underline"
            href={part}
            // biome-ignore lint/suspicious/noArrayIndexKey: the parts of one text never reorder
            key={index}
            rel="noopener noreferrer"
            target="_blank"
          >
            {part}
          </a>
        ) : (
          part
        )
      )}
    </span>
  );
};

export default TextWithLinks;
