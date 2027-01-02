import {
  buildListingEndpoint,
  LoadingSkeleton,
  SingleConnectedAutocompleteField
} from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { namedEntitiesListDecoder } from '../../../Configuration/ResourceForm/api/decoders';
import { contactsEndpoint } from '../../AccessGroups/api/endpoints';
import { accessOverviewBaseEndpoint } from '../api/endpoints';
import type { AccessOverview, User, UserAccess } from '../models';
import {
  labelSelectUser,
  labelSelectUserHint,
  labelUserAccessLoadFailed,
  labelWhatPersonSees
} from '../translatedLabels';
import Card from './Card';
import LoadFailure from './LoadFailure';
import PersonAccess from './PersonAccess';

interface Props {
  access?: UserAccess;
  hasFailed: boolean;
  onSelectUser: (user: User | null) => void;
  overview: AccessOverview;
  retry: () => void;
  user: User | null;
}

const PersonCard = ({
  access,
  hasFailed,
  onSelectUser,
  overview,
  retry,
  user
}: Props): ReactElement => {
  const { t } = useTranslation();

  const renderAccess = (): ReactElement => {
    if (user === null) {
      return (
        <p className="m-0 text-sm text-text-secondary">
          {t(labelSelectUserHint)}
        </p>
      );
    }
    if (access) {
      return <PersonAccess access={access} overview={overview} />;
    }

    return hasFailed ? (
      <LoadFailure message={labelUserAccessLoadFailed} retry={retry} />
    ) : (
      <LoadingSkeleton className="rounded-lg" height={200} />
    );
  };

  return (
    <Card title={t(labelWhatPersonSees)}>
      <SingleConnectedAutocompleteField
        baseEndpoint={accessOverviewBaseEndpoint}
        dataTestId={labelSelectUser}
        decoder={namedEntitiesListDecoder}
        field="name"
        fullWidth
        getEndpoint={(parameters) =>
          buildListingEndpoint({ baseEndpoint: contactsEndpoint, parameters })
        }
        isOptionEqualToValue={(option, value) => option.id === value?.id}
        label={t(labelSelectUser)}
        onChange={(_, selected) => onSelectUser((selected as User) ?? null)}
        queryKey="access-overview-users"
        value={user}
      />
      <div aria-live="polite" className="flex flex-col gap-4">
        {renderAccess()}
      </div>
    </Card>
  );
};

export default PersonCard;
