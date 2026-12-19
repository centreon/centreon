// Configuration > Users > Contacts / Users, whose form the user links to.
export const contactsPage = '60301';

// The contact form, opened read only.
export const getContactUrl = ({ userId }: { userId: number }): string =>
  `/main.php?p=${contactsPage}&o=w&contact_id=${userId}`;

// Shown for an LDAP user whose data was never read from the directory.
export const neverSynchronized = '-';
