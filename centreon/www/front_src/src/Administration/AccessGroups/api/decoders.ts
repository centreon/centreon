import { buildListingDecoder } from '@centreon/ui';

import type { TFunction } from 'i18next';
import { JsonDecoder } from 'ts.data.json';

import {
  namedEntitiesDecoder,
  namedEntityDecoder
} from '../../../Configuration/ResourceForm/api/decoders';
import type {
  AccessGroupDetail,
  AccessGroupListItem,
  LinkedContact
} from '../models';
import { labelAdministratorName } from '../translatedLabels';

export const accessGroupsListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: JsonDecoder.object<AccessGroupListItem>(
    {
      ...namedEntityDecoder,
      actionAccessesCount: JsonDecoder.number,
      alias: JsonDecoder.string,
      contactGroupsCount: JsonDecoder.number,
      contactsCount: JsonDecoder.number,
      identityProviderRulesCount: JsonDecoder.number,
      isActivated: JsonDecoder.boolean,
      menuAccessesCount: JsonDecoder.number,
      resourceAccessesCount: JsonDecoder.number
    },
    'Access group',
    {
      actionAccessesCount: 'action_accesses_count',
      contactGroupsCount: 'contact_groups_count',
      contactsCount: 'contacts_count',
      identityProviderRulesCount: 'identity_provider_rules_count',
      isActivated: 'activated',
      menuAccessesCount: 'menu_accesses_count',
      resourceAccessesCount: 'resource_accesses_count'
    }
  ),
  entityDecoderName: 'Access group',
  listingDecoderName: 'Access groups list'
});

type Detail = Omit<
  AccessGroupDetail,
  | 'actionAccessesCount'
  | 'contactGroupsCount'
  | 'contactsCount'
  | 'menuAccessesCount'
  | 'resourceAccessesCount'
>;

const contactDecoder = JsonDecoder.object<LinkedContact>(
  {
    ...namedEntityDecoder,
    isAdministrator: JsonDecoder.optional(JsonDecoder.boolean)
  },
  'Contact',
  { isAdministrator: 'is_administrator' }
);

const detailDecoder = JsonDecoder.object<Detail>(
  {
    ...namedEntityDecoder,
    actionAccesses: namedEntitiesDecoder('Actions access', 'Actions accesses'),
    alias: JsonDecoder.string,
    contactGroups: namedEntitiesDecoder('Contact group', 'Contact groups'),
    contacts: JsonDecoder.array(contactDecoder, 'Contacts'),
    identityProviderRulesCount: JsonDecoder.number,
    isActivated: JsonDecoder.boolean,
    menuAccesses: namedEntitiesDecoder('Menu access', 'Menu accesses'),
    resourceAccesses: namedEntitiesDecoder(
      'Resources access',
      'Resources accesses'
    )
  },
  'Access group detail',
  {
    actionAccesses: 'action_accesses',
    contactGroups: 'contact_groups',
    identityProviderRulesCount: 'identity_provider_rules_count',
    isActivated: 'activated',
    menuAccesses: 'menu_accesses',
    resourceAccesses: 'resource_accesses'
  }
);

// The detail as the form edits it: an administrator is told apart in its chip.
export const getAccessGroupDecoder = (t: TFunction) =>
  detailDecoder.map(
    (detail): AccessGroupDetail => ({
      ...detail,
      actionAccessesCount: detail.actionAccesses.length,
      contactGroupsCount: detail.contactGroups.length,
      contacts: detail.contacts.map((contact) =>
        contact.isAdministrator
          ? {
              ...contact,
              name: t(labelAdministratorName, {
                interpolation: { escapeValue: false },
                name: contact.name
              })
            }
          : contact
      ),
      contactsCount: detail.contacts.length,
      menuAccessesCount: detail.menuAccesses.length,
      resourceAccessesCount: detail.resourceAccesses.length
    })
  );
