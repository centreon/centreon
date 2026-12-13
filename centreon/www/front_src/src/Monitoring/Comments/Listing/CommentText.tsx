import type { ComponentColumnProps } from '@centreon/ui';

import TextWithLinks from '../../shared/Listing/TextWithLinks';
import type { Comment } from '../models';

// The text of a comment, as plain text with its web addresses as links.
const CommentText = ({ row }: ComponentColumnProps): JSX.Element => (
  <TextWithLinks text={(row as unknown as Comment).text} />
);

export default CommentText;
