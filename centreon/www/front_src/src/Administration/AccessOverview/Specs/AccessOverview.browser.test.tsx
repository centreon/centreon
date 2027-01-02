import { waitForRequest } from '@test-setup/api';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

import { labelReloadRequested } from '../../AccessRulesReload/translatedLabels';
import {
  labelAccessOverviewLoadFailed,
  labelAdministratorsOnly,
  labelAdministratorsPage,
  labelAppliedJustNow,
  labelApplyNow,
  labelCalculationStopped,
  labelDisabled,
  labelLimitsNobody,
  labelNeverCalculated,
  labelNothingToCheck,
  labelOpensNoPage,
  labelRetry,
  labelSearchRule,
  labelSelectUser,
  labelSensitiveRights,
  labelShowsNoHost,
  labelToCheck,
  labelUserAccessLoadFailed,
  labelUserIsAdministrator,
  labelUserSeesNothing,
  labelUsers,
  labelUserWithoutHostAdvice,
  labelUserWithoutPageAdvice,
  labelUserWithoutRuleAdvice,
  labelWhatPersonSees,
  labelWhatRulesGive
} from '../translatedLabels';
import initialize, { interceptOverview } from './initialize';
import { buildOverview, buildRule, buildUserAccess } from './overview';

const getCard = async (name: string): Promise<ReturnType<typeof within>> =>
  within(await screen.findByRole('region', { name }));

const getRow = async (name: string): Promise<HTMLElement> =>
  (await getCard(labelWhatRulesGive)).getByRole('row', {
    name: new RegExp(name)
  });

const emma = {
  users_without_rule: [{ id: 7, name: 'emma' }],
  users_without_rule_count: 3
};

