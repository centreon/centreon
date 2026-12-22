{capture assign='heading'}{t}Your secrets stay in your vault{/t}{/capture}
{capture assign='lead'}{t}Centreon stores its credentials in your vault instead of in its files.{/t}{/capture}
{capture assign='title'}{t}Vault{/t}{/capture}
{capture assign='nextLabel'}{t}Install Centreon{/t}{/capture}
{capture assign='body'}
    <form class="wz-form">
        <div class="wz-row">
            {capture assign='label'}{t}Vault address{/t}{/capture}
            {include file='field.tpl' name='address' value=$parameters.address required=true placeholder='vault.example.com'}
            {capture assign='label'}{t}Port{/t}{/capture}
            {include file='field.tpl' name='port' value=$parameters.port required=true narrow=true}
        </div>
        {capture assign='label'}{t}Centreon storage path{/t}{/capture}
        {include file='field.tpl' name='root_path' value=$parameters.root_path required=true}
        {capture assign='label'}{t}Role ID{/t}{/capture}
        {include file='field.tpl' name='role_id' value=$parameters.role_id required=true}
        {capture assign='label'}{t}Secret ID{/t}{/capture}
        {include file='field.tpl' name='secret_id' value=$parameters.secret_id type='password' required=true}
    </form>
{/capture}
{capture assign='script'}
{literal}
<script>
    wizard.onNext = () => wizard.submit('./steps/process/process_step_vault.php', (result) => {
        result.required.forEach((name) => wizard.fieldError(name, 'This field is required'));
        if (result.connection_error !== '') {
            wizard.fieldError('address', result.connection_error);
        }

        return ! result.required.length && result.connection_error === '';
    });
</script>
{/literal}
{/capture}
{include file='split.tpl'}
