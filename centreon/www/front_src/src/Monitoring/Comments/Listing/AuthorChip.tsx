import { type ComponentColumnProps, getUserInitials } from '@centreon/ui';

import type { Comment } from '../models';
import { emptyCellValue } from './emptyCellValue';

// The author's name after a badge of their initials, drawn as in the user
// menu. A comment may have no author.
const AuthorChip = ({ row }: ComponentColumnProps): JSX.Element => {
  const { author } = row as unknown as Comment;

  if (!author) {
    return <span>{emptyCellValue}</span>;
  }

  return (
    <span
      className="inline-flex h-6 max-w-full items-center gap-1.5 rounded-full border border-divider pl-0.5 pr-2 text-xs font-medium text-text-primary"
      title={author}
    >
      <span
        aria-hidden
        className="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary-main text-[10px] font-bold text-primary-contrastText"
      >
        {getUserInitials(author)}
      </span>
      <span className="truncate">{author}</span>
    </span>
  );
};

export default AuthorChip;
