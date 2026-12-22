{* The way out of the wizard, or what prevents it. *}
{if $warning}
    <p class="wz-message is-error" role="alert">{include file='icon.tpl' name='warn'}{$warning|escape}</p>
    <button type="button" class="wz-button is-light is-large" id="refresh" onclick="wizard.load('{$refreshUrl}')">{include file='icon.tpl' name='refresh'}{t}Check again{/t}</button>
{else}
    <button type="button" class="wz-button is-light is-large" id="finish">{t}Log in to Centreon{/t}{include file='icon.tpl' name='arrow'}</button>
{/if}
