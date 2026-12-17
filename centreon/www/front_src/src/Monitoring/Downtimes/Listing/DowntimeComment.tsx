import type { ComponentColumnProps } from '@centreon/ui';

import TextWithLinks from '../../shared/Listing/TextWithLinks';
import type { Downtime } from '../models';

// Why the downtime was scheduled, as plain text with its web addresses as
// links.
const DowntimeComment = ({ row }: ComponentColumnProps): JSX.Element => (
  <TextWithLinks text={(row as unknown as Downtime).comment} />
);

export default DowntimeComment;
