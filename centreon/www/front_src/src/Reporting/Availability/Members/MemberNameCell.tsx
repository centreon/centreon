import type { ComponentColumnProps } from '@centreon/ui';

import type { ReactElement } from 'react';
import { Link } from 'react-router';

import type { MemberAvailability } from '../models';

export interface MemberLinkProps {
  getLink: (member: MemberAvailability) => string | null;
}

// The name of a member, linking to its own report when the user may open it.
const MemberNameCell = ({
  getLink,
  row
}: ComponentColumnProps & MemberLinkProps): ReactElement => {
  const member = row as unknown as MemberAvailability;
  const link = getLink(member);

  if (link === null) {
    return <span>{member.name}</span>;
  }

  return (
    <Link className="text-primary-main" to={link}>
      {member.name}
    </Link>
  );
};

export default MemberNameCell;
