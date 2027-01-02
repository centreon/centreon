import { type ReactElement, useRef, useState } from 'react';

import ChecksCard from './components/ChecksCard';
import PersonCard from './components/PersonCard';
import RulesCard from './components/RulesCard';
import SensitiveRightsCard from './components/SensitiveRightsCard';
import UsersCard from './components/UsersCard';
import type { ReadAccessOverview } from './hooks/useAccessOverview';
import { useUserAccess } from './hooks/useUserAccess';
import type { User } from './models';

// Who the rules apply to and what is wrong, then what they give.
const Overview = ({
  overview
}: {
  overview: ReadAccessOverview;
}): ReactElement => {
  const [user, setUser] = useState<User | null>(null);
  const personRef = useRef<HTMLDivElement>(null);
  const { data: access, hasFailed, refetch } = useUserAccess(user);

  const showUser = (selected: User): void => {
    setUser(selected);
    // below the other cards on a narrow screen
    personRef.current?.scrollIntoView({ block: 'nearest' });
  };

  return (
    <>
      <div className="grid grid-cols-1 items-stretch gap-4 @5xl:grid-cols-3">
        <UsersCard overview={overview} />
        <SensitiveRightsCard overview={overview} />
        <ChecksCard onSelectUser={showUser} overview={overview} />
      </div>
      <div className="grid grid-cols-1 items-start gap-4 @6xl:grid-cols-[minmax(0,1fr)_22rem]">
        <RulesCard
          highlightedRuleIds={access?.sources.map(({ ruleId }) => ruleId) ?? []}
          overview={overview}
        />
        <div ref={personRef}>
          <PersonCard
            access={access}
            hasFailed={hasFailed}
            onSelectUser={setUser}
            overview={overview}
            retry={refetch}
            user={user}
          />
        </div>
      </div>
    </>
  );
};

export default Overview;