describe('Access overview: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('counts the users, and those who hold the sensitive rights', async () => {
    initialize();

    const users = await getCard(labelUsers);
    expect(users.getByText('Active accounts: 43')).toBeVisible();
    expect(users.getByText('39')).toBeVisible();
    const rights = await getCard(labelSensitiveRights);
    expect(rights.getByText('22')).toBeVisible();
    expect(
      rights.getByText('Administrators: 4, others: 18 (rules: 2)')
    ).toBeVisible();
    expect(rights.getByText(labelAdministratorsOnly)).toBeVisible();
    expect(screen.getByText(labelAppliedJustNow)).toBeVisible();
    expect(screen.getByText(labelNothingToCheck)).toBeVisible();
  });

  it('tells what each rule gives, with a link to it', async () => {
    initialize();

    const network = within(await getRow('Network team'));
    expect(network.getByText('312 of 1,240')).toBeVisible();
    expect(
      network.getByRole('img', {
        name: 'Monitoring: read only, 4 pages out of 20'
      })
    ).toBeVisible();
    expect(
      network.getByRole('img', { name: 'Configuration: no access' })
    ).toBeVisible();
    expect(network.getByRole('link')).toHaveAttribute(
      'href',
      '/administration/acl/access-groups?id=2&mode=edit'
    );
    expect(
      within(await getRow('IT operations')).getByText('All hosts')
    ).toBeVisible();
  });

  it('points out the rules that are of no use', async () => {
    initialize({
      overview: buildOverview({
        access_rules: [
          buildRule({ id: 1, name: 'empty', users_count: 0 }),
          buildRule({ id: 2, name: 'blind', sections: [] }),
          buildRule({ hosts_count: 0, id: 3, name: 'hostless' }),
          buildRule({ activated: false, id: 4, name: 'off', users_count: 0 })
        ]
      })
    });

    const checks = await getCard(labelToCheck);
    expect(checks.getAllByRole('listitem')).toHaveLength(3);
    expect(checks.getByText('“empty” limits nobody')).toBeVisible();
    expect(
      within(await getRow('empty')).getByText(labelLimitsNobody)
    ).toBeVisible();
    expect(
      within(await getRow('blind')).getByText(labelOpensNoPage)
    ).toBeVisible();
    expect(
      within(await getRow('hostless')).getByText(labelShowsNoHost)
    ).toBeVisible();
    expect(within(await getRow('off')).getByText(labelDisabled)).toBeVisible();
  });

  it.each([
    ['2026-01-01T00:00:00+00:00', /Last time: 01\/01\/2026/],
    [null, labelNeverCalculated]
  ])(
    'warns when the rules are not applied any more: %s',
    async (calculatedAt, hint) => {
      initialize({ overview: buildOverview({ calculated_at: calculatedAt }) });

      const checks = await getCard(labelToCheck);
      expect(checks.getByText(labelCalculationStopped)).toBeVisible();
      expect(checks.getByText(hint)).toBeVisible();
      expect(screen.queryByText(labelAppliedJustNow)).toBeNull();
    }
  );

  it('shows what a user without rule sees, from the points to check', async () => {
    initialize({
      overview: buildOverview(emma),
      userAccess: buildUserAccess({
        access_rules: [],
        hosts_count: 0,
        sections: []
      })
    });

    const checks = await getCard(labelToCheck);
    expect(checks.getByText('Users without any rule: 3')).toBeVisible();
    expect(checks.getByText('and 2 more')).toBeVisible();
    await userEvent.click(checks.getByRole('button', { name: 'emma' }));

    expect(await screen.findByText(labelUserSeesNothing)).toBeVisible();
    expect(screen.getByText(labelUserWithoutRuleAdvice)).toBeVisible();
  });

  it('adds up the rules of the user who is selected, and tells where they come from', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('combobox', { name: labelSelectUser })
    );
    await userEvent.click(await screen.findByRole('option', { name: 'emma' }));

    const person = await getCard(labelWhatPersonSees);
    expect(
      await person.findByText(
        'Opens 1 of 3 sections and sees 312 of 1,240 hosts'
      )
    ).toBeVisible();
    expect(person.getByText('Read only · 4 of 20')).toBeVisible();
    expect(person.getByText('through the group “IT”')).toBeVisible();
    expect(person.getByText('directly')).toBeVisible();
    // the rules of the user come first
    const rows = (await getCard(labelWhatRulesGive)).getAllByRole('row');
    expect(rows[1]).toHaveTextContent('Network team');
  });

  it.each([
    [{ is_administrator: true }, labelUserIsAdministrator],
    [{ sections: [] }, labelUserWithoutPageAdvice],
    [{ hosts_count: 0 }, labelUserWithoutHostAdvice]
  ])('explains the access of a user: %o', async (change, message) => {
    initialize({
      overview: buildOverview(emma),
      userAccess: buildUserAccess(change)
    });

    await userEvent.click(await screen.findByRole('button', { name: 'emma' }));

    expect(await screen.findByText(message)).toBeVisible();
  });

  it('tells that the access of a user failed to load', async () => {
    initialize({ overview: buildOverview(emma), userStatusCode: 500 });

    await userEvent.click(await screen.findByRole('button', { name: 'emma' }));

    expect(await screen.findByText(labelUserAccessLoadFailed)).toBeVisible();
  });

  it('shortens a long list of rules, and searches in it', async () => {
    initialize({
      overview: buildOverview({
        access_rules: Array.from({ length: 30 }, (_, index) =>
          buildRule({ alias: '', id: index + 1, name: `rule ${index + 1}` })
        )
      })
    });

    const card = await getCard(labelWhatRulesGive);
    expect(card.getAllByRole('row')).toHaveLength(16);
    await userEvent.click(card.getByRole('button', { name: 'Show all (30)' }));
    expect(card.getAllByRole('row')).toHaveLength(31);
    await userEvent.type(card.getByPlaceholderText(labelSearchRule), 'rule 27');
    expect(card.getAllByRole('row')).toHaveLength(2);
  });

  it('applies the rules for everyone', async () => {
    initialize();

    await userEvent.click(
      await screen.findByRole('button', { name: labelApplyNow })
    );

    const { request } = await waitForRequest('@reload');
    expect(request.body).toEqual({ user_ids: null });
    expect(await screen.findByText(labelReloadRequested)).toBeVisible();
  });

  it('offers to load again after a failure', async () => {
    initialize({ statusCode: 500 });

    expect(
      await screen.findByText(labelAccessOverviewLoadFailed)
    ).toBeVisible();
    interceptOverview(buildOverview());
    await userEvent.click(screen.getByRole('button', { name: labelRetry }));

    expect(await getRow('IT operations')).toBeVisible();
  });

  it('is for administrators', async () => {
    initialize({ isAdmin: false });

    expect(await screen.findByText(labelAdministratorsPage)).toBeVisible();
    expect(screen.queryByRole('button', { name: labelApplyNow })).toBeNull();
  });
});
