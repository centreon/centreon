import type { ComponentColumnProps } from '@centreon/ui';

import { Fragment } from 'react';

import type { Comment } from '../models';

// An http or https address, up to the next whitespace, quote or angle bracket.
const urlPattern = /(https?:\/\/[^\s<>"']+)/;

const trailingPunctuation = '.,;:!?)';

const count = (text: string, character: string): number =>
  text.split(character).length - 1;

// Separates an address from the punctuation of the sentence around it, as in
// "see https://example.com/runbook." A closing parenthesis stays when it
// closes one opened in the address itself.
const splitTrailingPunctuation = (
  match: string
): { address: string; rest: string } => {
  let end = match.length;

  while (end > 0 && trailingPunctuation.includes(match[end - 1])) {
    const candidate = match.slice(0, end);
    if (
      match[end - 1] === ')' &&
      count(candidate, '(') >= count(candidate, ')')
    ) {
      break;
    }
    end -= 1;
  }

  return { address: match.slice(0, end), rest: match.slice(end) };
};

const isSchemeOnly = (address: string): boolean =>
  /^https?:\/\/$/.test(address);

// Renders a comment as plain text, its web addresses as links. Nothing of the
// text is ever interpreted as markup: a comment holding HTML shows it as typed,
// and only http and https addresses become links, so no `javascript:` one can.
const CommentText = ({ row }: ComponentColumnProps): JSX.Element => {
  const text = (row as unknown as Comment).text ?? '';

  // Splitting on a capturing pattern puts the addresses at the odd indexes.
  const parts = text.split(urlPattern);

  return (
    <span className="block truncate" title={text}>
      {parts.map((part, index) => {
        if (index % 2 === 0) {
          return part;
        }

        const { address, rest } = splitTrailingPunctuation(part);

        if (isSchemeOnly(address)) {
          return part;
        }

        return (
          // biome-ignore lint/suspicious/noArrayIndexKey: the parts of one text never reorder
          <Fragment key={index}>
            <a
              className="text-primary-main underline"
              href={address}
              rel="noopener noreferrer"
              target="_blank"
            >
              {address}
            </a>
            {rest}
          </Fragment>
        );
      })}
    </span>
  );
};

export default CommentText;
