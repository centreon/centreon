{capture assign='heading'}{t}A home for your metrics{/t}{/capture}
{capture assign='lead'}{t}Two databases: one for the configuration, one for the monitoring data.{/t}{/capture}
{capture assign='title'}{t}Database{/t}{/capture}
{capture assign='nextLabel'}<span id="next_label" data-install="{t}Install Centreon{/t}" data-vault="{t}Next{/t}">{t}Install Centreon{/t}</span>{/capture}
{capture assign='body'}
    <form class="wz-form">
        <h3 class="wz-subtitle">{t}Connect to your server{/t}</h3>
        <div class="wz-row">
            {capture assign='label'}{t}Host{/t}{/capture}
            {include file='field.tpl' name='address' value=$parameters.address placeholder='localhost'}
            {capture assign='label'}{t}Port{/t}{/capture}
            {include file='field.tpl' name='port' value=$parameters.port placeholder='3306' narrow=true}
        </div>
        <div class="wz-row">
            {capture assign='label'}{t}Root user{/t}{/capture}
            {include file='field.tpl' name='root_user' value=$parameters.root_user placeholder='root'}
            {capture assign='label'}{t}Root password{/t}{/capture}
            {include file='field.tpl' name='root_password' value=$parameters.root_password type='password'}
        </div>
        <h3 class="wz-subtitle">{t}What Centreon will create{/t}</h3>
        <div class="wz-row">
            {capture assign='label'}{t}Configuration database{/t}{/capture}
            {include file='field.tpl' name='db_configuration' value=$parameters.db_configuration required=true}
            {capture assign='label'}{t}Storage database{/t}{/capture}
            {include file='field.tpl' name='db_storage' value=$parameters.db_storage required=true}
        </div>
        {capture assign='label'}{t}Database user{/t}{/capture}
        {include file='field.tpl' name='db_user' value=$parameters.db_user required=true}
        <div class="wz-row">
            {capture assign='label'}{t}Password{/t}{/capture}
            {include file='field.tpl' name='db_password' value=$parameters.db_password type='password' required=true}
            {capture assign='label'}{t}Confirm password{/t}{/capture}
            {include file='field.tpl' name='db_password_confirm' value=$parameters.db_password_confirm type='password' required=true}
        </div>
        <div id="vault_choice" hidden>
            <label class="wz-check" for="use_vault"><input id="use_vault" name="use_vault" type="checkbox" value="1">{t}Use a vault to store sensitive data{/t}</label>
            <p class="wz-field-error" id="use_vault-error"></p>
        </div>
    </form>
{/capture}
{capture assign='script'}
{literal}
<script>
    (() => {
        const label = document.getElementById('next_label');
        jQuery.get('./steps/process/getFeatureFlags.php', (response) => {
            document.getElementById('vault_choice').hidden = wizard.parse(response)?.vault !== true;
        }, 'text');
        document.getElementById('use_vault').addEventListener('change', ({ target }) => {
            label.textContent = target.checked ? label.dataset.vault : label.dataset.install;
        });

        wizard.onNext = () => wizard.submit('./steps/process/process_step6.php', (result) => {
            result.required.forEach((name) => wizard.fieldError(name, 'This field is required'));
            if (! result.password) {
                wizard.fieldError('db_password_confirm', 'Password does not match');
            }
            if (result.connection !== '') {
                // May hold a link to the documentation.
                wizard.fieldError('address', result.connection, true);
            }
            if (result.vault_error !== '') {
                wizard.fieldError('use_vault', result.vault_error);
            }
            if (result.required.length || ! result.password || result.connection !== '' || result.vault_error !== '') {
                return false;
            }

            return result.use_vault ? './steps/step.php?action=vaultStep' : true;
        });
    })();
</script>
{/literal}
{/capture}
{include file='split.tpl'}
