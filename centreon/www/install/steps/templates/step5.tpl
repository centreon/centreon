{capture assign='heading'}{t}You are the first user{/t}{/capture}
{capture assign='lead'}{t}This account has every right on the platform. You will create the others later.{/t}{/capture}
{capture assign='title'}{t}Administrator account{/t}{/capture}
{capture assign='body'}
    <form class="wz-form">
        <div class="wz-field">
            <input id="login" type="text" value="admin" disabled>
            <label for="login">{t}Login{/t}</label>
        </div>
        <div class="wz-row">
            {capture assign='label'}{t}Password{/t}{/capture}
            {include file='field.tpl' name='admin_password' type='password' required=true}
            {capture assign='label'}{t}Confirm password{/t}{/capture}
            {include file='field.tpl' name='confirm_password' type='password' required=true}
        </div>
        <ul class="wz-rules" aria-label="{t}Password rules{/t}">
            <li data-rule="length">{t}12 characters{/t} <span class="wz-hidden"></span></li>
            <li data-rule="uppercase">{t}Uppercase{/t} <span class="wz-hidden"></span></li>
            <li data-rule="lowercase">{t}Lowercase{/t} <span class="wz-hidden"></span></li>
            <li data-rule="number">{t}Number{/t} <span class="wz-hidden"></span></li>
            <li data-rule="special" data-characters="{$specialCharacters|escape}">{t}Special character{/t} ({$specialCharacters|escape}) <span class="wz-hidden"></span></li>
        </ul>
        <div class="wz-row">
            {capture assign='label'}{t}First name{/t}{/capture}
            {include file='field.tpl' name='firstname' value=$parameters.firstname required=true}
            {capture assign='label'}{t}Last name{/t}{/capture}
            {include file='field.tpl' name='lastname' value=$parameters.lastname required=true}
        </div>
        {capture assign='label'}{t}Email{/t}{/capture}
        {include file='field.tpl' name='email' value=$parameters.email required=true placeholder='jane.doe@example.com'}
    </form>
{/capture}
{capture assign='script'}
{literal}
<script>
    (() => {
        const specialCharacters = document.querySelector('[data-characters]').dataset.characters;
        // Same rules as isAdminPasswordCompliant(), which has the last word.
        const rules = {
            length: (password) => [...password].length >= 12,
            uppercase: (password) => /[A-Z]/.test(password),
            lowercase: (password) => /[a-z]/.test(password),
            number: (password) => /[0-9]/.test(password),
            special: (password) => [...password].some((character) => specialCharacters.includes(character))
        };
        document.getElementById('admin_password').addEventListener('input', ({ target }) => {
            document.querySelectorAll('[data-rule]').forEach((item) => {
                const isMet = rules[item.dataset.rule](target.value);
                item.classList.toggle('is-met', isMet);
                item.querySelector('.wz-hidden').textContent = isMet ? 'Met' : 'Not met';
            });
        });

        wizard.onNext = () => wizard.submit('./steps/process/process_step5.php', (result) => {
            result.required.forEach((name) => wizard.fieldError(name, 'This field is required'));
            if (! result.email) {
                wizard.fieldError('email', 'Email address is not valid');
            }
            if (! result.password) {
                wizard.fieldError('confirm_password', 'Password does not match');
            }
            if (! result.password_security_policy) {
                wizard.fieldError('admin_password', 'The password does not follow all the rules below');
            }

            return ! result.required.length && result.email && result.password && result.password_security_policy;
        });
    })();
</script>
{/literal}
{/capture}
{include file='split.tpl'}
